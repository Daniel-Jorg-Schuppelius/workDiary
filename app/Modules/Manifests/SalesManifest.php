<?php
/*
 * Created on   : Wed Sep 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SalesManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Modules\Manifest;

/** Modul „Vertrieb & Abrechnung“ (MVP-861). Zuordnung von Tabellen, Ordnern und Routen — bei Änderungen `php artisan modules:check`. */
final class SalesManifest extends Manifest {
    public function code(): string {
        return 'sales';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Feature;
    }

    public function label(): string {
        return 'Vertrieb & Abrechnung';
    }

    public function licenseCode(): string {
        return 'module.vertrieb';
    }

    public function description(): string {
        return 'Kunden, Projekte, Rechnungen und Abrechnung.';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'Sales',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            'bookable_services',
            'commission_agents',
            'commission_rule_tiers',
            'commission_rules',
            'commission_settlement_runs',
            // Aufnahmeakte am Lead (Feature 200, MVP-1641).
            'lead_intakes',
            'leads',
            'order_confirmation_items',
            'order_confirmations',
            'quote_items',
            'quotes',
            'sales_discount_group_overrides',
            'sales_discount_groups',
            // Phase 206: Website-Anfragen (Feature 219, MVP-2074/2075) — Anfrageformulare und Link zum Aufnahmebogen.
            'lead_intake_links',
            'web_inquiry_forms',
        ];
    }

    /** @return list<string> */
    public function routePatterns(): array {
        return [
            'customers.*',
            'leads.*',
            'commissions.*',
            'commission-rules.*',
            'commission-runs.*',
            'commission-agents.*',
            'surveys.*',
            'suppliers.*',
            'api.suppliers.*',
            'api.legacy.suppliers.*',
            'projects.*',
            'billing.feed',
            'invoices.*',
            'api.invoices.*',
            'api.legacy.invoices.*',
            'invoice-schedules.*',
            'quotes.*',
            'order-confirmations.*',
            'lexoffice.*',
            'events.*',
            'event-categories.*',
            'permits.*',
            'materials.*',
            'finance.incoming-invoices.*',
        ];
    }

    /** @return array{sections: list<string>, items: list<string>, groups: list<string>} */
    public function navigation(): array {
        return [
            'sections' => [
                'sales',
            ],
            'items' => [],
            'groups' => [],
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            \App\Services\Reporting\Contracts\ManagementKpiSource::class => [
                \App\Services\Sales\Management\LeadKpiSource::class,
            ],
            \App\Services\Search\Contracts\SearchDomain::class => [
                \App\Services\Sales\Search\LeadSearchDomain::class,
            ],
            \App\Services\Billing\Contracts\DocumentRelationSource::class => [
                \App\Services\Sales\Relations\QuoteRelationSource::class,
            ],
            \App\Services\Mcp\Contracts\McpTool::class => [
                \App\Services\Sales\Mcp\QuotesTool::class,
                \App\Services\Sales\Mcp\CreateQuoteDraftTool::class,
            ],
            \App\Services\Billing\Contracts\DocumentChainSource::class => [
                \App\Services\Sales\Chain\AcceptedQuotesWithoutInvoice::class,
                \App\Services\Sales\Chain\QuotesToFollowUp::class,
            ],
            \App\Services\Notification\DeadlineScans\DeadlineScan::class => [
                \App\Services\Sales\DeadlineScans\QuoteFollowUpScan::class,
                // Aktualisierung der Aufnahmeakten (Feature 200, MVP-1643).
                \App\Services\Sales\Intake\DeadlineScans\LeadIntakeRefreshScan::class,
            ],
            \App\Services\Import\EntitySpec::class => [
                \App\Services\Sales\Import\QuoteSpec::class,
            ],
            \App\Services\Retention\Contracts\RetentionPolicyProvider::class => [
                \App\Services\Sales\Retention\SalesRetentionPolicies::class,
            ],
            \App\Services\Reporting\Contracts\ProjectEconomicsDimension::class => [
                \App\Services\Sales\Reporting\QuoteCalculationEconomicsDimension::class,
            ],
            \App\Services\Demo\Contracts\DemoBlock::class => [
                \App\Services\Sales\Demo\LeadDemoBlock::class,
                // Nach dem Lead-Block: Aufnahmeakte am Demo-Lead (Feature 200).
                \App\Services\Sales\Intake\Demo\LeadIntakeDemoBlock::class,
            ],
            // Aufnahmeakte am Lead (Feature 200, MVP-1641–1644, MVP-1675): Prüfpakete als Klasse (GwG),
            // Profildaten über `intake_packages`, Sperre und Übernahme an der Umwandlung, Cockpit, Arbeitsvorrat.
            \App\Services\Sales\Intake\Contracts\IntakeCheckPackage::class => [
                \App\Services\Sales\Intake\Packages\GwgIntakeCheckPackage::class,
            ],
            \App\Services\Sales\Contracts\LeadConversionCheck::class => [
                \App\Services\Sales\Intake\LeadIntakeConversionCheck::class,
            ],
            \App\Services\Classification\Contracts\ProfileInstallStep::class => [
                \App\Services\Sales\Intake\Install\IntakePackageInstallStep::class,
            ],
            \App\Services\Cockpit\Contracts\CockpitPanel::class => [
                \App\Services\Sales\Intake\Cockpit\LeadIntakeCockpitPanel::class,
            ],
            \App\Services\WorkQueue\Contracts\WorkItemSource::class => [
                \App\Services\Sales\Intake\WorkQueue\LeadIntakeWorkItemSource::class,
            ],
            // Fachtyp USt-IdNr. (formale Prüfung) für das Paket B2B-Neukunde.
            \App\Services\Fields\Contracts\FieldExtension::class => [
                \App\Services\Sales\Intake\Fields\VatIdField::class,
            ],
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function listeners(): array {
        return [
            \App\Events\Invoicing\InvoicePaymentReceived::class => [
                \App\Listeners\Sales\AccrueCommissionOnPayment::class,
            ],
            \App\Events\Invoicing\InvoicePaymentReverted::class => [
                \App\Listeners\Sales\ReverseCommissionOnPaymentRevert::class,
            ],
            \App\Events\Invoicing\ExternalInvoicePaymentReceived::class => [
                \App\Listeners\Sales\SettleCommissionOnExternalInvoice::class,
            ],
            \App\Events\Invoicing\ExternalInvoicePaymentReverted::class => [
                \App\Listeners\Sales\SettleCommissionOnExternalInvoice::class,
            ],
            \App\Events\Invoicing\ExternalInvoiceCancelled::class => [
                \App\Listeners\Sales\SettleCommissionOnExternalInvoice::class,
            ],
        ];
    }
}
