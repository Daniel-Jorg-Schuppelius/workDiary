<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSyncServiceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailFolderRole, MailSyncOutcome};
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAccountMember, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\Dto\{FolderChanges, MailAddress, RemoteFolder, RemoteMessageHeader};
use App\Services\MailClient\Exceptions\{MailAuthException, MailProviderUnavailableException};
use App\Services\MailClient\{MailProviderRegistry, MailSyncService};
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * Abgleich gegen den Testanbieter (MVP-2034): Seiten mit Checkpoint,
 * Löschungen, abgelaufener Checkpoint und UIDVALIDITY-Wechsel ohne Dubletten,
 * Fehlerstand am Konto, erneute Prüfung von Kontostand und Mitgliedschaft.
 */
final class MailSyncServiceTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private FakeMailProvider $fake;

    private MailSyncService $sync;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->fake = FakeMailProvider::register()->withFolders(new RemoteFolder('INBOX', 'Posteingang', 'INBOX', MailFolderRole::Inbox));
        $this->sync = app(MailSyncService::class);
    }

    private function header(string $remoteId, ?string $messageId = null, bool $read = false): RemoteMessageHeader {
        return new RemoteMessageHeader(
            remoteId: $remoteId,
            internetMessageId: $messageId ?? $remoteId . '@example.test',
            subject: 'Nachricht ' . $remoteId,
            from: new MailAddress('absender@example.test', 'Erika Beispiel'),
            to: [new MailAddress('empfang@example.test')],
            receivedAt: CarbonImmutable::parse('2026-12-16 09:00:00', 'Europe/Berlin'),
            snippet: 'Vorschau ' . $remoteId,
            isRead: $read,
        );
    }

    private function account(?User $owner = null): MailAccount {
        return MailAccount::factory()->personalOf($owner ?? $this->orgUser())->create();
    }

    private function inbox(MailAccount $account): MailFolder {
        return MailFolder::query()->where('mail_account_id', $account->id)->where('remote_id', 'INBOX')->sole();
    }

    /** @return array<string, MailMessage> remote_id → Zeile, nach remote_id sortiert */
    private function messages(MailAccount $account): array {
        $rows = MailMessage::query()->where('mail_account_id', $account->id)->get()->keyBy('remote_id')->all();
        ksort($rows, SORT_STRING);

        return $rows;
    }

    /** @return list<string> */
    private function remoteIds(MailAccount $account): array {
        return array_map('strval', array_keys($this->messages($account)));
    }

    /** @return list<MailAccountEventKind> */
    private function events(MailAccount $account): array {
        return MailAccountEvent::query()->where('mail_account_id', $account->id)->orderBy('id')->get()
            ->pluck('event')->reject(static fn (MailAccountEventKind $e): bool => $e === MailAccountEventKind::MemberAdded)->values()->all();
    }

    public function test_registry_offers_the_fake_for_its_key_only(): void {
        $account = $this->account();
        $registry = app(MailProviderRegistry::class);

        $this->assertArrayHasKey('fake', $registry->available($this->organization));
        $this->assertSame($this->fake, $registry->forAccount($account));
        $account->provider = 'unbekannt';
        $this->assertNull($registry->forAccount($account));
    }

    public function test_first_round_writes_pages_and_stores_the_checkpoint_after_each(): void {
        $account = $this->account();
        $this->fake->queue('INBOX',
            new FolderChanges([$this->header('1'), $this->header('2')], checkpoint: ['page' => 1], isComplete: false, uidValidity: 100),
            new FolderChanges([$this->header('3')], checkpoint: ['page' => 2], isComplete: true, uidValidity: 100),
        );

        $report = $this->sync->syncAccount($account);

        $this->assertSame(MailSyncOutcome::Synced, $report->outcome);
        $this->assertSame([2, 3], [$report->pages, $report->upserted]);
        $this->assertNull($this->fake->syncCalls[0]['window']->checkpoint);
        $this->assertSame('2026-11-17', $this->fake->syncCalls[0]['window']->since?->toDateString());
        $this->assertSame(['page' => 1], $this->fake->syncCalls[1]['window']->checkpoint);

        $inbox = $this->inbox($account);
        $this->assertSame(['page' => 2], $inbox->sync_state['checkpoint']);
        $this->assertSame(1, $inbox->sync_state['generation']);
        $this->assertFalse($inbox->sync_state['resync']);
        $this->assertSame(100, $inbox->uid_validity);

        $rows = $this->messages($account);
        $this->assertSame(['1', '2', '3'], array_map('strval', array_keys($rows)));
        $this->assertSame('<1@example.test>', $rows['1']->internet_message_id);
        $this->assertSame(hash('sha256', '<1@example.test>'), $rows['1']->stable_key);
        $this->assertSame('Vorschau 1', $rows['1']->snippet);
        $this->assertSame('2026-12-16 08:00:00', $rows['1']->received_at?->format('Y-m-d H:i:s'));
        $this->assertSame([['address' => 'empfang@example.test', 'name' => null]], $rows['1']->to_addresses);

        $account->refresh();
        $this->assertNotNull($account->last_synced_at);
        $this->assertSame(0, $account->consecutive_failures);
    }

    public function test_incremental_page_updates_flags_and_marks_removed_messages(): void {
        $account = $this->account();
        $this->fake->queue('INBOX', new FolderChanges([$this->header('1'), $this->header('2')], checkpoint: ['c' => 1]));
        $this->sync->syncAccount($account);

        $this->fake->queue('INBOX', new FolderChanges([$this->header('1', read: true)], removedRemoteIds: ['2'], checkpoint: ['c' => 2]));
        $report = $this->sync->syncAccount($account);

        $this->assertSame([1, 1], [$report->upserted, $report->removed]);
        $this->assertSame(['c' => 1], $this->fake->syncCalls[1]['window']->checkpoint);
        $rows = $this->messages($account);
        $this->assertCount(2, $rows);
        $this->assertTrue($rows['1']->is_read);
        $this->assertNull($rows['1']->remote_deleted_at);
        $this->assertNotNull($rows['2']->remote_deleted_at);
        $this->assertSame(['c' => 2], $this->inbox($account)->sync_state['checkpoint']);
    }

    public function test_failed_page_keeps_the_previous_checkpoint_and_the_next_run_resumes(): void {
        $account = $this->account();
        $this->fake->queue('INBOX',
            new FolderChanges([$this->header('1')], checkpoint: ['c' => 1], isComplete: false),
            new MailProviderUnavailableException('Zeitüberschreitung'),
        );

        $report = $this->sync->syncAccount($account);

        $this->assertSame(MailSyncOutcome::Failed, $report->outcome);
        $this->assertSame('unavailable', $report->errorCode);
        $this->assertSame(['c' => 1], $this->inbox($account)->sync_state['checkpoint']);
        $account->refresh();
        $this->assertSame(MailAccountStatus::Active, $account->status);
        $this->assertSame(['unavailable', 1], [$account->last_sync_error, $account->consecutive_failures]);

        // Ein zweiter Fehler schreibt kein weiteres Journal; die Erholung schon.
        $this->fake->queue('INBOX', new MailProviderUnavailableException('Zeitüberschreitung'));
        $this->sync->syncAccount($account);
        $this->fake->queue('INBOX', new FolderChanges([$this->header('2')], checkpoint: ['c' => 2]));
        $this->assertSame(MailSyncOutcome::Synced, $this->sync->syncAccount($account)->outcome);

        $this->assertSame(['c' => 1], $this->fake->syncCalls[2]['window']->checkpoint);
        $this->assertSame(['c' => 1], $this->fake->syncCalls[3]['window']->checkpoint);
        $account->refresh();
        $this->assertSame([null, 0], [$account->last_sync_error, $account->consecutive_failures]);
        $this->assertSame([MailAccountEventKind::SyncFailed, MailAccountEventKind::SyncRecovered], $this->events($account));
        $this->assertCount(2, $this->messages($account));
    }

    public function test_expired_checkpoint_resyncs_without_duplicates(): void {
        $account = $this->account();
        $this->fake->queue('INBOX', new FolderChanges([$this->header('1'), $this->header('2'), $this->header('3')], checkpoint: ['c' => 1]));
        $this->sync->syncAccount($account);
        $before = $this->messages($account);

        $this->fake->queue('INBOX',
            new FolderChanges(checkpointExpired: true),
            new FolderChanges([$this->header('1'), $this->header('2')], checkpoint: ['c' => 'neu'], isComplete: false),
            new FolderChanges([$this->header('4')], checkpoint: ['c' => 'neu2']),
        );
        $report = $this->sync->syncAccount($account);

        $this->assertSame(MailSyncOutcome::Synced, $report->outcome);
        $this->assertNull($this->fake->syncCalls[2]['window']->checkpoint);
        $rows = $this->messages($account);
        $this->assertSame(['1', '2', '3', '4'], array_map('strval', array_keys($rows)));
        $this->assertSame($before['1']->id, $rows['1']->id);
        $this->assertNull($rows['1']->remote_deleted_at);
        $this->assertNotNull($rows['3']->remote_deleted_at);
        $this->assertSame(1, $report->removed);

        $state = $this->inbox($account)->sync_state;
        $this->assertSame([2, false, ['c' => 'neu2']], [$state['generation'], $state['resync'], $state['checkpoint']]);
        $this->assertSame([MailAccountEventKind::ResyncStarted], $this->events($account));
    }

    public function test_uid_validity_change_reassigns_rows_by_stable_key(): void {
        $account = $this->account();
        $this->fake->queue('INBOX', new FolderChanges([$this->header('1', 'a@example.test'), $this->header('2', 'b@example.test')], checkpoint: ['uid' => 2], uidValidity: 100));
        $this->sync->syncAccount($account);
        $before = $this->messages($account);

        // Neue UIDVALIDITY: dieselben Nachrichten unter vertauschten bzw. neuen UIDs.
        $this->fake->queue('INBOX',
            new FolderChanges(checkpointExpired: true, uidValidity: 200),
            new FolderChanges([$this->header('1', 'b@example.test'), $this->header('7', 'a@example.test')], checkpoint: ['uid' => 7], uidValidity: 200),
        );
        $this->sync->syncAccount($account);

        $rows = $this->messages($account);
        $this->assertSame(['1', '7'], array_map('strval', array_keys($rows)));
        $this->assertSame($before['2']->id, $rows['1']->id);
        $this->assertSame($before['1']->id, $rows['7']->id);
        $this->assertSame('<b@example.test>', $rows['1']->internet_message_id);
        $this->assertNull($rows['1']->remote_deleted_at);
        $this->assertNull($rows['7']->remote_deleted_at);
        $this->assertSame(200, $this->inbox($account)->uid_validity);
    }

    public function test_auth_failure_marks_the_account_and_later_runs_skip_it(): void {
        $account = $this->account();
        $this->fake->listFoldersError = new MailAuthException('Token abgelaufen');

        $report = $this->sync->syncAccount($account);

        $this->assertSame([MailSyncOutcome::Failed, 'auth'], [$report->outcome, $report->errorCode]);
        $this->assertSame(MailAccountStatus::AuthFailed, $account->refresh()->status);
        $this->assertSame([MailAccountEventKind::AuthFailed], $this->events($account));

        $this->fake->listFoldersError = null;
        $this->assertSame(MailSyncOutcome::Skipped, $this->sync->syncAccount($account)->outcome);
        $this->assertSame([], $this->fake->syncCalls);
    }

    public function test_paused_account_is_skipped_without_provider_calls(): void {
        $account = MailAccount::factory()->personalOf($this->orgUser())->status(MailAccountStatus::Paused)->create();

        $this->assertSame(MailSyncOutcome::Skipped, $this->sync->syncAccount($account)->outcome);
        $this->assertSame([], $this->fake->syncCalls);
        $this->assertSame(0, MailFolder::query()->where('mail_account_id', $account->id)->count());
    }

    public function test_account_paused_during_the_run_stops_writing(): void {
        $account = $this->account();
        $this->fake->beforePage = static function (MailAccount $a): void {
            MailAccount::query()->whereKey($a->id)->update(['status' => MailAccountStatus::Paused->value]);
        };
        $this->fake->queue('INBOX', new FolderChanges([$this->header('1')], checkpoint: ['c' => 1]));

        $this->assertSame(MailSyncOutcome::Skipped, $this->sync->syncAccount($account)->outcome);
        $this->assertSame([], $this->messages($account));
    }

    public function test_revoked_membership_stops_a_requested_sync(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $account = MailAccount::factory()->sharedBy($anna)->create();
        $membership = MailAccountMember::create(['mail_account_id' => $account->id, 'user_id' => $ben->id, 'can_read' => true]);

        $this->fake->queue('INBOX',
            new FolderChanges([$this->header('1')], checkpoint: ['c' => 1], isComplete: false),
            new FolderChanges([$this->header('2')], checkpoint: ['c' => 2], isComplete: false),
        );
        $this->fake->beforePage = static function (MailAccount $a, MailFolder $f, $window) use ($membership): void {
            if ($window->checkpoint !== null) {
                $membership->delete();
            }
        };

        $report = $this->sync->syncAccount($account, $ben);

        $this->assertSame(MailSyncOutcome::Forbidden, $report->outcome);
        $this->assertSame(['1'], $this->remoteIds($account));
        $this->assertSame(['c' => 1], $this->inbox($account)->sync_state['checkpoint']);

        $calls = count($this->fake->syncCalls);
        $this->assertSame(MailSyncOutcome::Forbidden, $this->sync->syncAccount($account, $ben)->outcome);
        $this->assertCount($calls, $this->fake->syncCalls);
        // Der Lauf ohne auslösende Person (Zeitplan) bleibt für das Postfach erlaubt.
        $this->assertSame(MailSyncOutcome::Synced, $this->sync->syncAccount($account)->outcome);
    }

    public function test_missing_provider_is_recorded_once(): void {
        $account = MailAccount::factory()->personalOf($this->orgUser())->create(['provider' => 'abgeschaltet']);

        $this->assertSame(MailSyncOutcome::ProviderMissing, $this->sync->syncAccount($account)->outcome);
        $this->assertSame(MailSyncOutcome::ProviderMissing, $this->sync->syncAccount($account)->outcome);

        $this->assertSame('provider_unavailable', $account->refresh()->last_sync_error);
        $this->assertSame(MailAccountStatus::Active, $account->status);
        $this->assertSame([MailAccountEventKind::ProviderUnavailable], $this->events($account));
    }

    public function test_folder_list_is_mirrored_and_an_empty_list_removes_nothing(): void {
        $account = $this->account();
        $this->fake->withFolders(
            new RemoteFolder('INBOX', 'Posteingang', 'INBOX', MailFolderRole::Inbox),
            new RemoteFolder('INBOX/Kunden', 'Kunden', 'INBOX/Kunden', parentRemoteId: 'INBOX'),
            new RemoteFolder('Alt', 'Alt', 'Alt'),
            new RemoteFolder('[Gmail]', '[Gmail]', '[Gmail]', isSelectable: false),
        );
        $this->sync->syncAccount($account);

        $folders = MailFolder::query()->where('mail_account_id', $account->id)->get()->keyBy('remote_id');
        $this->assertSame((int) $folders['INBOX']->id, (int) $folders['INBOX/Kunden']->parent_id);
        $this->assertSame(['INBOX', 'Alt', 'INBOX/Kunden'], array_column($this->fake->syncCalls, 'folder'));

        $this->fake->withFolders(
            new RemoteFolder('INBOX', 'Posteingang', 'INBOX', MailFolderRole::Inbox),
            new RemoteFolder('INBOX/Kunden', 'Kundschaft', 'INBOX/Kundschaft', parentRemoteId: 'INBOX'),
        );
        $this->sync->syncAccount($account);
        $folders = MailFolder::query()->where('mail_account_id', $account->id)->get()->keyBy('remote_id');
        $this->assertSame(['INBOX', 'INBOX/Kunden'], $folders->keys()->sort()->values()->all());
        $this->assertSame('Kundschaft', $folders['INBOX/Kunden']->name);

        $this->fake->withFolders();
        $this->sync->syncAccount($account);
        $this->assertSame(2, MailFolder::query()->where('mail_account_id', $account->id)->count());
    }
}
