<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NavigationDirectoryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Models\Platform\{Organization, User, UserBookmark};
use App\Services\Navigation\NavigationDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Verzeichnisseiten der Navigation (Phase 201): Kurzbeschreibung, Lesezeichen,
 * zuletzt Besuchtes, offene Vorgänge, Pfad der Seite, Leerzustand.
 */
class NavigationDirectoryTest extends TestCase {
    use RefreshDatabase;

    private function admin(): User {
        return User::factory()->admin()->create(['organization_id' => Organization::factory()->create()->id]);
    }

    public function test_area_page_shows_the_hint_of_an_entry(): void {
        $this->actingAs($this->admin())->get(route('nav.area', 'sales-crm'))
            ->assertOk()
            ->assertSee((string) app(NavigationDirectory::class)->hint('customers.index'));
        $this->assertNull(app(NavigationDirectory::class)->hint('gibt.es.nicht'));
    }

    public function test_tile_button_sets_and_removes_a_bookmark_for_a_reachable_page(): void {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->postJson(route('me.navigation.favorite'), ['route' => 'customers.index'])->assertOk()->assertJson(['favorite' => true]);
        $bookmark = $admin->bookmarks()->sole();
        $this->assertSame(route('customers.index', [], false), $bookmark->url);
        $this->assertSame(['customers.index'], array_keys(app(NavigationDirectory::class)->bookmarkedRoutes($admin)));

        $this->get(route('nav.area', 'sales-crm'))->assertOk()->assertSee('aria-pressed="true"', false);

        $this->postJson(route('me.navigation.favorite'), ['route' => 'customers.index'])->assertOk()->assertJson(['favorite' => false]);
        $this->assertSame(0, $admin->bookmarks()->count());
    }

    public function test_a_bookmark_with_host_counts_for_its_page(): void {
        $admin = $this->admin();
        UserBookmark::create(['user_id' => $admin->id, 'label' => 'Kunden', 'url' => route('customers.index'), 'sort_order' => 1]);

        // Die Seite markiert das Lesezeichen als gesetzt.
        $this->actingAs($admin)->get(route('nav.area', 'sales-crm'))->assertOk()->assertSee('aria-pressed="true"', false);
    }

    public function test_tile_button_refuses_unknown_and_unreachable_pages(): void {
        $admin = $this->admin();
        $user = User::factory()->user()->create(['organization_id' => $admin->organization_id]);

        $this->actingAs($user)->postJson(route('me.navigation.favorite'), ['route' => 'gibt.es.nicht'])->assertStatus(422);
        $this->postJson(route('me.navigation.favorite'), ['route' => 'admin.branding.edit'])->assertStatus(422);
        $this->assertSame(0, $user->bookmarks()->count());
    }

    public function test_visited_pages_appear_as_recent(): void {
        $this->actingAs($this->admin());
        $this->get(route('customers.index'))->assertOk();

        $recent = $this->get(route('nav.area', 'sales-billing'))->assertOk()->viewData('recent');
        $this->assertSame(['customers.index'], array_column($recent, 'route'));
    }

    public function test_open_work_items_count_on_the_entry_of_their_surface(): void {
        $admin = $this->admin();
        $this->actingAs($admin);
        Cache::put(implode(':', ['nav-work-counts', 1, $admin->id, $admin->organization_id]), ['customers.show' => 3, 'projects.index' => 2], 60);

        $items = app(NavigationDirectory::class)->decorate([
            ['route' => 'customers.index', 'label' => 'Kunden', 'matches' => ['customers.*']],
            ['route' => 'suppliers.index', 'label' => 'Lieferanten'],
            ['route' => 'billing.feed', 'label' => 'Belegfluss', 'badge' => 7, 'matches' => ['projects.*']],
        ], $admin, $admin->organization);

        $this->assertSame(3, $items[0]['badge']);
        $this->assertSame(0, $items[1]['badge']);
        // Der eigene Zähler des Eintrags bleibt.
        $this->assertSame(7, $items[2]['badge']);
    }

    public function test_header_shows_the_path_with_links_to_the_overviews(): void {
        $this->actingAs($this->admin());

        $html = (string) $this->get(route('customers.index'))->assertOk()->getContent();
        $header = substr($html, (int) strpos($html, '<header id="app-header"'), 6000);
        $this->assertStringContainsString(route('nav.area', 'sales'), $header);
        $this->assertStringContainsString(route('nav.area', 'sales-crm'), $header);
    }

    public function test_section_page_lists_all_groups_of_the_section(): void {
        $this->actingAs($this->admin())->get(route('nav.area', 'sales'))
            ->assertOk()
            ->assertSee('data-nav-group="sales-crm"', false)
            ->assertSee('data-nav-group="sales-billing"', false)
            ->assertSee(route('customers.index'), false);
    }

    public function test_empty_list_offers_a_place_for_the_next_step(): void {
        $this->actingAs($this->admin())->get(route('customers.index'))
            ->assertOk()
            ->assertSee('data-empty-next', false);
    }
}
