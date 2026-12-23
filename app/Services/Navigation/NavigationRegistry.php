<?php
/*
 * Created on   : Wed Jul 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NavigationRegistry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Navigation;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\User\Permission;
use App\Legacy\LegacyBridge;
use App\Models\Platform\User;
use App\Modules\ModuleRegistry;
use App\Plugins\Contracts\NavigationContributor;
use App\Plugins\PluginManager;
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\Navigation\Contracts\NavigationCondition;
use App\Support\{OrganizationContext, Tz};
use Illuminate\Support\Facades\{Auth, Cache, Gate, Route};

/**
 * Zentrale, adressierbare Navigations-Registry: einzige Quelle aller
 * Menüstrukturen (Sidebar, Haupt-/Verwaltungs-/Systemmenü, Schnellerstellung,
 * Benutzermenü). Jeder Eintrag trägt einen stabilen Schlüssel für die
 * Per-User-Menüanpassung und den Funktionskatalog. Sichtbarkeit: Modul-Gating +
 * Rechte über {@see NavGate}, dann Per-User-Ausblendungen (nur Darstellung, D13);
 * die Struktur hält {@see \Tests\Feature\Navigation\NavigationGoldenTest} fest.
 * Konzept: Feature 081 (WorkDiary-Architecture).
 */
class NavigationRegistry {
    /** Präfixe der stabilen Ausblende-Schlüssel (MVP-374). */
    public const string KEY_SECTION = 'section:';
    public const string KEY_GROUP = 'group:';
    public const string KEY_ITEM = 'item:';
    public const string KEY_CREATE = 'create:';

    /** Preference-Key der Per-User-Ausblendungen (users.preferences). */
    public const string PREFERENCE_HIDDEN = 'nav_hidden';

    /** Request-Memo für {@see localLedgerVisible()}. */
    private ?bool $localLedgerVisible = null;

    private ?int $overdueDocumentCount = null;

    /**
     * Sekunden, die Navigations-Badges je Org gecacht werden (Vollscan
     * 2026-08-23, A7): die Layout-Baseline lag bei ~15 ungecachten Queries
     * je Seitenaufruf. Ein Badge darf eine Minute hinterherlaufen.
     */
    public const int BADGE_TTL = 60;

    /** Ab so vielen Einträgen fällt ein Bereich in der Sidebar zusammen (Phase 200). */
    public const int SIDEBAR_COLLAPSE_FROM = 9;

    /** Menü je Nutzer (perf-13); Rechte-, Modul- und Ausblende-Änderungen wechseln den Schlüssel sofort. */
    public const int MENU_TTL = 60;

    public function __construct(
        private readonly FeatureFlagResolver $features,
        private readonly NavGate $gate,
        private readonly NavFocusService $focus,
        private readonly ModuleRegistry $modules,
    ) {}

    /**
     * Baut alle Menüstrukturen für den aktuellen Nutzer/Request.
     *
     *
     * @param  ?string  $focusKey  Aktiver Arbeitsbereich (Feature 082, MVP-377);
     *                             `null` = kein Fokusfilter (heutiges Verhalten,
     *                             Golden-Snapshot). Der Fokus greift NUR im neuen
     *                             Modus und ausschließlich als letzter, rein
     *                             kosmetischer Filterschritt (D13).
     * @return array{
     *     mainNavItems: list<array<string, mixed>>,
     *     manageNavItems: list<array<string, mixed>>,
     *     adminNavItems: list<array<string, mixed>>,
     *     userNavItems: list<array<string, mixed>>,
     *     sidebarSections: list<array<string, mixed>>,
     *     createGroups: list<array<string, mixed>>,
     *     pluginPanelItems: list<array<string, mixed>>,
     *     pluginPanelRoutes: list<string>,
     * }
     */
    public function build(bool $isLegacyMode, string $indexRoute, ?string $focusKey = null): array {
        $user = Auth::user();
        if (! $user instanceof User) {
            return [
                'mainNavItems' => [],
                'manageNavItems' => [],
                'adminNavItems' => [],
                'userNavItems' => [],
                'sidebarSections' => [],
                'createGroups' => [],
                'pluginPanelItems' => [],
                'pluginPanelRoutes' => [],
            ];
        }

        // Der Aufbau kostete jede Seite ≈ 200 ms und zwölf Abfragen (Leistungsanalyse
        // 2026-11-02, perf-13); er hängt nur an Nutzer, Organisation, Rechten, Modulen,
        // Fokus, Sprache und den Ausblendungen — alles im Schlüssel. Die aktive
        // Markierung ist das Einzige, was je Seite wechselt.
        $data = Cache::remember(
            $this->menuCacheKey($user, $isLegacyMode, $indexRoute, $focusKey),
            self::MENU_TTL,
            fn (): array => $this->buildUncached($user, $isLegacyMode, $indexRoute, $focusKey),
        );
        if (! $isLegacyMode) {
            $data['sidebarSections'] = $this->presentSidebar($this->markActiveItem($data['sidebarSections']));
        }

        return $data;
    }

    /**
     * Einträge der Einstellungsseite (frühere Kopfmenüs „Verwaltung“ und „System“)
     * ohne Arbeitsbereich-Filter, nach Plan und Recht gefiltert.
     *
     * @return array{manage: list<array<string, mixed>>, admin: list<array<string, mixed>>, pluginPanels: list<array<string, mixed>>, pluginPanelRoutes: list<string>}
     */
    public function settingsNav(User $user): array {
        return Cache::remember(
            $this->menuCacheKey($user, false, 'settings', null),
            self::MENU_TTL,
            function () use ($user): array {
                [$admin, $manage, $panels, $panelRoutes] = $this->headerMenus($user, false);
                $allowed = fn(array $it): bool => $this->gate->allows(isset($it['route']) ? (string) $it['route'] : null);

                return [
                    'manage' => array_values(array_filter($manage, $allowed)),
                    'admin' => array_values(array_filter($admin, $allowed)),
                    'pluginPanels' => array_values(array_filter($panels, $allowed)),
                    'pluginPanelRoutes' => $panelRoutes,
                ];
            },
        );
    }

    /**
     * Cache-Schlüssel des Menüs: Rechteversion (Team-Cache), Modulstand und die
     * Stempel aus Ausblendungen (je Nutzer) und Plugin-Zuständen (global).
     */
    public function menuCacheKey(User $user, bool $isLegacyMode, string $indexRoute, ?string $focusKey): string {
        // Die Rechteprüfung der Anfrage hat die Version schon gelesen.
        // Gebunden in AppServiceProvider::boot(): das Singleton ist der Registrar je Team.
        $permissionVersion = app(\Spatie\Permission\PermissionRegistrar::class)->version();

        return implode(':', [
            'nav-menu', 4, (int) $user->id, (int) (OrganizationContext::currentId() ?? 0), $isLegacyMode ? 'legacy' : 'new',
            $indexRoute, $focusKey ?? '-', app()->getLocale(), $permissionVersion,
            substr((string) \CommonToolkit\Helper\Data\CryptoHelper::hash(\CommonToolkit\Helper\Data\JsonHelper::encode($this->features->all())), 0, 16),
            self::stamp('user:' . $user->id), self::stamp('global'),
        ]);
    }

    /** Ausblendungen eines Nutzers haben sich geändert (NavigationCustomizationController). */
    public static function bumpUserStamp(User $user): void {
        self::bump('user:' . $user->id);
    }

    /** Plugin-Zustände haben sich geändert (PluginSetting/PluginState). */
    public static function bumpGlobalStamp(): void {
        self::bump('global');
    }

    private static function stamp(string $scope): int {
        return (int) Cache::memo()->get('nav-menu:stamp:' . $scope, 0);
    }

    private static function bump(string $scope): void {
        Cache::memo()->forever('nav-menu:stamp:' . $scope, self::stamp($scope) + 1);
    }

    /**
     * @return array{
     *     mainNavItems: list<array<string, mixed>>,
     *     manageNavItems: list<array<string, mixed>>,
     *     adminNavItems: list<array<string, mixed>>,
     *     userNavItems: list<array<string, mixed>>,
     *     sidebarSections: list<array<string, mixed>>,
     *     createGroups: list<array<string, mixed>>,
     *     pluginPanelItems: list<array<string, mixed>>,
     *     pluginPanelRoutes: list<string>,
     * }
     */
    private function buildUncached(User $user, bool $isLegacyMode, string $indexRoute, ?string $focusKey): array {

        $hidden = $isLegacyMode ? [] : $this->hiddenNavKeys($user);
        // Arbeitsbereich-Filter nur im neuen Modus; `null` lässt alles unberührt.
        $focusKeep = (! $isLegacyMode && $focusKey !== null) ? $this->focus->keepKeys($focusKey) : null;
        $focusManage = (! $isLegacyMode && $focusKey !== null) ? $this->focus->manageKeep($focusKey) : null;
        $focusCreate = (! $isLegacyMode && $focusKey !== null) ? $this->focus->createKeep($focusKey) : null;

        $sidebar = $isLegacyMode ? [] : $this->filterSidebar($this->sidebarBlueprint($indexRoute), $hidden);
        // Kompakte Bereiche (Feature 165): ein Fokus, dem Modul oder Recht alle
        // Ziele nehmen, darf die Sidebar nicht leeren — dann gilt die volle
        // Ansicht, und der Umschalter bietet den Bereich nicht an.
        $emptyFocuses = $isLegacyMode ? [] : $this->emptyFocuses($sidebar);
        if ($focusKey !== null && in_array($focusKey, $emptyFocuses, true)) {
            $focusKeep = null;
            $focusManage = null;
            $focusCreate = null;
        }

        [$adminNavItems, $manageNavItems, $pluginPanelItems, $pluginPanelRoutes] = $this->headerMenus($user, $isLegacyMode);

        $mainNavItems = array_values(array_filter(
            $this->mainNavItems($user, $isLegacyMode, $indexRoute),
            fn(array $it): bool => $this->gate->allows(isset($it['route']) ? (string) $it['route'] : null)
        ));
        $manageNavItems = array_values(array_filter(
            $manageNavItems,
            fn(array $it): bool => $this->gate->allows(isset($it['route']) ? (string) $it['route'] : null)
        ));
        // Arbeitsbereich-Filter: Verwaltungsmenü auf die Fokus-Routen einschränken; null = unverändert.
        if ($focusManage !== null) {
            $manageNavItems = array_values(array_filter(
                $manageNavItems,
                static fn(array $it): bool => \in_array((string) ($it['route'] ?? ''), $focusManage, true)
            ));
        }
        // Systemmenü einheitlich über NavGate (Plan UND Recht).
        $adminNavItems = array_values(array_filter(
            $adminNavItems,
            fn(array $it): bool => $this->gate->allows(isset($it['route']) ? (string) $it['route'] : null)
        ));
        $pluginPanelItems = array_values(array_filter(
            $pluginPanelItems,
            fn(array $it): bool => $this->gate->allows(isset($it['route']) ? (string) $it['route'] : null)
        ));

        return [
            'mainNavItems' => $mainNavItems,
            'manageNavItems' => $manageNavItems,
            'adminNavItems' => $adminNavItems,
            'userNavItems' => $this->userNavItems($isLegacyMode),
            'sidebarSections' => $isLegacyMode ? [] : $this->applyFocus($sidebar, $focusKeep),
            'createGroups' => $isLegacyMode ? [] : $this->applyFocusCreateGroups($this->filterCreateGroups($this->createGroupsBlueprint(), $hidden), $focusKeep, $focusCreate),
            'pluginPanelItems' => $pluginPanelItems,
            'pluginPanelRoutes' => $pluginPanelRoutes,
            'emptyFocuses' => $emptyFocuses,
        ];
    }

    /**
     * Fokus-Schlüssel mit Positivliste, die auf der bereits modul-, rechte- und
     * ausblende-gefilterten Sidebar kein einziges Ziel mehr treffen (Feature 165)
     * oder deren namensgebender Bereich dem Nutzer fehlt (Phase 200).
     *
     * @param  list<array<string, mixed>>  $sidebar
     * @return list<string>
     */
    public function emptyFocuses(array $sidebar): array {
        $empty = [];
        foreach (array_keys($this->focus->all()) as $key) {
            $keep = $this->focus->keepKeys((string) $key);
            $anchor = $this->focus->anchor((string) $key);
            if ($keep !== null && ($this->applyFocus($sidebar, $keep) === [] || ($anchor !== null && $this->applyFocus($sidebar, [$anchor]) === []))) {
                $empty[] = (string) $key;
            }
        }

        return $empty;
    }

    /**
     * Bereinigte Per-User-Ausblendungen (nur Schlüssel, die die Registry kennt
     * bzw. kennen kann — unbekannte Einträge werden ignoriert, damit entfernte
     * Menüpunkte nach Updates keine Karteileichen erzeugen).
     *
     * @return list<string>
     */
    public function hiddenNavKeys(User $user): array {
        $stored = $user->getPreference(self::PREFERENCE_HIDDEN, []);
        if (! is_array($stored)) {
            return [];
        }

        $prefixes = [self::KEY_SECTION, self::KEY_GROUP, self::KEY_ITEM, self::KEY_CREATE];

        return array_values(array_filter(
            array_map(static fn($v): string => (string) $v, $stored),
            static function (string $key) use ($prefixes): bool {
                foreach ($prefixes as $prefix) {
                    if (str_starts_with($key, $prefix) && strlen($key) > strlen($prefix)) {
                        return true;
                    }
                }

                return false;
            }
        ));
    }

    /**
     * Alle Navigations-Schlüssel, die der aktuelle Nutzer sehen DARF —
     * Modul-/Plan-Gating und Rechte an, Per-User-Ausblendungen bewusst aus
     * (Ausgeblendetes bleibt wählbar, sonst könnte man es nie zurückholen).
     *
     * Gemeinsame Whitelist der Menüanpassung (Feature 081) und der eigenen
     * Arbeitsbereiche (Feature 082 Phase 2): Beide dürfen exakt dasselbe
     * anbieten, sonst wäre eine der beiden Oberflächen ein Rechteleck.
     *
     * @return list<string>
     */
    public function selectableKeys(): array {
        $keys = [];
        foreach ($this->filterSidebar($this->sidebarBlueprint('duties.index'), []) as $section) {
            $keys[] = self::KEY_SECTION . (string) $section['key'];
            foreach ((array) ($section['items'] ?? []) as $item) {
                if (\is_array($item)) {
                    $keys[] = self::KEY_ITEM . (string) $item['route'];
                }
            }
            foreach ((array) ($section['groups'] ?? []) as $group) {
                if (! \is_array($group)) {
                    continue;
                }
                $keys[] = self::KEY_GROUP . (string) $group['key'];
                foreach ((array) ($group['items'] ?? []) as $item) {
                    if (\is_array($item)) {
                        $keys[] = self::KEY_ITEM . (string) $item['route'];
                    }
                }
            }
        }
        // Schnellerstellung nur je Gruppe: Die Menüanpassung speichert alles
        // Wählbare, das nicht angehakt ist, als ausgeblendet — einzelne
        // Aktionen (`create:<route>`, Feature 165) gehören nur dem Fokus.
        foreach ($this->filterCreateGroups($this->createGroupsBlueprint(), []) as $group) {
            $keys[] = self::KEY_CREATE . (string) ($group['key'] ?? '');
        }

        return array_values(array_unique($keys));
    }

    /** Rechte-Ebene einer Route (NavGate::mayAccess) — für den Funktionskatalog. */
    public function mayAccessRoute(string $route): bool {
        return $this->gate->mayAccess($route);
    }

    /**
     * Entfernt null-Einträge (bedingt eingeblendete Items) aus einer Item-Liste
     * und reindiziert. Kapselt `array_values(array_filter())` mit einem
     * array-Parameter, damit die Reindizierung auch statisch als notwendig gilt.
     *
     * @param  list<array<string, mixed>|null>  $items
     * @return list<array<string, mixed>>
     */
    private function compactItems(array $items): array {
        return array_values(array_filter($items));
    }

    /**
     * Sektions-Schlüssel → Modul (hartes Sidebar-Gating auf Sektionsebene) — aus den Manifesten (MVP-861).
     *
     * @return array<string, string>
     */
    public function moduleBySectionKey(): array {
        return $this->modules->navigationMaps()['sections'];
    }

    /**
     * Item-Route → Modul (feines Sidebar-Gating einzelner Einträge) — aus den Manifesten (MVP-861).
     *
     * @return array<string, string>
     */
    public function moduleByItemRoute(): array {
        return $this->modules->navigationMaps()['items'];
    }

    /**
     * Untergruppen-Schlüssel → Modul.
     *
     * @return array<string, string>
     */
    public function moduleByGroupKey(): array {
        return $this->modules->navigationMaps()['groups'];
    }

