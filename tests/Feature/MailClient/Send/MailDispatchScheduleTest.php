<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchScheduleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Send;

use App\Enums\MailClient\{MailDispatchStatus, MailPriority};
use App\Jobs\MailClient\SendMailDispatchJob;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailDispatch, MailDraft, MailDraftAttachment};
use App\Models\Platform\User;
use App\Scheduling\Guards\MailDispatchesDue;
use App\Services\MailClient\Compose\MailDraftFiles;
use App\Services\MailClient\Dto\{MailAddress, OutgoingMail};
use App\Services\MailClient\Send\{MailDispatchService, MailDispatchStalledOutbox, MailDispatcher};
use App\Services\MailClient\Smtp\OutgoingMimeBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Queue, Storage};
use Illuminate\Testing\TestResponse;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2090, Versand: Rückgängig und geplanter Versand wirken vor der
 * Übergabe an den Anbieter, ein doppelt fälliger Auftrag geht einmal hinaus,
 * ein Rechteentzug vor dem Termin verhindert ihn, und eine
 * Lesebestätigung wird nur angefordert, nie von selbst beantwortet.
 */
final class MailDispatchScheduleTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private SendTestMailProvider $provider;

    private User $anna;

    private MailAccount $account;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization();
        Storage::fake(MailDraftFiles::DISK);
        $this->provider = SendTestMailProvider::register();
        $this->anna = $this->orgUser(['name' => 'Anna Absenderin']);
        $this->account = MailAccount::factory()->personalOf($this->anna)->create([
            'provider' => SendTestMailProvider::KEY,
            'email_address' => 'anna@example.test',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function draft(array $attributes = [], ?MailAccount $account = null, ?User $author = null): MailDraft {
        return MailDraft::factory()->create($attributes + [
            'mail_account_id' => ($account ?? $this->account)->id,
            'author_user_id' => ($author ?? $this->anna)->id,
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function send(MailDraft $draft, array $extra = [], ?User $user = null): TestResponse {
        return $this->actingAs($user ?? $this->anna)->postJson(route('mailclient.drafts.send', ['draft' => $draft->sqid]), $extra + [
            'version' => $draft->version,
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function dispatch(): MailDispatch {
        return MailDispatch::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function runPushedJobs(): void {
        Queue::pushed(SendMailDispatchJob::class)->each(static fn (SendMailDispatchJob $job) => $job->handle(app(MailDispatcher::class)));
    }

    public function test_undo_cancels_before_the_handover(): void {
        $draft = $this->draft();

        $answer = $this->send($draft, ['undo' => '1'])->assertCreated()->assertJsonPath('status', 'queued');

        // Die synchrone Queue hat den Job schon ausgeführt; er wartet auf den Termin.
        $this->assertSame([], $this->provider->sent);
        $this->assertSame(MailDispatchService::UNDO_SECONDS, $answer->json('undo.seconds'));
        $dispatch = $this->dispatch();
        $this->assertSame('2026-12-18 09:00:10', $dispatch->scheduled_at?->utc()->format('Y-m-d H:i:s'));

        $cancel = $this->actingAs($this->anna)->postJson((string) $answer->json('undo.cancel_url'))->assertOk()->assertJsonPath('cancelled', true);
        $this->assertNotNull($cancel->json('next_key'));
        $this->assertSame(MailDispatchStatus::Cancelled, $dispatch->refresh()->status);
        $this->assertNotNull($dispatch->cancelled_at);

        Carbon::setTestNow('2026-12-18 09:01:00');
        $this->artisan('mailclient:send-scheduled')->assertSuccessful();
        app(MailDispatcher::class)->process((int) $dispatch->id);
        $this->assertSame([], $this->provider->sent);
        $this->assertSame(MailDispatchStatus::Cancelled, $dispatch->refresh()->status);

        // Der Entwurf bleibt und lässt sich wieder ändern; ein zweites Abbrechen ändert nichts.
        $this->actingAs($this->anna)->putJson(route('mailclient.drafts.update', $draft), ['version' => $draft->version, 'subject' => 'Neu'], ['X-Mail-Autosave' => '1'])->assertOk();
        $this->actingAs($this->anna)->postJson((string) $answer->json('undo.cancel_url'))->assertStatus(409)
            ->assertJsonPath('cancelled', false)
            ->assertJsonPath('message', __('mailclient_send.flash.not_cancelled'));
    }

    public function test_a_dispatch_due_twice_is_handed_over_once(): void {
        Queue::fake();
        $dispatch = app(MailDispatchService::class)->send($this->anna, $this->draft(), 1, (string) Str::uuid(), scheduledAt: CarbonImmutable::now()->addSeconds(MailDispatchService::UNDO_SECONDS));
        Queue::assertPushed(SendMailDispatchJob::class, 1);

        // Zu früh: Der Job ändert nichts.
        $this->runPushedJobs();
        $this->assertSame([], $this->provider->sent);
        $this->assertSame(MailDispatchStatus::Queued, $dispatch->refresh()->status);

        // Termin erreicht: Solange der verzögerte Job wartet, reiht der Scheduler keinen zweiten ein.
        Carbon::setTestNow('2026-12-18 09:00:11');
        $this->artisan('mailclient:send-scheduled')->assertSuccessful();
        Queue::assertPushed(SendMailDispatchJob::class, 1);

        // Zwei Worker mit demselben fälligen Auftrag (verlorene Sperre, Wiederholung): eine Übergabe.
        $this->runPushedJobs();
        (new SendMailDispatchJob((int) $dispatch->id, (int) $dispatch->organization_id))->handle(app(MailDispatcher::class));

        $this->assertCount(1, $this->provider->sent);
        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->refresh()->status);
        $this->assertSame(1, (int) $dispatch->attempts);
        $this->assertSame([], app(MailDispatchService::class)->dueScheduled((int) $this->organization->id, CarbonImmutable::now()));
    }

    public function test_planned_mail_waits_for_its_time_and_shows_in_the_outbox(): void {
        Queue::fake();
        $draft = $this->draft();

        $answer = $this->send($draft, ['scheduled_at' => '2026-12-18T15:30'])->assertCreated()->assertJsonPath('undo', null);

        $dispatch = $this->dispatch();
        // Ortszeit Berlin → UTC.
        $this->assertSame('2026-12-18 14:30:00', $dispatch->scheduled_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(__('mailclient_send.flash.scheduled', ['time' => \App\Support\CarbonFmt::fdatetime($dispatch->scheduled_at)]), $answer->json('message'));
        Queue::assertNothingPushed();
        $this->assertFalse(app(MailDispatchesDue::class)->shouldRun());

        $this->actingAs($this->anna)->get(route('mailclient.outbox.index'))->assertOk()
            ->assertSee(__('mailclient_send.planned'))
            ->assertSee(route('mailclient.outbox.cancel', $dispatch), false);
        // Der Dialog zeigt den wartenden Versand und sperrt das Speichern.
        $this->actingAs($this->anna)->get(route('mailclient.drafts.edit', $draft))->assertOk()
            ->assertSee('data-mail-compose-waiting', false)
            ->assertSee('data-mail-compose-locked="1"', false);

        Carbon::setTestNow('2026-12-18 12:00:00');
        $this->artisan('mailclient:send-scheduled')->assertSuccessful();
        Queue::assertNothingPushed();

        Carbon::setTestNow('2026-12-18 14:30:30');
        $this->assertTrue(app(MailDispatchesDue::class)->shouldRun());
        $this->artisan('mailclient:send-scheduled')->assertSuccessful();
        Queue::assertPushed(SendMailDispatchJob::class, 1);
        $this->runPushedJobs();
        $this->assertCount(1, $this->provider->sent);
        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->refresh()->status);
    }

    public function test_rights_revoked_before_the_planned_time_block_the_mail(): void {
        $ben = $this->orgUser(['name' => 'Ben Bearbeiter']);
        $shared = MailAccount::factory()->sharedBy($this->anna)->create(['provider' => SendTestMailProvider::KEY, 'email_address' => 'team@example.test']);
        $member = MailAccountMember::query()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);
        $this->send($this->draft([], $shared, $ben), ['scheduled_at' => '2026-12-18T11:00'], $ben)->assertCreated();
        $dispatch = $this->dispatch();

        $member->forceFill(['can_send' => false])->save();
        Carbon::setTestNow('2026-12-18 10:00:05');
        $this->artisan('mailclient:send-scheduled')->assertSuccessful();

        $this->assertSame(MailDispatchStatus::Rejected, $dispatch->refresh()->status);
        $this->assertSame('forbidden', $dispatch->error_code);
        $this->assertSame([], $this->provider->sent);
    }

    public function test_draft_stays_as_it_is_while_a_dispatch_waits(): void {
        Queue::fake();
        $draft = $this->draft();
        Storage::disk(MailDraftFiles::DISK)->put('mailclient/drafts/' . $this->organization->id . '/datei-1', 'Inhalt');
        $attachment = MailDraftAttachment::factory()->create(['mail_draft_id' => $draft->id, 'storage_path' => 'mailclient/drafts/' . $this->organization->id . '/datei-1']);
        $this->send($draft, ['scheduled_at' => '2026-12-18T16:00'])->assertCreated();
        $dispatch = $this->dispatch();

        $this->actingAs($this->anna)->putJson(route('mailclient.drafts.update', $draft), ['version' => $draft->version, 'subject' => 'Anders'], ['X-Mail-Autosave' => '1'])
            ->assertStatus(422)
            ->assertJsonPath('errors.draft.0', __('mailclient_send.error.planned_locked'));
        $this->actingAs($this->anna)->deleteJson(route('mailclient.drafts.attachments.destroy', ['draft' => $draft, 'attachment' => $attachment]))->assertStatus(422);
        $this->actingAs($this->anna)->delete(route('mailclient.drafts.destroy', $draft))->assertSessionHas('error', __('mailclient_send.error.planned_locked'));
        $this->assertNotNull(MailDraft::query()->withoutGlobalScopes()->find($draft->id));
        $this->assertTrue(Storage::disk(MailDraftFiles::DISK)->exists('mailclient/drafts/' . $this->organization->id . '/datei-1'));

        // Abbrechen im Postausgang gibt den Entwurf frei.
        $this->actingAs($this->anna)->post(route('mailclient.outbox.cancel', $dispatch))
            ->assertRedirect()
            ->assertSessionHas('success', __('mailclient_send.flash.cancelled'));
        $this->actingAs($this->anna)->putJson(route('mailclient.drafts.update', $draft), ['version' => $draft->version, 'subject' => 'Anders'], ['X-Mail-Autosave' => '1'])->assertOk();
    }

    public function test_foreign_dispatch_cannot_be_cancelled(): void {
        Queue::fake();
        $this->send($this->draft(), ['scheduled_at' => '2026-12-18T16:00'])->assertCreated();
        $ben = $this->orgUser();

        $this->actingAs($ben)->postJson(route('mailclient.outbox.cancel', $this->dispatch()))->assertNotFound();
        $this->assertSame(MailDispatchStatus::Queued, $this->dispatch()->status);
    }

    public function test_planned_time_must_be_in_the_future_and_within_a_year(): void {
        $draft = $this->draft();

        $this->send($draft, ['scheduled_at' => '2026-12-18T08:00'])->assertStatus(422)
            ->assertJsonPath('errors.scheduled_at.0', __('mailclient_send.error.scheduled_past'));
        $this->send($draft, ['scheduled_at' => '2028-01-01T10:00'])->assertStatus(422)
            ->assertJsonPath('errors.scheduled_at.0', __('mailclient_send.error.scheduled_far'));
        $this->send($draft, ['scheduled_at' => 'morgen'])->assertStatus(422)->assertJsonValidationErrors('scheduled_at');
        $this->assertSame(0, MailDispatch::query()->withoutGlobalScopes()->count());
    }

    public function test_stalled_run_ignores_planned_mail_until_it_is_overdue(): void {
        $planned = MailDispatch::factory()->create(['mail_account_id' => $this->account->id, 'scheduled_at' => now()->addDays(2)]);
        $overdue = MailDispatch::factory()->create(['mail_account_id' => $this->account->id, 'scheduled_at' => now()->subDays(2)]);
        MailDispatch::query()->withoutGlobalScopes()->whereKey([$planned->id, $overdue->id])->update(['updated_at' => now()->subDays(3), 'created_at' => now()->subDays(3)]);

        $ids = collect(app(MailDispatchStalledOutbox::class)->stalled(now()->subDay()))->map(static fn (MailDispatch $d): int => (int) $d->id)->all();

        $this->assertNotContains((int) $planned->id, $ids);
        $this->assertContains((int) $overdue->id, $ids);
        // Mehr als einen Tag überfällig: geht nicht mehr von selbst hinaus.
        $this->assertSame([], app(MailDispatchService::class)->dueScheduled((int) $this->organization->id, CarbonImmutable::now()));
    }

    public function test_priority_and_read_receipt_only_on_request(): void {
        $this->send($this->draft(['priority' => MailPriority::High, 'is_read_receipt_requested' => true]))->assertCreated();
        $this->send($this->draft(['subject' => 'Normal']))->assertCreated();

        [$requested, $plain] = $this->provider->sent;
        $this->assertSame(MailPriority::High, $requested->priority);
        $this->assertTrue($requested->requestReadReceipt);
        $this->assertSame(MailPriority::Normal, $plain->priority);
        $this->assertFalse($plain->requestReadReceipt);

        $builder = app(OutgoingMimeBuilder::class);
        $at = CarbonImmutable::parse('2026-12-18 09:00:00', 'UTC');
        $mail = static fn (MailPriority $priority, bool $receipt): OutgoingMail => new OutgoingMail(
            new MailAddress('anna@example.test', 'Anna Absenderin'),
            [new MailAddress('kundin@example.test')],
            'Betreff',
            '<id1@example.test>',
            textBody: 'Hallo',
            htmlBody: '<p>Hallo</p>',
            priority: $priority,
            requestReadReceipt: $receipt,
        );
        [$head] = explode("\r\n\r\n", $builder->build($mail(MailPriority::High, true), $at), 2);
        $this->assertStringContainsString('X-Priority: 1', $head);
        $this->assertStringContainsString('Importance: high', $head);
        $this->assertStringContainsString('Disposition-Notification-To: Anna Absenderin <anna@example.test>', $head);

        $normal = $builder->build($mail(MailPriority::Normal, false), $at);
        [$normalHead] = explode("\r\n\r\n", $normal, 2);
        $this->assertStringNotContainsString('X-Priority', $normalHead);
        $this->assertStringNotContainsString('Importance', $normalHead);
        $this->assertStringNotContainsString('Disposition-Notification-To', $normalHead);
        // Formatiert und als Text zugleich.
        $this->assertStringContainsString('multipart/alternative', $normal);
    }

    public function test_read_receipt_requests_of_others_are_never_answered_automatically(): void {
        // Kein Code außer dem Bau ausgehender Mails setzt oder beantwortet Lesebestätigungen.
        $hits = [];
        foreach ((new Finder)->files()->in(base_path('app'))->name('*.php')->contains('/Disposition-Notification-To|Return-Receipt-To|Read-Receipt-To/i') as $file) {
            $hits[] = str_replace(base_path() . '/', '', $file->getPathname());
        }
        $this->assertSame(['app/Services/MailClient/Smtp/OutgoingMimeBuilder.php'], $hits);

        // Das Lesen einer Nachricht erzeugt keinen Versand.
        $message = \App\Models\MailClient\MailMessage::factory()->create(['mail_account_id' => $this->account->id]);
        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $message));
        $this->assertSame(0, MailDispatch::query()->withoutGlobalScopes()->count());
        $this->assertSame([], $this->provider->sent);
    }
}
