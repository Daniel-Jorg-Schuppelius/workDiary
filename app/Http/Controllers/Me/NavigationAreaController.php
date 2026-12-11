<?php
/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NavigationAreaController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Me;

use App\Http\Controllers\Controller;
use App\Services\Navigation\NavigationRegistry;
use Illuminate\View\View;

/**
 * Bereichsseite einer Sidebar-Gruppe (Phase 200): zeigt die Einträge der Gruppe,
 * die der Nutzer sehen darf — dieselbe gefilterte Registry wie die Sidebar, ohne
 * Arbeitsbereich-Filter.
 */
class NavigationAreaController extends Controller {
    public function __construct(private readonly NavigationRegistry $registry) {}

    public function show(string $group): View {
        $sections = $this->registry->filterSidebar(
            $this->registry->sidebarBlueprint('duties.index'),
            $this->registry->hiddenNavKeys($this->authUser()),
        );
        $area = $this->registry->areaGroup($sections, $group);
        abort_if($area === null, 404);

        return view('me.area', [
            'section' => $area['section'],
            'group' => $area['group'],
            'siblings' => array_values((array) ($area['section']['groups'] ?? [])),
        ]);
    }
}
