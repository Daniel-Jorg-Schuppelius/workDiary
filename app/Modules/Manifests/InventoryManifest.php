<?php
/*
 * Created on   : Wed Sep 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InventoryManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Modules\Manifest;

/** Modul „Lager & Artikel“ (MVP-861). Zuordnung von Tabellen, Ordnern und Routen — bei Änderungen `php artisan modules:check`. */
final class InventoryManifest extends Manifest {
    public function code(): string {
        return 'inventory';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Feature;
    }

    public function label(): string {
        return 'Lager & Artikel';
    }

    public function licenseCode(): string {
        return 'module.lager';
    }

    public function description(): string {
        return 'Lagerwirtschaft, Artikelstamm und Fertigung.';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'Inventory',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            'inventory_outbox',
            'negative_stock_requests',
            'recall_items',
            'recalls',
            'stock_count_lines',
            'stock_counts',
            'stock_deliveries',
            'stock_level_settings',
            'stock_lots',
            'stock_movement_serials',
            'stock_movements',
            'stock_reservations',
            'stock_serials',
            'stock_valuation_layers',
            'stock_valuations',
            'warehouse_bins',
            'warehouses',
        ];
    }

    /** @return list<string> */
    public function routePatterns(): array {
        return [
            'articles.*',
            'api.articles.*',
            'recalls.*',
            'api.legacy.articles.*',
            'api.inventory.*',
            'api.legacy.inventory.*',
            'api.purchase-orders.*',
            'api.legacy.purchase-orders.*',
            'warehouses.*',
            'inventory.*',
            'serials.*',
            'supplier-scorecards.*',
            'recipe-menus.*',
            'print-orders.*',
            'pricing-margin-rules.*',
            'oci-carts.*',
            'admin.jtl.*',
            'admin.billbee.*',
            'admin.etsy.*',
        ];
    }

    /** @return array{sections: list<string>, items: list<string>, groups: list<string>} */
    public function navigation(): array {
        return [
            'sections' => [],
            'items' => [
                'print-orders.index',
                'articles.index',
                'warehouses.index',
                'serials.index',
                'pricing-margin-rules.index',
                'inventory.scan',
                'inventory.lots',
                'inventory.label-templates.index',
                'recalls.index',
            ],
            'groups' => [],
        ];
    }

    /** @return list<string> */
    public function plugins(): array {
        return [
            'jtl_wawi',
            'billbee',
            'etsy',
            'woocommerce',
            'shopware',
            'prestashop',
        ];
    }

    /** @return array<class-string, class-string> */
    public function contracts(): array {
        return [
            \App\Services\Inventory\Contracts\ExchangeRateSource::class => \App\Services\Inventory\Contracts\NullExchangeRateSource::class,
        ];
    }

    /** @return array<class-string, class-string> */
    public function bindings(): array {
        return [
            \App\Services\Claims\Contracts\RmaStockHandler::class => \App\Services\Inventory\Claims\InventoryRmaStockHandler::class,
            \App\Services\Article\Contracts\ArticleValuation::class => \App\Services\Inventory\ValuationMethodSwitch::class,
            \App\Services\Material\Contracts\MaterialStockBooking::class => \App\Services\Inventory\MaterialUsageStockBooking::class,
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            \App\Services\Demo\Contracts\DemoBlock::class => [
                \App\Services\Inventory\Demo\InventoryDemoBlock::class,
            ],
            \App\Services\Integration\Contracts\StalledOutbox::class => [
                \App\Services\Inventory\InventoryStalledOutbox::class,
            ],
            \App\Services\CustomerPortal\Contracts\PortalNoticeSource::class => [
                \App\Services\Inventory\RecallPortalNotices::class,
            ],
            \App\Plugins\Support\Contracts\PluginCapabilitySource::class => [
                \App\Services\Inventory\InventoryCapabilitySource::class,
            ],
            \App\Services\Sync\Contracts\SyncCommandHandler::class => [
                \App\Services\Inventory\Sync\StockCountSyncHandler::class,
            ],
            \App\Services\Approval\Contracts\ApprovalInboxSubject::class => [
                \App\Services\Inventory\Approvals\NegativeStockInboxSubject::class,
            ],
        ];
    }
}
