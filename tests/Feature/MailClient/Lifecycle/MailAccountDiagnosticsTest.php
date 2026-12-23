<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountDiagnosticsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Lifecycle;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailDispatchStatus, MailSentCopyStatus};
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAccountMember, MailAttachment, MailDispatch, MailDraft, MailFolder, MailMessage, MailMessageBody};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\Dto\ConnectionTestResult;
use App\Services\MailClient\MailErrorText;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2045, Diagnose: Abruf, Takt, Warteschlange, Fehlercodes,
 * Zwischenspeicher und Netz je Postfach, ohne Mailinhalt und ohne
 * Geheimnisse. Verwalter sehen ihr Postfach, `mailclient.diagnostics.view`
 * alle der Organisation; sonst 403 bzw. 404. Fehlgeschlagene
 * Verbindungstests stehen nur mit Code im Journal.
 */
final class MailAccountDiagnosticsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SECRET = 'Geheim-Passwort-6620';

    /** Mailinhalt und Kennungen, die die Diagnose nie zeigt. */
    private const array CONTENT = [
        'Vertrauliches Angebot', 'Geheimer Absatz im Text', 'vertrag-entwurf.pdf', 'kunde@example.test',
        'Entwurf an den Kunden', 'anna.login@example.test', 'anna@example.test', 'Guten Tag, anbei die Unterlagen.',
    ];

    private FakeMailProvider $fake;

    private User $anna;

    private MailAccount $account;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        $this->fake = FakeMailProvider::register();
        $this->anna = $this->orgUser(['name' => 'Anna Verwaltet']);
        $this->account = MailAccount::factory()->personalOf($this->anna)->status(MailAccountStatus::Active)->create([
            'name' => 'Annas Postfach',
            'email_address' => 'anna@example.test',
            'username' => 'anna.login@example.test',
            'password' => self::SECRET,
            'oauth_access_token' => 'zugang-' . self::SECRET,
            'imap_host' => 'imap.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
            'last_synced_at' => now()->subMinutes(30),
            'last_sync_error' => 'unavailable',
            'consecutive_failures' => 2,
        ]);
    }

    private function fillMailbox(): void {
        $message = MailMessage::factory()->create([
            'mail_folder_id' => MailFolder::factory()->create(['mail_account_id' => $this->account->id])->id,
            'subject' => 'Vertrauliches Angebot',
            'from_address' => 'kunde@example.test',
        ]);
        MailMessageBody::factory()->create(['mail_message_id' => $message->id, 'body_text' => 'Geheimer Absatz im Text', 'size_bytes' => 2048]);
        MailAttachment::factory()->create(['mail_message_id' => $message->id, 'filename' => 'vertrag-entwurf.pdf']);
        MailDraft::factory()->create(['mail_account_id' => $this->account->id, 'subject' => 'Entwurf an den Kunden']);
        MailDispatch::factory()->create(['mail_account_id' => $this->account->id]);
        MailDispatch::factory()->create(['mail_account_id' => $this->account->id, 'status' => MailDispatchStatus::Accepted, 'sent_copy_status' => MailSentCopyStatus::Pending]);
        MailDispatch::factory()->create(['mail_account_id' => $this->account->id, 'status' => MailDispatchStatus::Rejected, 'error_code' => 'smtp_recipient:550']);
        $this->account->record(MailAccountEventKind::SyncFailed, ['error' => 'unavailable']);
    }

    public function test_manager_sees_the_operating_status_without_content_or_secrets(): void {
        $this->fillMailbox();

        $response = $this->actingAs($this->anna)->get(route('mailclient.accounts.diagnostics', $this->account))->assertOk()
            ->assertSee('Annas Postfach')
            ->assertSee(MailErrorText::forSync('unavailable'))
            ->assertSee(MailErrorText::forSend('smtp_recipient:550'))
            ->assertSee('smtp_recipient:550')
            ->assertSee(trans_choice('mailclient_lifecycle.diagnostics.backoff', 2, ['count' => 2, 'minutes' => 20]))
            ->assertSee('imap.example.test:993')
            ->assertSee(__('mailclient_lifecycle.diagnostics.certificate_always'))
            ->assertSee(__('mailclient_lifecycle.diagnostics.no_content_note'));

        foreach ([...self::CONTENT, self::SECRET] as $hidden) {
            $response->assertDontSee($hidden);
        }

        // Die Liste verlinkt die Diagnose für Verwalter.
        $this->actingAs($this->anna)->get(route('mailclient.accounts.index'))->assertSee(route('mailclient.accounts.diagnostics', $this->account), false)
            ->assertDontSee(route('mailclient.diagnostics.index'), false);
    }

    public function test_diagnostics_right_shows_all_mailboxes_of_the_organization_without_content(): void {
        $this->fillMailbox();
        $admin = $this->orgAdmin();

        $overview = $this->actingAs($admin)->get(route('mailclient.diagnostics.index'))->assertOk()
            ->assertSee('Annas Postfach')
            ->assertSee('Anna Verwaltet')
            ->assertSee(MailErrorText::forSync('unavailable'))
            ->assertSee(route('mailclient.accounts.diagnostics', $this->account), false);
        $detail = $this->actingAs($admin)->get(route('mailclient.accounts.diagnostics', $this->account))->assertOk();
        foreach ([...self::CONTENT, self::SECRET] as $hidden) {
            $overview->assertDontSee($hidden);
            $detail->assertDontSee($hidden);
        }

        // Das Recht öffnet keinen Inhalt und keine Verwaltung.
        $this->actingAs($admin)->get(route('mailclient.accounts.edit', $this->account))->assertNotFound();
        $this->actingAs($admin)->get(route('mailclient.accounts.index'))->assertSee(route('mailclient.diagnostics.index'), false);
    }

    public function test_others_get_403_or_404(): void {
        $ben = $this->orgUser();
        $carla = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create();
        MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);
        $stranger = User::factory()->admin()->create(['organization_id' => Organization::factory()->create()->id]);

        $this->actingAs($ben)->get(route('mailclient.accounts.diagnostics', $shared))->assertForbidden();
        $this->actingAs($carla)->get(route('mailclient.accounts.diagnostics', $shared))->assertNotFound();
        $this->actingAs($ben)->get(route('mailclient.accounts.diagnostics', $this->account))->assertNotFound();
        $this->actingAs($stranger)->get(route('mailclient.accounts.diagnostics', $this->account))->assertNotFound();
        $this->actingAs($ben)->get(route('mailclient.diagnostics.index'))->assertForbidden();
    }

    public function test_journal_follows_the_period_and_shows_codes_and_causes_only(): void {
        $this->account->record(MailAccountEventKind::Disconnected, ['cause' => 'server_changed', 'cancelled_dispatches' => 2]);
        Carbon::setTestNow('2026-10-01 10:00:00');
        $this->account->record(MailAccountEventKind::Paused, ['cause' => 'offboarding', 'user_id' => 987654]);
        Carbon::setTestNow('2026-12-18 10:00:00');

        $this->actingAs($this->anna)->get(route('mailclient.accounts.diagnostics', ['account' => $this->account, 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()
            ->assertSee(__('mailclient_lifecycle.cause.server_changed'))
            ->assertSee(trans_choice('mailclient_lifecycle.diagnostics.cancelled_dispatches', 2, ['count' => 2]))
            ->assertDontSee(__('mailclient_lifecycle.cause.offboarding'))
            ->assertDontSee('987654');
    }

    public function test_failed_connection_tests_are_journaled_with_the_code_only(): void {
        $pending = MailAccount::factory()->personalOf($this->anna)->status(MailAccountStatus::Pending)->create(['password' => self::SECRET]);

        $this->fake->connection = new ConnectionTestResult(false, 'certificate');
        $this->actingAs($this->anna)->post(route('mailclient.accounts.test', $pending));
        $this->fake->connection = new ConnectionTestResult(false, 'Zugang verweigert für ' . self::SECRET);
        $this->actingAs($this->anna)->post(route('mailclient.accounts.test', $pending));
        $this->fake->connection = new ConnectionTestResult(false, 'smtp_recipient:550');
        $this->actingAs($this->anna)->post(route('mailclient.accounts.test', $pending));
        // Die erste Ablehnung wechselt den Status und steht als `auth_failed`; jede weitere als Testfehler.
        $this->fake->connection = new ConnectionTestResult(false, 'auth');
        $this->actingAs($this->anna)->post(route('mailclient.accounts.test', $pending));
        $this->actingAs($this->anna)->post(route('mailclient.accounts.test', $pending));

        $events = MailAccountEvent::query()->where('mail_account_id', $pending->id)
            ->whereIn('event', [MailAccountEventKind::TestFailed->value, MailAccountEventKind::AuthFailed->value])
            ->orderBy('id')->get()
            ->map(static fn (MailAccountEvent $event): array => [$event->event, $event->payloadData()['error'] ?? null])->all();
        $this->assertSame([
            [MailAccountEventKind::TestFailed, 'certificate'],
            [MailAccountEventKind::TestFailed, 'unknown'],
            [MailAccountEventKind::TestFailed, 'smtp_recipient:550'],
            [MailAccountEventKind::AuthFailed, 'auth'],
            [MailAccountEventKind::TestFailed, 'auth'],
        ], $events);
        $this->assertStringNotContainsString(self::SECRET, json_encode(DB::table('mail_account_events')->get(), JSON_THROW_ON_ERROR));

        $this->actingAs($this->anna)->get(route('mailclient.accounts.diagnostics', $pending))->assertOk()
            ->assertSee(MailErrorText::forTest('certificate'))
            ->assertDontSee(self::SECRET);
    }
}
