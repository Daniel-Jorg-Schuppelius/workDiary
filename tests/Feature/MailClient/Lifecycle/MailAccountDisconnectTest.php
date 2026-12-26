<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountDisconnectTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Lifecycle;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailDispatchStatus, MailFolderRole, MailSentCopyStatus};
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailDispatch, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\Dto\{FolderChanges, MailAddress, RemoteFolder, RemoteMessageHeader};
use App\Services\MailClient\Lifecycle\MailAccountLifecycle;
use App\Services\MailClient\Send\SentMimeStore;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan, DB, Queue, Storage};
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2045, Trennen: kein Abgleich und kein Versand mehr, Passwort
 * und Anmeldung beim Anbieter gelöscht, wartende Versandaufträge mit Code
 * abgebrochen; ein Auftrag, der gerade beim Anbieter liegt, bleibt.
 */
final class MailAccountDisconnectTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SECRET = 'Geheim-Passwort-5521';

    private FakeMailProvider $fake;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        $this->fake = FakeMailProvider::register()->withFolders(new RemoteFolder('INBOX', 'Posteingang', 'INBOX', MailFolderRole::Inbox));
    }

    private function signedInAccount(?User $owner = null): MailAccount {
        return MailAccount::factory()->personalOf($owner ?? $this->orgUser())->status(MailAccountStatus::Active)->create([
            'password' => self::SECRET,
            'oauth_access_token' => 'zugang-' . self::SECRET,
            'oauth_refresh_token' => 'erneuerung-' . self::SECRET,
            'oauth_expires_at' => now()->addHour(),
            'oauth_scopes' => ['Mail.ReadWrite'],
        ]);
    }

    public function test_disconnect_stops_sync_and_sending_and_drops_credentials(): void {
        $owner = $this->orgUser();
        $account = $this->signedInAccount($owner);
        $queued = MailDispatch::factory()->create(['mail_account_id' => $account->id]);
        $sending = MailDispatch::factory()->create(['mail_account_id' => $account->id, 'status' => MailDispatchStatus::Sending]);
        Storage::fake(SentMimeStore::DISK);
        $sentMime = app(SentMimeStore::class)->put((int) $this->organization->id, 'MIME');
        $accepted = MailDispatch::factory()->create(['mail_account_id' => $account->id, 'status' => MailDispatchStatus::Accepted, 'sent_copy_status' => MailSentCopyStatus::Pending, 'sent_mime_path' => $sentMime]);

        $this->actingAs($owner)->post(route('mailclient.accounts.disconnect', $account))->assertSessionHas('success');

        $account->refresh();
        $this->assertSame(MailAccountStatus::Disconnected, $account->status);
        $this->assertNull($account->password);
        $this->assertNull($account->oauth_access_token);
        $this->assertNull($account->oauth_refresh_token);
        $this->assertNull($account->oauth_expires_at);
        $this->assertNull($account->oauth_scopes);
        $this->assertSame((int) $owner->id, (int) $account->updated_by);

        $queued->refresh();
        $this->assertSame(MailDispatchStatus::Cancelled, $queued->status);
        $this->assertSame(MailAccountLifecycle::CANCEL_DISCONNECTED, $queued->error_code);
        $this->assertNotNull($queued->cancelled_at);
        $this->assertSame(MailDispatchStatus::Sending, $sending->refresh()->status);
        // Die Gesendet-Kopie ginge an eine Anmeldung, die es nicht mehr gibt: aufgegeben, gesicherte Mail gelöscht.
        $accepted->refresh();
        $this->assertSame(MailDispatchStatus::Accepted, $accepted->status);
        $this->assertSame(MailSentCopyStatus::Failed, $accepted->sent_copy_status);
        $this->assertNull($accepted->sent_mime_path);
        Storage::disk(SentMimeStore::DISK)->assertMissing($sentMime);

        $event = MailAccountEvent::query()->where('mail_account_id', $account->id)->where('event', MailAccountEventKind::Disconnected->value)->sole();
        $this->assertSame(['cancelled_dispatches' => 1], $event->payloadData());
        $this->assertStringNotContainsString(self::SECRET, json_encode(DB::table('mail_account_events')->get(), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString(self::SECRET, json_encode(DB::table('audit_logs')->get(), JSON_THROW_ON_ERROR));

        // Kein Abgleich mehr: weder der Auftrag noch der Takt rufen den Anbieter.
        SyncMailAccountJob::dispatch((int) $account->id);
        $this->assertSame([], $this->fake->syncCalls);
        Queue::fake();
        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:sync'));
        Queue::assertNotPushed(SyncMailAccountJob::class);

        // Ein zweites Trennen ist kein Übergang.
        $this->actingAs($owner)->from(route('mailclient.accounts.index'))->post(route('mailclient.accounts.disconnect', $account))->assertSessionHasErrors(['status']);
    }

    public function test_disconnect_during_a_running_sync_keeps_its_page_out(): void {
        $account = $this->signedInAccount();
        $this->fake->queue('INBOX', new FolderChanges(
            upserts: [new RemoteMessageHeader(
                remoteId: '1',
                internetMessageId: '1@example.test',
                subject: 'Nachricht 1',
                from: new MailAddress('absender@example.test'),
                receivedAt: CarbonImmutable::parse('2026-12-17 09:00:00'),
            )],
            checkpoint: ['cursor' => '1'],
            isComplete: true,
        ));
        $this->fake->beforePage = static function (MailAccount $syncing): void {
            app(MailAccountLifecycle::class)->disconnect($syncing, null);
        };

        SyncMailAccountJob::dispatch((int) $account->id);

        $this->assertSame(MailAccountStatus::Disconnected, $account->refresh()->status);
        $this->assertSame(0, MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->count());
    }
}
