<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailSyncTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins\Msgraph\MailClient;

use App\Enums\MailClient\{MailFolderRole, MailSyncOutcome};
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\PluginSetting;
use App\Plugins\Msgraph\MailClient\MsgraphMailProviderAdapter;
use App\Services\MailClient\{MailProviderRegistry, MailSyncService};
use Closure;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Abruf über Graph Ende zu Ende durch {@see MailSyncService} (MVP-2036):
 * Ordner, Delta-Seiten, Teilobjekte, Löschen/Verschieben, Neustart, 410 und
 * fremde Folge-URLs.
 */
final class MsgraphMailSyncTest extends TestCase {
    use FakesGraphMailClient;
    use RefreshDatabase;

    private const string DELTA = 'me/mailFolders/inbox-id/messages/delta';

    private bool $pageTwoFails = false;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpGraphMailClient();
    }

    /**
     * @param  array<string, array<mixed>|int|null>  $batch  weitere Teilantworten (Nachrichten nachladen)
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    private function folderRoutes(array $batch = []): array {
        return [
            ['POST', '/v1.0/$batch', self::graphBatch($batch + [
                'mailFolders/inbox?' => ['id' => 'inbox-id'],
                'mailFolders/sentitems?' => ['id' => 'sent-id'],
                'mailFolders/outbox?' => ['id' => 'outbox-id'],
            ])],
            ['GET', 'me/mailFolders?', ['value' => [
                ['id' => 'inbox-id', 'displayName' => 'Posteingang', 'childFolderCount' => 0],
                ['id' => 'outbox-id', 'displayName' => 'Postausgang', 'childFolderCount' => 0],
            ]]],
        ];
    }

    /**
     * Delta des Posteingangs: Seiten nach Kennung im Link, Erstanfrage über `$first`.
     *
     * @param  array<string, array<mixed>|Psr7Response|Closure(RequestInterface): Psr7Response>  $pages  Teil-URL → Antwort
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    private function deltaRoutes(array $pages): array {
        $routes = [];
        foreach ($pages as $needle => $answer) {
            $routes[] = ['GET', $needle, $answer];
        }

        return $routes;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private static function page(array $items, ?string $next = null, ?string $delta = null): array {
        $base = 'https://graph.microsoft.com/v1.0/' . self::DELTA;

        return array_filter([
            'value' => $items,
            '@odata.nextLink' => $next !== null ? $base . '?$skiptoken=' . $next : null,
            '@odata.deltaLink' => $delta !== null ? $base . '?$deltatoken=' . $delta : null,
        ], static fn (mixed $v): bool => $v !== null);
    }

    private function sync(MailAccount $account): \App\Services\MailClient\Dto\MailSyncReport {
        return app(MailSyncService::class)->syncAccount($account);
    }

    private function inbox(MailAccount $account): MailFolder {
        return MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->where('remote_id', 'inbox-id')->sole();
    }

    /** @return array<string, mixed> */
    private function syncState(MailAccount $account): array {
        $state = $this->inbox($account)->sync_state;
        $this->assertIsArray($state);

        return $state;
    }

    /** @return array<string, MailMessage> */
    private function messages(MailAccount $account): array {
        return MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->get()->keyBy('remote_id')->all();
    }

    public function test_paginated_first_import_reads_until_delta_link(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ...$this->folderRoutes(),
            ...$this->deltaRoutes([
                self::DELTA . '?$skiptoken=p2' => self::page([self::graphMessage('m3')], delta: 'd1'),
                self::DELTA . '?$select' => self::page([self::graphMessage('m1', ['isRead' => true]), self::graphMessage('m2', ['flag' => ['flagStatus' => 'flagged']])], next: 'p2'),
            ]),
        ]);

        $report = $this->sync($account);

        $this->assertSame(MailSyncOutcome::Synced, $report->outcome);
        $messages = $this->messages($account);
        $this->assertSame(['m1', 'm2', 'm3'], array_keys($messages));
        $this->assertTrue($messages['m1']->is_read);
        $this->assertTrue($messages['m2']->is_flagged);
        $this->assertSame('m1', $messages['m1']->stable_key);
        $this->assertSame('berta@example.test', $messages['m1']->from_address);
        $this->assertSame('Vorschau m1', $messages['m1']->snippet);
        $this->assertSame('https://graph.microsoft.com/v1.0/' . self::DELTA . '?$deltatoken=d1', $this->syncState($account)['checkpoint']['link'] ?? null);

        // Postausgang ist kein Lesefach und wird nicht abgerufen.
        $outbox = MailFolder::query()->withoutGlobalScopes()->where('remote_id', 'outbox-id')->sole();
        $this->assertFalse($outbox->is_selectable);
        $this->assertSame(MailFolderRole::Inbox, $this->inbox($account)->role);

        $first = $this->graphRequestsMatching('GET', self::DELTA . '?$select')[0];
        $this->assertStringContainsString('receivedDateTime ge 2026-11-17T10:00:00Z', $first['url']);
        $this->assertStringContainsString('IdType="ImmutableId"', $first['headers']['Prefer'][0]);
        $this->assertStringContainsString('odata.maxpagesize=100', $first['headers']['Prefer'][0]);
        foreach ($this->graphRequests as $request) {
            $this->assertStringContainsString('IdType="ImmutableId"', $request['headers']['Prefer'][0] ?? '', $request['url']);
        }
        // Der Abruf ändert beim Anbieter nichts.
        $this->assertSame([], array_filter($this->graphRequests, static fn (array $r): bool => in_array($r['method'], ['PATCH', 'DELETE'], true) || str_contains($r['url'], '/move')));
    }

    public function test_follow_up_round_applies_new_mail_read_state_and_removal(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ...$this->folderRoutes(['messages/m1?' => self::graphMessage('m1', ['isRead' => true])]),
            ...$this->deltaRoutes([
                self::DELTA . '?$deltatoken=d1' => self::page([
                    self::graphMessage('m3'),
                    // Lesestatus von außen geändert: Graph liefert nur ein Teilobjekt.
                    ['@odata.type' => '#microsoft.graph.message', 'id' => 'm1', 'isRead' => true],
                    ['@odata.type' => '#microsoft.graph.message', 'id' => 'm2', '@removed' => ['reason' => 'deleted']],
                ], delta: 'd2'),
                self::DELTA . '?$select' => self::page([self::graphMessage('m1'), self::graphMessage('m2')], delta: 'd1'),
            ]),
        ]);
        $this->sync($account);

        $report = $this->sync($account);

        $this->assertSame(MailSyncOutcome::Synced, $report->outcome);
        $messages = $this->messages($account);
        $this->assertSame(['m1', 'm2', 'm3'], array_keys($messages));
        $this->assertTrue($messages['m1']->is_read);
        $this->assertSame('Betreff m1', $messages['m1']->subject);
        $this->assertNotNull($messages['m2']->remote_deleted_at);
        $this->assertNull($messages['m3']->remote_deleted_at);
        $this->assertCount(1, $this->graphRequestsMatching('GET', self::DELTA . '?$select'));
    }

    public function test_message_moved_elsewhere_leaves_inbox_and_appears_in_target(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ['POST', '/v1.0/$batch', self::graphBatch(['mailFolders/inbox?' => ['id' => 'inbox-id'], 'mailFolders/archive?' => ['id' => 'archive-id']])],
            ['GET', 'me/mailFolders?', ['value' => [
                ['id' => 'inbox-id', 'displayName' => 'Posteingang', 'childFolderCount' => 0],
                ['id' => 'archive-id', 'displayName' => 'Archiv', 'childFolderCount' => 0],
            ]]],
            ['POST', 'me/messages/m1/move', FakePluginHttp::response(self::graphMessage('m1'), 201)],
            ...$this->deltaRoutes([
                self::DELTA . '?$deltatoken=d1' => self::page([['id' => 'm1', '@removed' => ['reason' => 'deleted']]], delta: 'd2'),
                self::DELTA . '?$select' => self::page([self::graphMessage('m1')], delta: 'd1'),
                // Im Archiv erscheint die Nachricht erst nach dem Verschieben.
                'archive-id/messages/delta' => function (): Psr7Response {
                    $moved = $this->graphRequestsMatching('POST', 'me/messages/m1/move') !== [];

                    return FakePluginHttp::response(['value' => $moved ? [self::graphMessage('m1')] : [], '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/mailFolders/archive-id/messages/delta?$deltatoken=' . ($moved ? 'a2' : 'a1')]);
                },
            ]),
        ]);
        $this->sync($account);
        $message = $this->messages($account)['m1'];
        $archive = MailFolder::query()->withoutGlobalScopes()->where('remote_id', 'archive-id')->sole();
        $this->assertSame(MailFolderRole::Archive, $archive->role);

        $result = app(MsgraphMailProviderAdapter::class)->move($account, $message, $archive);
        $this->sync($account);

        $this->assertSame('m1', $result->remoteId);
        $this->assertSame('m1', $result->stableKey);
        $this->assertSame(['destinationId' => 'archive-id'], json_decode($this->graphRequestsMatching('POST', 'me/messages/m1/move')[0]['body'], true));
        $rows = MailMessage::query()->withoutGlobalScopes()->where('remote_id', 'm1')->get();
        $this->assertCount(2, $rows);
        $inInbox = $rows->firstWhere('mail_folder_id', $this->inbox($account)->id);
        $inArchive = $rows->firstWhere('mail_folder_id', $archive->id);
        $this->assertNotNull($inInbox);
        $this->assertNotNull($inArchive);
        $this->assertNotNull($inInbox->remote_deleted_at);
        $this->assertNull($inArchive->remote_deleted_at);
    }

    public function test_restart_after_failed_page_continues_without_duplicates(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->pageTwoFails = true;
        $this->fakeGraph([
            ...$this->folderRoutes(),
            ...$this->deltaRoutes([
                self::DELTA . '?$skiptoken=p2' => function (): Psr7Response {
                    return $this->pageTwoFails
                        ? FakePluginHttp::response(['error' => ['code' => 'ServiceUnavailable']], 503)
                        : FakePluginHttp::response(self::page([self::graphMessage('m3')], delta: 'd1'));
                },
                self::DELTA . '?$select' => self::page([self::graphMessage('m1'), self::graphMessage('m2')], next: 'p2'),
            ]),
        ]);

        $first = $this->sync($account);
        $this->assertSame(MailSyncOutcome::Failed, $first->outcome);
        $this->assertSame('unavailable', $first->errorCode);
        $this->assertSame(['m1', 'm2'], array_keys($this->messages($account)));

        $this->pageTwoFails = false;
        $second = $this->sync($account);

        $this->assertSame(MailSyncOutcome::Synced, $second->outcome);
        $this->assertSame(['m1', 'm2', 'm3'], array_keys($this->messages($account)));
        $this->assertSame(3, MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->count());
        $this->assertCount(1, $this->graphRequestsMatching('GET', self::DELTA . '?$select'));
    }

    public function test_expired_delta_token_starts_resync_without_duplicates(): void {
        $account = $this->graphAccount($this->orgUser());
        $round = 0;
        $this->fakeGraph([
            ...$this->folderRoutes(),
            ...$this->deltaRoutes([
                self::DELTA . '?$deltatoken=d1' => FakePluginHttp::response(['error' => ['code' => 'SyncStateNotFound', 'message' => 'expired']], 410),
                self::DELTA . '?$select' => function () use (&$round): Psr7Response {
                    return FakePluginHttp::response($round++ === 0
                        ? self::page([self::graphMessage('m1'), self::graphMessage('m2')], delta: 'd1')
                        : self::page([self::graphMessage('m1', ['isRead' => true])], delta: 'd3'));
                },
            ]),
        ]);
        $this->sync($account);

        $report = $this->sync($account);

        $this->assertSame(MailSyncOutcome::Synced, $report->outcome);
        $this->assertSame(1, MailMessage::query()->withoutGlobalScopes()->where('remote_id', 'm1')->count());
        $messages = $this->messages($account);
        $this->assertTrue($messages['m1']->is_read);
        $this->assertNotNull($messages['m2']->remote_deleted_at);
        $state = $this->syncState($account);
        $this->assertSame(2, $state['generation'] ?? null);
        $this->assertStringEndsWith('$deltatoken=d3', (string) ($state['checkpoint']['link'] ?? ''));
    }

    public function test_follow_up_link_on_foreign_host_is_rejected(): void {
        $account = $this->graphAccount($this->orgUser());
        $http = $this->fakeGraph([
            ...$this->folderRoutes(),
            ...$this->deltaRoutes([
                self::DELTA . '?$select' => ['value' => [self::graphMessage('m1')], '@odata.nextLink' => 'https://graph.example.test/v1.0/' . self::DELTA . '?$skiptoken=p2'],
            ]),
        ]);

        $report = $this->sync($account);

        $this->assertSame(MailSyncOutcome::Failed, $report->outcome);
        $this->assertSame('unavailable', $report->errorCode);
        $this->assertSame([], $this->messages($account));
        $http->assertNotSent(static fn (RequestInterface $r): bool => $r->getUri()->getHost() !== 'graph.microsoft.com');

        // Auch ein gespeicherter Checkpoint mit fremdem Ziel wird nicht verfolgt.
        $inbox = $this->inbox($account);
        $inbox->forceFill(['sync_state' => ['checkpoint' => ['link' => 'http://graph.microsoft.com/v1.0/' . self::DELTA . '?$deltatoken=x'], 'generation' => 1, 'resync' => false, 'uid_reset' => false, 'since' => null]])->save();
        $this->assertSame(MailSyncOutcome::Failed, $this->sync($account)->outcome);
        $http->assertNotSent(static fn (RequestInterface $r): bool => $r->getUri()->getScheme() !== 'https' || $r->getUri()->getHost() !== 'graph.microsoft.com');

        // Jedes einzelne Merkmal einer abweichenden Adresse reicht zur Abweisung.
        foreach (['https://graph.microsoft.com:8443/v1.0/', 'https://user@graph.microsoft.com/v1.0/', 'https://graph.microsoft.com/beta/'] as $prefix) {
            $inbox->forceFill(['sync_state' => ['checkpoint' => ['link' => $prefix . self::DELTA . '?$deltatoken=x'], 'generation' => 1, 'resync' => false, 'uid_reset' => false, 'since' => null]])->save();
            $this->assertSame(MailSyncOutcome::Failed, $this->sync($account)->outcome, $prefix);
        }
        $http->assertNotSent(static fn (RequestInterface $r): bool => $r->getUri()->getPort() !== null || $r->getUri()->getUserInfo() !== '' || str_starts_with($r->getUri()->getPath(), '/beta/'));
    }

    public function test_folder_tree_with_roles_paths_and_hidden_system_folders(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ['POST', '/v1.0/$batch', self::graphBatch([
                'mailFolders/inbox?' => ['id' => 'inbox-id'],
                'mailFolders/sentitems?' => ['id' => 'sent-id'],
                'mailFolders/deleteditems?' => ['id' => 'trash-id'],
                'mailFolders/junkemail?' => ['id' => 'junk-id'],
                'mailFolders/syncissues?' => ['id' => 'sync-id'],
            ])],
            ['GET', 'mailFolders/inbox-id/childFolders', ['value' => [['id' => 'proj-id', 'displayName' => 'Projekte', 'childFolderCount' => 1]]]],
            ['GET', 'mailFolders/proj-id/childFolders', ['value' => [['id' => 'alpha-id', 'displayName' => 'Alpha', 'childFolderCount' => 0]]]],
            ['GET', 'mailFolders/sync-id/childFolders', ['value' => [['id' => 'conflicts-id', 'displayName' => 'Konflikte', 'childFolderCount' => 0]]]],
            ['GET', 'me/mailFolders?', ['value' => [
                ['id' => 'inbox-id', 'displayName' => 'Posteingang', 'childFolderCount' => 1],
                ['id' => 'sent-id', 'displayName' => 'Gesendete Elemente', 'childFolderCount' => 0],
                ['id' => 'trash-id', 'displayName' => 'Gelöschte Elemente', 'childFolderCount' => 0],
                ['id' => 'junk-id', 'displayName' => 'Junk-E-Mail', 'childFolderCount' => 0],
                ['id' => 'sync-id', 'displayName' => 'Synchronisierungsprobleme', 'childFolderCount' => 1],
            ]]],
        ]);

        $folders = collect(app(MsgraphMailProviderAdapter::class)->listFolders($account))->keyBy('remoteId');

        $this->assertSame(MailFolderRole::Inbox, $folders['inbox-id']->role);
        $this->assertSame(MailFolderRole::Sent, $folders['sent-id']->role);
        $this->assertSame(MailFolderRole::Trash, $folders['trash-id']->role);
        $this->assertSame(MailFolderRole::Junk, $folders['junk-id']->role);
        $this->assertSame('Posteingang/Projekte/Alpha', $folders['alpha-id']->path);
        $this->assertSame('proj-id', $folders['alpha-id']->parentRemoteId);
        $this->assertNull($folders['inbox-id']->parentRemoteId);
        $this->assertTrue($folders['alpha-id']->isSelectable);
        $this->assertFalse($folders['sync-id']->isSelectable);
        $this->assertFalse($folders['conflicts-id']->isSelectable);
        $this->assertCount(8, $folders);
    }

    public function test_adapter_is_only_offered_while_plugin_is_enabled_for_the_organization(): void {
        $account = $this->graphAccount($this->orgUser());
        $registry = app(MailProviderRegistry::class);
        $this->assertArrayHasKey('msgraph', $registry->available($this->organization));

        $setting = PluginSetting::query()->withoutGlobalScopes()->where('organization_id', $this->organization->id)->where('plugin_id', 'msgraph')->sole();
        $setting->enabled = false;
        $setting->save();
        $this->flushPluginState();
        $http = FakePluginHttp::fake();

        $this->assertArrayNotHasKey('msgraph', $registry->available($this->organization));
        $report = $this->sync($account);
        $this->assertSame(MailSyncOutcome::ProviderMissing, $report->outcome);
        $http->assertNothingSent();
    }
}
