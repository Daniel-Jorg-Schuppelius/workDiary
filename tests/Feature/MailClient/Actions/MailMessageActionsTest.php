<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageActionsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Actions;

use App\Enums\MailClient\{MailAccountStatus, MailFolderRole, MailMessageAction, MailSyncOutcome};
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailFolder, MailMessage, MailMessageHandling};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\Dto\{FolderChanges, MailAddress, MailCapabilities, MoveResult, RemoteFolder, RemoteMessageHeader};
use App\Services\MailClient\Exceptions\{MailCapabilityMissingException, MailMessageNotFoundException, MailProviderUnavailableException};
use App\Services\MailClient\{MailErrorText, MailSyncService};
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Merker und Ordneraktionen (MVP-2042) gegen einen mitschreibenden Anbieter:
 * erst der Anbieter, dann der Zwischenspeicher; veraltete Ansicht, entfernte
 * Nachricht und unbekannte Zielkennung ohne Dublette und ohne Verlust;
 * fremde Postfächer 404, Leserecht ohne Verschieben.
 */
final class MailMessageActionsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private ActionTestMailProvider $provider;

    private int $page = 0;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        Bus::fake([SyncMailAccountJob::class]);
        $this->provider = ActionTestMailProvider::register();
        $this->provider->folders = [
            new RemoteFolder('INBOX', 'Posteingang', 'INBOX', MailFolderRole::Inbox),
            new RemoteFolder('Archiv', 'Archiv', 'Archiv', MailFolderRole::Archive),
            new RemoteFolder('Papierkorb', 'Papierkorb', 'Papierkorb', MailFolderRole::Trash),
            new RemoteFolder('Projekte', 'Projekte', 'Projekte', MailFolderRole::Custom),
        ];
    }

    private function header(string $remoteId, string $key, bool $read = false, bool $flagged = false): RemoteMessageHeader {
        return new RemoteMessageHeader(
            remoteId: $remoteId,
            internetMessageId: $key . '@example.test',
            subject: 'Anfrage ' . $key,
            from: new MailAddress('absender@example.test', 'Erika Beispiel'),
            to: [new MailAddress('empfang@example.test')],
            receivedAt: CarbonImmutable::parse('2026-12-17 09:00:00'),
            isRead: $read,
            isFlagged: $flagged,
        );
    }

    private function account(User $owner, bool $shared = false): MailAccount {
        $factory = $shared ? MailAccount::factory()->sharedBy($owner) : MailAccount::factory()->personalOf($owner);

        return $factory->create(['provider' => ActionTestMailProvider::KEY]);
    }

    /**
     * Ein Abgleich wie beim echten Konto: Ordner aus der Liste des Anbieters,
     * Seiten je Ordner.
     *
     * @param  array<string, FolderChanges>  $pages  Ordnerkennung → Seite
     */
    private function sync(MailAccount $account, array $pages = []): void {
        foreach ($pages as $folder => $changes) {
            $this->provider->queue($folder, $changes);
        }
        $this->assertSame(MailSyncOutcome::Synced, app(MailSyncService::class)->syncAccount($account)->outcome);
    }

    /**
     * @param  list<RemoteMessageHeader>  $upserts
     * @param  list<string>  $removed
     */
    private function page(array $upserts, array $removed = []): FolderChanges {
        return new FolderChanges($upserts, $removed, checkpoint: ['page' => ++$this->page], isComplete: true);
    }

    /** @return array{0: MailAccount, 1: MailMessage} */
    private function mailbox(User $owner, bool $shared = false): array {
        $account = $this->account($owner, $shared);
        $this->sync($account, ['INBOX' => $this->page([$this->header('1', 'eins')])]);

        return [$account, $this->message($account, '1')];
    }

    private function folder(MailAccount $account, string $remoteId): MailFolder {
        return MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->where('remote_id', $remoteId)->sole();
    }

    private function message(MailAccount $account, string $remoteId): MailMessage {
        return MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->where('remote_id', $remoteId)->sole();
    }

    /** @param  array<string, mixed>  $data */
    private function act(User $user, MailMessage $message, MailMessageAction $action, array $data = []): TestResponse {
        return $this->actingAs($user)->post(route('mailclient.messages.action', $message), $data + [
            'action' => $action->value,
            'folder' => MailFolder::query()->withoutGlobalScopes()->findOrFail($message->mail_folder_id)->sqid,
        ]);
    }

    private function notApplied(string $reason, int $count = 1): string {
        return trans_choice('mailclient_actions.not_applied', $count, ['reason' => $reason]);
    }

    private function assertSyncRequested(MailAccount $account): void {
        Bus::assertDispatched(SyncMailAccountJob::class, static fn (SyncMailAccountJob $job): bool => $job->accountId === (int) $account->id);
    }

    public function test_mark_read_changes_the_server_first_then_the_cache(): void {
        $anna = $this->orgUser();
        [, $message] = $this->mailbox($anna);

        $this->act($anna, $message, MailMessageAction::Read)
            ->assertRedirect(route('mailclient.messages.show', $message))
            ->assertSessionHas('success', trans_choice('mailclient_actions.done.read', 1));

        $this->assertSame([['message' => '1', 'read' => true, 'flagged' => null]], $this->provider->flagCalls);
        $this->assertTrue($message->fresh()->is_read);

        // Schon gelesen: kein zweiter Aufruf beim Anbieter.
        $this->act($anna, $message->fresh(), MailMessageAction::Read)->assertSessionHas('success');
        $this->assertCount(1, $this->provider->flagCalls);

        $this->act($anna, $message->fresh(), MailMessageAction::Flag);
        $this->assertSame(['message' => '1', 'read' => null, 'flagged' => true], $this->provider->flagCalls[1]);
        $this->assertTrue($message->fresh()->is_flagged);
        Bus::assertNotDispatched(SyncMailAccountJob::class);
    }

    public function test_flags_changed_elsewhere_appear_after_the_next_sync(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);

        $this->sync($account, ['INBOX' => $this->page([$this->header('1', 'eins', read: true, flagged: true)])]);
        $this->assertTrue($message->fresh()->is_read);
        $this->assertTrue($message->fresh()->is_flagged);

        $this->sync($account, ['INBOX' => $this->page([$this->header('1', 'eins', read: false, flagged: true)])]);
        $this->assertFalse($message->fresh()->is_read);
        $this->assertSame([], $this->provider->flagCalls, 'der Abgleich ändert beim Anbieter nichts');
    }

    public function test_provider_failure_leaves_the_cache_unchanged(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        $inbox = $this->folder($account, 'INBOX');
        $this->provider->flagError = new MailProviderUnavailableException('Testausfall');
        $this->provider->moveError = new MailProviderUnavailableException('Testausfall');

        $this->act($anna, $message, MailMessageAction::Flag)
            ->assertRedirect(route('mailclient.messages.show', $message))
            ->assertSessionHas('error', $this->notApplied(MailErrorText::forSync('unavailable')))
            ->assertSessionMissing('success');
        $this->act($anna, $message, MailMessageAction::Archive)
            ->assertSessionHas('error', $this->notApplied(MailErrorText::forSync('unavailable')));

        $fresh = $message->fresh();
        $this->assertFalse($fresh->is_flagged);
        $this->assertSame((int) $inbox->id, (int) $fresh->mail_folder_id);
        $this->assertSame('1', $fresh->remote_id);
        $this->assertNull($fresh->remote_deleted_at);
        $this->assertSame(2, $this->provider->attempts);
    }

    public function test_archive_moves_at_the_provider_and_keeps_the_row_and_its_handling(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        $archive = $this->folder($account, 'Archiv');
        $handling = MailMessageHandling::factory()->create(['mail_account_id' => $account->id, 'stable_key' => $message->stable_key]);

        $this->act($anna, $message, MailMessageAction::Archive)
            ->assertRedirect()
            ->assertSessionHas('success', trans_choice('mailclient_actions.done.archive', 1));

        $this->assertSame([['message' => '1', 'target' => 'Archiv']], $this->provider->moveCalls);
        $moved = $message->fresh();
        $this->assertSame((int) $archive->id, (int) $moved->mail_folder_id);
        $this->assertSame('Archiv-1', $moved->remote_id);
        $this->assertSame($message->stable_key, $moved->stable_key);
        $this->assertNull($moved->remote_deleted_at);

        // Der nächste Abgleich meldet die Nachricht im Archiv und nicht mehr im Posteingang: dieselbe Zeile, keine Dublette.
        $this->sync($account, [
            'INBOX' => $this->page([], ['1']),
            'Archiv' => $this->page([$this->header('Archiv-1', 'eins', read: true)]),
        ]);

        $rows = MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->get();
        $this->assertCount(1, $rows);
        $this->assertTrue($rows->first()->is($message));
        $this->assertTrue($rows->first()->is_read);
        $this->assertNull($rows->first()->remote_deleted_at);
        $this->assertTrue($message->fresh()->handling?->is($handling));
        $this->assertSame([], $this->provider->flagCalls);
    }

    public function test_move_to_a_chosen_folder_and_validation_of_the_target(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        [, $foreign] = $this->mailbox($this->orgUser());

        $this->act($anna, $message, MailMessageAction::Move, ['target_folder' => $this->folder($foreign->account, 'Projekte')->sqid])
            ->assertSessionHasErrors('target_folder');
        $this->act($anna, $message, MailMessageAction::Move)->assertSessionHasErrors('target_folder');
        $this->assertSame([], $this->provider->moveCalls);

        $this->act($anna, $message, MailMessageAction::Move, ['target_folder' => $this->folder($account, 'Projekte')->sqid])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', trans_choice('mailclient_actions.done.move', 1));
        $this->assertSame([['message' => '1', 'target' => 'Projekte']], $this->provider->moveCalls);
        $this->assertSame((int) $this->folder($account, 'Projekte')->id, (int) $message->fresh()->mail_folder_id);
    }

    public function test_missing_archive_folder_is_refused_without_calling_the_provider(): void {
        $anna = $this->orgUser();
        $this->provider->folders = array_values(array_filter($this->provider->folders, static fn (RemoteFolder $f): bool => $f->role !== MailFolderRole::Archive));
        [$account, $message] = $this->mailbox($anna);

        $this->act($anna, $message, MailMessageAction::Archive)
            ->assertSessionHas('error', $this->notApplied(__('mailclient_actions.reason.no_folder_archive')));

        $this->assertSame(0, $this->provider->attempts);
        $this->assertSame((int) $this->folder($account, 'INBOX')->id, (int) $message->fresh()->mail_folder_id);
        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('value="' . MailMessageAction::Trash->value . '"', false)
            ->assertDontSee('value="' . MailMessageAction::Archive->value . '"', false);
    }

    public function test_stale_view_changes_nothing(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        $inbox = $this->folder($account, 'INBOX');
        // Inzwischen von außen ins Archiv verschoben und so abgeglichen.
        $message->forceFill(['mail_folder_id' => $this->folder($account, 'Archiv')->id, 'remote_id' => 'Archiv-1'])->save();

        $this->act($anna, $message, MailMessageAction::Trash, ['folder' => $inbox->sqid])
            ->assertRedirect()
            ->assertSessionHas('warning', trans_choice('mailclient_actions.stale', 1))
            ->assertSessionMissing('success');
        $this->act($anna, $message, MailMessageAction::Read, ['folder' => $inbox->sqid])
            ->assertSessionHas('warning', trans_choice('mailclient_actions.stale', 1));

        $removed = MailMessage::factory()->create(['mail_folder_id' => $inbox->id, 'remote_deleted_at' => now()]);
        $this->act($anna, $removed, MailMessageAction::Flag)->assertSessionHas('warning');

        $this->assertSame(0, $this->provider->attempts);
        $this->assertSame((int) $this->folder($account, 'Archiv')->id, (int) $message->fresh()->mail_folder_id);
        $this->assertFalse($message->fresh()->is_read);
    }

    public function test_message_gone_at_the_provider_is_marked_removed_and_reappears_once(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        $this->provider->flagError = new MailMessageNotFoundException('Testfall');

        $this->act($anna, $message, MailMessageAction::Read)
            ->assertRedirect()
            ->assertSessionHas('warning', trans_choice('mailclient_actions.gone', 1));

        $this->assertNotNull($message->fresh()->remote_deleted_at);
        $this->assertFalse($message->fresh()->is_read);
        $this->assertSyncRequested($account);

        // Der angestoßene Abgleich findet sie im Archiv: genau eine vorhandene Zeile, nichts verloren.
        $this->sync($account, ['Archiv' => $this->page([$this->header('Archiv-7', 'eins')])]);
        $present = MailMessage::query()->withoutGlobalScopes()->present()->where('stable_key', $message->stable_key)->get();
        $this->assertCount(1, $present);
        $this->assertSame((int) $this->folder($account, 'Archiv')->id, (int) $present->first()->mail_folder_id);
    }

    public function test_move_with_unknown_target_id_waits_for_the_sync_without_duplicate(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        $handling = MailMessageHandling::factory()->create(['mail_account_id' => $account->id, 'stable_key' => $message->stable_key]);
        $this->provider->moveResult = static fn (): MoveResult => new MoveResult(null);

        $this->act($anna, $message, MailMessageAction::Archive)
            ->assertSessionHas('success', trans_choice('mailclient_actions.done.archive', 1) . ' ' . trans_choice('mailclient_actions.awaiting_sync', 1));

        $this->assertNotNull($message->fresh()->remote_deleted_at);
        $this->assertSyncRequested($account);

        $this->sync($account, [
            'INBOX' => $this->page([], ['1']),
            'Archiv' => $this->page([$this->header('Archiv-1', 'eins')]),
        ]);
        $present = MailMessage::query()->withoutGlobalScopes()->present()->where('mail_account_id', $account->id)->get();
        $this->assertCount(1, $present);
        $this->assertSame('Archiv-1', $present->first()->remote_id);
        $this->assertSame($message->stable_key, $present->first()->stable_key);
        $this->assertTrue($present->first()->handling?->is($handling), 'die Bearbeitung hängt am stabilen Schlüssel');
    }

    public function test_missing_safe_move_is_reported_and_not_offered(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        $this->provider->moveError = new MailCapabilityMissingException('move');

        $this->act($anna, $message, MailMessageAction::Trash)
            ->assertSessionHas('error', $this->notApplied(__('mailclient_actions.reason.unsupported_move')));
        $this->assertSame((int) $this->folder($account, 'INBOX')->id, (int) $message->fresh()->mail_folder_id);
        $this->assertNull($message->fresh()->remote_deleted_at);

        $this->provider->capabilities = new MailCapabilities(canMoveSafely: false);
        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('value="' . MailMessageAction::Flag->value . '"', false)
            ->assertDontSee('value="' . MailMessageAction::Archive->value . '"', false)
            ->assertDontSee(route('mailclient.messages.move', $message));
        $this->actingAs($anna)->get(route('mailclient.index', ['account' => $account->sqid, 'folder' => $this->folder($account, 'INBOX')->sqid]))
            ->assertOk()
            ->assertSee(__('mailclient_actions.notice.move_unsupported'));
    }

    public function test_not_found_on_move_keeps_the_message_when_the_target_is_gone(): void {
        $anna = $this->orgUser();
        $account = $this->account($anna);
        $this->sync($account, ['INBOX' => $this->page([$this->header('1', 'eins'), $this->header('2', 'zwei')])]);
        $kept = $this->message($account, '1');
        $gone = $this->message($account, '2');
        $this->provider->moveError = new MailMessageNotFoundException('Testfall');

        // Archiv besteht noch: dann fehlt die Nachricht.
        $this->act($anna, $gone, MailMessageAction::Archive)->assertSessionHas('warning', trans_choice('mailclient_actions.gone', 1));
        $this->assertNotNull($gone->fresh()->remote_deleted_at);

        // Archiv beim Anbieter gelöscht: die Nachricht bleibt, der Abgleich zieht die Ordnerliste nach.
        $this->provider->folders = array_values(array_filter($this->provider->folders, static fn (RemoteFolder $f): bool => $f->remoteId !== 'Archiv'));
        $this->act($anna, $kept, MailMessageAction::Archive)
            ->assertSessionHas('error', $this->notApplied(__('mailclient_actions.reason.no_folder_target')));
        $this->assertNull($kept->fresh()->remote_deleted_at);
        $this->assertSame((int) $this->folder($account, 'INBOX')->id, (int) $kept->fresh()->mail_folder_id);
        $this->assertSyncRequested($account);
    }

    public function test_foreign_mailboxes_answer_not_found(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        [$benAccount] = $this->mailbox($ben);
        $inbox = $this->folder($account, 'INBOX');
        $bulk = ['ids' => [$message->sqid], 'action' => MailMessageAction::Archive->value];

        foreach ([$ben, $this->orgAdmin()] as $user) {
            $this->act($user, $message, MailMessageAction::Read)->assertNotFound();
            $this->actingAs($user)->get(route('mailclient.messages.move', $message))->assertNotFound();
            $this->actingAs($user)->post(route('mailclient.actions.bulk', $inbox), $bulk)->assertNotFound();
            $this->actingAs($user)->get(route('mailclient.actions.move', ['folder' => $inbox, 'ids' => [$message->sqid]]))->assertNotFound();
        }
        // Eigener Ordner, fremde Nachricht: fällt aus der Auswahl, übrig bleibt nichts.
        $this->actingAs($ben)->post(route('mailclient.actions.bulk', $this->folder($benAccount, 'INBOX')), $bulk)->assertNotFound();

        $stranger = User::factory()->user()->create(['organization_id' => Organization::factory()->create()->id]);
        $this->act($stranger, $message, MailMessageAction::Read)->assertNotFound();

        $this->assertSame(0, $this->provider->attempts);
        $this->assertFalse($message->fresh()->is_read);
    }

    public function test_read_only_member_may_mark_read_but_not_flag_or_move(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        [$account, $message] = $this->mailbox($anna, shared: true);
        MailAccountMember::create(['mail_account_id' => $account->id, 'user_id' => $ben->id, 'can_read' => true]);
        $inbox = $this->folder($account, 'INBOX');
        $projects = $this->folder($account, 'Projekte');

        $this->act($ben, $message, MailMessageAction::Read)->assertSessionHas('success');
        $this->assertTrue($message->fresh()->is_read, 'gelesen gilt am Server und damit für alle Mitglieder');

        $this->act($ben, $message, MailMessageAction::Flag)->assertForbidden();
        $this->act($ben, $message, MailMessageAction::Archive)->assertForbidden();
        $this->act($ben, $message, MailMessageAction::Move, ['target_folder' => $projects->sqid])->assertForbidden();
        $this->actingAs($ben)->get(route('mailclient.messages.move', $message))->assertForbidden();
        $this->actingAs($ben)->post(route('mailclient.actions.bulk', $inbox), ['ids' => [$message->sqid], 'action' => MailMessageAction::Trash->value])->assertForbidden();
        $this->actingAs($ben)->get(route('mailclient.actions.move', ['folder' => $inbox, 'ids' => [$message->sqid]]))->assertForbidden();

        $this->assertSame([], $this->provider->moveCalls);
        $this->assertCount(1, $this->provider->flagCalls);
        $this->actingAs($ben)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('value="' . MailMessageAction::Unread->value . '"', false)
            ->assertDontSee('value="' . MailMessageAction::Flag->value . '"', false)
            ->assertDontSee('value="' . MailMessageAction::Archive->value . '"', false);
    }

    public function test_bulk_applies_per_message_and_reports_stale_ones(): void {
        $anna = $this->orgUser();
        $account = $this->account($anna);
        $this->sync($account, ['INBOX' => $this->page([$this->header('1', 'eins'), $this->header('2', 'zwei'), $this->header('3', 'drei')])]);
        $inbox = $this->folder($account, 'INBOX');
        [$one, $two, $three] = [$this->message($account, '1'), $this->message($account, '2'), $this->message($account, '3')];
        $three->forceFill(['mail_folder_id' => $this->folder($account, 'Archiv')->id, 'remote_id' => 'Archiv-3'])->save();

        $this->actingAs($anna)->post(route('mailclient.actions.bulk', $inbox), ['ids' => [$one->sqid, $two->sqid, $three->sqid], 'action' => MailMessageAction::Flag->value])
            ->assertRedirect()
            ->assertSessionHas('success', trans_choice('mailclient_actions.done.flag', 2))
            ->assertSessionHas('warning', trans_choice('mailclient_actions.stale', 1));

        $this->assertSame(['1', '2'], array_column($this->provider->flagCalls, 'message'));
        $this->assertFalse($three->fresh()->is_flagged);

        $this->actingAs($anna)->post(route('mailclient.actions.bulk', $inbox), [
            'ids' => [$one->sqid, $two->sqid],
            'action' => MailMessageAction::Move->value,
            'target_folder' => $this->folder($account, 'Projekte')->sqid,
        ])->assertSessionHas('success', trans_choice('mailclient_actions.done.move', 2));
        $this->assertSame(2, MailMessage::query()->withoutGlobalScopes()->where('mail_folder_id', $this->folder($account, 'Projekte')->id)->count());
    }

    public function test_bulk_stops_once_the_provider_is_unavailable(): void {
        $anna = $this->orgUser();
        $account = $this->account($anna);
        $this->sync($account, ['INBOX' => $this->page([$this->header('1', 'eins'), $this->header('2', 'zwei'), $this->header('3', 'drei')])]);
        $ids = MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->get()->map->sqid->all();
        $this->provider->flagError = new MailProviderUnavailableException('Testausfall');

        $this->actingAs($anna)->post(route('mailclient.actions.bulk', $this->folder($account, 'INBOX')), ['ids' => $ids, 'action' => MailMessageAction::Read->value])
            ->assertSessionHas('error', $this->notApplied(MailErrorText::forSync('unavailable'), 3))
            ->assertSessionMissing('success');

        $this->assertSame(1, $this->provider->attempts);
        $this->assertSame(0, MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->where('is_read', true)->count());
    }

    public function test_inactive_mailbox_refuses_actions(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        $account->forceFill(['status' => MailAccountStatus::Paused])->save();

        $this->act($anna, $message, MailMessageAction::Read)
            ->assertSessionHas('error', $this->notApplied(__('mailclient_actions.reason.inactive')));
        $this->assertSame(0, $this->provider->attempts);
        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertDontSee('value="' . MailMessageAction::Read->value . '"', false);
        $this->actingAs($anna)->get(route('mailclient.index', ['account' => $account->sqid, 'folder' => $this->folder($account, 'INBOX')->sqid]))
            ->assertOk()
            ->assertSee(__('mailclient_actions.notice.inactive'));
    }

    public function test_trash_on_a_message_already_in_the_trash_changes_nothing(): void {
        $anna = $this->orgUser();
        $account = $this->account($anna);
        $this->sync($account, ['Papierkorb' => $this->page([$this->header('9', 'neun')])]);
        $message = $this->message($account, '9');

        $this->act($anna, $message, MailMessageAction::Trash)->assertSessionHas('success');
        $this->assertSame(0, $this->provider->attempts);
        $this->assertNull($message->fresh()->remote_deleted_at);
    }

    public function test_views_offer_the_actions_and_the_move_dialog_lists_other_folders(): void {
        $anna = $this->orgUser();
        [$account, $message] = $this->mailbox($anna);
        $inbox = $this->folder($account, 'INBOX');
        $archive = $this->folder($account, 'Archiv');

        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee(route('mailclient.messages.action', $message))
            // Öffnen markiert gelesen, deshalb bietet die Seite danach „ungelesen“ an.
            ->assertSee('value="' . MailMessageAction::Unread->value . '"', false)
            ->assertSee('value="' . MailMessageAction::Archive->value . '"', false)
            ->assertSee(route('mailclient.messages.move', $message));
        $this->assertTrue((bool) $message->fresh()->is_read);

        $this->actingAs($anna)->get(route('mailclient.index', ['account' => $account->sqid, 'folder' => $inbox->sqid]))
            ->assertOk()
            ->assertSee(route('mailclient.actions.bulk', $inbox))
            ->assertSee(route('mailclient.actions.move', $inbox))
            ->assertSee(MailMessageAction::Trash->label());

        $this->actingAs($anna)->get(route('mailclient.messages.move', $message))
            ->assertOk()
            ->assertSee(trans_choice('mailclient_actions.dialog.title', 1))
            ->assertSee('<option value="' . $archive->sqid . '"', false)
            ->assertSee('Projekte')
            ->assertDontSee('<option value="' . $inbox->sqid . '"', false);

        $this->actingAs($anna)->get(route('mailclient.actions.move', ['folder' => $archive, 'ids' => [$message->sqid]]))
            ->assertOk()
            ->assertSee(trans_choice('mailclient_actions.dialog.title', 1))
            ->assertSee('name="ids[]" value="' . $message->sqid . '"', false)
            ->assertSee('<option value="' . $inbox->sqid . '"', false);
    }
}
