<?php
/*
 * Created on   : Wed Sep 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Enums\User\PermissionGroup;
use App\Modules\Manifest;

/** Modul „Kunden und Kundenportal“ (MVP-861). Zuordnung von Tabellen, Ordnern und Routen — bei Änderungen `php artisan modules:check`. */
final class CustomerManifest extends Manifest {
    public function code(): string {
        return 'customer';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Core;
    }

    public function label(): string {
        return 'Kunden und Kundenportal';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'Customer',
            'Customers',
            'CustomerPortal',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            'customer_circular_recipients',
            'customer_circulars',
            // Phase 206: benannte Verteiler der Rundschreiben (Feature 119, MVP-2068).
            'circular_lists',
            // Kundenfristen aus Regelsätzen (Feature 197, MVP-1630/1632).
            'customer_deadline_events',
            'customer_deadline_profiles',
            'customer_deadlines',
            'customer_geofences',
            'customer_intake_events',
            'customer_intake_messages',
            'customer_intake_upload_links',
            'customer_intakes',
            'customer_merge_dismissals',
            'customer_queries',
            'customer_services',
            // Phase 206: Kundenfristen (Feature 197, MVP-2070) — erfasste Bescheide.
            'customer_tax_notices',
            'customers',
            'foreign_customers',
            // Phase 206: Kundenhinweise (Feature 213, MVP-2054).
            'party_notice_acknowledgements',
            'party_notices',
            // Phase 206: Änderungsmeldungen aus dem Portal (Feature 218, MVP-2071).
            'portal_change_requests',
        ];
    }

    /** @return list<PermissionGroup> */
    public function permissionGroups(): array {
        return [
            PermissionGroup::Customers,
            PermissionGroup::CustomerPortal,
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            // Kundenfristen (Feature 197): Regelsätze Steuerberatung und ambulante Pflege.
            \App\Services\Customer\Deadlines\Contracts\CustomerDeadlineRuleSet::class => [
                \App\Services\Customer\Deadlines\RuleSets\TaxAdvisoryDeadlineRuleSet::class,
                \App\Services\Customer\Deadlines\RuleSets\HomeCareDeadlineRuleSet::class,
            ],
            \App\Services\WorkQueue\Contracts\WorkItemSource::class => [
                \App\Services\Customer\WorkQueue\CustomerIntakeWorkItemSource::class,
                \App\Services\Customer\WorkQueue\CustomerDeadlineWorkItemSource::class,
                // Phase 206: Änderungsmeldungen (Feature 218, MVP-2071).
                \App\Services\Customer\WorkQueue\PortalChangeWorkItemSource::class,
            ],
            // Phase 206: Änderungsmeldungen (Feature 218, MVP-2071) — Bankverbindung mit zweiter Person.
            \App\Services\Approval\Contracts\ApprovalInboxSubject::class => [
                \App\Services\Customer\PortalChanges\PortalChangeInboxSubject::class,
            ],
            // Kundenfristen (Feature 197, MVP-1633): zuständige Person = delegierbare Arbeit, Übergabe beim Austritt.
            \App\Services\Delegation\Contracts\DelegableWork::class => [
                \App\Services\Customer\WorkQueue\CustomerDeadlineWorkItemSource::class,
            ],
            \App\Services\Org\Contracts\OffboardingHandover::class => [
                \App\Services\Customer\Offboarding\CustomerDeadlineOffboardingHandover::class,
            ],
            \App\Services\Cockpit\Contracts\CockpitPanel::class => [
                \App\Services\Customer\Cockpit\CustomerDeadlineCockpitPanel::class,
                // Phase 206: Kundenhinweise (Feature 213, MVP-2055).
                \App\Services\Customer\Cockpit\SinceLastVisitCockpitPanel::class,
                // Phase 206: Änderungsmeldungen (Feature 218, MVP-2071).
                \App\Services\Customer\Cockpit\PortalChangeCockpitPanel::class,
            ],
            \App\Services\Calendar\Contracts\CalendarEventSource::class => [
                \App\Services\Customer\Calendar\CustomerDeadlineCalendarSource::class,
            ],
            \App\Services\Notification\DeadlineScans\DeadlineScan::class => [
                \App\Services\Customer\DeadlineScans\CustomerDeadlineScan::class,
            ],
            \App\Services\Reporting\Contracts\EarlyWarningSource::class => [
                \App\Services\Customer\EarlyWarnings\OverdueCustomerDeadlineWarningSource::class,
            ],
            \App\Services\Classification\Contracts\ProfileInstallStep::class => [
                \App\Services\Customer\Install\DeadlineRuleSetInstallStep::class,
            ],
            \App\Services\Demo\Contracts\DemoBlock::class => [
                \App\Services\Customer\Demo\CustomerDeadlineDemoBlock::class,
                // Phase 206: Kundenhinweise (Feature 213, MVP-2054).
                \App\Services\Customer\Demo\PartyNoticeDemoBlock::class,
            ],
            \App\Services\Search\Contracts\SearchDomain::class => [
                \App\Services\Customer\Search\CustomerSearchDomain::class,
            ],
            \App\Services\Mcp\Contracts\McpTool::class => [
                \App\Services\Customer\Mcp\CustomersTool::class,
                \App\Services\Customer\Mcp\CreateCustomerTool::class,
            ],
            \App\Services\Import\EntitySpec::class => [
                \App\Services\Customer\Import\ContactPersonSpec::class,
                \App\Services\Customer\Import\CustomerSpec::class,
            ],
            \App\Services\Retention\Contracts\RetentionPolicyProvider::class => [
                \App\Services\Customer\Retention\CustomerRetentionPolicies::class,
            ],
            // Phase 206: Kundenhinweise (Feature 213, MVP-2055) — Portal-Eingänge in „Neu seit letztem Öffnen“.
            \App\Services\Timeline\Contracts\SinceVisitSource::class => [
                \App\Services\Customer\SinceVisit\PortalIntakeSinceVisitSource::class,
            ],
            // Phase 206: Fragen und Übergabe (MVP-2056) — Kundenfristen im Zeitraum der Vertretung.
            \App\Services\Delegation\Contracts\HandoverSection::class => [
                \App\Services\Customer\Handover\CustomerDeadlineHandoverSection::class,
            ],
            // Phase 206: Kundenfristen (Feature 197, MVP-2069) — Abschlussstichtag als Tag und Monat.
            \App\Services\Fields\Contracts\FieldExtension::class => [
                \App\Services\Customer\Deadlines\Fields\DayMonthField::class,
            ],
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function listeners(): array {
        return [
            // Feature 197 (MVP-1632): ein abgeschlossener Auftrag mit Periode erledigt die zugeordneten Kundenfristen.
            \App\Events\Diary\OrderCompleted::class => [
                \App\Listeners\Customer\CompleteCustomerDeadlinesOnOrderCompleted::class,
            ],
        ];
    }
}
