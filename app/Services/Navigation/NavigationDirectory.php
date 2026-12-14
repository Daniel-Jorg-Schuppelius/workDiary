<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NavigationDirectory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Navigation;

use App\Models\Platform\{Organization, User, UserBookmark};
use App\Services\WorkQueue\WorkQueue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, Lang, Route};
use Illuminate\Support\Str;
use Throwable;

/**
 * Verzeichnisseiten der Navigation (Phase 201): Kurzbeschreibung, Lesezeichen,
 * zuletzt besuchte Seiten, offene Vorgänge je Eintrag und der Pfad der
 * aktuellen Seite. Liest die Navigation nur — Rechte und Module prüft die
 * Registry.
 */
final class NavigationDirectory {
    public const string SESSION_RECENT = 'nav.recent';

    public const int MAX_RECENT = 8;

    private const int COUNT_TTL = 60;

    /** @var array<string, array{route: string, label: string, icon: string, area: string, url: string, modal: bool}>|null */
    private ?array $pages = null;

    public function __construct(
        private readonly NavigationRegistry $registry,
        private readonly NavigationPages $navigationPages,
        private readonly WorkQueue $workQueue,
    ) {}

    /** Kurzbeschreibung eines Eintrags aus `lang/<sprache>/nav_hints.php` (Schlüssel = Routenname). */
    public function hint(string $route): ?string {
        $hints = Lang::get('nav_hints');
        $hint = is_array($hints) ? ($hints[$route] ?? null) : null;

        return is_string($hint) && $hint !== '' ? $hint : null;
    }

    /**
     * Seiten der Navigation, auf die ein Lesezeichen des Nutzers zeigt.
     *
     * @return array<string, int> Routenname → Lesezeichen
     */
    public function bookmarkedRoutes(User $user): array {
        $byPath = [];
        foreach ($this->pages() as $route => $page) {
            $byPath[self::path($page['url'])] ??= $route;
        }
        $routes = [];
        foreach ($user->bookmarks()->get(['id', 'url']) as $bookmark) {
            $route = $byPath[self::path((string) $bookmark->url)] ?? null;
            if ($route !== null) {
                $routes[$route] ??= (int) $bookmark->id;
            }
        }

        return $routes;
    }

    /**
     * Setzt für eine erreichbare Seite ein Lesezeichen oder entfernt es;
     * `null`, wenn der Nutzer die Seite nicht erreicht.
     */
    public function toggleBookmark(User $user, string $route): ?bool {
        $existing = $this->bookmarkedRoutes($user)[$route] ?? null;
        if ($existing !== null) {
            $user->bookmarks()->whereKey($existing)->delete();

            return false;
        }
        $page = $this->pages()[$route] ?? null;
        if ($page === null) {
            return null;
        }
        UserBookmark::create([
            'user_id' => $user->id,
            'label' => $page['label'],
            'url' => self::path($page['url']),
            'icon' => $page['icon'],
            'sort_order' => (int) $user->bookmarks()->max('sort_order') + 1,
        ]);

        return true;
    }

    /** Merkt die aktuelle Seite für „Zuletzt besucht“ (je Sitzung). */
    public function remember(?string $route): void {
        if ($route === null || $route === '' || ! request()->hasSession()) {
            return;
        }
        $recent = $this->recentRoutes();
        if (($recent[0] ?? null) === $route) {
            return;
        }
        session()->put(self::SESSION_RECENT, array_slice([$route, ...array_values(array_diff($recent, [$route]))], 0, self::MAX_RECENT));
    }

    /** @return list<array<string, mixed>> zuletzt besuchte Seiten ohne die aktuelle */
    public function recentItems(?string $except = null): array {
        return $this->itemsFor(array_values(array_diff($this->recentRoutes(), [$except])));
    }

    /**
     * Offene Vorgänge des Arbeitsvorrats je Routenname ihrer Bearbeitungsfläche.
     *
     * @return array<string, int>
     */
    public function workCounts(User $user, Organization $organization): array {
        $key = implode(':', ['nav-work-counts', 1, (int) $user->id, (int) $organization->id]);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            /** @var array<string, int> $cached */
            return $cached;
        }