    /**
     * Sidebar-Sektionen VOR Modul-/Ausblende-Filter (Rechte-Checks inline wie
     * bisher). Öffentlich, weil der Funktionskatalog (MVP-375) die vollständige
     * Struktur inklusive modul-deaktivierter Bereiche benötigt.
     *
     * @return list<array<string, mixed>>
     */
    public function sidebarBlueprint(string $indexRoute): array {
        /** @var User|null $user */
        $user = Auth::user();
        $isGlobalAdmin = $user instanceof User && $user->isAdmin();

        // Einstieg „Wissen" (MVP-820): trägt die Fachlisten als Typansichten,
        // erscheint aber nur, wenn die Person überhaupt einen Inhaltstyp sieht.
        $knowledgeHubAvailable = $user instanceof User && $this->condition('knowledge.hub', $user, $user->organization);
        $documentsAvailable = $this->features->isEnabled('module.documents')
            && Gate::allows('viewAny', \App\Models\Document\Document::class);

        $sidebarSections = [];
        $sidebarSections[] = [
            'key' => 'work',
            'label' => __('Tagesgeschäft'),
            'collapsible' => true,
            'groups' => [
                [
                    'key' => 'work-capture',
                    'label' => __('Erfassung'),
                    'icon' => 'edit_note',
                    'items' => $this->compactItems([
                        // „Heute" ist seit MVP-015 auch der Tagesabschluss (day-close.* für Fremdtage/Admin via ?user=).
                        ['route' => 'today.show', 'label' => __('Heute'), 'icon' => 'today', 'modal' => false, 'matches' => ['today.show', 'day-close.*']],
                        // Zentraler Arbeitsvorrat (Feature 179): offene Vorgänge aller Module an einer Stelle.
                        ['route' => 'work-queue.index', 'label' => __('work-queue.title'), 'icon' => 'task_alt', 'modal' => false, 'matches' => ['work-queue.*']],
                        ['route' => $indexRoute, 'label' => __('Arbeitsliste'), 'icon' => 'list_alt', 'modal' => false, 'matches' => [$indexRoute, 'diary.*']],
                        ['route' => 'week.index', 'label' => __('Wochenansicht'), 'icon' => 'calendar_view_week', 'modal' => false, 'matches' => ['week.index']],
                        // Kalender (Bereitschaft, Notdienst, Auftragsbuch): hing seit dem Kimai-Umbau an keinem Menü.
                        ['route' => 'calendar.index', 'label' => __('Kalender'), 'icon' => 'calendar_month', 'modal' => false, 'matches' => ['calendar.index', 'calendar.appointments.*', 'calendar.shares.*']],
                        ['route' => 'kanban.index', 'label' => __('Kanban'), 'icon' => 'view_kanban', 'modal' => false, 'matches' => ['kanban.index']],
                        // Leistungsplan je Kunde und Periode (Feature 199): im Menü für den ganzen Plan; die eigenen Zellen erreicht jede Person über „Meine Perioden“.
                        Gate::allows('viewAll', \App\Models\ServicePlan\CustomerServiceWaiver::class)
                            ? ['route' => 'service-plan.index', 'label' => __('service_plan.title'), 'icon' => 'calendar_view_month', 'modal' => false, 'matches' => ['service-plan.*']]
                            : null,
                        // Phase 206: Routinen/Stapel (Features 210, 212) — Routinen ohne Projekt; der Stapel „Zu vergeben“ nur mit Schalter der Organisation.
                        Gate::allows(Permission::OrderRoutinesManage->value)
                            ? ['route' => 'diary.routines.index', 'label' => __('order_routines.title'), 'icon' => 'event_repeat', 'modal' => false, 'matches' => ['diary.routines.*']]
                            : null,
                        $user instanceof User && $this->condition('diary.order-stack', $user, $user->organization)
                            ? ['route' => 'diary.stack.index', 'label' => __('order_stack.title'), 'icon' => 'move_to_inbox', 'modal' => false, 'matches' => ['diary.stack.*']]
                            : null,
                        // Kundenfristen aus Regelsätzen (Feature 197): Übersicht aller Fristen; Kundenmodul ist Kern, sichtbar mit Leserecht.
                        Gate::allows('viewAny', \App\Models\Customer\CustomerDeadline::class)
                            ? ['route' => 'customer-deadlines.index', 'label' => __('customer_deadline.title'), 'icon' => 'event_upcoming', 'modal' => false, 'matches' => ['customer-deadlines.*']]
                            : null,
                        // Agile Übersicht (Feature 064): org-weiter Einstieg; Board/Backlog sind projektgebunden.
                        Gate::allows(Permission::AgileReportView->value)
                            ? ['route' => 'agile.reports.overview', 'label' => __('Agile Übersicht'), 'icon' => 'sprint', 'modal' => false, 'matches' => ['agile.*']]
                            : null,
                        ['route' => 'attendance.index', 'label' => __('Stempeluhr'), 'icon' => 'punch_clock', 'modal' => false, 'matches' => ['attendance.*']],
                        // Feature 154: zentrale Notizen, auch ohne geöffnete Akte.
                        ['route' => 'communication-notes.index', 'label' => __('communication.title.notes'), 'icon' => 'sticky_note_2', 'modal' => false, 'matches' => ['communication-notes.*']],
                        // Mailclient (Feature 209): eigene und freigegebene Postfächer.
                        Gate::allows(Permission::MailClientUse->value)
                            ? ['route' => 'mailclient.index', 'label' => __('mailclient.title'), 'icon' => 'mail', 'modal' => false, 'matches' => ['mailclient.*']]
                            : null,
                        // Adressbuch (MVP-2086): persönliche und gemeinsame Kontakte, auch ohne Mailclient.
                        Gate::allows('viewAny', \App\Models\Contacts\AddressBookContact::class)
                            ? ['route' => 'address-book.index', 'label' => __('address_book.title'), 'icon' => 'contacts', 'modal' => false, 'matches' => ['address-book.*']]
                            : null,
                        // Genehmigungs-Eingang (Kernmodul „Freigaben“): Gegenstände aus Service Desk, Vertragsverhandlungen und Investitionsanträgen.
                        Gate::allows(Permission::ServiceRequestApprove->value)
                            ? ['route' => 'approvals.index', 'label' => __('Genehmigungen'), 'icon' => 'approval', 'modal' => false, 'matches' => ['approvals.*']]
                            : null,
                    ]),
                ],
                [
                    'key' => 'work-knowledge',
                    'label' => __('Wissen & Doku'),
                    'icon' => 'menu_book',
                    // Ein Einstieg statt fünf Punkten (MVP-820): Wissenszentrale,
                    // Wissensbasis, Sammlungen, Ideenkarten und Dokumente standen
                    // gleichrangig nebeneinander und zeigten teils denselben
                    // Bestand. Die Fachlisten hängen jetzt als Typansichten an
                    // der Leiste `<x-knowledge-tabs>`, die Sammlungen sind der
                    // Verwaltungsmodus des Einstiegs. Sicherheitsereignisse sind
                    // in den Arbeitsschutz gezogen — ein Meldewesen ist keine
                    // Wissensordnung.
                    'items' => $this->compactItems([
                        $knowledgeHubAvailable
                            ? [
                                'route' => 'knowledge-hub.index',
                                'label' => __('collections.hub.title'),
                                'icon' => 'hub',
                                'modal' => false,
                                'matches' => ['knowledge-hub.*', 'collections.*', 'knowledge.*', 'ideas.*', 'documents.*', 'knowledge-imports.*', 'references.*'],
                            ]
                            : null,
                        // Fällt der Einstieg mangels sichtbarer Inhaltstypen weg,
                        // bleiben die Dokumente über ihren eigenen Punkt erreichbar.
                        ! $knowledgeHubAvailable && $documentsAvailable
                            ? ['route' => 'documents.index', 'label' => __('document.title.index'), 'icon' => 'folder_open', 'modal' => false, 'matches' => ['documents.*']]
                            : null,
                        // Formulare bleiben eigenständig: ein ausgefülltes Formular
                        // ist ein Nachweis am Vorgang, kein Wissensinhalt.
                        $this->features->isEnabled('module.forms') && Gate::allows('viewAny', \App\Models\Form\FormSubmission::class)
                            ? ['route' => 'form-submissions.index', 'label' => __('form.title.submissions'), 'icon' => 'edit_note', 'modal' => false, 'matches' => ['form-submissions.*']]
                            : null,
                    ]),
                ],
            ],
        ];
        $sidebarSections[] = [
            'key' => 'plan',
            'label' => __('Planung'),
            'collapsible' => true,
            'items' => $this->compactItems([
                // Dienstpläne + Verfügbarkeit/Wunschdienste per Tab zusammengelegt → ein Eintrag.
                ['route' => 'duty-plans.index', 'label' => __('Dienstpläne'), 'icon' => 'event_available', 'modal' => false, 'matches' => ['duty-plans.*', 'schedule.availability.*']],
                // Schichtplan + Schichttausch ebenso.
                ['route' => 'schedule.index', 'label' => __('Schichtplan'), 'icon' => 'schedule', 'modal' => false, 'matches' => ['schedule.index', 'schedule.api.*', 'schedule.shifts.*', 'schedule.types.*', 'schedule.import.*', 'schedule.suggest', 'schedule.exchanges.*']],
                ['route' => 'timesheets.index', 'label' => __('Stundenzettel'), 'icon' => 'description', 'modal' => false, 'matches' => ['timesheets.*', 'projects.timesheets.*']],
                ['route' => 'flex.index', 'label' => __('Arbeitszeitkonto'), 'icon' => 'hourglass_top', 'modal' => false, 'matches' => ['flex.*']],
                // MVP-526: konfigurierbare Zusatz-Zeitkonten.
                ['route' => 'time-accounts.index', 'label' => __('Zeitkonten'), 'icon' => 'account_balance', 'modal' => false, 'matches' => ['time-accounts.*']],
                // MVP-524: Anwesenheits-Board — nur bei aktiviertem Org-Opt-in.
                (bool) data_get(
                    app()->bound('currentOrganization') && app('currentOrganization') instanceof \App\Models\Platform\Organization
                        ? app('currentOrganization')->settings
                        : null,
                    'presence.board_enabled',
                    false,
                )
                    ? ['route' => 'presence.board', 'label' => __('Aktuelle Belegung'), 'icon' => 'meeting_room', 'modal' => false, 'matches' => ['presence.board']]
                    : null,
                ['route' => 'tours.index', 'label' => __('Touren'), 'icon' => 'route', 'modal' => false, 'matches' => ['tours.index', 'tours.map', 'tours.create', 'tours.show', 'tours.edit']],
                // Leitstelle (Feature 029): Dispatch-Board + Karte.
                Gate::allows(Permission::DispatchViewAny->value)
                    ? ['route' => 'dispatch.board', 'label' => __('Leitstelle'), 'icon' => 'dashboard', 'modal' => false, 'matches' => ['dispatch.board', 'dispatch.calendar', 'dispatch.map', 'dispatch.day-plan', 'dispatch.suggestions']]
                    : null,
                // Feature 089: Rundgänge mit Kontrollpunkt-Nachweis.
                Gate::allows(Permission::DispatchViewAny->value)
                    ? ['route' => 'patrols.index', 'label' => __('Rundgänge'), 'icon' => 'route', 'modal' => false, 'matches' => ['patrols.*']]
                    : null,
                // Feature 087: Portal-Terminanfragen entscheiden.
                Gate::allows(Permission::DispatchViewAny->value)
                    ? ['route' => 'appointments.index', 'label' => __('Terminanfragen'), 'icon' => 'event_available', 'modal' => false, 'matches' => ['appointments.*']]
                    : null,
            ]),
        ];
        $sidebarSections[] = [
            'key' => 'travel-expenses',
            'label' => __('Reisen & Spesen'),
            'collapsible' => true,
            'items' => [
                ['route' => 'travel-logs.index', 'label' => __('Fahrtenbuch'), 'icon' => 'directions_car', 'modal' => false, 'matches' => ['travel-logs.*']],
                ['route' => 'expenses.index', 'label' => __('Spesen'), 'icon' => 'receipt_long', 'modal' => false, 'matches' => ['expenses.*']],
                ['route' => 'per-diem-trips.index', 'label' => __('Verpflegungspauschalen'), 'icon' => 'restaurant_menu', 'modal' => false, 'matches' => ['per-diem-trips.*']],
                ...($isGlobalAdmin ? [
                    ['route' => 'expense-approvals.inbox', 'label' => __('Spesen-Genehmigung'), 'icon' => 'fact_check', 'modal' => false, 'matches' => ['expense-approvals.*']],
                ] : []),
            ],
        ];
        $sidebarSections[] = [
            'key' => 'fleet',
            'label' => __('Fuhrpark'),
            'collapsible' => true,
            'items' => [
                ...(Gate::allows('viewAny', \App\Models\Asset\Asset::class) ? [
                    ['route' => 'assets.index', 'label' => __('Objekte & Assets'), 'icon' => 'precision_manufacturing', 'modal' => false, 'matches' => ['assets.*']],
                    // Feature 092: Transponder/Karten/Codes als verwalteter Bestand.
                    ['route' => 'access-media.index', 'label' => __('Zutrittsmedien'), 'icon' => 'key', 'modal' => false, 'matches' => ['access-media.*']],
                ] : []),
                ['route' => 'vehicles.index', 'label' => __('Fahrzeuge'), 'icon' => 'directions_car', 'modal' => false, 'matches' => ['vehicles.*']],
                ['route' => 'energy-logs.index', 'label' => __('Tank & Ladelog'), 'icon' => 'local_gas_station', 'modal' => false, 'matches' => ['energy-logs.*']],
            ],
        ];
        $sidebarSections[] = [
            'key' => 'facility',
            'label' => __('Liegenschaften'),
            'collapsible' => true,
            'items' => [
                ['route' => 'sites.index', 'label' => __('Standorte'), 'icon' => 'location_on', 'modal' => false, 'matches' => ['sites.*']],
                ['route' => 'buildings.index', 'label' => __('Gebäude'), 'icon' => 'apartment', 'modal' => false, 'matches' => ['buildings.*']],
                ['route' => 'floors.index', 'label' => __('Geschosse'), 'icon' => 'layers', 'modal' => false, 'matches' => ['floors.*']],
                ['route' => 'rooms.index', 'label' => __('Räume'), 'icon' => 'meeting_room', 'modal' => false, 'matches' => ['rooms.*']],
            ],
        ];
        $sidebarSections[] = [
            'key' => 'servicedesk',
            'label' => __('Service Desk'),
            'collapsible' => true,
            'items' => $this->compactItems([
                Gate::allows(Permission::ServiceTicketView->value)
                    ? ['route' => 'service-tickets.index', 'label' => __('Tickets'), 'icon' => 'confirmation_number', 'modal' => false, 'matches' => ['service-tickets.*']]
                    : null,
                Gate::allows(Permission::ServiceTicketView->value)
                    ? ['route' => 'helpdesk.board.index', 'label' => __('Queue-Board'), 'icon' => 'view_kanban', 'modal' => false, 'matches' => ['helpdesk.board.*']]
                    : null,
                Gate::allows(Permission::HelpdeskQueueManage->value)
                    ? ['route' => 'helpdesk.queues.index', 'label' => __('Queues'), 'icon' => 'inbox', 'modal' => false, 'matches' => ['helpdesk.queues.*']]
                    : null,
                Gate::allows(Permission::HelpdeskQueueManage->value)
                    ? ['route' => 'helpdesk.routing.index', 'label' => __('Ticket-Routing'), 'icon' => 'alt_route', 'modal' => false, 'matches' => ['helpdesk.routing.*']]
                    : null,
                Gate::allows('viewAny', \App\Models\Procurement\RequestItem::class)
                    ? ['route' => 'servicedesk.catalog.index', 'label' => __('Servicekatalog'), 'icon' => 'storefront', 'modal' => false, 'matches' => ['servicedesk.catalog.*']]
                    : null,
                Gate::allows(Permission::ServiceCatalogRequest->value)
                    ? ['route' => 'servicedesk.order.index', 'label' => __('helpdesk.order.title'), 'icon' => 'shopping_cart', 'modal' => false, 'matches' => ['servicedesk.order.*']]
                    : null,
                Gate::allows('viewAny', \App\Models\ServiceTicket\Problem::class)
                    ? ['route' => 'servicedesk.problems.index', 'label' => __('Probleme'), 'icon' => 'troubleshoot', 'modal' => false, 'matches' => ['servicedesk.problems.*']]
                    : null,
                Gate::allows('viewAny', \App\Models\ServiceTicket\Change::class)
                    ? ['route' => 'servicedesk.changes.index', 'label' => __('Changes'), 'icon' => 'published_with_changes', 'modal' => false, 'matches' => ['servicedesk.changes.*', 'servicedesk.change-templates.*']]
                    : null,
                Gate::allows(Permission::SlaContractView->value)
                    ? ['route' => 'sla-contracts.index', 'label' => __('SLA-Verträge'), 'icon' => 'handshake', 'modal' => false, 'matches' => ['sla-contracts.*']]
                    : null,
                Gate::allows(Permission::SlaViewAny->value)
                    ? ['route' => 'helpdesk.reports.index', 'label' => __('Helpdesk-Bericht'), 'icon' => 'monitoring', 'modal' => false, 'matches' => ['helpdesk.reports.*']]
                    : null,
            ]),
        ];
        $sidebarSections[] = [
            'key' => 'location',
            'label' => __('Standorterfassung'),
            'collapsible' => true,
            'items' => [
                ['route' => 'geofences.index', 'label' => __('Geofences'), 'icon' => 'pin_drop', 'modal' => false, 'matches' => ['geofences.*']],
                ['route' => 'location.review.index', 'label' => __('Standort-Vorschläge'), 'icon' => 'where_to_vote', 'modal' => false, 'matches' => ['location.review.*']],
                ['route' => 'location.devices.index', 'label' => __('Meine Geräte'), 'icon' => 'smartphone', 'modal' => false, 'matches' => ['location.devices.*']],
            ],
        ];
        $sidebarSections[] = [
            'key' => 'sales',
            'label' => __('Vertrieb & Abrechnung'),
            'collapsible' => true,
            'areas' => true,
            'groups' => [
                [
                    'key' => 'sales-crm',
                    'label' => __('Vertrieb'),
                    'icon' => 'badge',
                    'items' => [
                        ['route' => 'customers.index', 'label' => __('Kunden'), 'icon' => 'badge', 'modal' => false, 'matches' => ['customers.*']],
                        // Feature 091: Interessenten vor dem Kundenstatus.
                        ['route' => 'leads.index', 'label' => __('Leads'), 'icon' => 'person_search', 'modal' => false, 'matches' => ['leads.*']],
                        // Feature 200: Aufnahmeakten der Leads je Stufe.
                        ['route' => 'leads.intakes.index', 'label' => __('lead_intake.index_title'), 'icon' => 'assignment_ind', 'modal' => false, 'matches' => ['leads.intakes.index']],
                        // Feature 090: NPS und freie Umfragen.
                        ['route' => 'surveys.index', 'label' => __('Umfragen'), 'icon' => 'reviews', 'modal' => false, 'matches' => ['surveys.*']],
                        // Feature 119: Rundschreiben sitzen beim Kundenstamm, nicht im Marketing.
                        ['route' => 'circulars.index', 'label' => __('circular.title'), 'icon' => 'campaign', 'modal' => false, 'matches' => ['circulars.*']],
                        ['route' => 'suppliers.index', 'label' => __('Lieferanten'), 'icon' => 'local_shipping', 'modal' => false, 'matches' => ['suppliers.*']],
                        ['route' => 'projects.index', 'label' => __('Projekte'), 'icon' => 'folder_special', 'modal' => false, 'matches' => ['projects.*']],
                        ['route' => 'events.index', 'label' => __('Veranstaltungen'), 'icon' => 'event', 'modal' => false, 'matches' => ['events.*']],
                        ['route' => 'tenders.index', 'label' => __('Ausschreibungen'), 'icon' => 'gavel', 'modal' => false, 'matches' => ['tenders.*']],
                        ['route' => 'tender-radar.index', 'label' => __('Bekanntmachungs-Radar'), 'icon' => 'radar', 'modal' => false, 'matches' => ['tender-radar.*']],
                        ['route' => 'tenders.cockpit', 'label' => __('Vergabe-Cockpit'), 'icon' => 'query_stats', 'modal' => false, 'matches' => ['tenders.cockpit']],
                        // Ein Eintrag für die gesamte Personalgewinnung — Stellen/Bewerbungen
                        // laufen auf der Seite selbst über Tabs (recruiting._tabs).
                        ['route' => 'recruiting.requisitions.index', 'label' => __('Personalgewinnung'), 'icon' => 'person_search', 'modal' => false, 'matches' => ['recruiting.*']],
                    ],
                ],
                [
                    'key' => 'sales-inventory',
                    'label' => __('Artikel & Lager'),
                    'icon' => 'warehouse',
                    'items' => [
                        ['route' => 'products.index', 'label' => __('products.title.index'), 'icon' => 'category', 'modal' => false, 'matches' => ['products.*']],
                        ['route' => 'articles.index', 'label' => __('article.title'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['articles.*']],
                        ['route' => 'warehouses.index', 'label' => __('inventory.title'), 'icon' => 'warehouse', 'modal' => false, 'matches' => ['warehouses.*', 'inventory.*']],
                        ['route' => 'serials.index', 'label' => __('inventory.serial.title'), 'icon' => 'tag', 'modal' => false, 'matches' => ['serials.*']],
                        ['route' => 'inventory.scan', 'label' => __('inventory.scan.title'), 'icon' => 'qr_code_scanner', 'modal' => false, 'matches' => ['inventory.scan*']],
                        ['route' => 'inventory.lots', 'label' => __('inventory.lot.title'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['inventory.lots*']],
                        ['route' => 'inventory.label-templates.index', 'label' => __('inventory.label_template.title'), 'icon' => 'label', 'modal' => false, 'matches' => ['inventory.label-templates.*']],
                    ],
                ],
                [
                    // Beschaffungsseite und Kataloge: eigener Arbeitsfluss, eigene
                    // Gruppe — im Lagerblock gingen sie zwischen Beständen unter.
                    'key' => 'sales-procurement',
                    'label' => __('Beschaffung & Kataloge'),
                    'icon' => 'shopping_cart',
                    'items' => [
                        ['route' => 'purchase-orders.index', 'label' => __('procurement.title'), 'icon' => 'shopping_cart', 'modal' => false, 'matches' => ['purchase-orders.*']],
                        ['route' => 'supplier-catalogs.index', 'label' => __('procurement.catalog.title'), 'icon' => 'import_export', 'modal' => false, 'matches' => ['supplier-catalogs.*']],
                        ['route' => 'b2b-catalog.index', 'label' => __('b2b_catalog.title'), 'icon' => 'storefront', 'modal' => false, 'matches' => ['b2b-catalog.*']],
                        ['route' => 'pricing-margin-rules.index', 'label' => __('procurement.margin.title'), 'icon' => 'percent', 'modal' => false, 'matches' => ['pricing-margin-rules.*']],
                        ['route' => 'bill-of-quantities.index', 'label' => __('gaeb.title'), 'icon' => 'request_quote', 'modal' => false, 'matches' => ['bill-of-quantities.*']],
                        ['route' => 'bill-of-quantities.packages', 'label' => __('Vergabeunterlagen'), 'icon' => 'folder_zip', 'modal' => false, 'matches' => ['bill-of-quantities.packages*']],
                        ['route' => 'catalog-rules.index', 'label' => __('Zuordnungsregeln'), 'icon' => 'auto_fix_high', 'modal' => false, 'matches' => ['catalog-rules.*']],
                        ['route' => 'cost-catalogs.index', 'label' => __('Baukostenkataloge'), 'icon' => 'price_change', 'modal' => false, 'matches' => ['cost-catalogs.*']],
                    ],
                ],
                [
                    'key' => 'sales-manufacturing',
                    'label' => __('Fertigung'),
                    'icon' => 'precision_manufacturing',
                    'items' => [
                        ['route' => 'manufacturing-orders.index', 'label' => __('manufacturing.order.title'), 'icon' => 'precision_manufacturing', 'modal' => false, 'matches' => ['manufacturing-orders.*']],
                        ['route' => 'deliveries.index', 'label' => __('manufacturing.delivery_list.title'), 'icon' => 'local_shipping', 'modal' => false, 'matches' => ['deliveries.*']],
                        ['route' => 'work-centers.index', 'label' => __('manufacturing.capacity.title'), 'icon' => 'event_available', 'modal' => false, 'matches' => ['work-centers.*']],
                    ],
                ],
                [
                    'key' => 'sales-billing',
                    'label' => __('Abrechnung'),
                    'icon' => 'request_quote',
                    'items' => [
                        ['route' => 'billing.feed', 'label' => __('billing.feed.title'), 'icon' => 'request_quote', 'modal' => false, 'matches' => ['billing.feed', 'invoices.*', 'quotes.*', ...$this->pluginMatches('billing.feed')], 'badge' => $this->overdueDocumentCount()],
                        // Nachfass-Arbeitsliste (Feature 112, MVP-601): eigene Seite,
                        // weil der Beleg-Feed auf den globalen Zeitraum begrenzt ist
                        // und ein drei Monate altes Angebot dort herausfiele.
                        ...(Gate::allows('viewAny', \App\Models\Sales\Quote::class)
                            ? [['route' => 'quotes.follow-ups.index', 'label' => __('quotes.follow_up.title'), 'icon' => 'phone_forwarded', 'modal' => false, 'matches' => ['quotes.follow-ups.*'], 'badge' => $this->dueQuoteFollowUpCount()]]
                            : []),
                        ...(Gate::allows('timeEntry.viewAny')
                            ? [['route' => 'finance.open-times.index', 'label' => __('finance.open_times.menu'), 'icon' => 'pending_actions', 'modal' => false, 'matches' => ['finance.open-times.*']]]
                            : []),
                        // Mahnlauf (Feature 127, MVP-691): Arbeitsliste fälliger
                        // Mahnstufen lokal geführter Rechnungen.
                        ...((Auth::user()?->canManageBilling() ?? false)
                            ? [['route' => 'finance.dunning.index', 'label' => __('finance.dunning.menu'), 'icon' => 'notification_important', 'modal' => false, 'matches' => ['finance.dunning.*']]]
                            : []),
                        // Rechnungseingang (Feature 163, MVP-1110): Arbeitsliste mit
                        // Zähler der noch zuzuordnenden Eingänge.
                        ...((Auth::user()?->canManageBilling() ?? false)
                            ? [['route' => 'finance.incoming-invoices.index', 'label' => __('Rechnungseingang'), 'icon' => 'move_to_inbox', 'modal' => false, 'matches' => ['finance.incoming-invoices.*'], 'badge' => $this->incomingToAssignCount()]]
                            : []),
                        // Bürgschaftsregister (Feature 114, MVP-603): Sicherheiten
                        // für Geld gehören zur Abrechnung, nicht zum Projekt.
                        ['route' => 'guarantees.index', 'label' => __('guarantee.title'), 'icon' => 'gpp_maybe', 'modal' => false, 'matches' => ['guarantees.*']],
                        // Gewährleistungsfristen (Feature 115, MVP-604): hängen an
                        // Einbehalt (602) und Bürgschaft (603) — deshalb hier und
                        // nicht am Projekt.
                        ['route' => 'warranties.index', 'label' => __('warranty.title'), 'icon' => 'shield_with_heart', 'modal' => false, 'matches' => ['warranties.*']],
                        // VOB/B-Schreiben (Feature 062, MVP-728): Behinderungsanzeige und
                        // Bedenkenanmeldung — sie wirken auf Bauzeit und Gewährleistung,
                        // deshalb neben den Fristen statt beim Bautagebuch.
                        ['route' => 'construction-notices.index', 'label' => __('construction.title'), 'icon' => 'report', 'modal' => false, 'matches' => ['construction-notices.*']],
                        // Zählerstands-Faktura (Feature 116, MVP-605).
                        ['route' => 'metering.index', 'label' => __('metering.title'), 'icon' => 'speed', 'modal' => false, 'matches' => ['metering.*']],
                        // Provisionen (Feature 146, MVP-729): Basis ist die BEZAHLTE
                        // Rechnung — deshalb bei der Abrechnung und nicht bei den Leads.
                        // Ein Eintrag für alle drei Seiten (Zeilen, Regeln, Läufe).
                        ...(($user?->can(Permission::CommissionViewAny->value) || $user?->can(Permission::CommissionManage->value))
                            ? [['route' => 'commissions.index', 'label' => __('commission.title'), 'icon' => 'percent', 'modal' => false, 'matches' => ['commissions.*', 'commission-rules.*', 'commission-runs.*']]]
                            : []),
                        // Das Reselling-Register (Feature 152) hing hier bei der Abrechnung; seit 2026-10-29
                        // steht es im Bereich „Onlinedienste“ (Entscheidung des Inhabers).
                        // Beiträge aktiver Buchhaltungs-Plugins (MVP-1037), z. B. Artikel und Übergabe.
                        ...$this->pluginNavItems('sales-billing'),
                        ['route' => 'investments.index', 'label' => __('Investitionen'), 'icon' => 'trending_up', 'modal' => false, 'matches' => ['investments.*']],
                    ],
                ],
                [
                    // Geldverkehr: Bankkonten, Zahllauf und Mandate gehören
                    // zusammen — sie beantworten dieselbe Frage (was ist geflossen?).
                    'key' => 'sales-payments',
                    'label' => __('Zahlungsverkehr'),
                    'icon' => 'account_balance',
                    'items' => [
                        ['route' => 'finance.transfers.index', 'label' => __('finance.title.menu'), 'icon' => 'outbox', 'modal' => false, 'matches' => ['finance.transfers.*']],
                        ['route' => 'finance.reconciliation.index', 'label' => __('bank.title.menu'), 'icon' => 'account_balance', 'modal' => false, 'matches' => ['finance.reconciliation.*', 'finance.bank-accounts.*']],
                        ['route' => 'finance.payment-runs.index', 'label' => __('sepa.title'), 'icon' => 'account_balance', 'modal' => false, 'matches' => ['finance.payment-runs.*']],
                        ['route' => 'finance.mandates.index', 'label' => __('sepa.mandate.title'), 'icon' => 'assignment_turned_in', 'modal' => false, 'matches' => ['finance.mandates.*']],
                        // Kassenbuch (MVP-414): Bargeschäfte gehören zum Geldverkehr; hing an keinem Menü.
                        ...(Gate::allows(Permission::CashView->value)
                            ? [['route' => 'cash-registers.index', 'label' => __('Kassenbuch'), 'icon' => 'point_of_sale', 'modal' => false, 'matches' => ['cash-registers.*']]]
                            : []),
                    ],
                ],
                [
                    // Hauptbuch und Meldepflichten (Feature 125): eigener
                    // Arbeitsplatz mit eigener Rolle — in der Abrechnungsliste
                    // war er zwischen Belegen und Bürgschaften nicht zu finden.
                    'key' => 'sales-accounting',
                    'label' => __('accounting.ledger.menu'),
                    'icon' => 'account_balance_wallet',
                    'items' => [
                        // Arbeitsplatz nur, wenn die Org lokal führt (jetzt oder
                        // historisch) — bei Fachanwendungs-/Vorstufen-Betrieb wären
                        // Inbox/Journal/OPOS tote, leere Seiten (Feature 125).
                        ...(Gate::allows(\App\Enums\User\Permission::AccountingLedgerView->value) && $this->localLedgerVisible()
                            ? [
                                ['route' => 'finance.accounting.inbox.index', 'label' => __('accounting.inbox.menu'), 'icon' => 'inbox', 'modal' => false, 'matches' => ['finance.accounting.inbox.*']],
                                ['route' => 'finance.accounting.journal.index', 'label' => __('accounting.ledger.journal.menu'), 'icon' => 'menu_book', 'modal' => false, 'matches' => ['finance.accounting.journal.*']],
                                ['route' => 'finance.accounting.open-items.index', 'label' => __('accounting.open_items.menu'), 'icon' => 'account_balance_wallet', 'modal' => false, 'matches' => ['finance.accounting.open-items.*']],
                                ['route' => 'finance.accounting.filings.index', 'label' => __('accounting.filing.calendar.menu'), 'icon' => 'event_available', 'modal' => false, 'matches' => ['finance.accounting.filings.*']],
                                ['route' => 'finance.accounting.closing.index', 'label' => __('accounting.closing.menu'), 'icon' => 'lock_clock', 'modal' => false, 'matches' => ['finance.accounting.closing.*']],
                                ['route' => 'finance.accounting.recurring.index', 'label' => __('accounting.recurring.menu'), 'icon' => 'event_repeat', 'modal' => false, 'matches' => ['finance.accounting.recurring.*']],
                                ['route' => 'finance.accounting.fixed-assets.index', 'label' => __('accounting.fixed_assets.menu'), 'icon' => 'precision_manufacturing', 'modal' => false, 'matches' => ['finance.accounting.fixed-assets.*']],
                                // Einrichtung zuletzt: Kontenplan und Regeln richtet
                                // man einmal ein, gebucht wird täglich.
                                ['route' => 'finance.accounting.accounts.index', 'label' => __('accounting.ledger.accounts.menu'), 'icon' => 'account_tree', 'modal' => false, 'matches' => ['finance.accounting.accounts.*']],
                                ['route' => 'finance.accounting.rules.index', 'label' => __('accounting.rules.menu'), 'icon' => 'rule', 'modal' => false, 'matches' => ['finance.accounting.rules.*']],
                            ]
                            : []),
                        // Die Einrichtung bleibt immer sichtbar — hier entscheidet
                        // eine Org sich überhaupt erst für lokale Buchführung.
                        ...(Gate::allows(\App\Enums\User\Permission::AccountingLedgerView->value)
                            ? [
                                ['route' => 'finance.accounting.setup', 'label' => __('accounting.ledger.setup_menu'), 'icon' => 'settings', 'modal' => false, 'matches' => ['finance.accounting.setup', 'finance.accounting.update', 'finance.accounting.activate', 'finance.accounting.sovereignty*', 'finance.accounting.fiscal-years.*', 'finance.accounting.taxation*', 'finance.accounting.filing-interval*', 'finance.accounting.vat-extension*', 'finance.accounting.prepayment*']],
                            ]
                            : []),
                        ['route' => 'finance.datev.index', 'label' => __('finance.datev.menu'), 'icon' => 'account_tree', 'modal' => false, 'matches' => ['finance.datev.*']],
                        ['route' => 'finance.gobd.index', 'label' => __('gobd.title'), 'icon' => 'gavel', 'modal' => false, 'matches' => ['finance.gobd.*']],
                        ['route' => 'finance.procedure-documentation.index', 'label' => __('procedure-documentation.menu'), 'icon' => 'menu_book', 'modal' => false, 'matches' => ['finance.procedure-documentation.*']],
                    ],
                ],
            ],
        ];
        // Onlinedienste (Entscheidung des Inhabers 2026-10-29): Abos & Lizenzen (Reselling-Register,
        // Feature 152) und die Domainverwaltung (Feature 083) sind ein Arbeitsbereich — Dienste, die
        // Kunden laufend beziehen. Vorher: Register bei der Abrechnung, Domains als eigener Bereich.
        $onlineItems = [];
        if ($user?->can(Permission::ResellingView->value) ?? false) {
            $onlineItems[] = ['route' => 'finance.resale.index', 'label' => __('resale.title.menu'), 'icon' => 'subscriptions', 'modal' => false, 'matches' => ['finance.resale.*']];
        }
        if (Gate::allows('viewAny', \App\Models\Domain\DomainProjection::class)) {
            $onlineItems[] = ['route' => 'domains.index', 'label' => __('domain.title.index'), 'icon' => 'dns', 'modal' => false, 'matches' => ['domains.index', 'domains.show']];
            $onlineItems[] = ['route' => 'domain-reseller.index', 'label' => __('domain.title.reseller'), 'icon' => 'account_tree', 'modal' => false, 'matches' => ['domain-reseller.*']];
            $onlineItems[] = ['route' => 'domains.reports', 'label' => __('domain.title.reports'), 'icon' => 'analytics', 'modal' => false, 'matches' => ['domains.reports']];
        }
        if ($onlineItems !== []) {
            $sidebarSections[] = [
                'key' => 'online-services',
                'label' => __('Onlinedienste'),
                'collapsible' => true,
                'items' => $onlineItems,
            ];
        }
        // Meldestelle: nur für eigens Berechtigte (NICHT automatisch Admins), s. WhistleblowingCasePolicy.
        if (Gate::allows('viewAny', \App\Models\Whistleblowing\WhistleblowingCase::class)) {
            $sidebarSections[] = [
                'key' => 'compliance',
                'label' => __('Compliance'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'whistleblowing.internal.index', 'label' => __('Meldestelle'), 'icon' => 'report', 'modal' => false, 'matches' => ['whistleblowing.internal.*']],
                ],
            ];
        }
        // Vereinsverwaltung (Feature 159, MVP-842): Mitglieder, Gruppen, Abteilungen,
        // Wechselvorschläge — club.viewAny/manage; Gruppenleitung (club.groups.lead)
        // sieht nur ihre Gruppen. Plan-Modul module.club filtert das Layout.
        // „Mein Verein“ (MVP-845) erscheint für verknüpfte Mitglieder und Vertretungen
        // auch ohne club.*-Recht — Pflichtweg wie „Meine Schulungen“.
        $clubAdmin = Gate::allows('viewAny', \App\Models\Club\ClubMember::class);
        $clubMember = $user !== null && Gate::allows('club-my');
        if ($clubAdmin || $clubMember) {
            $sidebarSections[] = [
                'key' => 'club',
                'label' => __('club.section'),
                'collapsible' => true,
                'items' => $this->compactItems([
                    $clubMember
                        ? ['route' => 'club.my.index', 'label' => __('club.nav.my'), 'icon' => 'person_pin', 'modal' => false, 'matches' => ['club.my.*']]
                        : null,
                    $clubAdmin ? ['route' => 'club.members.index', 'label' => __('club.nav.members'), 'icon' => 'groups', 'modal' => false, 'matches' => ['club.members.*']] : null,
                    $clubAdmin ? ['route' => 'club.groups.index', 'label' => __('club.nav.groups'), 'icon' => 'diversity_3', 'modal' => false, 'matches' => ['club.groups.*']] : null,
                    // Graduierungen (MVP-846): eigenes Recht, unabhängig von der Registerpflege.
                    Gate::allows('viewAny', \App\Models\Club\ClubGradingSystem::class)
                        ? ['route' => 'club.grading.index', 'label' => __('club.nav.grading'), 'icon' => 'military_tech', 'modal' => false, 'matches' => ['club.grading.*']]
                        : null,
                    Gate::allows('viewAny', \App\Models\Club\ClubExamOffer::class)
                        ? ['route' => 'club.exams.index', 'label' => __('club.nav.exams'), 'icon' => 'workspace_premium', 'modal' => false, 'matches' => ['club.exams.*']]
                        : null,
                    // Beiträge (MVP-849): Kassenwart-Recht, Register liest mit.
                    Gate::allows('viewAny', \App\Models\Club\ClubFeeAccount::class)
                        ? ['route' => 'club.fees.accounts.index', 'label' => __('club.nav.fees'), 'icon' => 'payments', 'modal' => false, 'matches' => ['club.fees.*']]
                        : null,
                    $clubAdmin ? ['route' => 'club.events.index', 'label' => __('club.nav.events'), 'icon' => 'event', 'modal' => false, 'matches' => ['club.events.*']] : null,
                    // Spieltage und Sportarten (MVP-852): Leitung sieht ihre Mannschaften, Profile pflegt die Verwaltung.
                    Gate::allows('viewAny', \App\Models\Club\ClubEventDetails::class)
                        ? ['route' => 'club.matches.index', 'label' => __('club.nav.matches'), 'icon' => 'sports_soccer', 'modal' => false, 'matches' => ['club.matches.*']]
                        : null,
                    // Wettkämpfe und Nachweisliste (MVP-855).
                    Gate::allows('viewAny', \App\Models\Club\ClubEventDetails::class)
                        ? ['route' => 'club.competitions.index', 'label' => __('club.nav.competitions'), 'icon' => 'emoji_events', 'modal' => false, 'matches' => ['club.competitions.*', 'club.requirements.*']]
                        : null,
                    Gate::allows('create', \App\Models\Club\ClubSportProfile::class)
                        ? ['route' => 'club.profiles.index', 'label' => __('club.nav.profiles'), 'icon' => 'sports', 'modal' => false, 'matches' => ['club.profiles.*']]
                        : null,
                    Gate::allows('viewAny', \App\Models\Club\ClubResource::class)
                        ? ['route' => 'club.resources.index', 'label' => __('club.nav.resources'), 'icon' => 'stadium', 'modal' => false, 'matches' => ['club.resources.*']]
                        : null,
                    // Pferde (MVP-854): nur wenn der Verein Pferde führt — Flag 60 s je Organisation (perfc-10).
                    Gate::allows('viewAny', \App\Models\Club\ClubHorse::class) && $this->clubHasHorses()
                        ? ['route' => 'club.horses.index', 'label' => __('club.nav.horses'), 'icon' => 'bedroom_baby', 'modal' => false, 'matches' => ['club.horses.*']]
                        : null,
                    $clubAdmin ? ['route' => 'club.attendance.index', 'label' => __('club.nav.attendance'), 'icon' => 'fact_check', 'modal' => false, 'matches' => ['club.attendance.*']] : null,
                    $clubAdmin ? ['route' => 'club.departments.index', 'label' => __('club.nav.departments'), 'icon' => 'account_tree', 'modal' => false, 'matches' => ['club.departments.*']] : null,
                    $clubAdmin ? ['route' => 'club.proposals.index', 'label' => __('club.nav.proposals'), 'icon' => 'swap_horiz', 'modal' => false, 'matches' => ['club.proposals.*']] : null,
                ]),
            ];
        }

        // Arbeitsschutz-Register (Feature 132): GBU, Unterweisung, Vorsorge — safety.viewAny/manage,
        // Kernmodul ohne Plan-Gate. Trainingsmanagement (Feature 145) hängt in
        // derselben Sektion, hat aber eigene Rechte — Personalverwaltung sieht
        // Schulungen ohne GBU-Zugriff.
        $showSafetyRegister = Gate::allows('viewAny', \App\Models\Safety\HazardAssessment::class);
        $showTraining = Gate::allows('viewAny', \App\Models\Training\TrainingCourse::class);
        // Sicherheitsereignisse: sichtbar für Melder (create) und Register-Berechtigte
        // (viewAny). Standen bis MVP-820 unter „Wissen & Doku" — ein Meldewesen
        // gehört zum Arbeitsschutz, nicht in die Wissensordnung. Das eigene Recht
        // öffnet die Sektion auch für Melder ohne GBU-Zugriff.
        $showSafetyEvents = Gate::allows('viewAny', \App\Models\Safety\SafetyEvent::class)
            || Gate::allows('create', \App\Models\Safety\SafetyEvent::class);
        if ($showSafetyRegister || $showTraining || $showSafetyEvents) {
            $sidebarSections[] = [
                'key' => 'safety',
                'label' => __('safety.register.section'),
                'collapsible' => true,
                'items' => $this->compactItems([
                    $showSafetyEvents
                        ? ['route' => 'safety-events.index', 'label' => __('safety.title.index'), 'icon' => 'health_and_safety', 'modal' => false, 'matches' => ['safety-events.*']]
                        : null,
                    $showSafetyRegister
                        ? ['route' => 'safety.assessments.index', 'label' => __('safety.register.nav.assessments'), 'icon' => 'checklist', 'modal' => false, 'matches' => ['safety.assessments.*']]
                        : null,
                    $showSafetyRegister
                        ? ['route' => 'safety.instructions.index', 'label' => __('safety.register.nav.instructions'), 'icon' => 'school', 'modal' => false, 'matches' => ['safety.instructions.*']]
                        : null,
                    $showSafetyRegister
                        ? ['route' => 'safety.checkups.index', 'label' => __('safety.register.nav.checkups'), 'icon' => 'medical_services', 'modal' => false, 'matches' => ['safety.checkups.*']]
                        : null,
                    $showTraining
                        ? ['route' => 'training.courses.index', 'label' => __('training.nav.courses'), 'icon' => 'menu_book', 'modal' => false, 'matches' => ['training.courses.*']]
                        : null,
                    $showTraining
                        ? ['route' => 'training.requirements.index', 'label' => __('training.nav.requirements'), 'icon' => 'grid_view', 'modal' => false, 'matches' => ['training.requirements.*']]
                        : null,
                    $showTraining
                        ? ['route' => 'training.assignments.index', 'label' => __('training.nav.assignments'), 'icon' => 'fact_check', 'modal' => false, 'matches' => ['training.assignments.*']]
                        : null,
                ]),
            ];
        }

        // Lernplattform (Feature 149, MVP-735): eigene Sektion, damit sie
        // nicht mit dem Arbeitsschutz-Register verwechselt wird — 145 führt
        // das Pflicht-Soll, 149 die Durchführung. Plan-Modul module.lms.
        $showLearning = Gate::allows('viewAny', \App\Models\Learning\LearningCourse::class)
            || ($user?->can(\App\Enums\User\Permission::LearningGrade->value) ?? false);
        // „Meine Schulungen" erscheint, sobald eine eigene Einschreibung
        // besteht — unabhängig von Recht und Lizenzstufe (Pflichtweg); Flag 60 s je Nutzer (perfc-10).
        $hasOwnLearning = $user !== null && (bool) Cache::remember(
            'nav-flag:own-learning:' . (int) $user->id,
            self::BADGE_TTL,
            static fn (): bool => \App\Models\Learning\LearningEnrollment::query()->where('user_id', $user->id)->exists(),
        );
        if ($showLearning || $hasOwnLearning) {
            $sidebarSections[] = [
                'key' => 'learning',
                'label' => __('learning.section'),
                'collapsible' => true,
                'items' => $this->compactItems([
                    $hasOwnLearning
                        ? ['route' => 'learning.my.index', 'label' => __('learning.nav.my'), 'icon' => 'school', 'modal' => false, 'matches' => ['learning.my.*']]
                        : null,
                    $showLearning
                        ? ['route' => 'learning.courses.index', 'label' => __('learning.nav.courses'), 'icon' => 'menu_book', 'modal' => false, 'matches' => ['learning.courses.*']]
                        : null,
                    // Fragenkatalog (MVP-782): Autorenrecht wie der Kurs-Editor.
                    $user?->can(\App\Enums\User\Permission::LearningAuthor->value)
                        ? ['route' => 'learning.questions.index', 'label' => __('learning.nav.questions'), 'icon' => 'quiz', 'modal' => false, 'matches' => ['learning.questions.*']]
                        : null,
                    // Betreuer-Cockpit (MVP-739): eigenes Recht, damit
                    // Bewertende keinen Autorenzugang brauchen.
                    $user?->can(\App\Enums\User\Permission::LearningGrade->value)
                        ? ['route' => 'learning.grading.index', 'label' => __('learning.nav.grading'), 'icon' => 'grading', 'modal' => false, 'matches' => ['learning.grading.*']]
                        : null,
                    $user?->can(\App\Enums\User\Permission::LearningManage->value)
                        ? ['route' => 'learning.bookings.index', 'label' => __('learning.nav.bookings'), 'icon' => 'event_note', 'modal' => false, 'matches' => ['learning.bookings.*']]
                        : null,
                    // Nachweismappe (MVP-750): Auskunft nach außen, deshalb
                    // am Verwaltungsrecht und nicht am Autorenrecht.
                    $user?->can(\App\Enums\User\Permission::LearningManage->value)
                        ? ['route' => 'learning.dossier.index', 'label' => __('learning.nav.dossier'), 'icon' => 'fact_check', 'modal' => false, 'matches' => ['learning.dossier.*']]
                        : null,
                    // Lernzeit-Freigaben (MVP-749): erst die Zusage macht
                    // daraus Arbeitszeit.
                    $user?->can(\App\Enums\User\Permission::LearningManage->value)
                        ? ['route' => 'learning.time-approvals.index', 'label' => __('learning.nav.time_approvals'), 'icon' => 'more_time', 'modal' => false, 'matches' => ['learning.time-approvals.*']]
                        : null,
                    // Lernpfade (MVP-745): Einarbeitung als Reihenfolge.
                    $user?->can(\App\Enums\User\Permission::LearningManage->value)
                        ? ['route' => 'learning.paths.index', 'label' => __('learning.nav.paths'), 'icon' => 'route', 'modal' => false, 'matches' => ['learning.paths.*']]
                        : null,
                    // Kompetenzmatrix (MVP-798): Stufen, Einschätzung, Soll je Rolle.
                    $user?->can(\App\Enums\User\Permission::LearningManage->value)
                        ? ['route' => 'learning.competencies.index', 'label' => __('learning.nav.competencies'), 'icon' => 'psychology', 'modal' => false, 'matches' => ['learning.competencies.*']]
                        : null,
                ]),
            ];
        }
        if (Gate::allows('viewAny', \App\Models\Sustainability\SustainabilityAssessment::class)) {
            $sidebarSections[] = [
                'key' => 'sustainability',
                'label' => __('Nachhaltigkeit'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'sustainability.index', 'label' => __('Nachhaltigkeit & ESG'), 'icon' => 'eco', 'modal' => false, 'matches' => ['sustainability.*']],
                ],
            ];
        }
        if (Gate::allows('viewAny', \App\Models\Claims\ClaimCase::class)) {
            $sidebarSections[] = [
                'key' => 'claims',
                'label' => __('Reklamationen'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'claims.index', 'label' => __('Reklamationsakten'), 'icon' => 'assignment_return', 'modal' => false, 'matches' => ['claims.index', 'claims.show']],
                    ['route' => 'claims.reports.index', 'label' => __('Qualitätsbericht'), 'icon' => 'query_stats', 'modal' => false, 'matches' => ['claims.reports.*']],
                ],
            ];
        }
        // MVP-919/921: Schadensfälle (Kernmodul) und Rückrufe (Lager), je eigenes Recht.
        $damageItems = [];
        if (Gate::allows('viewAny', \App\Models\Damage\DamageCase::class)) {
            $damageItems[] = ['route' => 'damage-cases.index', 'label' => __('damage.nav.cases'), 'icon' => 'car_crash', 'modal' => false, 'matches' => ['damage-cases.*']];
        }
        if (Gate::allows('viewAny', \App\Models\Inventory\Recall::class)) {
            $damageItems[] = ['route' => 'recalls.index', 'label' => __('recall.nav'), 'icon' => 'campaign', 'modal' => false, 'matches' => ['recalls.*']];
        }
        if ($damageItems !== []) {
            $sidebarSections[] = [
                'key' => 'damage',
                'label' => __('damage.nav.section'),
                'collapsible' => true,
                'items' => $damageItems,
            ];
        }
        // MVP-456: Personenbeförderung — erscheint nur mit installiertem
        // Branchenprofil taxi-mietwagen (Profil-Gate wie im Controller).
        $navOrganization = $user?->organization;
        if (
            $navOrganization !== null
            && $this->condition('passenger.profile', $user, $navOrganization)
            && Gate::allows('viewAny', \App\Models\Passenger\PassengerRide::class)
        ) {
            $sidebarSections[] = [
                'key' => 'passenger',
                'label' => __('passenger.nav.section'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'passenger-rides.index', 'label' => __('passenger.rides.title'), 'icon' => 'local_taxi', 'modal' => false, 'matches' => ['passenger-rides.*']],
                    ['route' => 'passenger-masterdata.index', 'label' => __('passenger.masterdata.title'), 'icon' => 'price_change', 'modal' => false, 'matches' => ['passenger-masterdata.*']],
                    ['route' => 'passenger-settlements.index', 'label' => __('passenger.settlements.title'), 'icon' => 'payments', 'modal' => false, 'matches' => ['passenger-settlements.*']],
                ],
            ];
        }
        // MVP-459: Druckaufträge — erscheint nur mit installiertem
        // Branchenprofil druck-kopiershop (Profil-Gate wie im Controller).
        if (
            $navOrganization !== null
            && $this->condition('print.profile', $user, $navOrganization)
            && Gate::allows('viewAny', \App\Models\Print\PrintOrder::class)
        ) {
            $sidebarSections[] = [
                'key' => 'print',
                'label' => __('print.nav.section'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'print-orders.index', 'label' => __('print.orders.title'), 'icon' => 'print', 'modal' => false, 'matches' => ['print-orders.*']],
                ],
            ];
        }
        if (Gate::allows('viewAny', \App\Models\Rental\RentalCase::class)) {
            $sidebarSections[] = [
                'key' => 'rental',
                'label' => __('Verleih'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'rental.index', 'label' => __('Verleihakten'), 'icon' => 'forklift', 'modal' => false, 'matches' => ['rental.index', 'rental.show']],
                    ['route' => 'rental.calendar', 'label' => __('Verfügbarkeitskalender'), 'icon' => 'calendar_month', 'modal' => false, 'matches' => ['rental.calendar']],
                    ['route' => 'rental.requests.index', 'label' => __('Verleih-Anfragen'), 'icon' => 'mark_email_unread', 'modal' => false, 'matches' => ['rental.requests.*']],
                    ['route' => 'rental.profiles.index', 'label' => __('Gerätepool'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['rental.profiles.*']],
                    ['route' => 'rental.housing.index', 'label' => __('housing.title'), 'icon' => 'apartment', 'modal' => false, 'matches' => ['rental.housing.*']],
                    ['route' => 'rental.rates.index', 'label' => __('Preislisten'), 'icon' => 'price_change', 'modal' => false, 'matches' => ['rental.rates.*']],
                    ['route' => 'rental.reports.index', 'label' => __('Verleihbericht'), 'icon' => 'query_stats', 'modal' => false, 'matches' => ['rental.reports.*']],
                ],
            ];
        }
        if (Gate::allows('viewAny', \App\Models\Disposal\DisposalJob::class)) {
            $sidebarSections[] = [
                'key' => 'disposal',
                'label' => __('Entsorgung'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'disposal.index', 'label' => __('Entsorgungsakten'), 'icon' => 'recycling', 'modal' => false, 'matches' => ['disposal.index', 'disposal.show']],
                    ['route' => 'disposal.reports.index', 'label' => __('Entsorgungsbericht'), 'icon' => 'query_stats', 'modal' => false, 'matches' => ['disposal.reports.*']],
                ],
            ];
        }
        if (Gate::allows('viewAny', \App\Models\AssetFinance\AssetFinanceContract::class)) {
            $sidebarSections[] = [
                'key' => 'asset-finance',
                'label' => __('Leasing & Verträge'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'asset-finance.index', 'label' => __('Leasingakten'), 'icon' => 'request_quote', 'modal' => false, 'matches' => ['asset-finance.index', 'asset-finance.show']],
                    ['route' => 'asset-finance.deadlines.index', 'label' => __('Fristenkalender'), 'icon' => 'event_upcoming', 'modal' => false, 'matches' => ['asset-finance.deadlines.*']],
                    ['route' => 'asset-finance.reports.index', 'label' => __('Leasingbericht'), 'icon' => 'query_stats', 'modal' => false, 'matches' => ['asset-finance.reports.*']],
                ],
            ];
        }
        if (Gate::allows('viewAny', \App\Models\Contract\Contract::class)) {
            $sidebarSections[] = [
                'key' => 'contracts',
                'label' => __('Verträge'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'contracts.index', 'label' => __('Vertragsakten'), 'icon' => 'contract', 'modal' => false, 'matches' => ['contracts.index', 'contracts.show']],
                ],
            ];
        }
        if (Gate::allows('viewAny', \App\Models\AssetCompliance\AssetComplianceProfile::class)) {
            $sidebarSections[] = [
                'key' => 'asset-compliance',
                'label' => __('Prüfmittel'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'asset-compliance.index', 'label' => __('Prüf-Dashboard'), 'icon' => 'rule_settings', 'modal' => false, 'matches' => ['asset-compliance.index']],
                    ['route' => 'asset-compliance.profiles.index', 'label' => __('Prüfprofile'), 'icon' => 'checklist', 'modal' => false, 'matches' => ['asset-compliance.profiles.*']],
                    ['route' => 'asset-compliance.schedules.index', 'label' => __('Prüfkalender'), 'icon' => 'event_available', 'modal' => false, 'matches' => ['asset-compliance.schedules.*']],
                    ['route' => 'asset-compliance.orders.index', 'label' => __('inspection_order.title'), 'icon' => 'handshake', 'modal' => false, 'matches' => ['asset-compliance.orders.*']],
                    ['route' => 'asset-compliance.reports.index', 'label' => __('Auditbericht'), 'icon' => 'query_stats', 'modal' => false, 'matches' => ['asset-compliance.reports.*']],
                ],
            ];
        }
        if (Gate::allows('viewAny', \App\Models\Crisis\CrisisCase::class)) {
            $sidebarSections[] = [
                'key' => 'crisis',
                'label' => __('Krisenmanagement'),
                'collapsible' => true,
                'items' => [
                    ['route' => 'crisis.index', 'label' => __('Krisenakten'), 'icon' => 'emergency_home', 'modal' => false, 'matches' => ['crisis.index', 'crisis.show']],
                    ['route' => 'crisis.exercises.index', 'label' => __('Übungen'), 'icon' => 'model_training', 'modal' => false, 'matches' => ['crisis.exercises.*']],
                ],
            ];
        }
        // Datenschutz: nur Rolle `datenschutz` (NICHT automatisch Admins); Pro+.
        if (
            Gate::allows('viewAny', \App\Models\Privacy\ProcessingActivity::class)
            || Gate::allows('viewAny', \App\Models\Privacy\DataSubjectRequest::class)
        ) {
            $caseItems = [
                ['route' => 'dataprotection.requests.index', 'label' => __('Betroffenenanfragen'), 'icon' => 'contact_mail', 'modal' => false, 'matches' => ['dataprotection.requests.*']],
                ['route' => 'dataprotection.incidents.index', 'label' => __('Datenschutzvorfälle'), 'icon' => 'gpp_maybe', 'modal' => false, 'matches' => ['dataprotection.incidents.*']],
                ['route' => 'dataprotection.compliance.index', 'label' => __('Lückenanalyse'), 'icon' => 'rule', 'modal' => false, 'matches' => ['dataprotection.compliance.*']],
                // Löschkonzept (Feature 130) hatte keinen Menüeintrag; Legal Hold (MVP-801) gehört daneben.
                ['route' => 'dataprotection.retention.index', 'label' => __('Aufbewahrung & Löschung'), 'icon' => 'auto_delete', 'modal' => false, 'matches' => ['dataprotection.retention.*']],
                ['route' => 'dataprotection.legal-holds.index', 'label' => __('Legal Hold'), 'icon' => 'gavel', 'modal' => false, 'matches' => ['dataprotection.legal-holds.*']],
            ];
            // Betroffenenportal (G11, MVP-728) haengt an einer eigenen Permission.
            if (Gate::allows('dataprotection.portal.manage')) {
                $caseItems[] = ['route' => 'dataprotection.portal.edit', 'label' => __('dsar.admin.nav'), 'icon' => 'contact_support', 'modal' => false, 'matches' => ['dataprotection.portal.*']];
            }

            $sidebarSections[] = [
                'key' => 'datenschutz',
                'label' => __('Datenschutz'),
                'collapsible' => true,
                'groups' => [
                    [
                        'key' => 'datenschutz-records',
                        'label' => __('Verzeichnisse'),
                        'icon' => 'fact_check',
                        'items' => [
                            ['route' => 'dataprotection.activities.index', 'label' => __('Verarbeitungstätigkeiten'), 'icon' => 'fact_check', 'modal' => false, 'matches' => ['dataprotection.activities.*']],
                            ['route' => 'dataprotection.processors.index', 'label' => __('Dienstleister & AVV'), 'icon' => 'handshake', 'modal' => false, 'matches' => ['dataprotection.processors.*', 'dataprotection.agreements.*']],
                            ['route' => 'dataprotection.gvv.index', 'label' => __('Gemeinsame Verantwortlichkeit'), 'icon' => 'diversity_3', 'modal' => false, 'matches' => ['dataprotection.gvv.*']],
                            ['route' => 'dataprotection.tom.index', 'label' => __('TOM-Katalog'), 'icon' => 'shield_lock', 'modal' => false, 'matches' => ['dataprotection.tom.*']],
                        ],
                    ],
                    [
                        'key' => 'datenschutz-cases',
                        'label' => __('Vorfälle & Prüfung'),
                        'icon' => 'gpp_maybe',
                        'items' => $caseItems,
                    ],
                ],
            ];
        }
        // ISMS (Feature 044): admin + Geschäftsführung; nur Enterprise (module.isms).
        if (Gate::allows('viewAny', \App\Models\Isms\IsmsRisk::class)) {
            $sidebarSections[] = [
                'key' => 'isms',
                'label' => __('isms.title.section'),
                'collapsible' => true,
                'areas' => true,
                'groups' => [
                    [
                        'key' => 'isms-governance',
                        'label' => __('Steuerung'),
                        'icon' => 'monitoring',
                        'items' => [
                            ['route' => 'isms.dashboard', 'label' => __('isms.title.dashboard'), 'icon' => 'monitoring', 'modal' => false, 'matches' => ['isms.dashboard']],
                            ['route' => 'isms.readiness', 'label' => __('isms.title.readiness'), 'icon' => 'speed', 'modal' => false, 'matches' => ['isms.readiness']],
                            ['route' => 'isms.requirements.index', 'label' => __('isms.title.requirements'), 'icon' => 'checklist', 'modal' => false, 'matches' => ['isms.requirements.*', 'isms.statements.*']],
                            ['route' => 'isms.csf', 'label' => __('isms.title.csf'), 'icon' => 'radar', 'modal' => false, 'matches' => ['isms.csf', 'isms.csf.*']],
                            ['route' => 'isms.controls.index', 'label' => __('isms.title.controls'), 'icon' => 'verified_user', 'modal' => false, 'matches' => ['isms.controls.*']],
                            ['route' => 'isms.risks.index', 'label' => __('isms.title.risks'), 'icon' => 'warning_amber', 'modal' => false, 'matches' => ['isms.risks.*']],
                        ],
                    ],
                    [
                        'key' => 'isms-operations',
                        'label' => __('Betrieb'),
                        'icon' => 'report',
                        'items' => [
                            ['route' => 'isms.incidents.index', 'label' => __('isms.title.incidents'), 'icon' => 'report', 'modal' => false, 'matches' => ['isms.incidents.*']],
                            ['route' => 'isms.vulnerabilities.index', 'label' => __('isms.title.vulnerabilities'), 'icon' => 'bug_report', 'modal' => false, 'matches' => ['isms.vulnerabilities.*', 'isms.advisories.*']],
                            ['route' => 'isms.software.index', 'label' => __('isms.title.software'), 'icon' => 'apps', 'modal' => false, 'matches' => ['isms.software.*']],
                        ],
                    ],
                    [
                        'key' => 'isms-audit',
                        'label' => __('Lieferanten & Audit'),
                        'icon' => 'handshake',
                        'items' => $this->compactItems([
                            ['route' => 'isms.suppliers.index', 'label' => __('isms.title.suppliers'), 'icon' => 'handshake', 'modal' => false, 'matches' => ['isms.suppliers.*']],
                            ['route' => 'isms.conformity.index', 'label' => __('isms.title.conformity'), 'icon' => 'workspace_premium', 'modal' => false, 'matches' => ['isms.conformity.*']],
                            ['route' => 'isms.audits.index', 'label' => __('isms.title.audits'), 'icon' => 'fact_check', 'modal' => false, 'matches' => ['isms.audits.*']],
                            ['route' => 'isms.reviews.index', 'label' => __('isms.title.reviews'), 'icon' => 'grading', 'modal' => false, 'matches' => ['isms.reviews.*']],
                            ['route' => 'isms.packages.index', 'label' => __('isms.title.packages'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['isms.packages.*']],
                            ['route' => 'isms.soa', 'label' => __('isms.title.soa'), 'icon' => 'rule_folder', 'modal' => true, 'matches' => ['isms.soa']],
                            // Geltungsbereiche: nur isms.manage (IsmsScopePolicy).
                            Gate::allows('viewAny', \App\Models\Isms\IsmsScope::class)
                                ? ['route' => 'isms.scopes.index', 'label' => __('isms.title.scopes'), 'icon' => 'travel_explore', 'modal' => false, 'matches' => ['isms.scopes.*']]
                                : null,
                        ]),
                    ],
                ],
            ];
        }
        $sidebarSections[] = [
            'key' => 'reports',
            'label' => __('Auswertungen'),
            'collapsible' => true,
            'icon' => 'bar_chart',
            'landing' => 'reports.index',
            'groups' => [
                [
                    // Landing (Feature 002): KPIs + gruppierter Einstieg; speist auch reports.index selbst.
                    'key' => 'reports-overview',
                    'label' => __('Übersicht'),
                    'icon' => 'dashboard',
                    'items' => [
                        ['route' => 'reports.index', 'label' => __('Übersicht'), 'icon' => 'dashboard', 'modal' => false, 'matches' => ['reports.index']],
                    ],
                ],
                [
                    'key' => 'reports-personal',
                    'label' => __('Persönlich'),
                    'icon' => 'person',
                    'items' => [
                        ['route' => 'reports.my-month', 'label' => __('Mein Monat'), 'icon' => 'calendar_view_week', 'modal' => false, 'matches' => ['reports.my-month']],
                        ['route' => 'reports.my-year', 'label' => __('Mein Jahr'), 'icon' => 'calendar_view_month', 'modal' => false, 'matches' => ['reports.my-year']],
                        ['route' => 'reports.work-balance', 'label' => __('Arbeitsbilanz'), 'icon' => 'balance', 'modal' => false, 'matches' => ['reports.work-balance']],
                        ['route' => 'reports.attendance', 'label' => __('Anwesenheit'), 'icon' => 'co_present', 'modal' => false, 'matches' => ['reports.attendance']],
                        // Plan/Ist (MVP-018) war bisher nur per URL erreichbar; Tab-Leiste der Seite führt zu Team/Org/Dimensionen.
                        ['route' => 'reports.plan-ist.presence', 'label' => __('Plan/Ist'), 'icon' => 'schedule', 'modal' => false, 'matches' => ['reports.plan-ist.*']],
                    ],
                ],
                [
                    'key' => 'reports-team',
                    'label' => __('Team'),
                    'icon' => 'groups',
                    'items' => $this->compactItems([
                        ['route' => 'reports.week-by-user', 'label' => __('Woche pro Mitarbeiter'), 'icon' => 'date_range', 'modal' => false, 'matches' => ['reports.week-by-user']],
                        // Menü zeigt nur, was die Seite öffnet (Prüfungen wie im jeweiligen Controller).
                        ($user?->isAdmin() || Gate::allows('viewAny', User::class))
                            ? ['route' => 'reports.month-by-user-team', 'label' => __('Monat pro Mitarbeiter'), 'icon' => 'calendar_view_month', 'modal' => false, 'matches' => ['reports.month-by-user-team']]
                            : null,
                        // Auslastung & Realisierung (MVP-467): Seite prüft viewAny(User)/Admin.
                        ['route' => 'reports.utilization', 'label' => __('Auslastung'), 'icon' => 'speed', 'modal' => false, 'matches' => ['reports.utilization']],
                        $user?->isAdmin()
                            ? ['route' => 'reports.coverage', 'label' => __('Coverage'), 'icon' => 'group_work', 'modal' => false, 'matches' => ['reports.coverage']]
                            : null,
                        // MVP-518: Notfall-Anwesenheitsliste — eigene Berechtigung, kein Modul-Gate.
                        $user?->can(Permission::ReportPresenceEmergency->value)
                            ? ['route' => 'reports.presence-emergency', 'label' => __('reporting.presence_emergency.nav'), 'icon' => 'emergency_home', 'modal' => false, 'matches' => ['reports.presence-emergency']]
                            : null,
                        // MVP-533: Zuschlags-Prognose auf geplante Dienste.
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.surcharge-forecast', 'label' => __('reporting.surcharge_forecast.nav'), 'icon' => 'query_stats', 'modal' => false, 'matches' => ['reports.surcharge-forecast']]
                            : null,
                        ['route' => 'reports.absences', 'label' => __('Urlaub & Flex'), 'icon' => 'event_busy', 'modal' => false, 'matches' => ['reports.absences']],
                        // MVP-520: Ganzjahres-Urlaubsplan + Fehlzeitenkarte.
                        ['route' => 'reports.absence-calendar', 'label' => __('Urlaubsplan'), 'icon' => 'calendar_month', 'modal' => false, 'matches' => ['reports.absence-calendar']],
                        // MVP-526: Zeitkonten-Auswertung (Anfangsstand/Umsatz/Endstand).
                        ['route' => 'reports.time-accounts', 'label' => __('Zeitkonten'), 'icon' => 'account_balance', 'modal' => false, 'matches' => ['reports.time-accounts']],
                        // MVP-540: Periodenvergleich (Q1 S. 114) — Umsätze je KW/Monat nebeneinander.
                        ['route' => 'reports.time-account-comparison', 'label' => __('Periodenvergleich'), 'icon' => 'view_week', 'modal' => false, 'matches' => ['reports.time-account-comparison']],
                        // MVP-529: benannte, teilbare Report-Ansichten.
                        ['route' => 'report-views.index', 'label' => __('Gespeicherte Auswertungen'), 'icon' => 'bookmark', 'modal' => false, 'matches' => ['report-views.*']],
                        ['route' => 'reports.sickness', 'label' => __('Krankheiten'), 'icon' => 'sick', 'modal' => false, 'matches' => ['reports.sickness']],
                        ['route' => 'reports.qualifications', 'label' => __('Qualifikationen'), 'icon' => 'verified', 'modal' => false, 'matches' => ['reports.qualifications']],
                        // Feature 002: Kohortenvergleich vor/nach Fortbildung — org-weite Personaldaten → nur report.view/Admin.
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.cohort-comparison', 'label' => __('reporting.cohort.nav'), 'icon' => 'compare_arrows', 'modal' => false, 'matches' => ['reports.cohort-comparison']]
                            : null,
                        $user?->can(Permission::SafetyViewAny->value)
                            ? ['route' => 'reports.safety', 'label' => __('safety.report.nav'), 'icon' => 'health_and_safety', 'modal' => false, 'matches' => ['reports.safety']]
                            : null,
                        // Schulungs-Auswertung (Feature 145, MVP-727).
                        ($user?->can(Permission::TrainingViewAny->value) || $user?->can(Permission::TrainingManage->value))
                            ? ['route' => 'reports.training', 'label' => __('training.report.nav'), 'icon' => 'school', 'modal' => false, 'matches' => ['reports.training']]
                            : null,
                        // Kursanalyse der Lernplattform (Feature 149, MVP-747).
                        $user?->can(Permission::LearningViewAny->value)
                            ? ['route' => 'reports.learning', 'label' => __('learning.nav.report'), 'icon' => 'insights', 'modal' => false, 'matches' => ['reports.learning']]
                            : null,
                    ]),
                ],
                [
                    'key' => 'reports-projects',
                    'label' => __('Projekte & Kunden'),
                    'icon' => 'folder_special',
                    'items' => $this->compactItems([
                        // Team-Analysen (Sicherheitsaudit 2026-09-17): nur report.view/Admin.
                        \App\Http\Controllers\Reporting\CustomerAnalysisReportController::mayViewTeamReports($user)
                            ? ['route' => 'reports.customers', 'label' => __('Kundenanalyse'), 'icon' => 'bar_chart', 'modal' => false, 'matches' => ['reports.customers']]
                            : null,
                        // Kundenwert/Kundenbindung (MVP-465/466): Erlösdaten → nur report.view/Admin.
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.customer-value', 'label' => __('Kundenwert'), 'icon' => 'diamond', 'modal' => false, 'matches' => ['reports.customer-value']]
                            : null,
                        // Management-Auswertung (MVP-926): Probleme + Schulungsbedarf, nur report.view/Admin.
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.management', 'label' => __('reporting.management.nav'), 'icon' => 'insights', 'modal' => false, 'matches' => ['reports.management']]
                            : null,
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.customer-retention', 'label' => __('Kundenbindung'), 'icon' => 'favorite', 'modal' => false, 'matches' => ['reports.customer-retention']]
                            : null,
                        \App\Http\Controllers\Reporting\CustomerAnalysisReportController::mayViewTeamReports($user)
                            ? ['route' => 'reports.entry-types', 'label' => __('Auftragstypanalyse'), 'icon' => 'stacked_bar_chart', 'modal' => false, 'matches' => ['reports.entry-types']]
                            : null,
                        \App\Http\Controllers\Reporting\CustomerAnalysisReportController::mayViewTeamReports($user)
                            ? ['route' => 'reports.assets', 'label' => __('Produktanalyse'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['reports.assets']]
                            : null,
                        ['route' => 'reports.customer-project', 'label' => __('Kunden & Projekte'), 'icon' => 'pie_chart', 'modal' => false, 'matches' => ['reports.customer-project']],
                        // MVP-514 P3: aufgeteilte Zeit je Dimension (Feature 103).
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.allocations', 'label' => __('reporting.allocations.nav'), 'icon' => 'call_split', 'modal' => false, 'matches' => ['reports.allocations']]
                            : null,
                        ['route' => 'reports.project-details', 'label' => __('Projekt-Details'), 'icon' => 'analytics', 'modal' => false, 'matches' => ['reports.project-details']],
                        ['route' => 'reports.project-inactive', 'label' => __('Inaktive Projekte'), 'icon' => 'folder_off', 'modal' => false, 'matches' => ['reports.project-inactive']],
                        ['route' => 'reports.operations', 'label' => __('Operations'), 'icon' => 'assignment', 'modal' => false, 'matches' => ['reports.operations']],
                        // Datenqualität (Feature 024): Recht wie die Seite.
                        $user?->can(Permission::ReportView->value)
                            ? ['route' => 'reports.data-quality', 'label' => __('Datenqualität'), 'icon' => 'fact_check', 'modal' => false, 'matches' => ['reports.data-quality']]
                            : null,
                        // SLA-Report (Feature 010): nur für SLA-Berechtigte.
                        $user?->can(Permission::SlaViewAny->value)
                            ? ['route' => 'reports.sla', 'label' => __('sla.report.nav'), 'icon' => 'timer', 'modal' => false, 'matches' => ['reports.sla', 'reports.sla.*']]
                            : null,
                        // SLA-Verträge (Feature 010): read-only Detailseite, eigenes Recht.
                        $user?->can(Permission::SlaContractView->value)
                            ? ['route' => 'sla-contracts.index', 'label' => __('SLA-Verträge'), 'icon' => 'gavel', 'modal' => false, 'matches' => ['sla-contracts.index', 'sla-contracts.show']]
                            : null,
                        // Prozedur-Abweichungen (Feature 026, MVP-713): Recht wie die Abweichungserfassung.
                        $user?->can(Permission::ProcedureDeviationView->value)
                            ? ['route' => 'reports.procedure-deviations', 'label' => __('procedure.report.nav'), 'icon' => 'rule', 'modal' => false, 'matches' => ['reports.procedure-deviations']]
                            : null,
                        // Blockierte Prozedurläufe (MVP-897): Recht wie die Laufansicht.
                        $user?->can(Permission::ProcedureRunView->value)
                            ? ['route' => 'reports.procedure-blocked', 'label' => __('procedure.blocked_report.nav'), 'icon' => 'block', 'modal' => false, 'matches' => ['reports.procedure-blocked']]
                            : null,
                    ]),
                ],
                [
                    'key' => 'reports-resources',
                    'label' => __('Ressourcen'),
                    'icon' => 'inventory_2',
                    'items' => $this->compactItems([
                        ['route' => 'reports.fleet', 'label' => __('Fuhrpark'), 'icon' => 'directions_car', 'modal' => false, 'matches' => ['reports.fleet']],
                        // Feature 137: steuerliches Fahrtenbuch (Fahrzeug + Zeitraum, Fahrtarten, privater Anteil).
                        ['route' => 'reports.logbook', 'label' => __('Fahrtenbuch-Nachweis'), 'icon' => 'menu_book', 'modal' => false, 'matches' => ['reports.logbook']],
                        // MVP-1184: geplante und tatsächliche Ankunft und Verweildauer je Tourstopp.
                        ['route' => 'reports.tour-plan-actual', 'label' => __('Touren Plan-Ist'), 'icon' => 'route', 'modal' => false, 'matches' => ['reports.tour-plan-actual']],
                        ['route' => 'reports.materials', 'label' => __('Materialien'), 'icon' => 'inventory', 'modal' => false, 'matches' => ['reports.materials']],
                        ['route' => 'reports.on-call', 'label' => __('Notdienst'), 'icon' => 'notifications_active', 'modal' => false, 'matches' => ['reports.on-call']],
                        // Importbericht Cloud-Dokumenteingang (Feature 080 P9): org-weite
                        // Beleg-/Pfaddaten → nur report.view/Admin.
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.cloud-intake', 'label' => __('cloud_intake.report.nav'), 'icon' => 'cloud_sync', 'modal' => false, 'matches' => ['reports.cloud-intake']]
                            : null,
                    ]),
                ],
                [
                    'key' => 'reports-finance',
                    'label' => __('Finanzen & Audit'),
                    'icon' => 'request_quote',
                    'items' => $this->compactItems([
                        // Wirtschaftlichkeit/Nachkalkulation (Feature 014): org-weite Finanzdaten → nur report.view-Berechtigte.
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.economics', 'label' => __('Wirtschaftlichkeit'), 'icon' => 'trending_up', 'modal' => false, 'matches' => ['reports.economics']]
                            : null,
                        ($user?->isAdmin() || Gate::allows('timeEntry.viewAny'))
                            ? ['route' => 'reports.billing', 'label' => __('Abrechnung'), 'icon' => 'request_quote', 'modal' => false, 'matches' => ['reports.billing']]
                            : null,
                        // Umsatz je Produkt (MVP-705, Feature 140): Rechnungsdaten → Recht wie der Abrechnungsbericht.
                        ($user?->isAdmin() || Gate::allows('timeEntry.viewAny'))
                            ? ['route' => 'reports.product-revenue', 'label' => __('Umsatz je Produkt'), 'icon' => 'inventory', 'modal' => false, 'matches' => ['reports.product-revenue']]
                            : null,
                        // Finanzberichte der lokalen Buchhaltung (Feature 125, MVP-676) —
                        // wie der Hauptbuch-Arbeitsplatz nur bei lokaler Führung.
                        ...(Gate::allows(\App\Enums\User\Permission::AccountingLedgerView->value) && $this->localLedgerVisible()
                            ? [
                                ['route' => 'reports.accounting.index', 'label' => __('accounting.reports.menu'), 'icon' => 'account_balance_wallet', 'modal' => false, 'matches' => ['reports.accounting.*']],
                                // BWA & Budget (Feature 142, MVP-709): spezifischeres Muster gewinnt die Aktiv-Markierung.
                                ['route' => 'reports.accounting.bwa', 'label' => __('accounting.bwa.menu'), 'icon' => 'analytics', 'modal' => false, 'matches' => ['reports.accounting.bwa', 'reports.accounting.budget.*']],
                            ]
                            : []),
                        // Zahlungsverhalten (MVP-468): lokale Rechnungsdaten → nur report.view/Admin.
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.payment-behavior', 'label' => __('Zahlungsverhalten'), 'icon' => 'schedule_send', 'modal' => false, 'matches' => ['reports.payment-behavior']]
                            : null,
                        // Lieferantenanalyse (MVP-472): Ausgaben/Beschaffung je Lieferant → Finanzdaten, nur report.view/Admin.
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.suppliers', 'label' => __('Lieferantenanalyse'), 'icon' => 'local_shipping', 'modal' => false, 'matches' => ['reports.suppliers']]
                            : null,
                        // Lieferantenwert (MVP-473): RFM/Portfolio je Lieferant → Finanzdaten, nur report.view/Admin.
                        ($user?->isAdmin() || $user?->can(Permission::ReportView->value))
                            ? ['route' => 'reports.supplier-value', 'label' => __('Lieferantenwert'), 'icon' => 'diamond', 'modal' => false, 'matches' => ['reports.supplier-value']]
                            : null,
                        ['route' => 'reports.expenses', 'label' => __('Spesen'), 'icon' => 'receipt_long', 'modal' => false, 'matches' => ['reports.expenses']],
                        // Externe Auszahlungen: sensible Vergütungsdaten → nur für Payroll-Berechtigte.
                        $user?->can(Permission::UserPayrollManage->value)
                            ? ['route' => 'reports.external-payouts', 'label' => __('Externe Auszahlungen'), 'icon' => 'payments', 'modal' => false, 'matches' => ['reports.external-payouts']]
                            : null,
                        // ArbZG-Compliance auf Ist-Arbeitszeit (Feature 006): nur für Compliance-Berechtigte.
                        $user?->can(Permission::ComplianceViewAny->value)
                            ? ['route' => 'reports.arbzg-compliance', 'label' => __('compliance.report.nav'), 'icon' => 'gavel', 'modal' => false, 'matches' => ['reports.arbzg-compliance']]
                            : null,
                        $user?->isAdmin()
                            ? ['route' => 'reports.audit-activity', 'label' => __('Audit-Aktivität'), 'icon' => 'security', 'modal' => false, 'matches' => ['reports.audit-activity']]
                            : null,
                    ]),
                ],
            ],
        ];
        $sidebarSections[] = [
            'key' => 'archive',
            'label' => __('Archiv'),
            'collapsible' => true,
            'items' => [
                ['route' => 'archive.index', 'label' => __('Archiv-Übersicht'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['archive.*']],
            ],
        ];

        return $sidebarSections;
    }

    /**
     * Modul-/Rechte-Filter + Per-User-Ausblendungen auf den Sidebar-Bauplan
     * (identisch zur früheren Blade-Logik; Ausblendungen greifen ZULETZT).
     */

    /**
     * Genau EIN Sidebar-Eintrag wird als aktiv markiert — der spezifischste.
     *
     * Aktiv-Muster überdecken einander zwangsläufig: `quotes.*` (Belegfluss)
     * trifft auch `quotes.follow-ups.index` (Angebote nachfassen). Ohne
     * Rangfolge leuchten dann zwei Punkte, und keiner sagt, wo man ist.
     * Gewinner ist das längste passende Muster; ein Muster ohne Platzhalter
     * schlägt bei gleicher Länge eines mit.
     *
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public function markActiveItem(array $sections): array {
        $best = null;
        $bestScore = 0;

        foreach ($sections as $si => $section) {
            foreach (($section['items'] ?? []) as $ii => $item) {
                $score = $this->matchScore($item);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = [$si, null, $ii];
                }
            }
            foreach (($section['groups'] ?? []) as $gi => $group) {
                foreach (($group['items'] ?? []) as $ii => $item) {
                    $score = $this->matchScore($item);
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $best = [$si, $gi, $ii];
                    }
                }
            }
        }

        if ($best === null) {
            return $sections;
        }

        [$si, $gi, $ii] = $best;
        if ($gi === null) {
            $sections[$si]['items'][$ii]['active'] = true;
        } else {
            $sections[$si]['groups'][$gi]['items'][$ii]['active'] = true;
        }

        return $sections;
    }

    /**
     * Kurze Sidebar (Phase 200): ein langer Bereich mit `landing` wird ein Link
     * auf seine Übersicht, einer mit `areas` zeigt je Gruppe einen Link auf die
     * Bereichsseite, ein Bereich mit genau einem Eintrag wird dieser Eintrag.
     * Reine Darstellung — Einträge, Schlüssel und Filter bleiben unberührt.
     *
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public function presentSidebar(array $sections): array {
        $areaKey = request()->routeIs('nav.area') ? (string) request()->route('group') : null;

        foreach ($sections as $si => $section) {
            /** @var list<array<string, mixed>> $groups */
            $groups = \is_array($section['groups'] ?? null) ? $section['groups'] : [];
            /** @var list<array<string, mixed>> $items */
            $items = $groups !== []
                ? array_merge(...array_map(static fn(array $g): array => array_values((array) ($g['items'] ?? [])), $groups))
                : array_values((array) ($section['items'] ?? []));
            $long = \count($items) >= self::SIDEBAR_COLLAPSE_FROM;
            $hasActive = array_any($items, static fn(array $it): bool => (bool) ($it['active'] ?? false));

            if (\count($items) === 1) {
                $sections[$si]['link'] = [
                    'route' => (string) $items[0]['route'],
                    'route_params' => $items[0]['route_params'] ?? [],
                    'icon' => (string) ($items[0]['icon'] ?? 'circle'),
                    'modal' => (bool) ($items[0]['modal'] ?? false),
                    'active' => $hasActive,
                ];
            } elseif ($long && isset($section['landing']) && $this->gate->allows((string) $section['landing'])) {
                $sections[$si]['link'] = [
                    'route' => (string) $section['landing'],
                    'route_params' => [],
                    'icon' => (string) ($section['icon'] ?? 'folder'),
                    'modal' => false,
                    'active' => $hasActive,
                ];
            } elseif ($long && ! empty($section['areas'])) {
                foreach ($groups as $gi => $group) {
                    $sections[$si]['groups'][$gi]['area'] = true;
                    $sections[$si]['groups'][$gi]['active'] = $areaKey === (string) ($group['key'] ?? '')
                        || array_any((array) ($group['items'] ?? []), static fn(array $it): bool => (bool) ($it['active'] ?? false));
                }
            }
        }

        return $sections;
    }

    /**
     * Bereich oder Gruppe einer Bereichsseite aus der gefilterten Sidebar des
     * Nutzers: der Schlüssel einer Gruppe zeigt sie mit ihren Nachbarn, der
     * Schlüssel eines Bereichs alle seine Gruppen. `null`, wenn er sie nicht sieht.
     *
     * @param  list<array<string, mixed>>  $sections
     * @return array{section: array<string, mixed>, group: array<string, mixed>|null}|null
     */
    public function area(array $sections, string $key): ?array {
        foreach ($sections as $section) {
            foreach ((array) ($section['groups'] ?? []) as $group) {
                if ((string) ($group['key'] ?? '') === $key && ($group['items'] ?? []) !== []) {
                    return ['section' => $section, 'group' => $group];
                }
            }
        }
        foreach ($sections as $section) {
            if ((string) ($section['key'] ?? '') === $key) {
                return ['section' => $section, 'group' => null];
            }
        }

        return null;
    }

    /**
     * Spezifität des besten passenden Musters — 0, wenn keines passt.
     *
     * @param  array<string, mixed>  $item
     */
    private function matchScore(array $item): int {
        /** @var list<string> $patterns */
        $patterns = $item['matches'] ?? [(string) ($item['route'] ?? '')];
        $score = 0;

        foreach ($patterns as $pattern) {
            if ($pattern === '' || ! request()->routeIs($pattern)) {
                continue;
            }

            // Länge ohne Platzhalter zählt doppelt, damit ein exaktes Muster
            // ein gleich langes Präfixmuster schlägt.
            $score = max($score, mb_strlen(rtrim($pattern, '*')) * 2 + (str_ends_with($pattern, '*') ? 0 : 1));
        }

        return $score;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  list<string>  $hidden
     * @return list<array<string, mixed>>
     */
    public function filterSidebar(array $sections, array $hidden = []): array {
        $moduleByKey = $this->moduleBySectionKey();
        $moduleByItemRoute = $this->moduleByItemRoute();
        $moduleByGroupKey = $this->moduleByGroupKey();

        $sections = array_values(array_filter(
            $sections,
            fn(array $s): bool => (! isset($moduleByKey[$s['key']]) || $this->features->isEnabled($moduleByKey[$s['key']]))
                && ! in_array(self::KEY_SECTION . (string) $s['key'], $hidden, true)
        ));

        // Jeder Eintrag folgt dem Modul-Gate seiner Route (E12, MVP-1101): sichtbar ist, was erreichbar ist.
        $itemVisible = fn(array $it): bool => (! isset($moduleByItemRoute[$it['route']]) || $this->features->isEnabled($moduleByItemRoute[$it['route']]))
            && $this->gate->allows(isset($it['route']) ? (string) $it['route'] : null)
            && ! in_array(self::KEY_ITEM . (string) $it['route'], $hidden, true);

        foreach ($sections as $i => $section) {
            if (! empty($section['items']) && is_array($section['items'])) {
                $sections[$i]['items'] = array_values(array_filter($section['items'], $itemVisible));
            }
            if (! empty($section['groups']) && is_array($section['groups'])) {
                $groups = array_filter(
                    $section['groups'],
                    fn(array $g): bool => (! isset($moduleByGroupKey[$g['key']]) || $this->features->isEnabled($moduleByGroupKey[$g['key']]))
                        && ! in_array(self::KEY_GROUP . (string) $g['key'], $hidden, true)
                );
                foreach ($groups as $gi => $group) {
                    $groups[$gi]['items'] = array_values(array_filter(
                        is_array($group['items'] ?? null) ? $group['items'] : [],
                        $itemVisible
                    ));
                }
                $sections[$i]['groups'] = array_values(array_filter($groups, static fn(array $g): bool => ! empty($g['items'])));
            }
        }

        // Leere Sektionen entfernen (weder Items noch Gruppen uebrig).
        return array_values(array_filter(
            $sections,
            static fn(array $s): bool => ! empty($s['items']) || ! empty($s['groups'])
        ));
    }

    /**
     * Schnellerstellungs-Gruppen („Neu …") VOR Filterung. Die Gruppen tragen
     * die Schlüssel ihrer thematischen Sidebar-Sektionen — wer eine Sektion
     * ausblendet, blendet die zugehörige Erstellgruppe mit aus.
     *
     * @return list<array<string, mixed>>
     */
    public function createGroupsBlueprint(): array {
        return [
            [
                'key' => 'work',
                'label' => __('Tagesgeschäft'),
                'items' => [
                    ['route' => 'diary.create', 'label' => __('Auftrag'), 'icon' => 'assignment'],
                    ['route' => 'time-entries.create', 'label' => __('Zeiteintrag'), 'icon' => 'timer'],
                    ['route' => 'timesheets.create', 'label' => __('Stundenzettel'), 'icon' => 'description'],
                    ['route' => 'admin-time-entries.create', 'label' => __('Verwaltungszeit'), 'icon' => 'schedule'],
                    ['route' => 'communication-notes.create', 'label' => __('communication.title.note'), 'icon' => 'sticky_note_2'],
                ],
            ],
            [
                'key' => 'plan',
                'label' => __('Planung'),
                'items' => [
                    ['route' => 'duty-plans.create', 'label' => __('Dienstplan'), 'icon' => 'event_available'],
                    ['route' => 'vacations.create', 'label' => __('Urlaub'), 'icon' => 'beach_access'],
                    ['route' => 'events.create', 'label' => __('Veranstaltung'), 'icon' => 'event'],
                    ['route' => 'travel-logs.create', 'label' => __('Fahrtbuch'), 'icon' => 'route'],
                    ['route' => 'expenses.create', 'label' => __('Spese'), 'icon' => 'receipt_long'],
                    ['route' => 'tours.create', 'label' => __('Tour'), 'icon' => 'directions_bus'],
                ],
            ],
            [
                'key' => 'fleet',
                'label' => __('Fuhrpark'),
                'items' => [
                    ['route' => 'vehicles.create', 'label' => __('Fahrzeug'), 'icon' => 'directions_car'],
                    ['route' => 'energy-logs.create', 'label' => __('Tank-/Ladelog'), 'icon' => 'local_gas_station'],
                ],
            ],
            // Belege (Feature 165, MVP-1191): Angebot und Rechnung als
            // Schnellaktion des kaufmännischen Einstiegs; Modul und Policy
            // filtert NavGate wie bei jeder anderen Gruppe.
            [
                'key' => 'billing',
                'label' => __('billing.feed.title'),
                'items' => [
                    ['route' => 'quotes.create', 'label' => __('Angebot'), 'icon' => 'request_quote'],
                    ['route' => 'invoices.create', 'label' => __('Rechnung'), 'icon' => 'receipt_long'],
                ],
            ],
            [
                'key' => 'master',
                'label' => __('Stammdaten'),
                'items' => [
                    ['route' => 'customers.create', 'label' => __('Kunde'), 'icon' => 'badge'],
                    ['route' => 'projects.create', 'label' => __('Projekt'), 'icon' => 'folder_special'],
                    ['route' => 'shift-types.create', 'label' => __('Schichttyp'), 'icon' => 'label'],
                    ['route' => 'qualifications.create', 'label' => __('Qualifikation'), 'icon' => 'verified'],
                ],
            ],
        ];
    }

    /**
     * Nicht registrierte Routen + nicht im Plan enthaltene Module entfernen,
     * Per-User-Ausblendungen anwenden, leere Gruppen verwerfen.
     *
     * @param  list<array<string, mixed>>  $groups
     * @param  list<string>  $hidden
     * @return list<array<string, mixed>>
     */
    public function filterCreateGroups(array $groups, array $hidden = []): array {
        $out = [];
        foreach ($groups as $group) {
            if (in_array(self::KEY_CREATE . (string) ($group['key'] ?? ''), $hidden, true)) {
                continue;
            }
            // Ausgeblendete Sidebar-Sektion blendet die gleichnamige Erstellgruppe mit aus ('master' hat keine Sektion).
            if (in_array(self::KEY_SECTION . (string) ($group['key'] ?? ''), $hidden, true)) {
                continue;
            }
            $items = array_values(array_filter(
                is_array($group['items'] ?? null) ? $group['items'] : [],
                fn(array $i): bool => Route::has((string) $i['route'])
                    && $this->gate->allows((string) $i['route'])
                    // Einzelne Schnellaktion ausgeblendet (`create:<route>`, Feature 165).
                    && ! in_array(self::KEY_CREATE . (string) $i['route'], $hidden, true)
            ));
            if ($items === []) {
                continue;
            }
            $group['items'] = $items;
            $out[] = $group;
        }

        return $out;
    }

    /**
     * Arbeitsbereich-Filter auf den (bereits modul-/rechte-/ausblende-gefilterten)
     * Sidebar-Bauplan (Feature 082, MVP-377). Rein kosmetisch, letzter Schritt.
     *
     * `$keep` ist eine Positivliste stabiler Schlüssel (`section:`/`group:`/
     * `item:`). `null` = kein Filter (Arbeitsbereich 'all' oder keiner). Ein
     * gelisteter Sektions-Schlüssel behält die ganze Sektion; ein Gruppen-/Item-
     * Schlüssel behält nur diesen Ausschnitt. Enthält der aktive Fokus keine
     * Referenz auf eine Sektion, verschwindet sie aus der Sidebar (bleibt aber
     * über Suche, Funktionskatalog und „Alle anzeigen" erreichbar).
     *
     * @param  list<array<string, mixed>>  $sections
     * @param  list<string>|null  $keep
     * @return list<array<string, mixed>>
     */
    public function applyFocus(array $sections, ?array $keep): array {
        if ($keep === null) {
            return $sections;
        }
        $set = array_flip($keep);

        $out = [];
        foreach ($sections as $section) {
            $sectionKept = isset($set[self::KEY_SECTION . (string) ($section['key'] ?? '')]);

            if (! empty($section['groups']) && \is_array($section['groups'])) {
                $groups = [];
                foreach ($section['groups'] as $group) {
                    if ($sectionKept || isset($set[self::KEY_GROUP . (string) ($group['key'] ?? '')])) {
                        $groups[] = $group;
                        continue;
                    }
                    $items = array_values(array_filter(
                        \is_array($group['items'] ?? null) ? $group['items'] : [],
                        static fn(array $it): bool => isset($set[self::KEY_ITEM . (string) ($it['route'] ?? '')])
                    ));
                    if ($items !== []) {
                        $group['items'] = $items;
                        $groups[] = $group;
                    }
                }
                if ($groups !== []) {
                    $section['groups'] = $groups;
                    $out[] = $section;
                }
                continue;
            }

            if (! empty($section['items']) && \is_array($section['items'])) {
                if ($sectionKept) {
                    $out[] = $section;
                    continue;
                }
                $items = array_values(array_filter(
                    $section['items'],
                    static fn(array $it): bool => isset($set[self::KEY_ITEM . (string) ($it['route'] ?? '')])
                ));
                if ($items !== []) {
                    $section['items'] = $items;
                    $out[] = $section;
                }
                continue;
            }

            if ($sectionKept) {
                $out[] = $section;
            }
        }

        return $out;
    }

    /**
     * Arbeitsbereich-Filter auf die Schnellerstellungs-Gruppen (MVP-377).
     * Behält eine Gruppe, wenn ihr Schlüssel als Sektion/Erstellgruppe im Fokus
     * gelistet ist; 'master' (Stammdaten) bleibt als übergreifende Gruppe immer.
     * `null` = kein Filter.
     *
     * Mit Eintragsfilter `$createKeep` (`create:<route>`, Feature 165,
     * MVP-1191) bleiben über alle Gruppen nur diese Aktionen; leere Gruppen
     * entfallen, auch 'master'.
     *
     * @param  list<array<string, mixed>>  $groups
     * @param  list<string>|null  $keep
     * @param  list<string>|null  $createKeep
     * @return list<array<string, mixed>>
     */
    public function applyFocusCreateGroups(array $groups, ?array $keep, ?array $createKeep = null): array {
        if ($createKeep !== null) {
            $wanted = array_flip($createKeep);
            $out = [];
            foreach ($groups as $group) {
                $items = array_values(array_filter(
                    \is_array($group['items'] ?? null) ? $group['items'] : [],
                    static fn(array $it): bool => isset($wanted[self::KEY_CREATE . (string) ($it['route'] ?? '')])
                ));
                if ($items !== []) {
                    $group['items'] = $items;
                    $out[] = $group;
                }
            }

            return $out;
        }

        if ($keep === null) {
            return $groups;
        }
        $set = array_flip($keep);

        $out = [];
        foreach ($groups as $group) {
            $key = (string) ($group['key'] ?? '');
            if (
                $key === 'master'
                || isset($set[self::KEY_SECTION . $key])
                || isset($set[self::KEY_CREATE . $key])
            ) {
                $out[] = $group;
            }
        }

        return $out;
    }

    /**
     * Anzahl überfälliger Forderungen für das Menü-Badge (Feature 105,
     * MVP-547). Bewusst UNABHÄNGIG vom Header-Zeitraum: eine Rechnung aus dem
     * Vormonat ist genau dann interessant, wenn man gerade nicht auf sie
     * schaut. Gezählt wird nur, was tatsächlich noch offen ist.
     */
    /**
     * Menüeinträge aktiver Plugins für ein Ziel (MVP-1037): Sidebar-Gruppe oder
     * `admin`. Aufrufe laufen gekapselt — ein fehlerhaftes Plugin fehlt nur.
     *
     * @return list<array<string, mixed>>
     */
    private function pluginNavItems(string $target): array {
        $user = Auth::user();
        if (! $user instanceof User) {
            return [];
        }
        $manager = app(PluginManager::class);
        $items = [];
        foreach ($manager->contributing()->filter(static fn ($p): bool => $p instanceof NavigationContributor) as $plugin) {
            /** @var NavigationContributor&\App\Plugins\Contracts\Plugin $plugin */
            $contributed = $manager->invoke($plugin, static fn (): array => $plugin->navigationItems($user));
            foreach (is_array($contributed) ? ($contributed[$target] ?? []) : [] as $item) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /** @return list<string> Treffer-Muster aktiver Plugins für einen Kern-Eintrag */
    private function pluginMatches(string $route): array {
        $manager = app(PluginManager::class);
        $patterns = [];
        foreach ($manager->contributing()->filter(static fn ($p): bool => $p instanceof NavigationContributor) as $plugin) {
            /** @var NavigationContributor&\App\Plugins\Contracts\Plugin $plugin */
            $matches = $manager->invoke($plugin, static fn (): array => $plugin->navigationMatches());
            array_push($patterns, ...(is_array($matches) ? ($matches[$route] ?? []) : []));
        }

        return $patterns;
    }

    /** Führt der Verein Pferde? Flag 60 s je Organisation (Leistungsanalyse 2026-11-02, perfc-10); die Abfrage läuft unter dem Org-Scope. */
    private function clubHasHorses(): bool {
        $organizationId = OrganizationContext::currentId() ?? Auth::user()?->organization_id;
        if ($organizationId === null) {
            return false;
        }

        return (bool) Cache::remember(
            'nav-flag:club-horses:' . (int) $organizationId,
            self::BADGE_TTL,
            static fn (): bool => \App\Models\Club\ClubHorse::query()->exists(),
        );
    }

    /** Zähler „Zuzuordnen“ im Rechnungseingang (Feature 163, MVP-1110); je Nutzer, weil vertrauliche Eingänge nicht jeder sieht. */
    private function incomingToAssignCount(): int {
        $user = Auth::user();
        $organizationId = OrganizationContext::currentId() ?? $user?->organization_id;
        if (! $user instanceof User || $organizationId === null || ! $user->canManageBilling()) {
            return 0;
        }

        return (int) Cache::remember(
            'nav-badge:incoming-assign:' . (int) $organizationId . ':' . (int) $user->id,
            self::BADGE_TTL,
            static fn (): int => \App\Models\Invoicing\IncomingEInvoice::query()->visibleTo($user)->awaitingAssignment()->count(),
        );
    }

    /**
     * Zähler „Nachfassen fällig" (Feature 112, MVP-601). Bewusst NUR die
     * fälligen Termine, nicht die ablaufenden Angebote: Ein Badge, das drei
     * verschiedene Dringlichkeiten zusammenzählt, sagt nichts mehr aus.
     */
    private function dueQuoteFollowUpCount(): int {
        /** @var User|null $user */
        $user = Auth::user();
        // Schluessel und Abfrage muessen dieselbe Organisation meinen: Die
        // Abfrage laeuft unter der GEBUNDENEN Organisation, der Schluessel trug
        // die Heimat-Organisation des Nutzers. Ein Plattform-Betreiber im
        // Org-Wechsel legte damit die Zahl der fremden Organisation unter
        // seinem eigenen Schluessel ab (Sicherheitsaudit 2026-09-13).
        $organizationId = OrganizationContext::currentId() ?? $user?->organization_id;
        if ($user === null || $organizationId === null) {
            return 0;
        }

        return (int) Cache::remember(
            'nav-badge:quote-followup:' . (int) $organizationId,
            self::BADGE_TTL,
            static fn (): int => \App\Models\Sales\Quote::query()
                ->whereIn('status', \App\Enums\Sales\QuoteStatus::pending())
                ->whereNotNull('follow_up_at')
                ->whereNull('followed_up_at')
                ->where('follow_up_at', '<', Tz::today()->addDay())
                ->count(),
        );
    }

    private function overdueDocumentCount(): int {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null || $user->organization_id === null) {
            return 0;
        }
        if ($this->overdueDocumentCount !== null) {
            return $this->overdueDocumentCount; // Sidebar + Hauptnav fragen beide (A7)
        }

        return $this->overdueDocumentCount = (int) Cache::remember(
            'nav-badge:overdue-docs:' . (int) $user->organization_id,
            self::BADGE_TTL,
            fn (): int => $this->countOverdueDocuments((int) $user->organization_id),
        );
    }

    private function countOverdueDocuments(int $organizationId): int {
        $today = Tz::today()->toDateString();

        $invoices = \App\Models\Invoicing\Invoice::query()
            ->whereIn('status', [\App\Enums\Invoicing\InvoiceStatus::Issued, \App\Enums\Invoicing\InvoiceStatus::PartiallyPaid])
            ->whereNotNull('due_on')
            ->where('due_on', '<', $today)
            ->count();

        // Überfällige Belege der Buchhaltungsprogramme (MVP-1034, über den Contract).
        $vouchers = app(\App\Services\Billing\Contracts\ExternalRevenue::class)->overdueCount($organizationId, $today);

        return $invoices + $vouchers;
    }

    /**
     * Hauptbuch-Arbeitsplatz (Feature 125) nur anbieten, wenn die Org lokal
     * führt oder führte — Fachanwendungs-/Vorstufen-Orgs sehen nur die
     * Einrichtung. Memoisiert pro Instanz (Sidebar + Berichte fragen beide).
     */
    private function localLedgerVisible(): bool {
        if ($this->localLedgerVisible !== null) {
            return $this->localLedgerVisible;
        }

        $organization = app()->bound('currentOrganization') ? app('currentOrganization') : null;

        return $this->localLedgerVisible = $organization instanceof \App\Models\Platform\Organization
            && $this->condition('accounting.local_ledger', null, $organization);
    }

    /**
     * Hauptnavigation (Header): pro Modus eine Liste mit Routenname + Label.
     *
     * @return list<array<string, mixed>>
     */
    private function mainNavItems(User $user, bool $isLegacyMode, string $indexRoute): array {
        return $isLegacyMode
            ? [
                ['route' => 'legacy.diary.week', 'label' => __('Wochenansicht'), 'icon' => 'calendar_view_week', 'modal' => false, 'matches' => ['legacy.diary.week']],
                ['route' => $indexRoute, 'label' => __('Arbeitsliste'), 'icon' => 'list_alt', 'modal' => false, 'matches' => [$indexRoute, 'legacy.oncall.*', 'legacy.notdienst.*']],
                ['route' => 'legacy.callcenter.notdienst', 'label' => __('Zentrale'), 'icon' => 'support_agent', 'modal' => false, 'matches' => ['legacy.callcenter.*', 'legacy.overview.*']],
                // Support-Portal des Altsystems: wie dort nur für die Bürokonten (Legacy-Admins) und den Plattformbetrieb.
                ...(LegacyBridge::canManageLegacy($user)
                    ? [['route' => 'legacy.support.orders.index', 'label' => __('legacy_support.nav.orders'), 'icon' => 'support', 'modal' => false, 'matches' => ['legacy.support.orders.*', 'legacy.support.archive.*', 'legacy.support.mail.*']]]
                    : []),
            ]
            : [
                ['route' => $indexRoute, 'label' => __('Arbeitsliste'), 'icon' => 'list_alt', 'modal' => false, 'matches' => [$indexRoute, 'diary.*']],
                ['route' => 'week.index', 'label' => __('Wochenansicht'), 'icon' => 'calendar_view_week', 'modal' => false, 'matches' => ['week.index']],
                ['route' => 'calendar.index', 'label' => __('Kalender'), 'icon' => 'calendar_month', 'modal' => false, 'matches' => ['calendar.index', 'calendar.appointments.*', 'calendar.shares.*']],
                ['route' => 'kanban.index', 'label' => __('Kanban'), 'icon' => 'view_kanban', 'modal' => false, 'matches' => ['kanban.index']],
                ['route' => 'chat.index', 'label' => __('Chat'), 'icon' => 'forum', 'modal' => false, 'matches' => ['chat.*']],
                ['route' => 'duty-plans.index', 'label' => __('Dienstpläne'), 'icon' => 'event_available', 'modal' => false, 'matches' => ['duty-plans.*']],
                ['route' => 'schedule.index', 'label' => __('Schichtplan'), 'icon' => 'schedule', 'modal' => false, 'matches' => ['schedule.*']],
                ['route' => 'timesheets.index', 'label' => __('Stundenzettel'), 'icon' => 'description', 'modal' => false, 'matches' => ['timesheets.*', 'projects.timesheets.*']],
                ['route' => 'customers.index', 'label' => __('Kunden'), 'icon' => 'badge', 'modal' => false, 'matches' => ['customers.*']],
                ['route' => 'customer-queries.index', 'label' => __('customer-query.title'), 'icon' => 'contact_support', 'modal' => false, 'matches' => ['customer-queries.*']],
                ['route' => 'customer-intakes.index', 'label' => __('customer_intake.title'), 'icon' => 'move_to_inbox', 'modal' => false, 'matches' => ['customer-intakes.*']],
                // Phase 206: Änderungsmeldungen (Feature 218)
                ['route' => 'customer-change-requests.index', 'label' => __('portal_changes.title'), 'icon' => 'manage_accounts', 'modal' => false, 'matches' => ['customer-change-requests.*']],
                // Feature 119: Rundschreiben sitzen beim Kundenstamm, nicht im Marketing.
                ['route' => 'circulars.index', 'label' => __('circular.title'), 'icon' => 'campaign', 'modal' => false, 'matches' => ['circulars.*']],
                ['route' => 'suppliers.index', 'label' => __('Lieferanten'), 'icon' => 'local_shipping', 'modal' => false, 'matches' => ['suppliers.*']],
                ['route' => 'products.index', 'label' => __('products.title.index'), 'icon' => 'category', 'modal' => false, 'matches' => ['products.*']],
                ['route' => 'articles.index', 'label' => __('article.title'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['articles.*']],
                ['route' => 'warehouses.index', 'label' => __('inventory.title'), 'icon' => 'warehouse', 'modal' => false, 'matches' => ['warehouses.*', 'inventory.*']],
                ['route' => 'manufacturing-orders.index', 'label' => __('manufacturing.order.title'), 'icon' => 'precision_manufacturing', 'modal' => false, 'matches' => ['manufacturing-orders.*']],
                ['route' => 'deliveries.index', 'label' => __('manufacturing.delivery_list.title'), 'icon' => 'local_shipping', 'modal' => false, 'matches' => ['deliveries.*']],
                ['route' => 'serials.index', 'label' => __('inventory.serial.title'), 'icon' => 'tag', 'modal' => false, 'matches' => ['serials.*']],
                ['route' => 'purchase-orders.index', 'label' => __('procurement.title'), 'icon' => 'shopping_cart', 'modal' => false, 'matches' => ['purchase-orders.*']],
                ['route' => 'supplier-catalogs.index', 'label' => __('procurement.catalog.title'), 'icon' => 'import_export', 'modal' => false, 'matches' => ['supplier-catalogs.*']],
                ['route' => 'b2b-catalog.index', 'label' => __('b2b_catalog.title'), 'icon' => 'storefront', 'modal' => false, 'matches' => ['b2b-catalog.*']],
                ['route' => 'pricing-margin-rules.index', 'label' => __('procurement.margin.title'), 'icon' => 'percent', 'modal' => false, 'matches' => ['pricing-margin-rules.*']],
                ['route' => 'bill-of-quantities.index', 'label' => __('gaeb.title'), 'icon' => 'request_quote', 'modal' => false, 'matches' => ['bill-of-quantities.*']],
                ['route' => 'inventory.scan', 'label' => __('inventory.scan.title'), 'icon' => 'qr_code_scanner', 'modal' => false, 'matches' => ['inventory.scan*']],
                ['route' => 'work-centers.index', 'label' => __('manufacturing.capacity.title'), 'icon' => 'event_available', 'modal' => false, 'matches' => ['work-centers.*']],
                ['route' => 'inventory.lots', 'label' => __('inventory.lot.title'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['inventory.lots*']],
                ['route' => 'inventory.label-templates.index', 'label' => __('inventory.label_template.title'), 'icon' => 'label', 'modal' => false, 'matches' => ['inventory.label-templates.*']],
                ['route' => 'projects.index', 'label' => __('Projekte'), 'icon' => 'folder_special', 'modal' => false, 'matches' => ['projects.*']],
                ['route' => 'billing.feed', 'label' => __('billing.feed.title'), 'icon' => 'receipt_long', 'modal' => false, 'matches' => ['billing.feed', 'invoices.*', 'quotes.*', ...$this->pluginMatches('billing.feed')], 'badge' => $this->overdueDocumentCount()],
                ['route' => 'finance.incoming-invoices.index', 'label' => __('Rechnungseingang'), 'icon' => 'move_to_inbox', 'modal' => false, 'matches' => ['finance.incoming-invoices.*'], 'badge' => $this->incomingToAssignCount()],
                ['route' => 'finance.transfers.index', 'label' => __('finance.title.menu'), 'icon' => 'outbox', 'modal' => false, 'matches' => ['finance.transfers.*']],
                ['route' => 'finance.reconciliation.index', 'label' => __('bank.title.menu'), 'icon' => 'account_balance', 'modal' => false, 'matches' => ['finance.reconciliation.*', 'finance.bank-accounts.*']],
                ...$this->pluginNavItems('sales-billing'),
                ...(Gate::allows(Permission::CashView->value)
                    ? [['route' => 'cash-registers.index', 'label' => __('Kassenbuch'), 'icon' => 'point_of_sale', 'modal' => false, 'matches' => ['cash-registers.*']]]
                    : []),
                ['route' => 'events.index', 'label' => __('Veranstaltungen'), 'icon' => 'event', 'modal' => false, 'matches' => ['events.*']],
                ['route' => 'flex.index', 'label' => __('Arbeitszeitkonto'), 'icon' => 'hourglass_top', 'modal' => false, 'matches' => ['flex.*']],
                ['route' => 'archive.index', 'label' => __('Archiv'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['archive.*']],
            ];
    }

    /**
     * Verwaltungs- + Systemmenü (inkl. Plugin-Panels und Badges) — Reihenfolge
     * und Bedingungen unverändert aus der Blade-Vorlage übernommen.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>, 3: list<string>}
     */
    private function headerMenus(User $user, bool $isLegacyMode): array {
        $manageNavItems = [];
        $adminNavItems = [];
        $pluginPanelRoutes = []; // Routen aktiver Plugin-Panels (für Ungruppiert-Ausschluss)
        $pluginPanelItems = [];  // fertige Menü-Items der Plugin-Panels (eigene Systemmenü-Gruppe „Plugins")

        $isLegacyAdmin = LegacyBridge::isLegacyAdmin($user);
        $isGlobalAdmin = $user->isAdmin();
        $isPlatformAdmin = $user->isGlobalAdmin();

        // Zugriff für Legacy-Admins (ID ≤ 3/Namens-Fallback) UND echte App-Admins (Spatie-Rolle),
        // sonst sähe ein frisch angelegter Admin ohne Legacy-ID die Verwaltung nicht.
        $isAppAdmin = $isLegacyAdmin || $isGlobalAdmin;
        if ($isAppAdmin) {
            // Wie LegacyUserAdminController: Legacy-Admin oder Plattformbetrieb, nicht jeder Org-Admin.
            if ($isLegacyMode && LegacyBridge::canManageLegacy($user)) {
                $manageNavItems[] = ['route' => 'legacy.users.index', 'label' => __('user.employees'), 'icon' => 'group', 'modal' => false];
                $manageNavItems[] = ['route' => 'legacy.support.customers.index', 'label' => __('legacy_support.nav.customers'), 'icon' => 'badge', 'modal' => false];
            }
            if (! $isLegacyMode) {
                $manageNavItems[] = ['route' => 'holidays.index', 'label' => __('Feiertage'), 'icon' => 'celebration', 'modal' => false];
                $manageNavItems[] = ['route' => 'qualifications.index', 'label' => __('Qualifikationen'), 'icon' => 'workspace_premium', 'modal' => false];
                $manageNavItems[] = ['route' => 'event-categories.index', 'label' => __('Veranstaltungs-Kategorien'), 'icon' => 'category', 'modal' => false];
                $manageNavItems[] = ['route' => 'shift-types.index', 'label' => __('Schichttypen'), 'icon' => 'work_history', 'modal' => false];
                $manageNavItems[] = ['route' => 'materials.index', 'label' => __('Materialien'), 'icon' => 'inventory', 'modal' => false];
                $manageNavItems[] = ['route' => 'tags.index', 'label' => __('Tags'), 'icon' => 'label', 'modal' => false];
                if ($isPlatformAdmin) {
                    // Mandantenliste (Cross-Tenant) nur für Plattform-Betreiber.
                    $adminNavItems[] = ['route' => 'admin.organizations.index', 'label' => __('Organisationen'), 'icon' => 'corporate_fare', 'modal' => false];
                } elseif ($user->organization !== null) {
                    // Org-lokaler Admin: direkter Einstieg in die EIGENE Org (Route bindet per Sqid, nicht per ID).
                    $adminNavItems[] = ['route' => 'admin.organizations.edit', 'route_params' => [$user->organization->sqid], 'label' => __('Organisation'), 'icon' => 'corporate_fare', 'modal' => true];
                }
                $adminNavItems[] = ['route' => 'admin.branding.edit', 'label' => __('Branding'), 'icon' => 'palette', 'modal' => false];
                // Die Kachel verschwindet nach den Pflichtschritten (Phase 200); die Checkliste bleibt hier erreichbar.
                if ($user->organization !== null && Gate::allows(Permission::OrgOnboardingView->value)) {
                    $adminNavItems[] = ['route' => 'onboarding.index', 'label' => __('Onboarding'), 'icon' => 'rocket_launch', 'modal' => false, 'matches' => ['onboarding.*']];
                }
                // Datenschutz-Cockpit (MVP-005), SSO (Feature 057) und Demo-Mandant: waren nur per Direkt-URL erreichbar.
                if ($user->organization !== null && Gate::allows(Permission::PrivacyView->value)) {
                    $adminNavItems[] = ['route' => 'admin.privacy.index', 'label' => __('Datenschutz'), 'icon' => 'privacy_tip', 'modal' => false, 'matches' => ['admin.privacy.*']];
                }
                if (Gate::allows('manage-plugins')) {
                    $adminNavItems[] = ['route' => 'admin.sso.index', 'label' => __('sso.title'), 'icon' => 'vpn_key', 'modal' => false, 'matches' => ['admin.sso.*']];
                }
                if ($isPlatformAdmin && $user->organization !== null && Gate::allows(Permission::OrgDemoSeed->value)) {
                    $adminNavItems[] = ['route' => 'admin.demo.index', 'label' => __('Demo-Mandant'), 'icon' => 'science', 'modal' => false, 'matches' => ['admin.demo.*']];
                }
                // Eigene Felder je Träger (MVP-868).
                if (Gate::allows(Permission::OrganizationCustomFieldsManage->value)) {
                    $adminNavItems[] = ['route' => 'admin.custom-fields.index', 'label' => __('fields.custom.title'), 'icon' => 'dashboard_customize', 'modal' => false, 'matches' => ['admin.custom-fields.*']];
                }
                // Such-Synonyme (Feature 153): wirken auf die Suche der ganzen Organisation.
                if (Gate::allows('viewAny', \App\Models\Search\SearchSynonymGroup::class)) {
                    $adminNavItems[] = ['route' => 'admin.search-synonyms.index', 'label' => __('search.synonyms.title'), 'icon' => 'manage_search', 'modal' => false, 'matches' => ['admin.search-synonyms.*']];
                }
                // PDF-Dokumentdesign/CI-Basisdesign (Feature 076, Ausbau #83): war bislang nur per Direkt-URL erreichbar.
                $adminNavItems[] = ['route' => 'admin.document-design.index', 'label' => __('document_design.title'), 'icon' => 'design_services', 'modal' => false, 'matches' => ['admin.document-design.*']];
                // Nummernkreise: war nur per Direkt-URL erreichbar; dort wählt man auch, wer Kunden- und Lieferantennummern vergibt (MVP-1130).
                if (Gate::allows('manage', \App\Models\Numbering\NumberFormat::class)) {
                    $adminNavItems[] = ['route' => 'admin.number-formats.index', 'label' => __('Nummernkreise'), 'icon' => 'pin', 'modal' => false, 'matches' => ['admin.number-formats.*']];
                }
                // Buchhaltungswechsel (MVP-653): nur mit ausdrücklicher Berechtigung.
                if (Gate::allows(Permission::AccountingMigrationManage->value)) {
                    $adminNavItems[] = ['route' => 'admin.accounting-migration.index', 'label' => __('accounting_migration.title'), 'icon' => 'swap_horiz', 'modal' => false, 'matches' => ['admin.accounting-migration.*']];
                }
                $adminNavItems[] = ['route' => 'admin.themes.index', 'label' => __('Themes'), 'icon' => 'format_paint', 'modal' => false, 'matches' => ['admin.themes.*']];
                if (Gate::allows(Permission::OrganizationScopeManage->value)) {
                    $adminNavItems[] = ['route' => 'admin.scope.index', 'label' => __('scope.title.index'), 'icon' => 'tune', 'modal' => false, 'matches' => ['admin.scope.*']];
                    $adminNavItems[] = ['route' => 'admin.workspaces.index', 'label' => __('scope.focus.admin.title'), 'icon' => 'dashboard_customize', 'modal' => false, 'matches' => ['admin.workspaces.*']];
                }
                $adminNavItems[] = ['route' => 'admin.entry-types.index', 'label' => __('Eintragstypen'), 'icon' => 'category', 'modal' => false];
                $adminNavItems[] = ['route' => 'admin.classifications.index', 'label' => __('Klassifikationen'), 'icon' => 'category_search', 'modal' => false];
                $adminNavItems[] = ['route' => 'admin.classification-requirements.index', 'label' => __('Pflichtregeln'), 'icon' => 'rule_settings', 'modal' => false];
                $adminNavItems[] = ['route' => 'admin.branch-profiles.index', 'label' => __('Branchenprofile'), 'icon' => 'storefront', 'modal' => false];
                $adminNavItems[] = ['route' => 'admin.expense-categories.index', 'label' => __('Spesenkategorien'), 'icon' => 'receipt_long', 'modal' => false];
                $adminNavItems[] = ['route' => 'admin.per-diem-rates.index', 'label' => __('Verpflegungspauschalen'), 'icon' => 'restaurant_menu', 'modal' => false];
                $adminNavItems[] = ['route' => 'admin.automations.index', 'label' => __('Automatisierungen'), 'icon' => 'bolt', 'modal' => false];
                if (Gate::allows(Permission::NotificationRuleViewAny->value)) {
                    $adminNavItems[] = ['route' => 'admin.notification-rules.index', 'label' => __('notification.title.rules'), 'icon' => 'notifications_active', 'modal' => false];
                }
                if (Gate::allows(Permission::WebhookViewAny->value)) {
                    $adminNavItems[] = ['route' => 'admin.webhooks.index', 'label' => __('integration.webhook.title.index'), 'icon' => 'webhook', 'modal' => false, 'matches' => ['admin.webhooks.*']];
                }
                if (Gate::allows('viewAny', \App\Models\CloudIntake\CloudDocumentConnection::class)) {
                    $adminNavItems[] = ['route' => 'admin.cloud-intake.index', 'label' => __('cloud_intake.title.index'), 'icon' => 'cloud_download', 'modal' => false, 'matches' => ['admin.cloud-intake.*']];
                }
                // DomainReselling-Verbindungen (Feature 083): gegated via module.domain.
                if (Gate::allows('viewAny', \App\Models\Domain\DomainProviderConnection::class)) {
                    $adminNavItems[] = ['route' => 'admin.domain-provider.index', 'label' => __('domain.title.connections'), 'icon' => 'dns', 'modal' => false, 'matches' => ['admin.domain-provider.*']];
                }
                // KI-Dienste (Feature 025, MVP-400): gegated via module.ai.
                if (Gate::allows('viewAny', \App\Models\Ai\AiProviderConnection::class)) {
                    $adminNavItems[] = ['route' => 'admin.ai.index', 'label' => __('ai.title.connections'), 'icon' => 'smart_toy', 'modal' => false, 'matches' => ['admin.ai.*']];
                }
                // Cloud-Backupziele (Feature 017 Phase 32): nur Plattform-Admin.
                if (Gate::allows('viewAny', \App\Models\Backup\BackupTargetConnection::class)) {
                    $adminNavItems[] = ['route' => 'admin.backup-targets.index', 'label' => __('backup_targets.title'), 'icon' => 'cloud_upload', 'modal' => false, 'matches' => ['admin.backup-targets.*']];
                }
                if (Gate::allows(Permission::SurchargeRuleViewAny->value)) {
                    $adminNavItems[] = ['route' => 'admin.surcharge-rules.index', 'label' => __('surcharge.title.rules'), 'icon' => 'percent', 'modal' => false];
                }
                if (Gate::allows(Permission::CostCenterRuleViewAny->value)) {
                    $adminNavItems[] = ['route' => 'admin.cost-center-rules.index', 'label' => __('costcenter.title.rules'), 'icon' => 'account_balance', 'modal' => false];
                }
                // MVP-514 P2: freie Mandanten-Dimensionen (admin-gebunden wie Terminals).
                if (\Illuminate\Support\Facades\Auth::user()?->isAdmin() === true) {
                    $adminNavItems[] = ['route' => 'admin.time-dimensions.index', 'label' => __('allocation.dimensions.nav'), 'icon' => 'category', 'modal' => false, 'matches' => ['admin.time-dimensions.*']];
                    // MVP-522: Rollpläne (rollierende Dienst-Vorplanung).
                    $adminNavItems[] = ['route' => 'admin.shift-rotations.index', 'label' => __('Rollpläne'), 'icon' => 'event_repeat', 'modal' => false, 'matches' => ['admin.shift-rotations.*']];
                    // MVP-526: Zeitkonten-Verwaltung.
                    $adminNavItems[] = ['route' => 'admin.time-accounts.index', 'label' => __('Zeitkonten'), 'icon' => 'account_balance', 'modal' => false, 'matches' => ['admin.time-accounts.*']];
                    // MVP-528: Änderungsverlauf/Versionsvergleich auf der Audit-Kette.
                    $adminNavItems[] = ['route' => 'admin.audit-diff.index', 'label' => __('Änderungsverlauf'), 'icon' => 'difference', 'modal' => false, 'matches' => ['admin.audit-diff.*']];
                }
                if (Gate::allows(Permission::WageTypeMappingViewAny->value)) {
                    $adminNavItems[] = ['route' => 'admin.wage-type-mappings.index', 'label' => __('wage_types.title.index'), 'icon' => 'badge', 'modal' => false];
                }
                if (Gate::allows(Permission::ReportTargetManage->value)) {
                    $adminNavItems[] = ['route' => 'admin.report-targets.index', 'label' => __('reporting.target.nav'), 'icon' => 'flag', 'modal' => false];
                }
                if (Gate::allows(Permission::FinanceConfig->value)) {
                    $adminNavItems[] = ['route' => 'finance.bank-accounts.index', 'label' => __('bank.title.accounts'), 'icon' => 'account_balance', 'modal' => false];
                    // Steuerregelmatrix (Phase 23, MVP-242): Katalogpflege, deshalb beim System und nicht im Tagesgeschäft.
                    $adminNavItems[] = ['route' => 'finance.tax-rules.index', 'label' => __('Steuerregeln'), 'icon' => 'percent', 'modal' => false, 'matches' => ['finance.tax-rules.*']];
                    $adminNavItems[] = ['route' => 'admin.text-corrections.index', 'label' => __('textcorrections.title.index'), 'icon' => 'spellcheck', 'modal' => false, 'matches' => ['admin.text-corrections.*']];
                }
                if (Gate::allows(Permission::FormTemplateViewAny->value)) {
                    $adminNavItems[] = ['route' => 'form-templates.index', 'label' => __('form.title.templates'), 'icon' => 'assignment', 'modal' => false];
                }
                if (Gate::allows(Permission::ProtocolTemplateManage->value)) {
                    $adminNavItems[] = ['route' => 'protocol-templates.index', 'label' => __('protocol.template.title'), 'icon' => 'fact_check', 'modal' => false];
                }
                if (Gate::allows(Permission::ProcedureTemplateView->value)) {
                    $adminNavItems[] = ['route' => 'procedures.index', 'label' => __('procedure.title.templates'), 'icon' => 'rule', 'modal' => false, 'matches' => ['procedures.*']];
                }
                $adminNavItems[] = ['route' => 'admin.data.index', 'label' => __('Datentransfer'), 'icon' => 'sync_alt', 'modal' => false];
                if ($user->canManageBilling() && Route::has('admin.integration.inbox')) {
                    $iiOrg = $user->organization_id;
                    $iiOpen = $iiOrg !== null
                        ? (int) Cache::remember(
                            'nav-badge:integration-inbox:' . (int) $iiOrg,
                            self::BADGE_TTL,
                            static fn (): int => \App\Models\Integration\IntegrationInboxItem::query()
                                ->where('organization_id', $iiOrg)
                                ->where('status', IntegrationInboxStatus::Open)
                                ->count(),
                        )
                        : 0;
                    $adminNavItems[] = ['route' => 'admin.integration.inbox', 'label' => __('Zuordnungs-Inbox'), 'icon' => 'rule', 'modal' => false, 'matches' => ['admin.integration.*'], 'badge' => $iiOpen];
                }
                // Kommunikationsanbindungen (Feature 056) und Stempelterminals (Feature 061):
                // Postfächer, Messenger-Kanäle, Telefonie, Terminals — waren nur per Direkt-URL erreichbar.
                if (Gate::allows('manage-plugins')) {
                    $adminNavItems[] = ['route' => 'admin.mail.index', 'label' => __('mail.title'), 'icon' => 'mail', 'modal' => false, 'matches' => ['admin.mail.*']];
                    $adminNavItems[] = ['route' => 'admin.chat.index', 'label' => __('chat.title'), 'icon' => 'forum', 'modal' => false, 'matches' => ['admin.chat.*']];
                    $adminNavItems[] = ['route' => 'admin.cti.index', 'label' => __('cti.title'), 'icon' => 'call', 'modal' => false, 'matches' => ['admin.cti.*']];
                    $adminNavItems[] = ['route' => 'admin.terminals.index', 'label' => __('terminal.title'), 'icon' => 'point_of_sale', 'modal' => false, 'matches' => ['admin.terminals.*']];
                }
                // Datenführerschaft (Restpunkt 69): je Datenbereich ein führendes System.
                if ($user->organization !== null && Gate::allows('update', $user->organization)) {
                    $adminNavItems[] = ['route' => 'admin.data-ownership.index', 'label' => __('Datenführerschaft'), 'icon' => 'hub', 'modal' => false, 'matches' => ['admin.data-ownership.*']];
                }
                // Systemmenü-Beiträge aktiver Plugins (MVP-1037), z. B. Tarifprofil, Fernwartungs-Inbox.
                array_push($adminNavItems, ...$this->pluginNavItems('admin'));
            }
            if (! $isLegacyMode && Gate::allows('manage-access')) {
                $adminNavItems[] = ['route' => 'admin.access.index', 'label' => __('access.title.hub'), 'icon' => 'admin_panel_settings', 'modal' => false];
            }
            if (! $isLegacyMode) {
                if (Gate::allows('viewAny', \App\Models\Audit\AuditLog::class)) {
                    $adminNavItems[] = ['route' => 'audit.index', 'label' => __('Audit-Log'), 'icon' => 'fact_check', 'modal' => false];
                    // Aktivitäts-Feed (Feature 183): dieselbe Kette, lesbar — gleiches Recht.
                    $adminNavItems[] = ['route' => 'activity.index', 'label' => __('activity.title'), 'icon' => 'history', 'modal' => false];
                }
                if (Gate::allows('platform.license.view')) {
                    $adminNavItems[] = ['route' => 'admin.license.index', 'label' => __('Lizenz'), 'icon' => 'key', 'modal' => false];
                }
                if (Gate::allows(Permission::OrganizationBilling->value)) {
                    $adminNavItems[] = ['route' => 'admin.billing-profile.show', 'label' => __('platform_usage.billing_profile.title'), 'icon' => 'receipt', 'modal' => false];
                }
                if (Gate::allows(Permission::MetricsView->value)) {
                    // Betriebsmetriken sind eine plattformweite Sicht ohne
                    // Mandanten-Kontext (Sicherheitsscan 2026-08-23, S-02) —
                    // die beiden Nachbarseiten dagegen sind org-gescopt.
                    if (Auth::user()?->isGlobalAdmin() === true) {
                        $adminNavItems[] = ['route' => 'admin.metrics.index', 'label' => __('metrics.title.index'), 'icon' => 'monitoring', 'modal' => false];
                    }
                    // Feature-004-Restpunkt: Offline entstandene Daten sichtbar machen.
                    $adminNavItems[] = ['route' => 'admin.offline-sync.index', 'label' => __('Offline-Synchronisierung'), 'icon' => 'cloud_sync', 'modal' => false];
                    $adminNavItems[] = ['route' => 'admin.components.index', 'label' => __('isms.components.title'), 'icon' => 'receipt_long', 'modal' => false];
                }
                if (Gate::allows(Permission::SecurityView->value)) {
                    $adminNavItems[] = ['route' => 'admin.security.index', 'label' => __('security.title.index'), 'icon' => 'shield_lock', 'modal' => false];
                }
                if (Gate::allows(Permission::SecuritySessionsView->value)) {
                    $adminNavItems[] = ['route' => 'admin.sessions.index', 'label' => __('sessions.title.index'), 'icon' => 'devices', 'modal' => false, 'matches' => ['admin.sessions.*']];
                }
                // Anmelderichtlinie der Organisation (Feature 205).
                if (Gate::any([Permission::AuthPolicyManage->value, Permission::AuthLockdown->value])) {
                    $adminNavItems[] = ['route' => 'admin.login-policy.index', 'label' => __('login_policy.title.index'), 'icon' => 'admin_panel_settings', 'modal' => false, 'matches' => ['admin.login-policy.*']];
                }
                // Quelltext-Integrität (095) + Angriffserkennung (096):
                // installationsweit, daher nur für Plattform-Admins sichtbar.
                if (Auth::user()?->isGlobalAdmin() === true) {
                    $adminNavItems[] = ['route' => 'admin.ui-patterns.index', 'label' => __('ui_patterns.title'), 'icon' => 'widgets', 'modal' => false];
                    $adminNavItems[] = ['route' => 'admin.integrity.index', 'label' => __('Quelltext-Integrität'), 'icon' => 'verified_user', 'modal' => false];
                    $adminNavItems[] = ['route' => 'admin.security-events.index', 'label' => __('Angriffserkennung'), 'icon' => 'gpp_bad', 'modal' => false];
                }
                // Der Sicherungsstand gilt der Installation, nicht dem Mandanten.
                if (Auth::user()?->isGlobalAdmin() === true && Gate::allows(Permission::BackupView->value)) {
                    $adminNavItems[] = ['route' => 'admin.backup.status', 'label' => __('backup.title.status'), 'icon' => 'backup', 'modal' => false];
                }
                if (Gate::allows(Permission::PlatformSchedulerManage->value)) {
                    $adminNavItems[] = ['route' => 'admin.scheduler.index', 'label' => __('scheduler.title.index'), 'icon' => 'schedule', 'modal' => false];
                }
                if (Gate::allows(Permission::PlatformSettingsManage->value)) {
                    $adminNavItems[] = ['route' => 'admin.settings.index', 'label' => __('settingsregistry.title.index'), 'icon' => 'tune', 'modal' => false];
                }
                if (Gate::allows(Permission::PlatformOperationsManage->value)) {
                    $adminNavItems[] = ['route' => 'admin.maintenance-windows.index', 'label' => __('maintenance.window.title'), 'icon' => 'engineering', 'modal' => false];
                }
                // Badge = aktive Aufgaben der Org: gecachter Count (kein Query/Request), Invalidierung via OperationsTask::booted.
                if (Gate::allows(Permission::PlatformOperationsView->value)) {
                    $opsOrg = $user->organization_id;
                    $opsOpen = $opsOrg !== null
                        ? (int) Cache::remember(
                            \App\Models\Project\OperationsTask::navBadgeCacheKey((int) $opsOrg),
                            \App\Models\Project\OperationsTask::NAV_BADGE_TTL,
                            static fn(): int => \App\Models\Project\OperationsTask::query()
                                ->where('organization_id', $opsOrg)
                                ->active()
                                ->count(),
                        )
                        : 0;
                    $adminNavItems[] = ['route' => 'admin.operations.index', 'label' => __('operations.title.index'), 'icon' => 'task_alt', 'modal' => false, 'badge' => $opsOpen];
                }
                if (Gate::allows(Permission::ProblemReportManage->value)) {
                    $adminNavItems[] = ['route' => 'admin.problem-reports.index', 'label' => __('problemreport.title.inbox'), 'icon' => 'flag', 'modal' => false];
                }
                // Wünsche der Organisationen (Feature 206, MVP-1659/1677): Plattformsicht, nur Plattform-Betreiber.
                if ($isPlatformAdmin) {
                    $adminNavItems[] = ['route' => 'admin.wishes.index', 'label' => __('wishes.platform.nav'), 'icon' => 'lightbulb', 'modal' => false, 'matches' => ['admin.wishes.*']];
                }
                // Diagnose (Plattform-Betreiber) und Supportbericht: waren nur per Direkt-URL erreichbar.
                if ($isPlatformAdmin && Gate::allows(Permission::PlatformDiagnosticsView->value)) {
                    $adminNavItems[] = ['route' => 'admin.diagnostics.index', 'label' => __('Diagnose'), 'icon' => 'troubleshoot', 'modal' => false, 'matches' => ['admin.diagnostics.*']];
                }
                if (Gate::allows(Permission::PlatformSupportExport->value)) {
                    $adminNavItems[] = ['route' => 'admin.support.report.index', 'label' => __('Supportbericht'), 'icon' => 'summarize', 'modal' => false, 'matches' => ['admin.support.report.*']];
                }
                if (Gate::allows(Permission::SupportGrantManage->value)) {
                    $adminNavItems[] = ['route' => 'admin.support.grants.index', 'label' => __('Supportfreigaben'), 'icon' => 'support_agent', 'modal' => false];
                }
                if (Gate::allows('whistleblowing.settings.manage')) {
                    $adminNavItems[] = ['route' => 'whistleblowing.portal.edit', 'label' => __('Meldeportal'), 'icon' => 'campaign', 'modal' => false];
                }
                $adminNavItems[] = ['route' => 'admin.plugins.index', 'label' => __('Plugins'), 'icon' => 'extension', 'modal' => false];
                // Zähler offener Plugin-Fehler (Review 2026-08, W4c/E5) — 60 s
                // gecacht, org-gescopet (eigene Org + globale Fehler).
                $peOrg = (int) (auth()->user()->organization_id ?? 0);
                $peOpen = (int) Cache::remember(
                    'nav-badge:plugin-errors:' . $peOrg,
                    60,
                    static fn(): int => \App\Models\Platform\PluginError::query()
                        ->whereNull('acknowledged_at')
                        ->where(static function ($q) use ($peOrg): void {
                            $q->whereNull('organization_id')->orWhere('organization_id', $peOrg);
                        })
                        ->count(),
                );
                $adminNavItems[] = ['route' => 'admin.plugin-errors.index', 'label' => __('Plugin-Fehler'), 'icon' => 'bug_report', 'modal' => false, 'badge' => $peOpen];

                // Aktive Plugins mit eigenem Admin-Panel dynamisch ins Systemmenü („Plugins").
                foreach (app(PluginManager::class)->enabled() as $plugin) {
                    $panel = $plugin->adminPanel();
                    if ($panel === null || empty($panel['route'])) {
                        continue;
                    }
                    $routeDef = Route::getRoutes()->getByName((string) $panel['route']);
                    if ($routeDef === null) {
                        continue; // Route (noch) nicht registriert – Plugin liefert sie ggf. erst bei Aktivierung
                    }
                    // admin.plugins.edit/{plugin}: Parameter mit Plugin-ID füllen, sonst wirft route() beim Rendern.
                    $params = count($routeDef->parameterNames()) > 0 ? [$plugin->id()] : [];
                    $item = [
                        'route' => (string) $panel['route'],
                        'route_params' => $params,
                        'label' => $panel['label'] ?? $plugin->name(),
                        'icon' => $panel['icon'] ?? 'extension',
                        'hint' => $plugin->description(),
                        // admin.plugins.edit rendert nur das Settings-Modal-Fragment → als Modal-Trigger öffnen.
                        'modal' => $panel['route'] === 'admin.plugins.edit',
                    ];
                    $adminNavItems[] = $item;
                    $pluginPanelItems[] = $item;
                    $pluginPanelRoutes[] = (string) $panel['route'];
                }
            }
            // Legacy-Migration ist installationsweit (Sicherheitsaudit 2026-09-17): nur der Plattform-Betreiber.
            if ($isPlatformAdmin) {
                $adminNavItems[] = ['route' => 'admin.legacy-migration.index', 'label' => __('Legacy-Migration'), 'icon' => 'sync_alt', 'modal' => false];
            }
        }
        if (! $isLegacyMode && (Gate::allows('manage-members') || $user->can(Permission::UserViewAny->value) || $user->can(Permission::UserPayrollManage->value))) {
            // Admin, Mitarbeiterliste lesend (user.viewAny) oder Personal-/Lohndaten.
            $manageNavItems[] = ['route' => 'org.members.index', 'label' => __('user.employees'), 'icon' => 'group', 'modal' => false];
        } elseif (! $isLegacyMode && $isPlatformAdmin) {
            // Plattform-Betreiber ohne Org-Kontext: Link auf Mandanten-Verwaltung zur Zuordnung.
            $manageNavItems[] = ['route' => 'admin.organizations.index', 'label' => __('user.employees'), 'icon' => 'group', 'modal' => false];
        }
        if (! $isLegacyMode && $user->can(Permission::TeamViewAny->value)) {
            $manageNavItems[] = ['route' => 'teams.index', 'label' => __('Teams'), 'icon' => 'groups', 'modal' => false];
        }
        if (! $isLegacyMode && $user->can(Permission::UserPayrollManage->value)) {
            $manageNavItems[] = ['route' => 'payroll.index', 'label' => __('Lohn & SV'), 'icon' => 'payments', 'modal' => false];
        }
        // Belegtexte pflegt die Buchhaltung, nicht nur die Verwaltung (Feature 186).
        if (! $isLegacyMode && $user->canManageBilling()) {
            $manageNavItems[] = ['route' => 'admin.text-blocks.index', 'label' => __('textblocks.title.index'), 'icon' => 'text_snippet', 'modal' => false, 'matches' => ['admin.text-blocks.*']];
            $manageNavItems[] = ['route' => 'admin.invoice-mail-templates.index', 'label' => __('Mail-Templates'), 'icon' => 'mail', 'modal' => false, 'matches' => ['admin.invoice-mail-templates.*']];
        }
        if (! $isLegacyMode) {
            $manageNavItems[] = ['route' => 'activity-categories.index', 'label' => __('Tätigkeitskategorien'), 'icon' => 'category', 'modal' => false];
        }
        // Phase 206: Ansprechpartner je Bereich und Geburtstage (Feature 217).
        if (! $isLegacyMode && $user->can(Permission::CustomerContactAreasManage->value)) {
            $manageNavItems[] = ['route' => 'admin.contact-areas.index', 'label' => __('contact_areas.title'), 'icon' => 'contacts', 'modal' => false, 'matches' => ['admin.contact-areas.*']];
        }
        // Phase 206: Anfrageformulare der Website (Feature 219).
        if (! $isLegacyMode && $user->can(Permission::LeadsWebformManage->value)) {
            $manageNavItems[] = ['route' => 'leads.web-forms.index', 'label' => __('web_inquiry.admin.title'), 'icon' => 'contact_mail', 'modal' => false, 'matches' => ['leads.web-forms.*']];
        }
        // Phase 206: Fachquellen des Wissens-Radars (Feature 191, MVP-2078).
        if (! $isLegacyMode && $user->can(Permission::KnowledgeSourcesManage->value)) {
            $manageNavItems[] = ['route' => 'knowledge.sources.index', 'label' => __('knowledge_pages.radar.sources_title'), 'icon' => 'rss_feed', 'modal' => false, 'matches' => ['knowledge.sources.*']];
        }

        return [$adminNavItems, $manageNavItems, $pluginPanelItems, $pluginPanelRoutes];
    }

    /**
     * Benutzermenü (Profil-Dropdown); `group` nennt die Überschrift (`scope.user_menu.<group>`).
     *
     * @return list<array<string, mixed>>
     */
    private function userNavItems(bool $isLegacyMode): array {
        $userNavItems = [];
        if (! $isLegacyMode) {
            $userNavItems[] = ['route' => 'account.profile.edit', 'label' => __('Profil bearbeiten'), 'icon' => 'person', 'group' => 'account', 'modal' => true];
            $userNavItems[] = ['route' => 'account.work-schedule', 'label' => __('Arbeitszeit-Modell'), 'icon' => 'schedule', 'group' => 'account', 'modal' => true];
            // Eigenauskunft Personalakte (Feature 141): eigene Akte lesend.
            $userNavItems[] = ['route' => 'account.personnel-file', 'label' => __('hr.personnel_file.nav'), 'icon' => 'folder_shared', 'group' => 'account', 'modal' => false];
            $userNavItems[] = ['route' => 'account.calendar.show', 'label' => __('Kalender-Abo'), 'icon' => 'calendar_month', 'group' => 'personal', 'modal' => false];
            // Gespeicherte Filter verwalten — die Seite war sonst nur per Adresse erreichbar.
            $userNavItems[] = ['route' => 'filter-presets.index', 'label' => __('Gespeicherte Filter'), 'icon' => 'filter_alt', 'group' => 'personal', 'modal' => false];
            // Eigene Unterweisungen mit Bestätigung und Vorsorgetermine (MVP-986).
            $userNavItems[] = ['route' => 'safety.instructions.mine', 'label' => __('safety.register.nav.mine'), 'icon' => 'health_and_safety', 'group' => 'personal', 'modal' => false];
            // Persönlicher Einstieg (MVP-911), auch nach dem Ausblenden der Kachel erreichbar.
            $userNavItems[] = ['route' => 'me.onboarding', 'label' => __('onboarding.personal.title'), 'icon' => 'flag', 'group' => 'personal', 'modal' => false];
            // Investition vorschlagen (MVP-936), auch ohne Zugriff auf die Investitionsliste.
            if (Auth::user()?->can(Permission::InvestmentPropose->value) ?? false) {
                $userNavItems[] = ['route' => 'investments.proposals.create', 'label' => __('investment.proposal.nav'), 'icon' => 'lightbulb', 'group' => 'personal', 'modal' => true];
            }
        } else {
            $userNavItems[] = ['route' => 'legacy.account.password.edit', 'label' => __('Passwort ändern'), 'icon' => 'password', 'group' => 'security', 'modal' => true];
        }
        $userNavItems[] = ['route' => 'account.2fa.show', 'label' => __('Zwei-Faktor-Authentifizierung'), 'icon' => 'verified_user', 'group' => 'security', 'modal' => false];
        $userNavItems[] = ['route' => 'profile.api-tokens.index', 'label' => __('API-Tokens'), 'icon' => 'key', 'group' => 'security', 'modal' => false];

        return $userNavItems;
    }

    /** Sichtbarkeitsbedingung eines Fachmoduls; ohne registrierte Bedingung (Modul fehlt) verborgen. */
    public function condition(string $key, ?User $user, ?\App\Models\Platform\Organization $organization): bool {
        foreach ($this->modules->extensions(NavigationCondition::class) as $class) {
            $condition = app($class);
            if ($condition->key() === $key) {
                return $condition->passes($user, $organization);
            }
        }

        return false;
    }
}
