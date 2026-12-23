<?php
/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SettingsDirectory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Navigation;

use App\Models\Platform\User;

/**
 * Gliederung der Einstellungsseite (Phase 200): die Einträge der früheren
 * Kopfmenüs „Verwaltung“ und „System“ in Gruppen, dazu die Zuordnung von
 * Stammdaten zu den Listen, die sie verwenden.
 */
final class SettingsDirectory {
    /**
     * Stammdaten-Route → Listen, deren Seitenleiste auf sie verweist.
     *
     * @var array<string, list<string>>
     */
    public const array RELATED = [
        'admin.entry-types.index' => ['diary.index', 'week.index'],
        'activity-categories.index' => ['diary.index', 'week.index'],
        'tags.index' => ['diary.index', 'customers.index', 'projects.index'],
        'holidays.index' => ['calendar.index', 'duties.index', 'shifts.index'],
        'shift-types.index' => ['duties.index', 'shifts.index'],
        'admin.shift-rotations.index' => ['duties.index', 'shifts.index'],
        'event-categories.index' => ['events.index'],
        'admin.expense-categories.index' => ['expenses.index'],
        'admin.per-diem-rates.index' => ['expenses.index'],
        'admin.time-accounts.index' => ['time-accounts.index'],
        'admin.terminals.index' => ['attendance.index'],
        'admin.custom-fields.index' => ['customers.index', 'suppliers.index', 'leads.index', 'projects.index', 'assets.index', 'products.index'],
        'qualifications.index' => ['org.members.index', 'teams.index'],
        'finance.bank-accounts.index' => ['finance.reconciliation.index', 'finance.payment-runs.index'],
        'finance.tax-rules.index' => ['billing.feed', 'finance.incoming-invoices.index'],
        'admin.text-blocks.index' => ['billing.feed', 'quotes.follow-ups.index', 'finance.dunning.index'],
        'admin.invoice-mail-templates.index' => ['billing.feed', 'finance.dunning.index'],
        // Phase 206: Ansprechpartner je Bereich (Feature 217).
        'admin.contact-areas.index' => ['customers.index', 'suppliers.index'],
        // Phase 206: Anfrageformulare der Website (Feature 219).
        'leads.web-forms.index' => ['leads.index'],
        // Phase 206: Fachquellen des Wissens-Radars (Feature 191).
        'knowledge.sources.index' => ['knowledge.pages.index'],
    ];

    public function __construct(private readonly NavigationRegistry $registry) {}

