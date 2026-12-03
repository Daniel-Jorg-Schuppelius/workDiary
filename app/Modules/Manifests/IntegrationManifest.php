<?php
/*
 * Created on   : Wed Sep 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IntegrationManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Modules\Manifest;

/** Modul „Integrationen, Import/Export, Sync“ (MVP-861). Zuordnung von Tabellen, Ordnern und Routen — bei Änderungen `php artisan modules:check`. */
final class IntegrationManifest extends Manifest {
    public function code(): string {
        return 'integration';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Platform;
    }

    public function label(): string {
        return 'Integrationen, Import/Export, Sync';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'Integration',
            'Import',
            'Export',
            'Mcp',
            'Sync',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            'billbee_orders',
            'caldav_connections',
            'calendly_connections',
            'datev_online_connections',
            'datev_online_transfers',
            'asana_connections',
            'asana_project_links',
            'calendly_webhook_deliveries',
            'calendly_webhook_subscriptions',
            'carddav_cards',
            'carddav_connections',
            'carrier_connections',
            'chat_webhooks',
            'cti_connections',
            'email_connections',
            'etsy_connections',
            'etsy_ledger_entries',
            'etsy_receipts',
            'etsy_webhook_deliveries',
            'export_runs',
            'external_article_mappings',
            'external_reference_aliases',
            'external_references',
            'fritzbox_dismissed_calls',
            'google_calendar_connections',
            'import_run_errors',
            'import_runs',
            'import_value_mappings',
            'import_column_mappings',
            'integration_inbox_items',
            'integration_outbox',
            'jira_connections',
            'jira_project_links',
            'gitea_connections',
            'gitea_project_links',
            'redmine_connections',
            'redmine_project_links',
            'woocommerce_connections',
            'woocommerce_orders',
            'shopware_connections',
            'shopware_orders',
            'prestashop_connections',
            'prestashop_orders',
            'firefly_connections',
            'firefly_transactions',
            'vikunja_connections',
            'vikunja_project_links',
            'kanboard_connections',
            'kanboard_project_links',
            'plane_connections',
            'plane_project_links',
            'taiga_connections',
            'taiga_project_links',
            'leantime_connections',
            'leantime_project_links',
            'freescout_connections',
            'freescout_project_links',
            'glpi_connections',
            'glpi_project_links',
            'jtl_connections',
            'jtl_stock_snapshots',
            'jtl_warehouse_mappings',
            'lexoffice_articles',
            'lexoffice_invoice_handovers',
            'lexoffice_posting_categories',
            'lexoffice_recurring_template_lines',
            'lexoffice_recurring_templates',
            'lexoffice_time_vouchers',
            'lexoffice_voucher_categories',
            'lexoffice_voucher_lines',
            'lexoffice_vouchers',
            'lexoffice_webhook_deliveries',
            'mcp_oauth_clients',
            'mcp_oauth_codes',
            'mcp_oauth_refresh_tokens',
            'msgraph_connections',
            'msgraph_contact_connections',
            'msgraph_mail_connections',
            'msgraph_onenote_connections',
            'msgraph_task_connections',
            'msgraph_task_list_links',
            'orgamax_connections',
            'orgamax_invoices',
            'pending_external_conflicts',
            'remote_pending_sessions',
            'sharepoint_connections',
            'sync_commands',
            'time_tracking_webhook_deliveries',
            'todoist_connections',
            'todoist_project_links',
            'todoist_section_links',
            'todoist_webhook_deliveries',
            'webdav_connections',
            'zammad_connections',
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            \App\Services\WorkQueue\Contracts\WorkItemSource::class => [
                \App\Services\Integration\WorkQueue\IntegrationInboxWorkItemSource::class,
            ],
            \App\Services\Retention\Contracts\RetentionPolicyProvider::class => [
            ],
            // Datenführerschaft (MVP-1592): Übernehmen der Kalender-Konflikte; Plugins melden ihre über contribute().
            \App\Services\Integration\Contracts\OwnershipConflictReplay::class => [
                \App\Plugins\Support\Calendar\CalendarImportStager::class,
            ],
            \App\Services\Integration\Contracts\StalledOutbox::class => [
                \App\Services\Integration\IntegrationStalledOutbox::class,
            ],
        ];
    }

    /** @return array<class-string, class-string> */
    public function contracts(): array {
        return [
            \App\Plugins\Support\Mirror\Contracts\DocumentVersionImporter::class => \App\Plugins\Support\Mirror\Contracts\NullDocumentVersionImporter::class,
            \App\Plugins\Support\Contracts\MonthLockProbe::class => \App\Plugins\Support\Contracts\NullMonthLockProbe::class,
        ];
    }
}
