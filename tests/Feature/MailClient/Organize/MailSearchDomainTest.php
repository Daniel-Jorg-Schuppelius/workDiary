<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSearchDomainTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Organize;

use App\Enums\MailClient\MailFolderRole;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailFolder, MailMessage, MailMessageHandling};
use App\Models\Platform\User;
use App\Modules\ModuleRegistry;
use App\Services\Licensing\ModuleExtensions;
use App\Services\MailClient\Search\MailMessageSearchDomain;
use App\Services\Search\Contracts\SearchDomain;
use App\Services\Search\Dto\SearchDomainFilters;
use App\Services\Search\GlobalSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-2088, Mail in der globalen Suche: eigene Treffergruppe nur über die
 * Mitgliedschaft, auch nicht für Admins; nur Betreff und Absender, ohne
 * Dubletten, Papierkorb und Spam; Entzug wirkt sofort; Token-Aufrufe (MCP)
 * erhalten die Gruppe nicht.
 */
final class MailSearchDomainTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        // Bis der Eintrag im Manifest steht, meldet der Test die Gruppe selbst an.
        $registry = app(ModuleRegistry::class);
        if (! in_array(MailMessageSearchDomain::class, $registry->extensions(SearchDomain::class), true)) {
            $registry->contribute(SearchDomain::class, MailMessageSearchDomain::class);
            app(ModuleExtensions::class)->flush();
        }
    }

    private function folder(MailAccount $account, MailFolderRole $role = MailFolderRole::Inbox): MailFolder {
        return MailFolder::factory()->create(['mail_account_id' => $account->id, 'role' => $role, 'name' => $role->value, 'path' => $role->value]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function message(MailFolder $folder, array $attributes = []): MailMessage {
        return MailMessage::factory()->create($attributes + ['mail_folder_id' => $folder->id, 'received_at' => now()->subHour()]);
    }

    /** @return list<string> Titel der Mail-Gruppe */
    private function mailHits(User $user, string $term): array {
        $this->actingAs($user);
        foreach (app(GlobalSearchService::class)->groups($user, $term, [], 10, withActivities: false) as $group) {
            if ($group['key'] === 'mail') {
                return array_map(static fn (array $item): string => (string) $item['title'], $group['items']);
            }
        }

        return [];
    }

    public function test_global_search_shows_only_member_mailboxes_even_for_admins(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $admin = $this->orgAdmin();
        $own = MailAccount::factory()->personalOf($anna)->create(['name' => 'Annas Postfach']);
        $inbox = $this->folder($own);
        $archive = $this->folder($own, MailFolderRole::Archive);
        $offer = $this->message($inbox, ['subject' => 'Angebot Werkstatt']);
        $this->message($archive, ['subject' => 'Angebot Werkstatt', 'stable_key' => $offer->stable_key]);
        $this->message($this->folder($own, MailFolderRole::Trash), ['subject' => 'Angebot verworfen']);
        $this->message($this->folder($own, MailFolderRole::Junk), ['subject' => 'Angebot Werbung']);
        // Nur im Text: die Suche liest keinen Volltext.
        $this->message($inbox, ['subject' => 'Rückfrage', 'snippet' => 'Ihr Angebot vom Montag']);
        $team = MailAccount::factory()->sharedBy($anna)->create(['name' => 'Team Vertrieb']);
        $this->message($this->folder($team), ['subject' => 'Angebot Team']);

        $hits = $this->mailHits($anna, 'Angebot');
        sort($hits);
        $this->assertSame(['Angebot Team', 'Angebot Werkstatt'], $hits);

        // Rolle und Organisationsrecht öffnen kein Postfach.
        $this->assertSame([], $this->mailHits($admin, 'Angebot'));
        $this->assertSame([], $this->mailHits($ben, 'Angebot'));
        $this->actingAs($admin)->getJson(route('api.internal.search', ['q' => 'Angebot']))->assertOk()->assertDontSee('Angebot Werkstatt');
        $this->actingAs($admin)->get(route('search.index', ['q' => 'Angebot']))->assertOk()->assertDontSee('Angebot Werkstatt')->assertDontSee('Angebot Team');

        // Mitglied im Team: sieht dessen Treffer, nach dem Entzug sofort nicht mehr.
        $this->actingAs($anna);
        $member = MailAccountMember::create(['mail_account_id' => $team->id, 'user_id' => $ben->id, 'can_read' => true]);
        $this->assertSame(['Angebot Team'], $this->mailHits($ben, 'Angebot'));
        $this->actingAs($ben)->getJson(route('api.internal.search', ['q' => 'Angebot']))->assertOk()->assertSee('Angebot Team');
        $member->delete();
        $this->assertSame([], $this->mailHits($ben, 'Angebot'));
        $this->actingAs($ben)->getJson(route('api.internal.search', ['q' => 'Angebot']))->assertOk()->assertDontSee('Angebot Team');
    }

    public function test_person_filter_means_assignee_and_customer_filter_finds_nothing(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $team = MailAccount::factory()->sharedBy($anna)->create();
        $inbox = $this->folder($team);
        $assigned = $this->message($inbox, ['subject' => 'Angebot zugewiesen']);
        $this->message($inbox, ['subject' => 'Angebot offen']);
        MailMessageHandling::factory()->create(['mail_account_id' => $team->id, 'stable_key' => $assigned->stable_key, 'assigned_user_id' => $ben->id]);
        $domain = app(MailMessageSearchDomain::class);

        $byPerson = $domain->search($anna, (int) $this->organization->id, 'Angebot', new SearchDomainFilters(person: (int) $ben->id), 10);
        $this->assertSame(['Angebot zugewiesen'], array_column($byPerson, 'title'));
        $this->assertStringContainsString(route('mailclient.messages.show', $assigned), $byPerson[0]['url']);
        $this->assertSame([], $domain->search($anna, (int) $this->organization->id, 'Angebot', new SearchDomainFilters(customer: 1), 10));
        // Andere Organisation im Kontext: keine Treffer.
        $this->assertSame([], $domain->search($anna, (int) $this->organization->id + 1000, 'Angebot', new SearchDomainFilters, 10));
    }

    public function test_token_callers_do_not_get_the_mail_group(): void {
        $anna = $this->orgUser();
        $domain = app(MailMessageSearchDomain::class);
        $this->assertTrue($domain->available($anna));

        $token = $anna->createToken('mcp', ['mcp:read'])->accessToken;
        $this->assertFalse($domain->available($anna->withAccessToken($token)));
    }
}
