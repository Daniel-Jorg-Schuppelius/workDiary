<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkDigestTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\WorkQueue;

use App\Enums\User\UserRole;
use App\Mail\WorkDigestMail;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\WorkQueue\{WorkDigestDelivery, WorkQuestion, WorkQuestionEvent};
use App\Services\WorkQueue\Digest\WorkDigest;
use App\Services\WorkQueue\Questions\WorkQuestionService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan, Mail};
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Tageskurzfassung des Arbeitsvorrats per Mail (Feature 179, MVP-2057):
 * eingeschaltet im Profil, Versand ab der Ortszeit der Person, höchstens
 * einmal je Ortstag, nur aus dem eigenen Arbeitsvorrat.
 */
final class WorkDigestTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $lead;

    private User $anna;

    protected function setUp(): void {
        parent::setUp();
        // Bis `morph-map:generate` die neuen Modelle kennt.
        Relation::morphMap(['work_questions' => WorkQuestion::class, 'work_question_events' => WorkQuestionEvent::class, 'work_digest_deliveries' => WorkDigestDelivery::class]);
        Carbon::setTestNow('2026-12-18 05:00:00'); // 06:00 in Berlin
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->lead = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Lea Leitung']);
        $this->anna = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Anna Beispiel', 'email' => 'anna@example.test']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $order = DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->lead->id,
            'assigned_user_id' => $this->anna->id,
            'title' => 'Heizung Beispielweg 3',
            'due_date' => null,
            'planned_at' => null,
        ]);
        app(WorkQuestionService::class)->ask($order, $this->lead, $this->anna, 'Ist der Schlüssel abgeholt?');
    }

    private function enable(User $user, string $at): void {
        $user->forceFill(['preferences' => ['notifications' => [WorkDigest::PREF_ENABLED => '1', WorkDigest::PREF_AT => $at]]])->save();
    }

    private function sendDigests(): void {
        $this->assertSame(0, Artisan::call('work-queue:send-digests'));
    }

    public function test_profile_switches_the_digest_on_with_a_local_time(): void {
        $this->actingAs($this->anna)->put(route('account.profile.update'), [
            'name' => $this->anna->name,
            'email' => $this->anna->email,
            'preferences' => ['notifications' => [WorkDigest::PREF_ENABLED => '1', WorkDigest::PREF_AT => '07:15']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->anna->refresh();
        $this->assertTrue(WorkDigest::enabledFor($this->anna));
        $this->assertSame('07:15', WorkDigest::sendAt($this->anna));

        $this->actingAs($this->anna)->put(route('account.profile.update'), [
            'name' => $this->anna->name,
            'email' => $this->anna->email,
            'preferences' => ['notifications' => [WorkDigest::PREF_AT => '25:00']],
        ])->assertSessionHasErrors('preferences.notifications.' . WorkDigest::PREF_AT);
    }

    public function test_sent_once_per_local_day_after_the_chosen_time(): void {
        Mail::fake();
        $this->enable($this->anna, '07:30');

        $this->sendDigests(); // 06:00 Ortszeit — zu früh
        Mail::assertNothingOutgoing();

        Carbon::setTestNow('2026-12-18 06:40:00'); // 07:40 Ortszeit
        $this->sendDigests();
        $this->sendDigests();
        Mail::assertSent(WorkDigestMail::class, 1);
        /** @var WorkDigestMail $mail */
        $mail = Mail::sent(WorkDigestMail::class)->sole();
        $this->assertTrue($mail->hasTo('anna@example.test'));
        // Annas eigener Vorrat: die Frage und der ihr zugewiesene Auftrag.
        $this->assertContains(['label' => 'Fragen an mich', 'count' => 1], $mail->digest['sources']);
        $html = $mail->render();
        $this->assertStringContainsString('Frage von Lea Leitung', $html);
        $this->assertStringContainsString('Heizung Beispielweg 3', $html);
        $delivery = WorkDigestDelivery::query()->sole();
        $this->assertSame($mail->digest['total'], (int) $delivery->item_count);
        $this->assertNotNull($delivery->sent_at);

        // Nach Mitternacht Ortszeit, aber vor der Versandzeit: noch nichts.
        Carbon::setTestNow('2026-12-18 23:30:00');
        $this->sendDigests();
        Mail::assertSent(WorkDigestMail::class, 1);
        Carbon::setTestNow('2026-12-19 06:40:00');
        $this->sendDigests();
        Mail::assertSent(WorkDigestMail::class, 2);
    }

    public function test_nothing_is_sent_without_opt_in_or_without_open_work(): void {
        Mail::fake();
        Carbon::setTestNow('2026-12-18 08:00:00');
        $this->enable($this->lead, '07:00');

        $this->sendDigests();

        Mail::assertNothingOutgoing();
        // Der leere Tag gilt als erledigt; Anna ohne Einschalten bekommt nichts.
        $this->assertSame([(int) $this->lead->id], WorkDigestDelivery::query()->pluck('user_id')->map(static fn ($id): int => (int) $id)->all());
    }
}