        $byPath = [];
        try {
            foreach ($this->workQueue->itemsFor($user, $organization) as $item) {
                $path = $item->url !== null ? (string) parse_url($item->url, PHP_URL_PATH) : '';
                if ($path !== '') {
                    $byPath[$path] = ($byPath[$path] ?? 0) + max(1, $item->count);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        $counts = [];
        $routes = Route::getRoutes();
        foreach ($byPath as $path => $count) {
            try {
                $name = $routes->match(Request::create($path))->getName();
            } catch (Throwable) {
                continue;
            }
            if (is_string($name) && $name !== '') {
                $counts[$name] = ($counts[$name] ?? 0) + $count;
            }
        }
        Cache::put($key, $counts, self::COUNT_TTL);

        return $counts;
    }

    /**
     * Ergänzt Einträge um Kurzbeschreibung, Lesezeichen und offene Vorgänge.
     * Ein eigener Zähler des Eintrags bleibt stehen; Plugin-Einträge bringen ihre
     * Kurzbeschreibung als `hint` mit.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function decorate(array $items, User $user, ?Organization $organization): array {
        $bookmarked = $this->bookmarkedRoutes($user);
        $counts = $organization !== null ? $this->workCounts($user, $organization) : [];

        return array_map(function (array $item) use ($bookmarked, $counts): array {
            $route = (string) ($item['route'] ?? '');
            $item['hint'] = $this->hint($route) ?? ($item['hint'] ?? null);
            $item['favorite'] = isset($bookmarked[$route]);
            if ((int) ($item['badge'] ?? 0) === 0 && $counts !== []) {
                /** @var list<string> $patterns */
                $patterns = $item['matches'] ?? [$route];
                $open = 0;
                foreach ($counts as $name => $count) {
                    if (Str::is($patterns, $name)) {
                        $open += $count;
                    }
                }
                $item['badge'] = $open;
            }

            return $item;
        }, $items);
    }

    /**
     * Pfad der aktuellen Seite: Bereich und Gruppe mit ihren Übersichten, dazu
     * der Routenname des aktiven Eintrags.
     *
     * @return array{route: string|null, crumbs: list<array{label: string, url: string|null}>}
     */
    public function trail(): array {
        $sections = $this->registry->build(false, 'duties.index')['sidebarSections'];
        $areaKey = request()->routeIs('nav.area') ? (string) request()->route('group') : null;

        foreach ($sections as $section) {
            /** @var list<array<string, mixed>> $groups */
            $groups = is_array($section['groups'] ?? null) ? $section['groups'] : [];
            foreach ([['label' => null, 'key' => null, 'items' => $section['items'] ?? []], ...$groups] as $group) {
                $active = array_find((array) ($group['items'] ?? []), static fn (mixed $it): bool => is_array($it) && ! empty($it['active']));
                $onArea = $areaKey !== null && $areaKey === (string) ($group['key'] ?? '');
                if ($active === null && ! $onArea && ! ($areaKey !== null && $group['key'] === null && $areaKey === (string) ($section['key'] ?? ''))) {
                    continue;
                }
                $crumbs = [];
                if ($areaKey !== (string) ($section['key'] ?? '')) {
                    $crumbs[] = ['label' => (string) ($section['label'] ?? ''), 'url' => $this->sectionUrl($section)];
                }
                if ($group['key'] !== null && ! $onArea && ! empty($group['label'])) {
                    $crumbs[] = ['label' => (string) $group['label'], 'url' => route('nav.area', (string) $group['key'])];
                }

                return ['route' => is_array($active) ? (string) ($active['route'] ?? '') : null, 'crumbs' => $crumbs];
            }
        }

        return ['route' => null, 'crumbs' => []];
    }

    /** @param  array<string, mixed>  $section */
    private function sectionUrl(array $section): ?string {
        if (isset($section['link']) && ! isset($section['landing'])) {
            return null;
        }
        if (isset($section['landing']) && $this->registry->mayAccessRoute((string) $section['landing'])) {
            return route((string) $section['landing']);
        }

        return route('nav.area', (string) ($section['key'] ?? ''));
    }

    /** Site-relativer Pfad samt Abfrage — Lesezeichen stehen mit oder ohne Host in der Tabelle. */
    private static function path(string $url): string {
        $path = '/' . ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $query = (string) parse_url($url, PHP_URL_QUERY);

        return $query === '' ? $path : $path . '?' . $query;
    }

    /** @return list<string> */
    private function recentRoutes(): array {
        $stored = request()->hasSession() ? session(self::SESSION_RECENT, []) : [];

        return is_array($stored) ? array_values(array_filter($stored, 'is_string')) : [];
    }

    /**
     * @param  list<string>  $routes
     * @return list<array<string, mixed>>
     */
    private function itemsFor(array $routes): array {
        $pages = $this->pages();
        $items = [];
        foreach ($routes as $route) {
            if (isset($pages[$route])) {
                $items[] = ['route' => $route, 'label' => $pages[$route]['label'], 'icon' => $pages[$route]['icon'], 'modal' => $pages[$route]['modal'], 'area' => $pages[$route]['area']];
            }
        }

        return $items;
    }

    /** @return array<string, array{route: string, label: string, icon: string, area: string, url: string, modal: bool}> */
    private function pages(): array {
        return $this->pages ??= array_column($this->navigationPages->forCurrentUser(), null, 'route');
    }
}
