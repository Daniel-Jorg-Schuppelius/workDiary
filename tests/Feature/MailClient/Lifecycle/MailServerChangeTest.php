<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailServerChangeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Lifecycle;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailDispatchStatus, MailFolderRole};
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailDispatch, MailFolder, MailMessage, MailMessageHandling};
use App\Models\Platform\User;
use App\Services\MailClient\Dto\RemoteFolder;
use App\Services\MailClient\Lifecycle\MailAccountLifecycle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2045, Serverwechsel: Ein anderer IMAP-Server oder Benutzer
 * übernimmt keinen Abgleichstand des alten Postfachs. Ordner, UIDVALIDITY und
 * Nachrichten fallen weg, das Konto beginnt wieder bei „neu“. Das gespeicherte
 * Passwort geht nie ungefragt an einen anderen Server.
 */
final class MailServerChangeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SECRET = 'Geheim-Passwort-3307';

    private FakeMailProvider $fake;

    private User $anna;

    private MailAccount $account;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        $this->fake = FakeMailProvider::register()->withFolders(new RemoteFolder('INBOX', 'Posteingang', 'INBOX', MailFolderRole::Inbox));
        $this->anna = $this->orgUser();
        $this->account = MailAccount::factory()->personalOf($this->anna)->status(MailAccountStatus::Active)->create([
            'name' => 'Annas Postfach',
            'email_address' => 'anna@example.test',
            'username' => 'anna@example.test',
            'password' => self::SECRET,
            'imap_host' => 'imap.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
            'last_synced_at' => now()->subMinutes(10),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array {
        return array_merge([
            'name' => 'Annas Postfach',
            'email_address' => 'anna@example.test',
            'username' => 'anna@example.test',
            'password' => '',
            'imap_host' => 'imap.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
            'initial_sync_days' => 30,
        ], $overrides);
    }

    private function cachedMessage(): MailMessage {
        $folder = MailFolder::factory()->create(['mail_account_id' => $this->account->id, 'remote_id' => 'INBOX', 'path' => 'INBOX', 'uid_validity' => 4711, 'sync_state' => ['checkpoint' => ['last_uid' => 42], 'generation' => 3]]);

        return MailMessage::factory()->create(['mail_folder_id' => $folder->id]);
    }

    public function test_new_imap_server_drops_the_old_sync_state_and_needs_a_new_test(): void {
        $message = $this->cachedMessage();
        $handling = MailMessageHandling::factory()->create(['mail_account_id' => $this->account->id, 'stable_key' => $message->stable_key]);
        $queued = MailDispatch::factory()->create(['mail_account_id' => $this->account->id]);

        $this->actingAs($this->anna)->put(route('mailclient.accounts.update', $this->account), $this->payload([
            'imap_host' => 'imap.neu.example.test', 'smtp_host' => 'smtp.neu.example.test', 'password' => 'Neues-Passwort-1',
        ]))->assertSessionHasNoErrors()->assertSessionHas('success', __('mailclient_accounts.flash.server_changed', ['name' => 'Annas Postfach']));

        $this->account->refresh();
        $this->assertSame(MailAccountStatus::Pending, $this->account->status);
        $this->assertSame('imap.neu.example.test', $this->account->imap_host);
        $this->assertSame('Neues-Passwort-1', $this->account->password);
        $this->assertSame(0, MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $this->account->id)->count());
        $this->assertSame(0, MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $this->account->id)->count());
        // Die Bearbeitung hängt am stabilen Schlüssel und findet die Mail im neuen Postfach wieder.
        $this->assertNotNull($handling->fresh());
        $this->assertSame(MailDispatchStatus::Cancelled, $queued->refresh()->status);
        $this->assertSame(MailAccountLifecycle::CANCEL_DISCONNECTED, $queued->error_code);
        $event = MailAccountEvent::query()->where('mail_account_id', $this->account->id)->where('event', MailAccountEventKind::Disconnected->value)->sole();
        $this->assertSame(MailAccountLifecycle::CAUSE_SERVER_CHANGED, $event->payloadData()['cause'] ?? null);

        // Bis zum Verbindungstest kein Abgleich; danach beginnt er ohne alten Stand.
        SyncMailAccountJob::dispatch((int) $this->account->id);
        $this->assertSame([], $this->fake->syncCalls);
        $this->actingAs($this->anna)->post(route('mailclient.accounts.test', $this->account))->assertSessionHas('success');
        $this->assertSame(MailAccountStatus::Active, $this->account->refresh()->status);
        SyncMailAccountJob::dispatch((int) $this->account->id);
        $this->assertCount(1, $this->fake->syncCalls);
        $this->assertNull($this->fake->syncCalls[0]['window']->checkpoint);
        $this->assertNull(MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $this->account->id)->value('uid_validity'));
    }

    public function test_changed_user_on_the_same_server_also_starts_over_and_keeps_the_password(): void {
        $this->cachedMessage();

        $this->actingAs($this->anna)->put(route('mailclient.accounts.update', $this->account), $this->payload(['username' => 'anna.b@example.test']))
            ->assertSessionHasNoErrors();

        $this->account->refresh();
        $this->assertSame(MailAccountStatus::Pending, $this->account->status);
        $this->assertSame(self::SECRET, $this->account->password);
        $this->assertSame(0, MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $this->account->id)->count());
    }

    public function test_other_host_requires_the_password_again(): void {
        $message = $this->cachedMessage();

        $this->actingAs($this->anna)->from(route('mailclient.accounts.index'))->put(route('mailclient.accounts.update', $this->account), $this->payload(['smtp_host' => 'smtp.fremd.example.test']))
            ->assertSessionHasErrors(['password' => __('mailclient_accounts.error.password_for_new_server')]);

        $this->account->refresh();
        $this->assertSame('smtp.example.test', $this->account->smtp_host);
        $this->assertSame(MailAccountStatus::Active, $this->account->status);
        $this->assertNotNull($message->fresh());
    }

    public function test_same_server_in_other_spelling_and_other_ports_keep_the_cache(): void {
        $message = $this->cachedMessage();

        $this->actingAs($this->anna)->put(route('mailclient.accounts.update', $this->account), $this->payload(['imap_host' => 'IMAP.example.test', 'smtp_port' => 465, 'smtp_encryption' => 'ssl']))
            ->assertSessionHasNoErrors()->assertSessionHas('success', __('mailclient_accounts.flash.saved', ['name' => 'Annas Postfach']));

        $this->assertSame(MailAccountStatus::Active, $this->account->refresh()->status);
        $this->assertNotNull($message->fresh());
        $this->assertSame(self::SECRET, $this->account->password);
    }
}
