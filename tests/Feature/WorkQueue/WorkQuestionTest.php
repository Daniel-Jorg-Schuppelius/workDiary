<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\WorkQueue;

use App\Enums\Delegation\WorkDelegationKind;
use App\Enums\Notification\NotificationEvent;
use App\Enums\User\UserRole;
use App\Enums\WorkQueue\{WorkQuestionAnswer, WorkQuestionStatus};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\WorkQueue\{WorkDigestDelivery, WorkQuestion, WorkQuestionEvent};
use App\Services\Delegation\WorkDelegationService;
use App\Services\Notification\NotificationDispatcher;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Services\WorkQueue\Questions\WorkQuestionService;
use App\Services\WorkQueue\WorkQueue;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Frage an eine Person am Vorgang (Feature 179, MVP-2057): stellen,
 * Schnellantworten, weitergeben, später, zurückziehen; Sichtbarkeit nur für
 * Beteiligte, die den Vorgang sehen; „Fragen an mich“ im Arbeitsvorrat, auch
 * für die Vertretung; Benachrichtigung ohne Frage und Kundendaten.
 */
final class WorkQuestionTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $lead;

    private User $anna;

    private User $ben;

    private DiaryEntry $order;

    protected function setUp(): void {
        parent::setUp();
        // Bis `morph-map:generate` die neuen Modelle kennt.
        Relation::morphMap(['work_questions' => WorkQuestion::class, 'work_question_events' => WorkQuestionEvent::class, 'work_digest_deliveries' => WorkDigestDelivery::class]);
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->lead = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Lea Leitung']);
        $this->anna = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Anna Beispiel']);
        $this->ben = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Ben Muster']);
        $this->order = DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->lead->id,
            'assigned_user_id' => $this->anna->id,
            'title' => 'Heizung Beispielweg 3',
            'due_date' => null,
            'planned_at' => null,
        ]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
    }

    private function ask(User $asker, User $addressee, string $text = 'Ist der Schlüssel abgeholt?'): WorkQuestion {
        return app(WorkQuestionService::class)->ask($this->order, $asker, $addressee, $text);
    }

    /** @return list<WorkItem> */
    private function queue(User $viewer): array {
        $queue = app(WorkQueue::class);
        $queue->forget($viewer, $this->organization);

        return array_values(array_filter($queue->itemsFor($viewer, $this->organization), static fn (WorkItem $i): bool => $i->source === 'work_question'));
    }

    public function test_ask_dialog_and_store_create_an_open_question_with_journal(): void {
        $reference = WorkQuestionService::reference($this->order);
        $this->actingAs($this->lead)
            ->get(route('work-questions.create', ['subject' => $reference, 'dialog' => 1]))
            ->assertOk()
            ->assertSee('Anna Beispiel');

        $this->actingAs($this->lead)
            ->post(route('work-questions.store'), [
                'subject' => $reference,
                'addressee_user_id' => \App\Support\Sqid::encode(User::class, (int) $this->anna->id),
                'question' => 'Ist der Schlüssel abgeholt?',
            ])
            ->assertRedirect(route('diary.show', $this->order));

        $question = WorkQuestion::query()->sole();
        $this->assertSame(WorkQuestionStatus::Open, $question->status);
        $this->assertSame((int) $this->anna->id, (int) $question->addressee_user_id);
        $this->assertSame((int) $this->lead->id, (int) $question->created_by);
        $this->assertSame([WorkQuestionEvent::ASKED], $question->journal()->pluck('event')->all());
        $this->assertSame('Frage gestellt', $question->journal()->first()?->label());
        $this->assertStringNotContainsString('Schlüssel', (string) json_encode($question->journal()->sole()->payloadData()));
    }

    public function test_cannot_ask_someone_who_cannot_open_the_order_or_oneself(): void {
        $service = app(WorkQuestionService::class);

        try {
            $service->ask($this->order, $this->lead, $this->ben, 'Weißt du etwas?');
            $this->fail('Ben sieht den Auftrag nicht');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('addressee', $e->errors());
        }

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->ask($this->order, $this->lead, $this->lead, 'Selbstgespräch');
    }

    public function test_foreign_subject_reference_is_not_found(): void {
        $other = \App\Models\Platform\Organization::factory()->create();
        $foreign = DiaryEntry::factory()->create(['organization_id' => $other->id]);

        $this->actingAs($this->lead)
            ->get(route('work-questions.create', ['subject' => WorkQuestionService::reference($foreign), 'dialog' => 1]))
            ->assertNotFound();
        $this->actingAs($this->lead)
            ->get(route('work-questions.create', ['subject' => 'users:' . $this->anna->sqid, 'dialog' => 1]))
            ->assertNotFound();
    }

    public function test_notification_names_only_the_asker_without_question_or_customer_data(): void {
        $captured = [];
        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('notify')->andReturnUsing(function (NotificationEvent $event, $subject, ?User $affected, array $payload) use (&$captured): int {
            $captured[] = [$event, $affected?->id, $payload];

            return 1;
        });
        $this->app->instance(NotificationDispatcher::class, $dispatcher);

        $question = $this->ask($this->lead, $this->anna);
        app(WorkQuestionService::class)->answer($question, $this->anna, WorkQuestionAnswer::Yes, null);

        $this->assertCount(2, $captured);
        [$event, $to, $payload] = $captured[0];
        $this->assertSame(NotificationEvent::WorkQuestionAsked, $event);
        $this->assertSame((int) $this->anna->id, (int) $to);
        $text = $payload['title'] . ' ' . ($payload['message'] ?? '');
        $this->assertStringContainsString('Lea Leitung', $text);
        $this->assertStringNotContainsString('Schlüssel', $text);
        $this->assertStringNotContainsString('Beispielweg', $text);
        $this->assertSame(NotificationEvent::WorkQuestionAnswered, $captured[1][0]);
        $this->assertSame((int) $this->lead->id, (int) $captured[1][1]);
        $this->assertStringNotContainsString('Beispielweg', $captured[1][2]['title'] . ' ' . ($captured[1][2]['message'] ?? ''));
    }

    public function test_quick_answers_note_requires_text_and_closes_the_question(): void {
        $question = $this->ask($this->lead, $this->anna);

        $this->actingAs($this->anna)
            ->post(route('work-questions.answer', $question), ['answer_kind' => 'note', 'answer' => ''])
            ->assertSessionHasErrors('answer');

        $this->actingAs($this->anna)
            ->post(route('work-questions.answer', $question), ['answer_kind' => 'note', 'answer' => 'Ja, liegt im Büro.'])
            ->assertRedirect(route('work-questions.show', $question));

        $question->refresh();
        $this->assertSame(WorkQuestionStatus::Answered, $question->status);
        $this->assertSame(WorkQuestionAnswer::Note, $question->answer_kind);
        $this->assertSame((int) $this->anna->id, (int) $question->answerer_user_id);

        // Beantwortet ist beantwortet.
        $this->actingAs($this->anna)
            ->post(route('work-questions.answer', $question), ['answer_kind' => 'yes'])
            ->assertForbidden();
    }

    public function test_visibility_only_for_participants_who_see_the_order(): void {
        $question = $this->ask($this->lead, $this->anna);

        $this->actingAs($this->anna)->get(route('work-questions.show', $question))->assertOk()->assertSee('Ist der Schlüssel abgeholt?');
        $this->actingAs($this->lead)->get(route('work-questions.show', $question))->assertOk();
        // Ben ist nicht beteiligt (und sieht den Auftrag nicht).
        $this->actingAs($this->ben)->get(route('work-questions.show', $question))->assertForbidden();
        // Ein Admin sieht den Auftrag, ist aber nicht beteiligt — kein Durchgriff.
        $admin = $this->orgAdmin(['name' => 'Ada Admin']);
        $this->actingAs($admin)->get(route('work-questions.show', $question))->assertForbidden();

        // Auftragsseite: Anna sieht die Frage mit Ja/Nein, der Admin nicht.
        $this->actingAs($this->anna)->get(route('diary.show', $this->order))->assertOk()->assertSee('Ist der Schlüssel abgeholt?')->assertSee('data-work-question', false);
        $this->actingAs($admin)->get(route('diary.show', $this->order))->assertOk()->assertDontSee('Ist der Schlüssel abgeholt?');
    }

    public function test_questions_for_me_in_the_work_queue_snooze_and_withdraw(): void {
        $question = $this->ask($this->lead, $this->anna);

        $items = $this->queue($this->anna);
        $this->assertCount(1, $items);
        $this->assertStringContainsString('Lea Leitung', $items[0]->title);
        $this->assertSame('Heizung Beispielweg 3', $items[0]->detail);
        $this->assertSame([], $this->queue($this->lead), 'die fragende Person hat keine Arbeit damit');

        $this->actingAs($this->anna)->post(route('work-questions.snooze', $question))->assertRedirect(route('work-queue.index'));
        $this->assertSame([], $this->queue($this->anna));
        // Nächster Ortstag (Europe/Berlin): wieder da.
        Carbon::setTestNow('2026-12-18 23:30:00');
        $this->assertCount(1, $this->queue($this->anna));

        $this->actingAs($this->anna)->post(route('work-questions.withdraw', $question))->assertForbidden();
        $this->actingAs($this->lead)->post(route('work-questions.withdraw', $question))->assertRedirect();
        $this->assertSame(WorkQuestionStatus::Withdrawn, $question->refresh()->status);
        $this->assertSame([], $this->queue($this->anna));
    }

    public function test_forward_moves_the_question_to_someone_who_sees_the_order(): void {
        $question = $this->ask($this->lead, $this->anna);
        $carla = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Carla Beispiel']);

        $this->actingAs($this->anna)
            ->post(route('work-questions.forward.store', $question), ['forward_to' => $this->ben->sqid])
            ->assertSessionHasErrors('forward_to');

        $this->actingAs($this->anna)
            ->post(route('work-questions.forward.store', $question), ['forward_to' => $carla->sqid])
            ->assertRedirect();
        $question->refresh();
        $this->assertSame((int) $carla->id, (int) $question->addressee_user_id);
        $this->assertSame([WorkQuestionEvent::ASKED, WorkQuestionEvent::FORWARDED], $question->journal()->orderBy('id')->pluck('event')->all());
        $this->assertCount(1, $this->queue($carla));
        $this->assertSame([], $this->queue($this->anna));
    }

    public function test_the_deputy_gets_the_questions_of_the_represented_person(): void {
        $this->ask($this->lead, $this->anna);
        // Ben vertritt Anna; den Auftrag sieht er über die Vertretung.
        app(WorkDelegationService::class)->create($this->anna, $this->ben, CarbonImmutable::parse('2026-12-18'), CarbonImmutable::parse('2026-12-24'), WorkDelegationKind::Vacation, null, null, $this->anna);

        $items = $this->queue($this->ben);
        $this->assertCount(1, $items);
        $this->assertSame('Anna Beispiel', $items[0]->onBehalfOf);

        $question = WorkQuestion::query()->sole();
        $this->actingAs($this->ben)
            ->post(route('work-questions.answer', $question), ['answer_kind' => 'no'])
            ->assertRedirect();
        $entry = $question->journal()->where('event', WorkQuestionEvent::ANSWERED)->sole();
        $this->assertSame((int) $this->anna->id, (int) $entry->payloadData()['on_behalf_of_user_id']);
        $this->assertSame((int) $this->ben->id, (int) $entry->actor?->id);
    }
}
