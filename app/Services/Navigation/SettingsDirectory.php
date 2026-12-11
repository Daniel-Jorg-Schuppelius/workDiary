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
        'finance.tax-rules.index' => ['invoices.index', 'finance.incoming-invoices.index'],
    ];

    public function __construct(private readonly NavigationRegistry $registry) {}

    /**
     * @return list<array{key: string, label: string, icon: string, items: list<array<string, mixed>>}>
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
                $groups[] = ['key' => $group['key'], 'label' => $group['label'], 'icon' => $group['icon'], 'items' => $members];
            }
        }

        $panelRoutes = array_flip($nav['pluginPanelRoutes']);
        $rest = array_values(array_filter(
            $byRoute,
            static fn(array $item): bool => ! isset($taken[(string) $item['route']]) && ! isset($panelRoutes[(string) $item['route']]),
        ));
        if ($rest !== []) {
            $groups[] = ['key' => 'more', 'label' => __('scope.settings.more'), 'icon' => 'more_horiz', 'items' => $rest];
        }

        return $groups;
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
     * @return list<array{key: string, label: string, icon: string, routes: list<string>}>
     */
    private function blueprint(): array {
        return [
            ['key' => 'staff', 'label' => __('Personal'), 'icon' => 'group', 'routes' => ['org.members.index', 'teams.index', 'payroll.index', 'qualifications.index']],
            ['key' => 'planning', 'label' => __('Planung'), 'icon' => 'event', 'routes' => ['holidays.index', 'shift-types.index', 'event-categories.index']],
            ['key' => 'catalogs', 'label' => __('Kataloge'), 'icon' => 'category', 'routes' => ['materials.index', 'tags.index', 'activity-categories.index']],
            ['key' => 'organization', 'label' => __('Organisation'), 'icon' => 'corporate_fare', 'routes' => ['admin.organizations.index', 'admin.organizations.edit', 'onboarding.index', 'admin.branding.edit', 'admin.custom-fields.index', 'admin.search-synonyms.index', 'admin.themes.index', 'admin.access.index', 'admin.sso.index', 'admin.privacy.index', 'admin.scope.index', 'admin.workspaces.index', 'admin.demo.index']],
            ['key' => 'master', 'label' => __('Stammdaten'), 'icon' => 'inventory_2', 'routes' => ['admin.entry-types.index', 'admin.classifications.index', 'admin.classification-requirements.index', 'admin.branch-profiles.index', 'admin.expense-categories.index', 'admin.per-diem-rates.index']],
            ['key' => 'time', 'label' => __('Zeitwirtschaft'), 'icon' => 'hourglass_top', 'routes' => ['admin.time-accounts.index', 'admin.time-dimensions.index', 'admin.shift-rotations.index', 'admin.terminals.index']],
            ['key' => 'rules', 'label' => __('Regeln & Prozesse'), 'icon' => 'account_tree', 'routes' => ['admin.automations.index', 'admin.notification-rules.index', 'admin.webhooks.index', 'form-templates.index', 'procedures.index', 'admin.report-targets.index', 'whistleblowing.portal.edit']],
            ['key' => 'finance', 'label' => __('Finanzen & Lohn'), 'icon' => 'payments', 'routes' => ['finance.bank-accounts.index', 'finance.tax-rules.index', 'admin.surcharge-rules.index', 'admin.cost-center-rules.index', 'admin.wage-type-mappings.index', 'admin.text-corrections.index']],
            ['key' => 'data', 'label' => __('Daten & Schnittstellen'), 'icon' => 'sync_alt', 'routes' => ['admin.data.index', 'admin.integration.inbox', 'admin.mail.index', 'admin.chat.index', 'admin.cti.index', 'admin.cloud-intake.index', 'admin.domain-provider.index', 'admin.ai.index', 'admin.data-ownership.index', 'admin.support.grants.index', 'admin.legacy-migration.index']],
            ['key' => 'operations', 'label' => __('Systembetrieb'), 'icon' => 'monitor_heart', 'routes' => ['audit.index', 'admin.audit-diff.index', 'admin.license.index', 'admin.billing-profile.show', 'admin.ui-patterns.index', 'admin.metrics.index', 'admin.diagnostics.index', 'admin.components.index', 'admin.security.index', 'admin.sessions.index', 'admin.login-policy.index', 'admin.integrity.index', 'admin.security-events.index', 'admin.backup.status', 'admin.backup-targets.index', 'admin.scheduler.index', 'admin.problem-reports.index', 'admin.wishes.index', 'admin.operations.index', 'admin.maintenance-windows.index', 'admin.settings.index', 'admin.support.report.index']],
            ['key' => 'plugins', 'label' => __('Plugins'), 'icon' => 'extension', 'routes' => ['admin.plugins.index', 'admin.plugin-errors.index']],
        ];
    }
}
