<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : UserMenuTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Models\Platform\{Organization, User};
use App\Services\Navigation\{NavigationPages, NavigationRegistry};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Benutzermenü der Kopfzeile in Gruppen (Konto, Meine Arbeit, Sicherheit,
 * Seiten & Wünsche, Darstellung).
 */
class UserMenuTest extends TestCase {
    use RefreshDatabase;

    private function admin(): User {
        return User::factory()->admin()->create(['organization_id' => Organization::factory()->create()->id]);
    }

    public function test_every_entry_names_a_translated_group_and_an_icon(): void {
        $this->actingAs($this->admin());

        foreach ([false, true] as $legacy) {
            $items = app(NavigationRegistry::class)->build($legacy, 'dashboard')['userNavItems'];
            $this->assertNotSame([], $items);
            foreach ($items as $item) {
                $this->assertArrayNotHasKey('children', $item);
                $this->assertNotEmpty($item['icon'] ?? null, (string) $item['route']);
                foreach (['de', 'en', 'es', 'fr', 'it'] as $locale) {
                    $this->assertTrue(Lang::has('scope.user_menu.' . $item['group'], $locale, false), $item['group'] . '/' . $locale);
                }
            }
        }
    }

    public function test_header_shows_the_groups_in_order(): void {
        $this->actingAs($this->admin())->get(route('nav.area', 'plan'))
            ->assertOk()
            ->assertSeeInOrder([
                __('scope.user_menu.account'),
                __('Profil bearbeiten'),
                __('scope.user_menu.personal'),
                __('Kalender-Abo'),
                __('scope.user_menu.security'),
                __('Zwei-Faktor-Authentifizierung'),
                __('scope.user_menu.pages'),
                __('Lesezeichen'),
                __('scope.user_menu.display'),
                __('Abmelden'),
            ]);
    }

    public function test_command_palette_names_the_group_of_an_entry(): void {
        $this->actingAs($this->admin());
        $pages = collect(app(NavigationPages::class)->forCurrentUser())->keyBy('route');

        $this->assertSame(__('Benutzermenü') . ' › ' . __('scope.user_menu.security'), $pages['account.2fa.show']['area']);
        $this->assertSame(__('Benutzermenü') . ' › ' . __('scope.user_menu.account'), $pages['account.profile.edit']['area']);
    }
}
