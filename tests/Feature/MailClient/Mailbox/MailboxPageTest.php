<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailboxPageTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Mailbox;

use App\Enums\MailClient\{MailAccountStatus, MailFolderRole};
use App\Models\MailClient\{MailAccount, MailAccountMember, MailFolder, MailMessage};
use App\Models\Platform\{Organization, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2038, Postfachseite: nur zugängliche Postfächer in Liste,
 * Suche und Zählern, Entzug wirkt sofort; Filter überstehen das Blättern;
 * Zeitraum der Kopfzeile mit ungelesenen Mails immer; Zustände mit Hinweis.
 */
final class MailboxPageTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array DECEMBER = ['from' => '2026-12-01', 'to' => '2026-12-31'];

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: MailAccount, 1: MailFolder}
     */
    private function mailbox(User $owner, array $attributes = []): array {
        $account = MailAccount::factory()->personalOf($owner)->create($attributes + ['last_synced_at' => now()->subMinutes(3)]);
        $inbox = MailFolder::factory()->create(['mail_account_id' => $account->id, 'remote_id' => 'INBOX-' . $account->id]);

        return [$account, $inbox];
    }

    /** @param  array<string, mixed>  $attributes */
    private function message(MailFolder $folder, array $attributes = []): MailMessage {
        return MailMessage::factory()->create($attributes + ['mail_folder_id' => $folder->id, 'received_at' => now()->subHour(), 'is_read' => true]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function page(User $user, array $query = []): TestResponse {
        return $this->actingAs($user)->get(route('mailclient.index', $query + self::DECEMBER));
    }

    /**
     * @param  TestResponse<\Illuminate\Http\Response>  $response
     * @return list<string> Betreffzeilen der gelieferten Seite
     */
    private function subjects(TestResponse $response): array {
        $messages = $response->viewData('messages');
        $this->assertInstanceOf(LengthAwarePaginator::class, $messages);

        return array_values(array_map(static fn (MailMessage $m): string => (string) $m->subject, $messages->items()));
    }

    public function test_only_accessible_mailboxes_reach_list_search_and_counters(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        [$own, $ownInbox] = $this->mailbox($anna, ['name' => 'Annas Postfach']);
        $this->message($ownInbox, ['subject' => 'Eigene Anfrage', 'is_read' => false]);
        [$foreign, $foreignInbox] = $this->mailbox($ben, ['name' => 'Bens Postfach']);
        $this->message($foreignInbox, ['subject' => 'Bens Vertrauliches', 'is_read' => false]);
        $this->message($foreignInbox, ['subject' => 'Bens Zweites', 'is_read' => false]);

        $otherOrg = Organization::factory()->create();
        $stranger = User::factory()->user()->create(['organization_id' => $otherOrg->id]);
        $strangerAccount = MailAccount::factory()->personalOf($stranger)->create(['name' => 'Fremdes Postfach']);
        $strangerInbox = MailFolder::factory()->create(['mail_account_id' => $strangerAccount->id]);
        $this->message($strangerInbox, ['subject' => 'Fremde Anfrage', 'is_read' => false]);

        // Fremde Kennungen in der Adresse fallen auf das eigene Postfach zurück.
        $response = $this->page($anna, ['account' => $foreign->sqid, 'folder' => $foreignInbox->sqid, 'q' => 'Anfrage'])->assertOk();
        $this->assertTrue($response->viewData('account')->is($own));
        $this->assertSame(['Eigene Anfrage'], $this->subjects($response));
        $this->assertSame([(int) $ownInbox->id => 1], $response->viewData('unreadByFolder'));
        $this->assertSame([(int) $own->id => 1], $response->viewData('unreadByAccount'));
        $response->assertSee('Annas Postfach')
            ->assertDontSee('Bens Postfach')
            ->assertDontSee('Bens Vertrauliches')
            ->assertDontSee('Fremdes Postfach')
            ->assertDontSee('Fremde Anfrage');

        $this->page($anna, ['account' => $strangerAccount->sqid])->assertOk()->assertDontSee('Fremde Anfrage');
    }

    public function test_revoked_membership_takes_effect_on_the_next_request(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create(['name' => 'Team Vertrieb', 'last_synced_at' => now()]);
        $inbox = MailFolder::factory()->create(['mail_account_id' => $shared->id]);
        $this->message($inbox, ['subject' => 'Anfrage Team', 'is_read' => false]);
        $this->actingAs($anna);
        $member = MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true]);

        $before = $this->page($ben)->assertOk()->assertSee('Team Vertrieb');
        $this->assertSame(['Anfrage Team'], $this->subjects($before));
        $this->assertSame([(int) $shared->id => 1], $before->viewData('unreadByAccount'));

        $member->delete();

        $after = $this->page($ben, ['account' => $shared->sqid])->assertOk()
            ->assertSee(__('mailclient.empty_title'))
            ->assertDontSee('Team Vertrieb')
            ->assertDontSee('Anfrage Team');
        $this->assertSame([], $after->viewData('unreadByFolder'));
        $this->assertSame([], $after->viewData('unreadByAccount'));
    }

    public function test_filters_and_search_survive_pagination(): void {
        $anna = $this->orgUser();
        [, $inbox] = $this->mailbox($anna);
        for ($i = 1; $i <= 55; $i++) {
            $this->message($inbox, ['subject' => sprintf('Rechnung %02d', $i), 'is_read' => false, 'received_at' => now()->subMinutes($i)]);
        }
        $this->message($inbox, ['subject' => 'Rechnung gelesen', 'is_read' => true]);
        $this->message($inbox, ['subject' => 'Einladung', 'is_read' => false]);

        $first = $this->page($anna, ['q' => 'rechnung', 'unread' => 1]);
        $messages = $first->viewData('messages');
        $this->assertSame(55, $messages->total());
        $next = (string) $messages->nextPageUrl();
        $this->assertStringContainsString('q=rechnung', $next);
        $this->assertStringContainsString('unread=1', $next);
        $this->assertStringContainsString('from=2026-12-01', $next);

        $second = $this->actingAs($anna)->get($next)->assertOk();
        $this->assertSame(['Rechnung 51', 'Rechnung 52', 'Rechnung 53', 'Rechnung 54', 'Rechnung 55'], $this->subjects($second));
    }

    public function test_search_matches_subject_sender_and_recipient_addresses(): void {
        $anna = $this->orgUser();
        [, $inbox] = $this->mailbox($anna);
        $this->message($inbox, ['subject' => 'Angebot Dachsanierung', 'from_address' => 'info@example.test', 'from_name' => null]);
        $this->message($inbox, ['subject' => 'Rückfrage', 'from_address' => 'bauleitung@musterbau.example.test', 'from_name' => 'Bauleitung']);
        $this->message($inbox, ['subject' => 'Weiterleitung', 'to_addresses' => [['address' => 'einkauf@lieferant.example.test', 'name' => 'Einkauf']]]);
        $this->message($inbox, ['subject' => 'Kopie', 'cc_addresses' => [['address' => 'buchhaltung@lieferant.example.test', 'name' => null]]]);
        $this->message($inbox, ['subject' => '100% Rabatt', 'to_addresses' => [['address' => 'alle@example.test', 'name' => null]]]);

        $this->assertSame(['Angebot Dachsanierung'], $this->subjects($this->page($anna, ['q' => 'DACHSANIERUNG'])));
        $this->assertSame(['Rückfrage'], $this->subjects($this->page($anna, ['q' => 'musterbau'])));
        $this->assertSame(['Weiterleitung'], $this->subjects($this->page($anna, ['q' => 'einkauf@'])));
        $this->assertSame(['Kopie'], $this->subjects($this->page($anna, ['q' => 'buchhaltung'])));
        // Platzhalter sind Text; Wörter aus dem JSON-Gerüst treffen nicht jede Zeile.
        $this->assertSame(['100% Rabatt'], $this->subjects($this->page($anna, ['q' => '100%'])));
        $this->assertSame([], $this->subjects($this->page($anna, ['q' => 'name'])));
        $this->page($anna, ['q' => 'gibt-es-nicht'])
            ->assertSee(__('mailclient.mailbox.empty.search_title'))
            ->assertSee(__('mailclient.mailbox.scope.search'));
    }

    public function test_period_shows_mails_in_range_and_unread_always(): void {
        $anna = $this->orgUser();
        [, $inbox] = $this->mailbox($anna);
        $this->message($inbox, ['subject' => 'Gelesen im Zeitraum', 'received_at' => '2026-12-05 09:00:00']);
        $this->message($inbox, ['subject' => 'Gelesen davor', 'received_at' => '2026-11-20 09:00:00']);
        $this->message($inbox, ['subject' => 'Ungelesen davor', 'received_at' => '2026-10-01 09:00:00', 'is_read' => false]);
        // 31.12. 23:30 Uhr in Berlin ist UTC noch derselbe Tag, 1.12. 00:30 Uhr Berlin ist UTC der 30.11.
        $this->message($inbox, ['subject' => 'Letzter Abend', 'received_at' => '2026-12-31 22:30:00']);
        $this->message($inbox, ['subject' => 'Erste Nacht', 'received_at' => '2026-11-30 23:30:00']);

        $subjects = $this->subjects($this->page($anna));
        sort($subjects);
        $this->assertSame(['Erste Nacht', 'Gelesen im Zeitraum', 'Letzter Abend', 'Ungelesen davor'], $subjects);
        $this->assertSame(['Ungelesen davor'], $this->subjects($this->page($anna, ['unread' => 1])));
    }

    public function test_flagged_filter_sorting_and_remotely_deleted_mails(): void {
        $anna = $this->orgUser();
        [, $inbox] = $this->mailbox($anna);
        $this->message($inbox, ['subject' => 'Beta', 'is_flagged' => true, 'received_at' => now()->subHours(2)]);
        $this->message($inbox, ['subject' => 'Alpha', 'received_at' => now()->subHours(1)]);
        $this->message($inbox, ['subject' => 'Gamma', 'received_at' => now()->subHours(3), 'remote_deleted_at' => now()]);

        $this->assertSame(['Alpha', 'Beta'], $this->subjects($this->page($anna)));
        $this->assertSame(['Beta'], $this->subjects($this->page($anna, ['flagged' => 1])));
        $this->assertSame(['Alpha', 'Beta'], $this->subjects($this->page($anna, ['sort' => 'subject', 'dir' => 'ASC'])));
        $ignored = $this->page($anna, ['sort' => 'snippet', 'dir' => 'asc']);
        $this->assertSame(['received', 'desc'], [$ignored->viewData('sort'), $ignored->viewData('dir')]);
    }

    public function test_folder_switch_and_unread_counters_per_folder(): void {
        $anna = $this->orgUser();
        [$account, $inbox] = $this->mailbox($anna);
        $archive = MailFolder::factory()->create(['mail_account_id' => $account->id, 'remote_id' => 'Archiv', 'name' => 'Archiv', 'path' => 'Archiv', 'role' => MailFolderRole::Archive]);
        $trash = MailFolder::factory()->create(['mail_account_id' => $account->id, 'remote_id' => 'Trash', 'name' => 'Trash', 'path' => 'Trash', 'role' => MailFolderRole::Trash]);
        $this->message($inbox, ['subject' => 'Im Eingang', 'is_read' => false]);
        $this->message($archive, ['subject' => 'Im Archiv', 'is_read' => false]);
        $this->message($trash, ['subject' => 'Gelöscht', 'is_read' => false]);

        $start = $this->page($anna);
        $this->assertTrue($start->viewData('folder')->is($inbox));
        $this->assertSame(['Im Eingang'], $this->subjects($start));
        // Papierkorb und Spam zählen nicht zur Summe des Kontos.
        $this->assertSame([(int) $account->id => 2], $start->viewData('unreadByAccount'));

        $switched = $this->page($anna, ['folder' => $archive->sqid])->assertOk();
        $this->assertSame(['Im Archiv'], $this->subjects($switched));
        $switched->assertSee(__('mailclient.mailbox.scope.unread', ['count' => 1]));
    }

    public function test_states_name_the_next_step(): void {
        $nobody = $this->orgUser();
        $this->page($nobody)->assertOk()->assertSee(__('mailclient.empty_title'));

        $anna = $this->orgUser();
        [$account] = $this->mailbox($anna, ['last_synced_at' => null]);
        $this->page($anna)->assertOk()
            ->assertSee(__('mailclient.mailbox.notice.first_sync'))
            ->assertSee(__('mailclient.mailbox.scope.never_synced'))
            ->assertSee(route('mailclient.sync', $account), false);

        $account->forceFill(['last_synced_at' => now()->subHour(), 'last_sync_error' => 'unavailable', 'consecutive_failures' => 2])->save();
        $this->page($anna)->assertOk()
            ->assertSee(__('mailclient.mailbox.notice.error', ['error' => __('mailclient.sync_error.unavailable')]))
            ->assertSee(__('mailclient.mailbox.action.retry'));

        $account->forceFill(['last_sync_error' => 'neuer_code'])->save();
        $this->page($anna)->assertOk()->assertSee(__('mailclient.mailbox.notice.error', ['error' => __('mailclient.sync_error.unknown')]));

        $account->forceFill(['status' => MailAccountStatus::AuthFailed, 'last_sync_error' => 'auth'])->save();
        $this->page($anna)->assertOk()
            ->assertSee(__('mailclient.mailbox.notice.auth_failed'))
            ->assertDontSee(route('mailclient.sync', $account), false);

        $account->forceFill(['status' => MailAccountStatus::Paused])->save();
        $this->page($anna)->assertOk()->assertSee(__('mailclient.mailbox.notice.paused'));
    }

    public function test_synced_scope_never_claims_the_whole_mailbox(): void {
        $anna = $this->orgUser();
        [, $inbox] = $this->mailbox($anna);
        $this->message($inbox, ['subject' => 'Älteste', 'received_at' => '2026-11-17 08:00:00']);
        $this->message($inbox, ['subject' => 'Neueste', 'received_at' => '2026-12-17 08:00:00']);

        $this->page($anna)->assertOk()
            ->assertSee(__('mailclient.mailbox.scope.synced_from', ['date' => '17.11.2026']))
            ->assertSee(__('mailclient.mailbox.scope.period'));
    }

    public function test_page_is_usable_on_small_screens_and_by_keyboard(): void {
        $anna = $this->orgUser();
        [, $inbox] = $this->mailbox($anna);
        $message = $this->message($inbox, ['subject' => 'Termin Baustelle', 'is_read' => false, 'is_flagged' => true, 'has_attachments' => true]);

        $this->page($anna)->assertOk()
            ->assertSee('href="' . route('mailclient.messages.show', $message) . '"', false)
            ->assertSee('aria-label="' . e(__('mailclient.mailbox.action.open', ['subject' => 'Termin Baustelle'])) . '"', false)
            ->assertSee('<span class="sr-only">' . __('mailclient.mailbox.state.unread') . '</span>', false)
            ->assertSee('<span class="sr-only">' . __('mailclient.mailbox.state.flagged') . '</span>', false)
            ->assertSee('<span class="sr-only">' . __('mailclient.mailbox.state.attachment') . '</span>', false)
            ->assertSee('focus-visible:outline-2', false)
            ->assertSee('md:hidden', false)
            ->assertDontSee('<x-', false);
    }
}
