<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSavedSearchTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Organize;

use App\Enums\MailClient\MailFolderRole;
use App\Models\Customer\Customer;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailFolder, MailFollowUpLink, MailMessage, MailMessageBody};
use App\Models\Platform\{User, UserBookmark, UserFilterPreset};
use App\Models\Project\Task;
use App\Services\MailClient\Organize\MailShortcuts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithOrganization;
use Tests\Feature\MailClient\Reading\ScriptedReadingMailProvider;
use Tests\TestCase;

/**
 * MVP-2088, Abnahme: Gespeicherte Suche (Suchordner) findet passende Mails
 * und verknüpfte Objekte, ohne Dubletten oder fremde Treffer. Entzug einer
 * Postfachfreigabe entfernt Treffer, Suchvorschauen und Zähler. Favoriten
 * gehören der Person.
 */
final class MailSavedSearchTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array DECEMBER = ['from' => '2026-12-01', 'to' => '2026-12-31'];

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        Storage::fake('local');
        $this->setUpOrganization();
        ScriptedReadingMailProvider::register();
    }

    private function folder(MailAccount $account, MailFolderRole $role = MailFolderRole::Inbox, string $name = 'Posteingang'): MailFolder {
        return MailFolder::factory()->create(['mail_account_id' => $account->id, 'role' => $role, 'name' => $name, 'path' => $name]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function message(MailFolder $folder, array $attributes = []): MailMessage {
        return MailMessage::factory()->create($attributes + ['mail_folder_id' => $folder->id, 'received_at' => now()->subHour(), 'is_read' => false]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function page(User $user, array $query = []): TestResponse {
        return $this->actingAs($user)->get(route('mailclient.index', $query + self::DECEMBER))->assertOk();
    }

    /**
     * @param  TestResponse<\Illuminate\Http\Response>  $response
     * @return list<string>
     */
    private function subjects(TestResponse $response): array {
        $messages = $response->viewData('messages');
        $this->assertInstanceOf(LengthAwarePaginator::class, $messages);
        $subjects = array_map(static fn (MailMessage $m): string => (string) $m->subject, $messages->items());
        sort($subjects);

        return $subjects;
    }

    /** @param  array<string, mixed>  $query */
    private function preset(User $user, string $name, array $query): UserFilterPreset {
        return UserFilterPreset::create(['user_id' => $user->id, 'scope' => MailShortcuts::PRESET_SCOPE, 'name' => $name, 'query' => $query, 'is_default' => false, 'sort_order' => 0]);
    }

    public function test_search_folder_finds_each_mail_once_with_linked_objects_and_no_foreign_hits(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $own = MailAccount::factory()->personalOf($anna)->create(['name' => 'Annas Postfach']);
        $inbox = $this->folder($own);
        $archive = $this->folder($own, MailFolderRole::Archive, 'Archiv');
        $trash = $this->folder($own, MailFolderRole::Trash, 'Papierkorb');
        $team = MailAccount::factory()->sharedBy($anna)->create(['name' => 'Team Vertrieb']);
        $teamInbox = $this->folder($team);
        $foreign = MailAccount::factory()->personalOf($ben)->create(['name' => 'Bens Postfach']);
        $foreignInbox = $this->folder($foreign);

        // Dieselbe Nachricht liegt mit zwei Labels in Posteingang und Archiv.
        $offer = $this->message($inbox, ['subject' => 'Angebot Werkstatt', 'internet_message_id' => '<angebot-7@example.test>']);
        $this->message($archive, ['subject' => 'Angebot Werkstatt', 'stable_key' => $offer->stable_key, 'internet_message_id' => '<angebot-7@example.test>']);
        $this->message($trash, ['subject' => 'Angebot verworfen']);
        $this->message($teamInbox, ['subject' => 'Angebot Team']);
        $this->message($foreignInbox, ['subject' => 'Angebot Ben']);
        $this->message($inbox, ['subject' => 'Rechnung Dezember']);

        // Verknüpfte Objekte: Ablage beim Kunden und eine Aufgabe aus der Nachverfolgung.
        MailMessageBody::factory()->create(['mail_message_id' => $offer->id, 'body_text' => 'Bitte um ein Angebot.']);
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispiel Werkstatt GmbH']);
        $this->actingAs($anna)->post(route('mailclient.messages.filing.store', $offer), ['customer_id' => $customer->sqid])->assertSessionHas('success');
        $task = Task::factory()->create(['organization_id' => $this->organization->id, 'title' => 'Angebot nachfassen', 'assigned_to' => $anna->id]);
        MailFollowUpLink::factory()->create(['mail_account_id' => $own->id, 'stable_key' => $offer->stable_key, 'linkable_type' => $task->getMorphClass(), 'linkable_id' => $task->id]);

        $query = ['account' => 'all', 'q' => 'Angebot'];
        $this->preset($anna, 'Alle Angebote', $query);

        $response = $this->page($anna, $query);
        $this->assertSame(['Angebot Team', 'Angebot Werkstatt'], $this->subjects($response));
        $response->assertSee('Beispiel Werkstatt GmbH')
            ->assertSee('Angebot nachfassen')
            ->assertSee('data-mail-search-folder', false)
            ->assertDontSee('Angebot Ben')
            ->assertDontSee('Bens Postfach')
            ->assertDontSee('Angebot verworfen')
            // Auswahlaktionen gelten je Ordner und fehlen über mehrere Ordner.
            ->assertDontSee('data-bulk-select-all', false);
        $folders = $response->viewData('searchFolders');
        $this->assertCount(1, $folders);
        $this->assertSame(2, $folders[0]['unread'], 'jede Nachricht zählt einmal');

        $ownOnly = $this->page($anna, ['account' => $own->sqid, 'folder' => 'all', 'q' => 'Angebot']);
        $this->assertSame(['Angebot Werkstatt'], $this->subjects($ownOnly));

        // Derselbe Filter bei Ben: nur sein Postfach.
        $this->preset($ben, 'Angebote', $query);
        $benPage = $this->page($ben, $query);
        $this->assertSame(['Angebot Ben'], $this->subjects($benPage));
        $benPage->assertDontSee('Beispiel Werkstatt GmbH')->assertDontSee('Angebot nachfassen');
        $this->assertSame(1, $benPage->viewData('searchFolders')[0]['unread']);
    }

    public function test_revoked_membership_removes_hits_search_folders_favorites_and_counters(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $team = MailAccount::factory()->sharedBy($anna)->create(['name' => 'Team Vertrieb']);
        $teamInbox = $this->folder($team);
        $this->message($teamInbox, ['subject' => 'Angebot Team']);
        $own = MailAccount::factory()->personalOf($ben)->create(['name' => 'Bens Postfach']);
        $this->folder($own);
        $this->actingAs($anna);
        $member = MailAccountMember::create(['mail_account_id' => $team->id, 'user_id' => $ben->id, 'can_read' => true]);

        $this->preset($ben, 'Team-Angebote', ['account' => $team->sqid, 'folder' => 'all', 'q' => 'Angebot']);
        $this->preset($ben, 'Überall', ['account' => 'all', 'q' => 'Angebot']);
        $this->actingAs($ben)->post(route('mailclient.favorites.toggle'), ['account' => $team->sqid, 'folder' => $teamInbox->sqid])->assertSessionHas('success');

        $before = $this->page($ben, ['account' => 'all', 'q' => 'Angebot']);
        $this->assertSame(['Angebot Team'], $this->subjects($before));
        $this->assertSame([1, 1], array_column($before->viewData('searchFolders'), 'unread'));
        $this->assertCount(1, $before->viewData('favorites'));
        $this->assertSame(1, $before->viewData('unreadTotal'));

        $member->delete();

        $after = $this->page($ben, ['account' => 'all', 'q' => 'Angebot']);
        $this->assertSame([], $this->subjects($after));
        // Der Suchordner auf das entzogene Postfach verschwindet, der allgemeine zählt nichts mehr.
        $this->assertSame(['Überall'], array_map(static fn (array $f): string => $f['preset']->name, $after->viewData('searchFolders')));
        $this->assertSame(0, $after->viewData('searchFolders')[0]['unread']);
        $this->assertSame([], $after->viewData('favorites'));
        $this->assertSame(0, $after->viewData('unreadTotal'));
        $after->assertDontSee('Angebot Team')
            ->assertDontSee('value="' . $team->sqid . '"', false)
            ->assertDontSee('data-mail-favorite="' . $team->sqid . '"', false);

        // Der Favorit bleibt als Ben eigenes Lesezeichen, führt aber nicht mehr hinein.
        $this->assertSame(1, UserBookmark::query()->where('user_id', $ben->id)->count());
        $fallback = $this->page($ben, ['account' => $team->sqid, 'folder' => $teamInbox->sqid]);
        $this->assertTrue($fallback->viewData('account')->is($own));
        $this->assertSame([], $this->subjects($fallback));
        $this->actingAs($ben)->post(route('mailclient.favorites.toggle'), ['account' => $team->sqid])->assertNotFound();
    }

    public function test_favorites_belong_to_one_person(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $own = MailAccount::factory()->personalOf($anna)->create(['name' => 'Annas Postfach']);
        $inbox = $this->folder($own);
        $archive = $this->folder($own, MailFolderRole::Archive, 'Archiv');
        $this->message($archive, ['subject' => 'Archivierte Anfrage']);
        MailAccount::factory()->personalOf($ben)->create(['name' => 'Bens Postfach']);

        $this->actingAs($anna)->post(route('mailclient.favorites.toggle'), ['account' => $own->sqid, 'folder' => $archive->sqid])
            ->assertRedirect(route('mailclient.index', ['account' => $own->sqid, 'folder' => $archive->sqid]))
            ->assertSessionHas('success', __('mailclient_organize.flash.favorite_added'));
        $this->actingAs($anna)->post(route('mailclient.favorites.toggle'), ['account' => $own->sqid])->assertSessionHas('success');
        $bookmark = UserBookmark::query()->where('user_id', $anna->id)->where('icon', 'folder')->sole();
        $this->assertSame(route('mailclient.index', ['account' => $own->sqid, 'folder' => $archive->sqid], false), $bookmark->url);

        $page = $this->page($anna, ['account' => $own->sqid, 'folder' => $inbox->sqid]);
        $favorites = $page->viewData('favorites');
        $this->assertCount(2, $favorites);
        $page->assertSee('data-mail-favorite="' . $own->sqid . '"', false)->assertSee('Archiv');
        $this->assertNotNull($page->viewData('accountFavorite'));
        $this->assertNull($page->viewData('folderFavorite'));

        // Bens Seite kennt Annas Favoriten nicht; ihr Postfach kann er nicht merken.
        $this->assertSame([], $this->page($ben)->viewData('favorites'));
        $this->actingAs($ben)->post(route('mailclient.favorites.toggle'), ['account' => $own->sqid, 'folder' => $archive->sqid])->assertNotFound();
        $this->assertSame(0, UserBookmark::query()->where('user_id', $ben->id)->count());

        // Zweimal umschalten nimmt den Favoriten wieder weg.
        $this->actingAs($anna)->post(route('mailclient.favorites.toggle'), ['account' => $own->sqid, 'folder' => $archive->sqid])
            ->assertSessionHas('success', __('mailclient_organize.flash.favorite_removed'));
        $this->assertSame(1, UserBookmark::query()->where('user_id', $anna->id)->count());
    }
}
