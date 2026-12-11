<?php

namespace Tests\Feature\Navigation;

use App\Dashboard\Widgets\OnboardingWidget;
use App\Models\Platform\{Organization, User};
use App\Services\Dashboard\DashboardService;
use App\Services\Navigation\{NavigationPages, NavigationRegistry, SettingsDirectory};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Kurze Sidebar, Bereichsseiten und Einstellungsseite (Phase 200).
 */
class ShortSidebarTest extends TestCase {
    use RefreshDatabase;

    private function admin(): User {
        return User::factory()->admin()->create(['organization_id' => Organization::factory()->create()->id]);
    }

    /** @return list<array<string, mixed>> */
    private function items(int $count, string $prefix = 'page'): array {
        return array_map(static fn(int $i): array => ['route' => $prefix . $i, 'label' => 'L' . $i, 'icon' => 'circle', 'modal' => false], range(1, $count));
    }

    public function test_long_section_with_landing_becomes_a_link_and_short_one_stays(): void {
        $this->actingAs($this->admin());
        $registry = app(NavigationRegistry::class);

        $sections = $registry->presentSidebar([
            ['key' => 'reports', 'label' => 'Auswertungen', 'landing' => 'reports.index', 'groups' => [
                ['key' => 'a', 'label' => 'A', 'items' => $this->items(NavigationRegistry::SIDEBAR_COLLAPSE_FROM)],
            ]],
            ['key' => 'short', 'label' => 'Kurz', 'landing' => 'reports.index', 'items' => $this->items(3)],
            ['key' => 'single', 'label' => 'Archiv', 'items' => [['route' => 'archive.index', 'label' => 'Archiv-Übersicht', 'icon' => 'inventory_2', 'modal' => false, 'active' => true]]],
        ]);

        $this->assertSame('reports.index', $sections[0]['link']['route']);
        $this->assertArrayNotHasKey('link', $sections[1]);
        $this->assertSame('archive.index', $sections[2]['link']['route']);
        $this->assertTrue($sections[2]['link']['active']);
    }

    public function test_long_section_with_areas_marks_groups_and_the_active_one(): void {
        $this->actingAs($this->admin());
        $items = $this->items(NavigationRegistry::SIDEBAR_COLLAPSE_FROM, 'b');
        $items[2]['active'] = true;

        $sections = app(NavigationRegistry::class)->presentSidebar([
            ['key' => 'sales', 'label' => 'Vertrieb', 'areas' => true, 'groups' => [
                ['key' => 'one', 'label' => 'Eins', 'items' => $this->items(2, 'a')],
                ['key' => 'two', 'label' => 'Zwei', 'items' => $items],
            ]],
            ['key' => 'few', 'label' => 'Wenig', 'areas' => true, 'groups' => [
                ['key' => 'three', 'label' => 'Drei', 'items' => $this->items(2, 'c')],
            ]],
        ]);

        $this->assertTrue($sections[0]['groups'][0]['area']);
        $this->assertFalse($sections[0]['groups'][0]['active']);
        $this->assertTrue($sections[0]['groups'][1]['active']);
        $this->assertArrayNotHasKey('area', $sections[1]['groups'][0]);
    }

    public function test_sidebar_links_to_area_pages_and_header_to_the_settings_page(): void {
        $html = (string) $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->getContent();
        $sidebar = substr($html, (int) strpos($html, '<aside id="app-sidebar"'), (int) strpos($html, '</aside>') - (int) strpos($html, '<aside id="app-sidebar"'));
        $header = substr($html, (int) strpos($html, '<header id="app-header"'), (int) strpos($html, '</header>') - (int) strpos($html, '<header id="app-header"'));

        $this->assertStringContainsString(route('nav.area', 'sales-crm'), $sidebar);
        $this->assertStringContainsString(route('reports.index'), $sidebar);
        $this->assertStringNotContainsString(route('customers.index') . '"', $sidebar);
        $this->assertStringNotContainsString(route('reports.my-month'), $sidebar);

        $this->assertStringContainsString(route('settings.hub'), $header);
        $this->assertStringNotContainsString(route('admin.branding.edit'), $header);
        $this->assertStringContainsString('data-global-search-open', $header);
        $this->assertSame(1, substr_count($header, 'data-bell-tabs'));
    }

    public function test_active_group_shows_its_entries_in_the_sidebar(): void {
        $html = (string) $this->actingAs($this->admin())->get(route('customers.index'))->assertOk()->getContent();
        $sidebar = substr($html, (int) strpos($html, '<aside id="app-sidebar"'), (int) strpos($html, '</aside>') - (int) strpos($html, '<aside id="app-sidebar"'));

        $this->assertStringContainsString(route('customers.index') . '"', $sidebar);
        $this->assertStringContainsString(route('leads.index') . '"', $sidebar);
        $this->assertStringNotContainsString(route('products.index') . '"', $sidebar);
    }

