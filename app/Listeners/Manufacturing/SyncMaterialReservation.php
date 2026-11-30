<?php
/*
 * Created on   : Wed Nov 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SyncMaterialReservation.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Listeners\Manufacturing;

use App\Events\Inventory\StockReservationQuantityChanged;
use App\Listeners\ModuleListener;
use App\Models\Inventory\StockReservation;
use App\Models\Manufacturing\{ManufacturingOrder, ManufacturingOrderMaterial};
use App\Support\MorphMap;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Database\Eloquent\{Builder, Collection};

/**
 * Hält `reserved_qty` der Materialposition gleich der Reservierung (MVP-1626):
 * nach Teilfreigabe oder Umverteilung reserviert „Material reservieren“ die
 * Lücke wieder nach, statt sie für gedeckt zu halten. Eine frühere
 * Reservierung, auf die das Material nicht mehr zeigt, findet ihre Position
 * über den Auftrag als Quelle (MVP-1883).
 */
final class SyncMaterialReservation extends ModuleListener {
    private const int SCALE = 4;

    protected function module(): string {
        return 'manufacturing';
    }

    public function handle(StockReservationQuantityChanged $event): void {
        if (! $this->shouldHandle($event->reservation->organization_id)) {
            return;
        }
        $delta = Decimal::of($event->delta, self::SCALE);
        $materials = ManufacturingOrderMaterial::query()->where('stock_reservation_id', $event->reservation->id)->lockForUpdate()->get();
        foreach ($materials->isNotEmpty() ? $materials : $this->materialsBySource($event->reservation) as $material) {
            $next = Decimal::of((string) $material->reserved_qty, self::SCALE)->plus($delta);
            $material->reserved_qty = $next->isNegative() ? '0' : $next->getValue();
            $material->save();
        }
    }

    /**
     * Die eine Materialposition des Quellauftrags mit der Variante der Reservierung (ohne Variante: mit deren Artikel).
     *
     * @return Collection<int, ManufacturingOrderMaterial>
     */
    private function materialsBySource(StockReservation $reservation): Collection {
        if ($reservation->source_id === null || ! MorphMap::is($reservation->source_type, ManufacturingOrder::class)) {
            return new Collection;
        }
        $variant = $reservation->variant;

        return ManufacturingOrderMaterial::query()
            ->where('manufacturing_order_id', $reservation->source_id)
            ->where('is_tool', false)
            ->where(function (Builder $query) use ($reservation, $variant): void {
                $query->where('article_variant_id', $reservation->article_variant_id);
                if ($variant !== null) {
                    $query->orWhere(fn (Builder $q) => $q->whereNull('article_variant_id')->where('article_id', $variant->article_id));
                }
            })
            ->orderBy('id')
            ->limit(1)
            ->lockForUpdate()
            ->get();
    }
}
