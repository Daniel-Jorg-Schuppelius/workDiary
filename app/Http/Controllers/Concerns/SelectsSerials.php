<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SelectsSerials.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Enums\Inventory\{OwnershipType, StockState};
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{StockSerial, Warehouse};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Services\Inventory\{InventoryLedger, SerialService};
use App\Support\Sqid;
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Seriennummern am Abgang auswählen (MVP-1901/1904): ankreuzen, eingeben oder scannen. Was sich nicht auflösen lässt,
 * ist ein Eingabefehler; ob die Nummern abgehen dürfen, prüft {@see SerialService::lockForIssue()} unter der Sperre.
 */
trait SelectsSerials {
    private const int SERIAL_LIST_LIMIT = 300;

    /** @return list<int> */
    protected function selectedSerials(Request $request, ?ArticleVariant $variant): array {
        $data = $request->validate([
            'serials' => ['sometimes', 'array', 'max:1000'],
            'serials.*' => ['string'],
            'serial_numbers' => ['nullable', 'string', 'max:20000'],
        ]);

        $ids = [];
        foreach ($data['serials'] ?? [] as $sqid) {
            $ids[] = Sqid::decode(StockSerial::class, $sqid)
                ?? throw ValidationException::withMessages(['serials' => __('inventory.serial.issue.error.unknown')]);
        }

        $numbers = $this->serialLines($data['serial_numbers'] ?? null);
        if ($numbers !== []) {
            $known = StockSerial::query()->where('article_variant_id', $variant?->id)->whereIn('serial_no', $numbers)->pluck('id', 'serial_no');
            $missing = array_diff($numbers, array_map(strval(...), $known->keys()->all()));
            if ($missing !== []) {
                throw ValidationException::withMessages(['serial_numbers' => __('inventory.serial.issue.error.unknown_numbers', ['numbers' => implode(', ', $missing)])]);
            }
            array_push($ids, ...array_map(intval(...), $known->values()->all()));
        }

        return array_values(array_unique($ids));
    }

    /** @return list<string> */
    protected function serialLines(?string $text): array {
        return array_values(array_unique(array_map(trim(...), StringHelper::lines($text, true))));
    }

    /**
     * Daten der Auswahl: auslieferbare Nummern der Variante in diesem Lager, zuerst die des Auftrags, wenn es einen gibt.
     *
     * @return array{variant: ArticleVariant, warehouse: Warehouse, required: bool, serials: \Illuminate\Database\Eloquent\Collection<int, StockSerial>, total: int, stock: numeric-string, surplus: bool}
     */
    protected function serialOptions(ArticleVariant $variant, Warehouse $warehouse, ?ManufacturingOrder $order = null): array {
        $shippable = app(SerialService::class)->shippable($variant, $warehouse);
        $total = (clone $shippable)->count();
        $stock = app(InventoryLedger::class)->balance($variant, $warehouse, StockState::Physical, OwnershipType::Own);

        return [
            'variant' => $variant,
            'warehouse' => $warehouse,
            'required' => (bool) ($variant->article->serial_required ?? false),
            'serials' => $shippable->when($order !== null, static fn ($q) => $q->orderByRaw('CASE WHEN manufacturing_order_id = ? THEN 0 ELSE 1 END', [$order?->id]))->orderBy('serial_no')->limit(self::SERIAL_LIST_LIMIT)->get(),
            'total' => $total,
            'stock' => $stock,
            // Frühere Auslieferungen führten den Status nicht (MVP-1901): welche Nummern überzählig sind, weiß nur der Blick aufs Gerät.
            'surplus' => NumberHelper::comparePrecise((string) $total, $stock, InventoryLedger::SCALE) > 0,
        ];
    }
}
