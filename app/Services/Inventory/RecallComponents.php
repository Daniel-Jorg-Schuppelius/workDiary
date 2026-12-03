<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecallComponents.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\SerialStatus;
use App\Enums\Manufacturing\DeliveryStockStatus;
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{Recall, StockDelivery, StockSerial};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Support\Tz;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Support\Carbon;

/**
 * Geräte, in denen ein zurückgerufenes Bauteil steckt (MVP-1928). Grundlage sind nur verbaute Seriennummern
 * ({@see SerialService::install()}): die Nummer nennt den Auftrag, der Auftrag seine Geräte. Ist ein solches Gerät selbst
 * in einem weiteren Auftrag verbaut, gehören auch dessen Geräte dazu. Machte ein Auftrag mehrere Geräte, ist offen, in
 * welchem das Bauteil steckt — dann sind alle betroffen, und der Grund sagt es so.
 *
 * @phpstan-type Cause array{part: string, serials: list<string>, order: string, certain: bool}
 */
final class RecallComponents {
    /**
     * @return array<int, list<Cause>> Fertigungsauftrag → verbaute Bauteile
     */
    public function causes(Recall $recall): array {
        $orders = array_values(array_filter((array) $recall->manufacturing_order_ids));
        $numbers = array_values(array_filter((array) $recall->serial_numbers));
        $installed = $this->installed($recall)
            ->where('article_variant_id', $recall->article_variant_id)
            ->when($orders !== [], fn (Builder $q) => $q->whereIn('manufacturing_order_id', $orders))
            ->when($numbers !== [], fn (Builder $q) => $q->whereIn('serial_no', $numbers))
            ->get();

        $causes = [];
        while ($installed->isNotEmpty()) {
            $found = $installed->groupBy('installed_manufacturing_order_id')->reject(static fn ($parts, int|string $orderId): bool => isset($causes[(int) $orderId]));
            $madeIn = ManufacturingOrder::query()->whereKey($found->keys()->all())->orderBy('id')->get()->keyBy('id');
            foreach ($found as $orderId => $parts) {
                $order = $madeIn->get((int) $orderId);
                $causes[(int) $orderId] = [];
                foreach ($parts->groupBy('article_variant_id') as $sameParts) {
                    $causes[(int) $orderId][] = [
                        'part' => $this->partName($sameParts->first()?->variant),
                        'serials' => array_values($sameParts->pluck('serial_no')->map(static fn ($no): string => (string) $no)->all()),
                        'order' => (string) ($order->number ?? '#' . $orderId),
                        'certain' => $order instanceof ManufacturingOrder && ! Decimal::of($order->goodTotal())->greaterThan(Decimal::of('1')),
                    ];
                }
            }
            $installed = $found->isEmpty() ? new Collection() : $this->installed($recall)->whereIn('manufacturing_order_id', $found->keys()->all())->get();
        }

        return $causes;
    }

    /**
     * Ausgelieferte Geräte: je Seriennummer eine Zeile, Auslieferungen ohne Nummern als Ganzes.
     *
     * @param array<int, list<Cause>> $causes aus {@see causes()}
     * @return list<array{delivery: StockDelivery, serial: StockSerial|null, quantity: string|null, causes: list<Cause>}>
     */
    public function deliveredDevices(Recall $recall, array $causes): array {
        if ($causes === []) {
            return [];
        }
        $rows = [];
        $serials = $this->devices($recall, $causes)->whereNotNull('stock_delivery_id')->with(['delivery.customer', 'article', 'customer'])->get();
        foreach ($serials as $serial) {
            $delivery = $serial->delivery;
            if ($delivery instanceof StockDelivery && $this->inPeriod($recall, $delivery)) {
                $rows[] = ['delivery' => $delivery, 'serial' => $serial, 'quantity' => '1', 'causes' => $causes[(int) $serial->manufacturing_order_id]];
            }
        }
        // Geräte ohne Seriennummern: die Auslieferung nennt ihren Auftrag.
        $numberless = StockDelivery::query()
            ->where('organization_id', $recall->organization_id)
            ->whereIn('manufacturing_order_id', array_keys($causes))
            ->where('stock_status', DeliveryStockStatus::Delivered)
            ->whereNotIn('id', StockSerial::query()->whereNotNull('stock_delivery_id')->select('stock_delivery_id'))
            ->with('customer')
            ->orderBy('delivered_at')
            ->orderBy('id')
            ->get();
        foreach ($numberless as $delivery) {
            if ($this->inPeriod($recall, $delivery)) {
                $rows[] = ['delivery' => $delivery, 'serial' => null, 'quantity' => $delivery->quantity?->getNumericValue(), 'causes' => $causes[(int) $delivery->manufacturing_order_id]];
            }
        }

        return $rows;
    }

    /**
     * Geräte, die noch nicht beim Kunden sind.
     *
     * @param array<int, list<Cause>> $causes aus {@see causes()}
     * @return Collection<int, StockSerial>
     */
    public function stockDevices(Recall $recall, array $causes): Collection {
        return $causes === []
            ? new Collection()
            : $this->devices($recall, $causes)->whereIn('status', RecallService::HELD_STATUSES)->with(['article', 'warehouse'])->get();
    }

    /**
     * @param array<int, list<Cause>> $causes
     * @return Builder<StockSerial>
     */
    private function devices(Recall $recall, array $causes): Builder {
        return StockSerial::query()
            ->where('organization_id', $recall->organization_id)
            ->whereIn('manufacturing_order_id', array_keys($causes))
            // Ein Bauteil, das derselbe Auftrag mitgefertigt hat, ist kein Gerät.
            ->where('article_variant_id', '!=', $recall->article_variant_id)
            ->orderBy('id');
    }

    /** @return Builder<StockSerial> */
    private function installed(Recall $recall): Builder {
        return StockSerial::query()
            ->with('variant.article')
            ->where('organization_id', $recall->organization_id)
            ->whereNotNull('installed_manufacturing_order_id')
            ->where(static fn (Builder $q): Builder => $q
                ->where('status', SerialStatus::Installed->value)
                ->orWhere(static fn (Builder $blocked): Builder => $blocked->where('status', SerialStatus::Blocked->value)->where('blocked_from_status', SerialStatus::Installed->value)))
            ->orderBy('id');
    }

    private function inPeriod(Recall $recall, StockDelivery $delivery): bool {
        $at = $delivery->delivered_at;
        $from = $recall->delivered_from;
        $until = $recall->delivered_until;

        // Lieferzeitraum als Ortstage der Organisation, gespeichert ist UTC.
        return (! $from instanceof Carbon || $at->greaterThanOrEqualTo(Tz::parse($from->format('Y-m-d'))))
            && (! $until instanceof Carbon || $at->lessThan(Tz::parse($until->copy()->addDay()->format('Y-m-d'))));
    }

    private function partName(?ArticleVariant $variant): string {
        return trim((string) ($variant->article->name ?? '') . ($variant?->sku ? ' (' . $variant->sku . ')' : ''));
    }
}
