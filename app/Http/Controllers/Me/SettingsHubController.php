<?php
/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SettingsHubController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Me;

use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Services\Navigation\{NavigationDirectory, SettingsDirectory};
use Illuminate\View\View;

/**
 * Einstellungsseite (Phase 200): ein Ort für Verwaltung, Stammdaten und System.
 * Zeigt nur, was Plan und Recht dem Nutzer öffnen; ohne Eintrag 403.
 */
class SettingsHubController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly SettingsDirectory $directory,
        private readonly NavigationDirectory $navigation,
    ) {}

    public function index(): View {
        $user = $this->authUser();
        $groups = $this->directory->groups($user);
        abort_if($groups === [], 403);

        $organization = $this->currentOrganizationOrNull();
        $bookmarked = [];
        foreach ($groups as $index => $group) {
            $items = $this->navigation->decorate($group['items'], $user, $organization);
            $groups[$index]['items'] = $items;
            foreach ($items as $item) {
                if ($item['favorite']) {
                    $bookmarked[] = ['tone' => $group['tone'], 'context' => $group['label'], 'item' => $item];
                }
            }
        }

        return view('me.settings-hub', ['groups' => $groups, 'bookmarked' => $bookmarked]);
    }
}
