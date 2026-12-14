<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SettingsHubTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Models\Platform\{Organization, User, UserBookmark};
use App\Services\Navigation\SettingsDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Einstellungsseite: Gruppen mit Farbe und Beschreibung, keine Restgruppe,
 * Lesezeichen auf Einstellungen oben.
 */
class SettingsHubTest extends TestCase {
    use RefreshDatabase;

    private function admin(): User {
        return User::factory()->admin()->create(['organization_id' => Organization::factory()->create()->id]);
    }

    public function test_every_entry_of_the_system_menu_has_a_group(): void {
        $root = dirname(__DIR__, 3);
        $registry = (string) file_get_contents($root . '/app/Services/Navigation/NavigationRegistry.php');
        $menus = strstr((string) strstr($registry, 'private function headerMenus('), 'private function userNavItems(', true);
        preg_match_all("/\['route' => '((?!legacy\.)[^']+)'/", (string) $menus, $matches);
        $this->assertGreaterThan(80, count($matches[1]));

        $directory = (string) file_get_contents($root . '/app/Services/Navigation/SettingsDirectory.php');
        $blueprint = (string) strstr($directory, 'private function blueprint(');
        foreach (array_unique($matches[1]) as $route) {
            $this->assertSame(1, substr_count($blueprint, "'{$route}'"), $route . ' steht nicht in genau einer Gruppe der Einstellungsseite.');
        }
    }

    public function test_groups_carry_label_hint_and_a_known_tone(): void {
        $admin = $this->admin();
        $this->actingAs($admin);
        $css = (string) file_get_contents(resource_path('css/layout.css'));

        $groups = app(SettingsDirectory::class)->groups($admin);
        $this->assertNotSame([], $groups);
        $this->assertNotContains('more', array_column($groups, 'key'));
        foreach ($groups as $group) {
            $this->assertStringContainsString('.nav-tone-' . $group['tone'] . ' {', $css);
            foreach (['de', 'en', 'es', 'fr', 'it'] as $locale) {
                foreach (['label', 'hint'] as $part) {
                    $this->assertTrue(Lang::has("scope.settings.groups.{$group['key']}.{$part}", $locale, false), "{$locale}: {$group['key']}.{$part}");
                }
            }
        }
        $this->assertSame(count($groups), count(array_unique(array_column($groups, 'tone'))), 'Jede Gruppe hat ihre eigene Farbe.');
    }

    public function test_bookmarked_settings_are_listed_on_top(): void {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('settings.hub'))->assertOk()->assertDontSee('data-nav-quick', false);

        UserBookmark::create(['user_id' => $admin->id, 'label' => 'Branding', 'url' => route('admin.branding.edit', [], false), 'sort_order' => 1]);
        UserBookmark::create(['user_id' => $admin->id, 'label' => 'Kunden', 'url' => route('customers.index', [], false), 'sort_order' => 2]);

        $html = (string) $this->get(route('settings.hub'))->assertOk()->getContent();
        $quick = (string) strstr((string) strstr($html, 'data-nav-quick'), 'data-nav-group', true);
        $this->assertStringContainsString(route('admin.branding.edit'), $quick);
        $this->assertStringNotContainsString(route('customers.index'), $quick);
    }
}
