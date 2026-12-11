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

use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Platform\UserBookmark;
use App\Services\Navigation\{NavigationDirectory, NavigationRegistry};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Bereichsseite (Phase 200/201): die Einträge eines Bereichs oder einer seiner
 * Gruppen, die der Nutzer sehen darf — dieselbe gefilterte Registry wie die
 * Sidebar, ohne Arbeitsbereich-Filter. Dazu zuletzt Besuchtes.
 */
class NavigationAreaController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly NavigationRegistry $registry,
        private readonly NavigationDirectory $directory,
    ) {}

    public function show(string $group): View {
        $user = $this->authUser();
        $sections = $this->registry->filterSidebar(
            $this->registry->sidebarBlueprint('duties.index'),
            $this->registry->hiddenNavKeys($user),
        );
        $area = $this->registry->area($sections, $group);
        abort_if($area === null, 404);

        $organization = $this->currentOrganizationOrNull();
        $section = $area['section'];
        /** @var list<array<string, mixed>> $groups */
        $groups = array_values(array_filter((array) ($section['groups'] ?? []), static fn (mixed $g): bool => is_array($g) && ($g['items'] ?? []) !== []));
        if ($groups === []) {
            // Bereich ohne Gruppen: seine Einträge bilden die eine Gruppe der Seite.
            $groups = [['key' => (string) $section['key'], 'label' => (string) $section['label'], 'icon' => $section['icon'] ?? null, 'items' => array_values((array) ($section['items'] ?? []))]];
        }
        foreach ($groups as $index => $entry) {
            $groups[$index]['items'] = $this->directory->decorate(array_values((array) $entry['items']), $user, $organization);
        }

        return view('me.area', [
            'section' => $section,
            'groups' => $groups,
            'current' => $area['group'] !== null ? (string) $area['group']['key'] : null,
            'bookmarks' => $user->bookmarks()->get(),
            'recent' => $this->directory->recentItems(),
        ]);
    }

    /** Setzt oder entfernt das Lesezeichen einer Seite (Knopf an der Kachel). */
    public function favorite(Request $request): JsonResponse {
        Gate::authorize('create', UserBookmark::class);
        /** @var array{route: string} $data */
        $data = $request->validate(['route' => ['required', 'string', 'max:190']]);
        $state = $this->directory->toggleBookmark($this->authUser(), $data['route']);
        abort_if($state === null, 422, __('scope.area.favorite_refused'));

        return response()->json(['favorite' => $state]);
    }
}