    public function test_area_page_lists_the_group_and_rejects_unknown_or_hidden_groups(): void {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('nav.area', 'sales-crm'))
            ->assertOk()
            ->assertSee(route('customers.index'), false)
            ->assertSee(route('nav.area', 'sales-billing'), false)
            // Die übrigen Gruppen des Bereichs stehen darunter, das Suchfeld filtert alle.
            ->assertSee(route('finance.dunning.index'), false)
            ->assertSee('data-nav-filter', false)
            ->assertSee('data-nav-group="sales-billing"', false);

        $this->get(route('nav.area', 'gibt-es-nicht'))->assertNotFound();
        // Jede Gruppe und jeder Bereich hat eine Übersicht (Phase 201), auch ohne Link in der Sidebar.
        $this->get(route('nav.area', 'work-capture'))->assertOk();
        $this->get(route('nav.area', 'plan'))->assertOk()->assertSee(route('duty-plans.index'), false);

        $admin->setPreference(NavigationRegistry::PREFERENCE_HIDDEN, [NavigationRegistry::KEY_GROUP . 'sales-crm']);
        $admin->save();
        $this->get(route('nav.area', 'sales-crm'))->assertNotFound();
    }

    public function test_settings_page_shows_groups_by_right(): void {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('settings.hub'))
            ->assertOk()
            ->assertSee(route('admin.branding.edit'), false)
            ->assertSee(route('holidays.index'), false)
            ->assertSee('data-nav-filter', false);

        $user = User::factory()->user()->create(['organization_id' => $admin->organization_id]);
        $response = $this->actingAs($user)->get(route('settings.hub'));
        $response->assertOk()->assertDontSee(route('admin.branding.edit'), false);
    }

    public function test_master_data_is_offered_at_the_list_that_uses_it(): void {
        $admin = $this->admin();
        $this->actingAs($admin);
        $directory = app(SettingsDirectory::class);

        $related = array_column($directory->relatedTo('diary.index', $admin), 'route');
        $this->assertContains('admin.entry-types.index', $related);
        $this->assertSame([], $directory->relatedTo('dashboard', $admin));
        $this->assertSame([], $directory->relatedTo(null, $admin));

        foreach (SettingsDirectory::RELATED as $setting => $lists) {
            $this->assertTrue(Route::has($setting), $setting);
            foreach ($lists as $list) {
                $this->assertTrue(Route::has($list), $list);
            }
        }

        $this->get(route('diary.index'))->assertOk()->assertSee(route('admin.entry-types.index'), false);
    }

    public function test_focus_without_its_anchor_section_is_not_offered(): void {
        $this->actingAs($this->admin());
        $registry = app(NavigationRegistry::class);
        $work = [['key' => 'work', 'label' => 'Tagesgeschäft', 'items' => $this->items(2)]];

        $this->assertContains('service', $registry->emptyFocuses($work));
        $this->assertNotContains('time', $registry->emptyFocuses($work));
        $this->assertNotContains('service', $registry->emptyFocuses([...$work, ['key' => 'servicedesk', 'label' => 'Service Desk', 'items' => $this->items(2, 's')]]));
    }

    public function test_command_palette_knows_create_actions_and_the_settings_page(): void {
        $this->actingAs($this->admin());
        $pages = collect(app(NavigationPages::class)->forCurrentUser())->keyBy('route');

        $this->assertTrue($pages->has('settings.hub'));
        $this->assertTrue($pages->has('diary.create'));
        $this->assertTrue($pages['diary.create']['modal']);
        $this->assertSame(__('scope.create.entry', ['name' => __('Auftrag')]), $pages['diary.create']['label']);
    }

    public function test_onboarding_tile_disappears_once_required_steps_are_done(): void {
        $admin = $this->admin();
        $service = $this->mock(DashboardService::class);
        $service->shouldReceive('onboarding')->andReturn(
            ['checklist' => ['all_required_done' => false, 'steps' => []], 'widget_dismissed_at' => null],
            ['checklist' => ['all_required_done' => true, 'steps' => []], 'widget_dismissed_at' => null],
        );
        $widget = new OnboardingWidget($service);

        $this->assertTrue($widget->availableFor($admin));
        $this->assertFalse($widget->availableFor($admin));
    }

    public function test_date_range_picker_shows_only_on_pages_that_read_the_range(): void {
        $admin = $this->admin();
        $picker = 'action="' . route('ui.date-range.shift') . '"';

        $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertSee($picker, false);
        $this->actingAs($admin)->get(route('settings.hub'))->assertOk()->assertDontSee($picker, false);
    }
}
