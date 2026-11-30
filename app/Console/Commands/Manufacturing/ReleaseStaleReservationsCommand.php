<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReleaseStaleReservationsCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Manufacturing;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Enums\Inventory\ReservationStatus;
use App\Enums\Manufacturing\ManufacturingOrderStatus;
use App\Models\Inventory\StockReservation;
use App\Models\Manufacturing\ManufacturingOrder;
use App\Models\Platform\Organization;
use App\Services\Inventory\ReservationService;
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Console\Command;

/**
 * Hängende Materialreservierungen (MVP-1883): bis dahin gaben Abschluss und
 * Storno nur die zuletzt am Material verknüpfte Reservierung frei; eine frühere
 * blieb aktiv und hielt Bestand zurück. Der Befehl gibt offene Reservierungen
 * abgeschlossener und stornierter Fertigungsaufträge frei. Idempotent: eine
 * freigegebene Reservierung ist nicht mehr aktiv.
 */
final class ReleaseStaleReservationsCommand extends Command {
    use IteratesModuleOrganizations;

    protected $signature = 'manufacturing:reservations:release-stale
        {--dry-run : Nur anzeigen, was freigegeben würde}
        ' . self::ORGANIZATION_OPTION;

    protected $description = 'Gibt offene Materialreservierungen abgeschlossener oder stornierter Fertigungsaufträge frei (MVP-1883)';

    public function handle(ReservationService $reservations): int {
        $dryRun = (bool) $this->option('dry-run');
        $rows = [];

        $failures = $this->forEachOrganization(function (Organization $organization) use ($reservations, $dryRun, &$rows): void {
            $closed = ManufacturingOrder::query()
                ->where('organization_id', $organization->id)
                ->whereIn('status', [ManufacturingOrderStatus::Completed->value, ManufacturingOrderStatus::Cancelled->value])
                ->select('id');
            $stale = StockReservation::query()
                ->where('organization_id', $organization->id)
                ->where('source_type', MorphMap::alias(ManufacturingOrder::class))
                ->whereIn('source_id', $closed)
                ->where('status', ReservationStatus::Active->value)
                ->orderBy('id')
                ->get();
            foreach ($stale as $reservation) {
                $open = $reservation->openQuantity();
                if (! NumberHelper::isPositivePrecise($open, ReservationService::SCALE)) {
                    continue;
                }
                if (! $dryRun) {
                    $reservations->release($reservation);
                }
                $rows[] = ['#' . $organization->id, '#' . $reservation->source_id, '#' . $reservation->id, '#' . $reservation->article_variant_id, '#' . $reservation->warehouse_id, $open, $dryRun ? 'würde freigegeben' : 'freigegeben'];
            }
        });

        if ($rows === []) {
            $this->info('Keine hängenden Materialreservierungen.');
        } else {
            $this->table(['Organisation', 'Fertigungsauftrag', 'Reservierung', 'Variante', 'Lager', 'Offen', 'Ergebnis'], $rows);
        }
        if ($dryRun) {
            $this->line('Probelauf — freigegeben wird erst ohne --dry-run.');
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
