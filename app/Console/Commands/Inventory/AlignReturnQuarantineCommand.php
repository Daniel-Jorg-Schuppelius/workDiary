<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AlignReturnQuarantineCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Inventory;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Enums\Inventory\{StockMovementType, StockState};
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Inventory\StockMovement;
use App\Models\Platform\Organization;
use App\Services\Inventory\Claims\InventoryRmaStockHandler;
use App\Support\MorphMap;
use Illuminate\Console\Command;

/**
 * Rückläufer alten Musters (MVP-1882): bis dahin stand ein Rückläufer in
 * „Qualitätsprüfung“ oder „Gesperrt“ nur im Quarantäne-Zustand und senkte die
 * verfügbare Menge des übrigen Bestands. Der Befehl bucht für Rückläufer, die
 * noch in Quarantäne stehen, den physischen Zugang nach — bewertet wie die
 * Wiedereinlagerung. Idempotent über den Schlüssel des Zugangs; entschiedene
 * Rückläufer und der Zustand „Beschädigt“ bleiben, wie sie sind.
 */
final class AlignReturnQuarantineCommand extends Command {
    use IteratesModuleOrganizations;

    protected $signature = 'inventory:returns:align-quarantine
        {--dry-run : Nur anzeigen, was nachgebucht würde}
        ' . self::ORGANIZATION_OPTION;

    protected $description = 'Bucht für Rückläufer in Quarantäne den fehlenden physischen Zugang nach (MVP-1882)';

    public function handle(InventoryRmaStockHandler $handler): int {
        $dryRun = (bool) $this->option('dry-run');
        $rows = [];

        $failures = $this->forEachOrganization(function (Organization $organization) use ($handler, $dryRun, &$rows): void {
            $returnIds = StockMovement::query()
                ->where('organization_id', $organization->id)
                ->where('source_type', MorphMap::alias(ClaimRmaReturn::class))
                ->where('movement_type', StockMovementType::Return->value)
                ->whereIn('stock_state', [StockState::Quality->value, StockState::Blocked->value])
                ->orderBy('source_id')
                ->pluck('source_id')->unique()->all();
            foreach (ClaimRmaReturn::query()->where('organization_id', $organization->id)->whereIn('id', $returnIds)->orderBy('id')->get() as $rma) {
                $qty = $handler->alignHeldStock($rma, ! $dryRun);
                if ($qty !== null) {
                    $rows[] = ['#' . $organization->id, (string) $rma->rma_number, '#' . $rma->article_variant_id, '#' . $rma->warehouse_id, $qty, $dryRun ? 'würde physisch nachgebucht' : 'physisch nachgebucht'];
                }
            }
        });

        if ($rows === []) {
            $this->info('Kein Rückläufer in Quarantäne ohne physischen Bestand.');
        } else {
            $this->table(['Organisation', 'Rücksendung', 'Variante', 'Lager', 'Menge', 'Ergebnis'], $rows);
        }
        if ($dryRun) {
            $this->line('Probelauf — gebucht wird erst ohne --dry-run.');
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
