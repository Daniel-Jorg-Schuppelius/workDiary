<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DisplayDensityTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\UI;

use App\Enums\User\DisplayDensity;
use App\Models\Platform\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Darstellungsdichte (Feature 081, MVP-2080): Wahl im Profil, Klasse am
 * Layout vor dem ersten Zeichnen, „normal“ unverändert. Die Wirkung im
 * Browser prüft `tests/e2e/display-density.spec.ts`.
 */
final class DisplayDensityTest extends TestCase {
    use RefreshDatabase;

    public function test_normal_is_the_default_and_renders_no_class(): void {
        $user = User::factory()->admin()->create();

        $this->assertSame(DisplayDensity::Normal, DisplayDensity::of($user));
        $html = (string) $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('density-compact', $html);
    }

    public function test_compact_is_saved_in_the_profile_and_set_on_the_body(): void {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->put(route('account.profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'preferences' => ['density' => 'compact'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(DisplayDensity::Compact, DisplayDensity::of($user->refresh()));
        $html = (string) $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<body class="[^"]*\bdensity-compact\b[^"]*"/', $html);

        // Ein Speichern ohne das Feld (ältere Formularfassung) lässt die Wahl stehen.
        $this->actingAs($user)->put(route('account.profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'preferences' => ['date_format' => 'Y-m-d'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(DisplayDensity::Compact, DisplayDensity::of($user->refresh()));

        $this->actingAs($user)->put(route('account.profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'preferences' => ['density' => 'normal'],
        ])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('density-compact', (string) $this->actingAs($user->refresh())->get(route('dashboard'))->getContent());
    }

    public function test_unknown_density_is_rejected(): void {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->put(route('account.profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'preferences' => ['density' => 'winzig'],
        ])->assertSessionHasErrors('preferences.density');
    }

    public function test_profile_dialog_offers_the_density(): void {
        $user = User::factory()->admin()->create(['preferences' => ['density' => 'compact']]);

        $this->actingAs($user)->get(route('account.profile.edit'))
            ->assertOk()
            ->assertSee(__('user.density.label'))
            ->assertSee('<option value="compact" selected>' . e(__('user.density.compact')) . '</option>', false);
    }

    public function test_density_only_changes_values_of_the_uniform_table_rule(): void {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        // Die Tabellenregel bleibt eine Regel; ohne Klasse gelten die bisherigen Werte.
        $this->assertMatchesRegularExpression('/\.table:not\(\.week-table\) :where\(th, td\):not\(\[colspan\]\) \{[^}]*height: var\(--wd-table-row-h, 2\.75rem\);[^}]*padding-block: var\(--wd-table-cell-py, 0\.375rem\);/s', $css);
        $this->assertMatchesRegularExpression('/\.density-compact \{[^}]*--wd-table-row-h: 2\.25rem;[^}]*--wd-table-cell-py: 0\.25rem;/s', $css);
        $this->assertStringContainsString('.density-compact .wd-card.p-4', $css);
    }
}
