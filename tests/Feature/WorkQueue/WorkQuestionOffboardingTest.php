<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionOffboardingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\WorkQueue;

use App\Enums\Notification\NotificationEvent;
use App\Enums\User\UserRole;
use App\Enums\WorkQueue\WorkQuestionStatus;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\WorkQueue\{WorkQuestion, WorkQuestionEvent};
use App\Notifications\GenericEventNotification;
use App\Services\WorkQueue\Questions\{OpenQuestionsOffboardingHandover, WorkQuestionService};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Offene Fragen beim Austritt und bei der Übergabe (MVP-2106): Fragen an die
 * Person gehen an die Nachfolge, wenn sie den Vorgang sieht; sonst bleiben
 * sie und werden genannt. Eigene Fragen der Person bleiben offen. Personen
 * und Vorgänge sind erfunden.
 */
final class WorkQuestionOffboardingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private User $lead;

    private User $anna;

    private User $dora;

    private DiaryEntry $hidden;

    private DiaryEntry $shared;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->admin = $this->orgAdmin(['name' => 'Otto Admin']);
        $this->lead = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Lea Leitung']);
        $this->anna = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Anna Beispiel']);
        $this->dora = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Dora Nachfolge']);
        // Dora sieht nur den Auftrag, den sie selbst angelegt hat.
        $this->hidden = $this->order($this->lead, 'Heizung Beispielweg 3');
        $this->shared = $this->order($this->dora, 'Dach Probestraße 7');
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function order(User $owner, string $title): DiaryEntry {
        return DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $owner->id,
            'assigned_user_id' => $this->anna->id,
            'title' => $title,
            'due_date' => null,
            'planned_at' => null,
        ]);
    }

    /** @return array{moved: WorkQuestion, unseen: WorkQuestion, fromSuccessor: WorkQuestion, own: WorkQuestion} */
    private function questions(): array {
        $service = app(WorkQuestionService::class);

        return [
            'moved' => $service->ask($this->shared, $this->lead, $this->anna, 'Sind die Ziegel bestellt?'),
            'unseen' => $service->ask($this->hidden, $this->lead, $this->anna, 'Ist der Schlüssel abgeholt?'),
            'fromSuccessor' => $service->ask($this->shared, $this->dora, $this->anna, 'Wann kommt das Gerüst?'),
            'own' => $service->ask($this->hidden, $this->anna, $this->lead, 'Wer zahlt die Anfahrt?'),
        ];
    }

    public function test_offboarding_hands_visible_questions_to_the_successor_and_names_the_rest(): void {
        $questions = $this->questions();
        $this->assertSame(3, app(OpenQuestionsOffboardingHandover::class)->count($this->anna));

        $this->actingAs($this->admin)->get(route('org.members.offboard.dialog', $this->anna))->assertOk()
            ->assertSee(trans_choice('work_questions.offboarding.label', 3, ['count' => 3]))
            ->assertSee('name="handovers[open_questions]"', false)
            ->assertDontSee('Ziegel');

        Notification::fake();
        $this->actingAs($this->admin)->post(route('org.members.offboard', $this->anna), [
            'left_at' => now()->toDateString(),
            'handovers' => ['open_questions' => $this->dora->sqid],
        ])->assertRedirect()
            ->assertSessionHas('warning', __('delegation.handover.kept', ['name' => 'Anna Beispiel', 'areas' => trans_choice('work_questions.offboarding.label', 2, ['count' => 2])]));

        $moved = $questions['moved']->refresh();
        $this->assertSame((int) $this->dora->id, (int) $moved->addressee_user_id);
        $this->assertSame(WorkQuestionStatus::Open, $moved->status);
        $forwarded = $moved->journal()->where('event', WorkQuestionEvent::FORWARDED)->sole();
        $this->assertSame('offboarding', $forwarded->payloadData()['cause']);
        $this->assertSame((int) $this->anna->id, (int) $forwarded->payloadData()['from_user_id']);
        $this->assertSame(__('journal.work-queue.question.forwarded_offboarding'), $forwarded->label());
        Notification::assertSentTo($this->dora, GenericEventNotification::class, static fn (GenericEventNotification $n): bool => $n->event === NotificationEvent::WorkQuestionAsked);

        // Dora sieht den Auftrag nicht, bzw. fragte selbst: beides bleibt bei Anna.
        $this->assertSame((int) $this->anna->id, (int) $questions['unseen']->refresh()->addressee_user_id);
        $this->assertSame((int) $this->anna->id, (int) $questions['fromSuccessor']->refresh()->addressee_user_id);
        // Annas eigene Frage bleibt offen bei der Teamleitung.
        $own = $questions['own']->refresh();
        $this->assertSame((int) $this->lead->id, (int) $own->addressee_user_id);
        $this->assertSame(WorkQuestionStatus::Open, $own->status);
    }

    public function test_the_permanent_handover_marks_its_cause_and_does_not_notify_the_acting_successor(): void {
        $questions = $this->questions();

        Notification::fake();
        $this->actingAs($this->admin)->post(route('delegations.handover.store', $this->anna), [
            'handovers' => ['open_questions' => $this->admin->sqid],
        ])->assertRedirect();

        // Der Org-Admin sieht beide Aufträge; nur seine Rolle als Handelnder unterdrückt die Nachricht.
        foreach (['moved', 'unseen', 'fromSuccessor'] as $key) {
            $question = $questions[$key]->refresh();
            $this->assertSame((int) $this->admin->id, (int) $question->addressee_user_id, $key);
            $entry = $question->journal()->where('event', WorkQuestionEvent::FORWARDED)->sole();
            $this->assertSame(__('journal.work-queue.question.forwarded_handover'), $entry->label());
        }
        Notification::assertNotSentTo($this->admin, GenericEventNotification::class);
        $this->assertSame((int) $this->lead->id, (int) $questions['own']->refresh()->addressee_user_id);
        $this->assertSame(0, app(OpenQuestionsOffboardingHandover::class)->count($this->anna));
    }
}
