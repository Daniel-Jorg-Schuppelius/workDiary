<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : GraphMailCategoryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Organize;

use App\Enums\MailClient\{MailCategoryKind, MailSyncOutcome};
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailCategory, MailMessage};
use App\Services\MailClient\MailSyncService;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, DB};
use Tests\Feature\Plugins\Msgraph\MailClient\FakesGraphMailClient;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * MVP-2088, Anbieterkategorien über die Graph-Attrappe: der Abgleich übernimmt
 * die Kategorien der Nachricht, Änderungen gehen als vollständige Liste an
 * Graph und behalten, was ein anderes Programm gesetzt hat; lokale Kategorien
 * bleiben unberührt.
 */
final class GraphMailCategoryTest extends TestCase {
    use FakesGraphMailClient;
    use RefreshDatabase;

    private const string INBOX_DELTA = 'me/mailFolders/inbox-id/messages/delta';

    /** @var list<string> Kategorien der Nachricht beim Anbieter */
    private array $remote = ['Kunde', 'Rot'];

    private int $patchStatus = 200;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpGraphMailClient();
        Bus::fake([SyncMailAccountJob::class]);
    }

    private function fakeMailbox(): void {
        $delta = fn (string $next): \Closure => fn (): Psr7Response => FakePluginHttp::response([
            'value' => [self::graphMessage('m1', ['categories' => $this->remote])],
            '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/mailFolders/inbox-id/messages/delta?$deltatoken=' . $next,
        ]);
        $this->fakeGraph([
            ['POST', '/v1.0/$batch', self::graphBatch(['mailFolders/inbox?' => ['id' => 'inbox-id']])],
            ['GET', 'me/mailFolders?', ['value' => [['id' => 'inbox-id', 'displayName' => 'Posteingang', 'childFolderCount' => 0]]]],
            ['GET', self::INBOX_DELTA . '?$deltatoken=d1', $delta('d2')],
            ['GET', self::INBOX_DELTA . '?$select', $delta('d1')],
            ['GET', 'me/messages/m1?', fn (): Psr7Response => FakePluginHttp::response(['id' => 'm1', 'categories' => $this->remote])],
            ['PATCH', 'me/messages/m1', function (\Psr\Http\Message\RequestInterface $request): Psr7Response {
                if ($this->patchStatus !== 200) {
                    return FakePluginHttp::response(['error' => ['code' => 'ErrorAccessDenied']], $this->patchStatus);
                }
                $this->remote = json_decode((string) $request->getBody(), true)['categories'];

                return FakePluginHttp::response(self::graphMessage('m1', ['categories' => $this->remote]));
            }],
        ]);
    }

    private function sync(MailAccount $account): void {
        $this->assertSame(MailSyncOutcome::Synced, app(MailSyncService::class)->syncAccount($account)->outcome);
    }

    /** @return list<string> Kategorien der Nachricht im Zwischenspeicher, nach Art */
    private function assigned(MailMessage $message, MailCategoryKind $kind): array {
        return array_values(DB::table('mail_message_categories')
            ->join('mail_categories', 'mail_categories.id', '=', 'mail_message_categories.mail_category_id')
            ->where('mail_message_categories.mail_account_id', $message->mail_account_id)
            ->where('mail_message_categories.stable_key', $message->stable_key)
            ->where('mail_categories.kind', $kind->value)
            ->orderBy('mail_categories.name')
            ->pluck('mail_categories.name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all());
    }

    private function category(MailAccount $account, string $name): MailCategory {
        return MailCategory::query()->where('mail_account_id', $account->id)->where('name', $name)->sole();
    }

    public function test_provider_categories_round_trip_and_keep_foreign_names(): void {
        $anna = $this->orgUser();
        $account = $this->graphAccount($anna);
        $this->fakeMailbox();

        $this->sync($account);
        $message = MailMessage::query()->where('mail_account_id', $account->id)->sole();
        $this->assertSame(['Kunde', 'Rot'], $this->assigned($message, MailCategoryKind::Provider));
        $this->assertSame(2, MailCategory::query()->where('kind', MailCategoryKind::Provider->value)->count());

        $this->actingAs($anna)->get(route('mailclient.accounts.categories.create', $account))->assertOk()->assertSee('name="kind"', false);
        $this->actingAs($anna)->post(route('mailclient.accounts.categories.store', $account), ['name' => 'Projekt', 'kind' => MailCategoryKind::Provider->value])->assertSessionHasNoErrors();
        $this->actingAs($anna)->post(route('mailclient.accounts.categories.store', $account), ['name' => 'Intern'])->assertSessionHasNoErrors();

        // Inzwischen setzt ein anderes Programm „Fremd“; Rot wird hier abgewählt, Projekt und Intern dazu.
        $this->remote = ['Kunde', 'Rot', 'Fremd'];
        $this->actingAs($anna)->post(route('mailclient.messages.categories.update', $message), ['categories' => [
            $this->category($account, 'Kunde')->sqid,
            $this->category($account, 'Projekt')->sqid,
            $this->category($account, 'Intern')->sqid,
        ]])->assertSessionHas('success');

        $patches = $this->graphRequestsMatching('PATCH', 'me/messages/m1');
        $this->assertCount(1, $patches);
        $this->assertSame(['categories' => ['Kunde', 'Fremd', 'Projekt']], json_decode($patches[0]['body'], true));
        $this->assertSame(['Fremd', 'Kunde', 'Projekt'], $this->assigned($message, MailCategoryKind::Provider));
        $this->assertSame(['Intern'], $this->assigned($message, MailCategoryKind::Local));

        // Nur eine lokale Änderung ruft den Anbieter nicht.
        $this->actingAs($anna)->post(route('mailclient.messages.categories.update', $message), ['categories' => [
            $this->category($account, 'Kunde')->sqid,
            $this->category($account, 'Fremd')->sqid,
            $this->category($account, 'Projekt')->sqid,
        ]])->assertSessionHas('success');
        $this->assertCount(1, $this->graphRequestsMatching('PATCH', 'me/messages/m1'));
        $this->assertSame([], $this->assigned($message, MailCategoryKind::Local));

        // Der nächste Abgleich übernimmt den Anbieterstand.
        $this->remote = ['Kunde'];
        $this->sync($account);
        $this->assertSame(['Kunde'], $this->assigned($message, MailCategoryKind::Provider));

        // Name einer Anbieterkategorie bleibt; löschen erst, wenn keine Nachricht sie mehr trägt.
        $this->actingAs($anna)->put(route('mailclient.categories.update', $this->category($account, 'Kunde')), ['name' => 'Kundschaft'])
            ->assertSessionHasErrors(['name' => __('mailclient_organize.error.provider_rename')]);
        $this->actingAs($anna)->delete(route('mailclient.categories.destroy', $this->category($account, 'Kunde')))
            ->assertSessionHas('error', __('mailclient_organize.error.in_use'));
        $this->actingAs($anna)->delete(route('mailclient.categories.destroy', $this->category($account, 'Rot')))->assertSessionHas('success');
    }

    public function test_refused_provider_change_leaves_everything_unchanged(): void {
        $anna = $this->orgUser();
        $account = $this->graphAccount($anna);
        $this->fakeMailbox();
        $this->sync($account);
        $message = MailMessage::query()->where('mail_account_id', $account->id)->sole();
        $local = MailCategory::factory()->create(['mail_account_id' => $account->id, 'name' => 'Intern']);

        $this->patchStatus = 403;
        $this->actingAs($anna)->post(route('mailclient.messages.categories.update', $message), ['categories' => [
            $this->category($account, 'Kunde')->sqid,
            $local->sqid,
        ]])->assertSessionHas('error');

        $this->assertSame(['Kunde', 'Rot'], $this->assigned($message, MailCategoryKind::Provider));
        $this->assertSame([], $this->assigned($message, MailCategoryKind::Local));
        $this->assertSame(['Kunde', 'Rot'], $this->remote);
    }
}