    /**
     * @return list<array{key: string, label: string, hint: string, icon: string, tone: string, items: list<array<string, mixed>>}>
     */
    public function groups(User $user): array {
        $nav = $this->registry->settingsNav($user);
        /** @var list<array<string, mixed>> $items */
        $items = [...$nav['manage'], ...$nav['admin']];
        $byRoute = [];
        foreach ($items as $item) {
            $byRoute[(string) $item['route']] ??= $item;
        }

        $groups = [];
        $taken = [];
        foreach ($this->blueprint() as $group) {
            $members = [];
            foreach ($group['routes'] as $route) {
                if (isset($byRoute[$route])) {
                    $members[] = $byRoute[$route];
                    $taken[$route] = true;
                }
            }
            // Plugin-Beiträge nennen ihren Ordner selbst (MVP-1037).
            foreach ($items as $item) {
                if (($item['folder'] ?? null) === $group['key'] && ! isset($taken[(string) $item['route']])) {
                    $members[] = $item;
                    $taken[(string) $item['route']] = true;
                }
            }
            if ($group['key'] === 'plugins') {
                // Mehrere Plugins können dieselbe Route nutzen — Panels ungeprüft anhängen.
                $members = [...$members, ...$nav['pluginPanels']];
            }
            if ($members !== []) {
                $groups[] = $this->group($group['key'], $group['icon'], $group['tone'], $members);
            }
        }

        $panelRoutes = array_flip($nav['pluginPanelRoutes']);
        $rest = array_values(array_filter(
            $byRoute,
            static fn(array $item): bool => ! isset($taken[(string) $item['route']]) && ! isset($panelRoutes[(string) $item['route']]),
        ));
        if ($rest !== []) {
            $groups[] = $this->group('more', 'more_horiz', 'slate', $rest);
        }

        return $groups;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{key: string, label: string, hint: string, icon: string, tone: string, items: list<array<string, mixed>>}
     */
    private function group(string $key, string $icon, string $tone, array $items): array {
        return [
            'key' => $key,
            'label' => (string) __('scope.settings.groups.' . $key . '.label'),
            'hint' => (string) __('scope.settings.groups.' . $key . '.hint'),
            'icon' => $icon,
            'tone' => $tone,
            'items' => $items,
        ];
    }

    public function isEmpty(User $user): bool {
        $nav = $this->registry->settingsNav($user);

        return $nav['manage'] === [] && $nav['admin'] === [] && $nav['pluginPanels'] === [];
    }

    /**
     * Stammdaten, die zur Liste dieser Route gehören und die der Nutzer pflegen darf.
     *
     * @return list<array<string, mixed>>
     */
    public function relatedTo(?string $route, User $user): array {
        if ($route === null) {
            return [];
        }
        $wanted = array_keys(array_filter(self::RELATED, static fn(array $lists): bool => \in_array($route, $lists, true)));
        if ($wanted === []) {
            return [];
        }
        $nav = $this->registry->settingsNav($user);

        return array_values(array_filter(
            [...$nav['manage'], ...$nav['admin']],
            static fn(array $item): bool => \in_array((string) $item['route'], $wanted, true),
        ));
    }

    /**
     * Gruppen in Anzeigereihenfolge. Bezeichnung und Beschreibung stehen unter
     * `scope.settings.groups.<key>`, `tone` ist die Farbe (`nav-tone-<tone>`).
     * Jeder Eintrag des Systemmenüs gehört in eine Gruppe; „Weitere“ fängt nur auf.
     *
     * @return list<array{key: string, icon: string, tone: string, routes: list<string>}>
     */
    private function blueprint(): array {
        return [
            ['key' => 'organization', 'icon' => 'corporate_fare', 'tone' => 'blue', 'routes' => ['admin.organizations.index', 'admin.organizations.edit', 'onboarding.index', 'admin.branding.edit', 'admin.document-design.index', 'admin.themes.index', 'admin.number-formats.index', 'admin.custom-fields.index', 'admin.search-synonyms.index', 'admin.scope.index', 'admin.workspaces.index', 'admin.demo.index']],
            ['key' => 'staff', 'icon' => 'group', 'tone' => 'violet', 'routes' => ['org.members.index', 'teams.index', 'payroll.index', 'qualifications.index']],
            ['key' => 'time', 'icon' => 'event', 'tone' => 'teal', 'routes' => ['holidays.index', 'shift-types.index', 'admin.shift-rotations.index', 'event-categories.index', 'admin.time-accounts.index', 'admin.time-dimensions.index', 'admin.terminals.index']],
            // Phase 206: Ansprechpartner je Bereich (Feature 217) als admin.contact-areas.index.
            ['key' => 'master', 'icon' => 'inventory_2', 'tone' => 'amber', 'routes' => ['admin.entry-types.index', 'activity-categories.index', 'admin.classifications.index', 'admin.classification-requirements.index', 'tags.index', 'materials.index', 'admin.branch-profiles.index', 'admin.expense-categories.index', 'admin.per-diem-rates.index', 'admin.contact-areas.index']],
            // Phase 206: Anfrageformulare der Website (Feature 219) als leads.web-forms.index.
            ['key' => 'rules', 'icon' => 'account_tree', 'tone' => 'pink', 'routes' => ['admin.automations.index', 'admin.notification-rules.index', 'admin.webhooks.index', 'form-templates.index', 'procedures.index', 'protocol-templates.index', 'admin.report-targets.index', 'whistleblowing.portal.edit', 'leads.web-forms.index']],
            ['key' => 'finance', 'icon' => 'payments', 'tone' => 'green', 'routes' => ['finance.bank-accounts.index', 'finance.tax-rules.index', 'admin.surcharge-rules.index', 'admin.cost-center-rules.index', 'admin.wage-type-mappings.index', 'admin.text-blocks.index', 'admin.invoice-mail-templates.index', 'admin.text-corrections.index', 'admin.accounting-migration.index']],
            // Phase 206: Fachquellen des Wissens-Radars (Feature 191) als knowledge.sources.index.
            ['key' => 'data', 'icon' => 'sync_alt', 'tone' => 'cyan', 'routes' => ['admin.data.index', 'admin.integration.inbox', 'admin.mail.index', 'admin.chat.index', 'admin.cti.index', 'admin.cloud-intake.index', 'admin.domain-provider.index', 'admin.ai.index', 'admin.data-ownership.index', 'admin.offline-sync.index', 'admin.legacy-migration.index', 'knowledge.sources.index']],
            ['key' => 'security', 'icon' => 'shield_lock', 'tone' => 'red', 'routes' => ['admin.access.index', 'admin.sso.index', 'admin.login-policy.index', 'admin.sessions.index', 'admin.security.index', 'admin.security-events.index', 'admin.privacy.index', 'admin.support.grants.index', 'audit.index', 'admin.audit-diff.index', 'activity.index', 'admin.integrity.index']],
            ['key' => 'operations', 'icon' => 'monitor_heart', 'tone' => 'slate', 'routes' => ['admin.operations.index', 'admin.scheduler.index', 'admin.maintenance-windows.index', 'admin.problem-reports.index', 'admin.diagnostics.index', 'admin.metrics.index', 'admin.backup.status', 'admin.backup-targets.index', 'admin.license.index', 'admin.billing-profile.show', 'admin.components.index', 'admin.settings.index', 'admin.support.report.index', 'admin.wishes.index', 'admin.ui-patterns.index']],
            ['key' => 'plugins', 'icon' => 'extension', 'tone' => 'indigo', 'routes' => ['admin.plugins.index', 'admin.plugin-errors.index']],
        ];
    }
}
