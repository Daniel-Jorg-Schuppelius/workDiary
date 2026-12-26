<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : GraphMessageActionsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Actions;

use App\Enums\MailClient\{MailMessageAction, MailSyncOutcome};
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Services\MailClient\MailSyncService;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\Feature\Plugins\Msgraph\MailClient\FakesGraphMailClient;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Aktionen über Microsoft Graph (MVP-2042) gegen die Graph-Attrappe: Merker
 * per PATCH, Verschieben per `move` mit unveränderlicher ID; der folgende
 * Abgleich meldet die Nachricht im Posteingang als entfernt und im Archiv neu,
 * es bleibt dieselbe Zeile.
 */
final class GraphMessageActionsTest extends TestCase {
    use FakesGraphMailClient;
    use RefreshDatabase;

    private const string INBOX_DELTA = 'me/mailFolders/inbox-id/messages/delta';

    protected function setUp(): void {
        parent::setUp();
        $this->setUpGraphMailClient();
        Bus::fake([SyncMailAccountJob::class]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private static function deltaPage(string $folder, array $items, string $delta): array {
        return ['value' => $items, '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/mailFolders/' . $folder . '/messages/delta?$deltatoken=' . $delta];
    }

    private function sync(MailAccount $account): void {
        $this->assertSame(MailSyncOutcome::Synced, app(MailSyncService::class)->syncAccount($account)->outcome);
    }

    public function test_flags_and_archive_reach_graph_and_the_sync_keeps_one_row(): void {
        $anna = $this->orgUser();
        $account = $this->graphAccount($anna);
        $this->fakeGraph([
            ['POST', '/v1.0/$batch', self::graphBatch(['mailFolders/inbox?' => ['id' => 'inbox-id'], 'mailFolders/archive?' => ['id' => 'archive-id']])],
            ['GET', 'me/mailFolders?', ['value' => [
                ['id' => 'inbox-id', 'displayName' => 'Posteingang', 'childFolderCount' => 0],
                ['id' => 'archive-id', 'displayName' => 'Archiv', 'childFolderCount' => 0],
            ]]],
            ['PATCH', 'me/messages/m1', self::graphMessage('m1', ['isRead' => true])],
            ['POST', 'me/messages/m1/move', FakePluginHttp::response(self::graphMessage('m1', ['isRead' => true]), 201)],
            ['GET', self::INBOX_DELTA . '?$deltatoken=d1', self::deltaPage('inbox-id', [['id' => 'm1', '@removed' => ['reason' => 'deleted']]], 'd2')],
            ['GET', self::INBOX_DELTA . '?$select', self::deltaPage('inbox-id', [self::graphMessage('m1')], 'd1')],
            ['GET', 'archive-id/messages/delta', function (): Psr7Response {
                $moved = $this->graphRequestsMatching('POST', 'me/messages/m1/move') !== [];

                return FakePluginHttp::response(self::deltaPage('archive-id', $moved ? [self::graphMessage('m1', ['isRead' => true])] : [], $moved ? 'a2' : 'a1'));
            }],
        ]);
        $this->sync($account);
        $message = MailMessage::query()->where('mail_account_id', $account->id)->sole();
        $inbox = MailFolder::query()->where('mail_account_id', $account->id)->where('remote_id', 'inbox-id')->sole();
        $archive = MailFolder::query()->where('mail_account_id', $account->id)->where('remote_id', 'archive-id')->sole();

        $this->actingAs($anna)->post(route('mailclient.messages.action', $message), ['action' => MailMessageAction::Read->value, 'folder' => $inbox->sqid])
            ->assertSessionHas('success');
        $this->assertSame(['isRead' => true], json_decode($this->graphRequestsMatching('PATCH', 'me/messages/m1')[0]['body'], true));
        $this->assertTrue($message->fresh()->is_read);

        $this->actingAs($anna)->post(route('mailclient.messages.action', $message), ['action' => MailMessageAction::Archive->value, 'folder' => $inbox->sqid])
            ->assertSessionHas('success', trans_choice('mailclient_actions.done.archive', 1));
        $this->assertSame(['destinationId' => 'archive-id'], json_decode($this->graphRequestsMatching('POST', 'me/messages/m1/move')[0]['body'], true));
        $this->assertSame((int) $archive->id, (int) $message->fresh()->mail_folder_id);
        $this->assertSame('m1', $message->fresh()->remote_id);

        $this->sync($account);

        $rows = MailMessage::query()->where('mail_account_id', $account->id)->get();
        $this->assertCount(1, $rows);
        $this->assertTrue($rows->first()->is($message));
        $this->assertSame((int) $archive->id, (int) $rows->first()->mail_folder_id);
        $this->assertNull($rows->first()->remote_deleted_at);
        $this->assertTrue($rows->first()->is_read);
        $this->assertSame([], $this->graphRequestsMatching('DELETE', 'me/messages'), 'nie endgültig löschen');
        Bus::assertNotDispatched(SyncMailAccountJob::class);
    }
}
