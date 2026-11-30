<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StocktakeService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\{StockCountStatus, StockCountType, StockLotStatus, StockMovementType, StockState};
use App\Models\Article\ArticleVariant;
use App\Models\Audit\AuditLog;
use App\Models\Inventory\{StockCount, StockCountLine, StockLot, StockMovement, Warehouse};
use App\Models\Platform\Organization;
use App\Services\Concerns\AssertsStatusTransition;
use App\Settings\SettingsRegistry;
use App\Support\{DecimalQty, MorphMap};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Stichtagsbezogene Inventur (Feature 048, MVP-069): friert den Sollbestand je
 * Bucket (Variante, Bestandszustand, Eigentumsart und Eigentümer, Charge,
 * Lagerplatz — MVP-1884) zum Zählzeitpunkt ein, nimmt Zählmengen auf und bucht
 * freigegebene Differenzen mit denselben Merkmalen als eigene, auditierte
 * Korrekturbuchungen (Gegenbuchung) über den {@see InventoryLedger}.
 * Bewegungen nach dem Zählzeitpunkt laufen separat weiter. Neben der
 * Vollzählung ({@see open()}) gibt es die zyklische Zählung einer Teilmenge
 * ({@see openCycle()}, E6) und die Scan-gestützte Erfassung ({@see recordByScan()}).
 */
class StocktakeService {
    use AssertsStatusTransition;

    public const int SCALE = 4;

    /** Schlüssel der Korrektur je Zählzeile: eine Zeile bucht ihre Differenz genau einmal. */
    public const string LINE_KEY_PREFIX = 'stock-count-line:';

    public function __construct(
        private readonly BarcodeResolver $resolver,
        private readonly StockCorrection $corrections,
        private readonly LotStockReader $lotStock,
    ) {}

    /** Eröffnet eine Vollinventur und friert den Sollbestand aller belegten Buckets ein. */
    public function open(Warehouse $warehouse, ?int $createdBy = null): StockCount {
        return DB::transaction(function () use ($warehouse, $createdBy): StockCount {
            $count = $this->createCount($warehouse, StockCountType::Full, $createdBy);
            $this->freezeBuckets($count, $warehouse, null);

            return $count->load('lines');
        });
    }

    /**
     * Eröffnet eine zyklische Inventur über eine Teilmenge (Stichprobe/ABC-Zyklus):
     * friert nur die Buckets der angegebenen Varianten ein (E6).
     *
     * @param list<int> $variantIds
     */
    public function openCycle(Warehouse $warehouse, array $variantIds, ?int $createdBy = null): StockCount {
        return DB::transaction(function () use ($warehouse, $variantIds, $createdBy): StockCount {
            $count = $this->createCount($warehouse, StockCountType::Cycle, $createdBy);
            $this->freezeBuckets($count, $warehouse, array_map('intval', $variantIds));

            return $count->load('lines');
        });
    }

    /**
     * Erfasst eine Zählmenge per Scan: löst den Code zur Variante auf und trifft
     * die passende Zeile. `$unit` ist eine Einheit des Artikels (leer =
     * Basiseinheit); gespeichert wird die Menge in Basiseinheit (MVP-1584).
     */
    public function recordByScan(StockCount $count, string $code, string $countedQty, ?int $countedBy = null, ?string $unit = null): StockCountLine {
        $line = $this->lineForCode($count, $code);

        return $this->recordCount($line, $this->inBase($line, $countedQty, $unit), $countedBy);
    }

    /**
     * Mobile Zählung (MVP-898): jeder Scan addiert zur bisher gezählten Menge
     * der Zeile. Die Zeilensperre hält parallele Scanner auseinander.
     */
    public function addByScan(StockCount $count, string $code, string $qty = '1', ?int $countedBy = null, ?string $unit = null): StockCountLine {
        if (! $count->status->isCounting()) {
            throw new RuntimeException((string) __('inventory.count_ui.closed'));
        }
        if (bccomp(NumberHelper::normalizeDecimalString($qty), '0', self::SCALE) <= 0) {
            throw new RuntimeException((string) __('inventory.count_ui.qty_positive'));
        }

        return DB::transaction(function () use ($count, $code, $qty, $unit, $countedBy): StockCountLine {
            /** @var StockCountLine $line */
            $line = StockCountLine::query()->whereKey($this->lineForCode($count, $code)->id)->lockForUpdate()->firstOrFail();

            return $this->recordCount($line, bcadd($line->counted_qty ?? '0', $this->inBase($line, $qty, $unit), self::SCALE), $countedBy);
        });
    }

    /**
     * Zählmenge einer Zeile in Basiseinheit; ohne Einheit bleibt sie, wie sie ist.
     *
     * @return numeric-string
     */
    public function inBase(StockCountLine $line, string $qty, ?string $unit): string {
        $variant = $line->variant;
        if (trim((string) $unit) === '' || ! $variant instanceof ArticleVariant) {
            return NumberHelper::normalizeDecimalString($qty);
        }

        return EnteredQuantity::of($variant, $qty, $unit)->base;
    }

    /**
     * Zählzeile zu einem Scan: ein Chargencode trifft die Zeile seiner Charge, sonst die physische Zeile der
     * Variante. Liegt die Variante in mehreren Chargen oder auf mehreren Plätzen, ist der Scan nicht eindeutig —
     * dann wird nicht geraten, in welche Zeile die Menge gehört.
     */
    private function lineForCode(StockCount $count, string $code): StockCountLine {
        $match = $this->resolver->resolve($code);
        $variant = $match->variant;
        if (! $variant instanceof ArticleVariant) {
            throw new RuntimeException('Unbekannter oder nicht bestandsführender Code: ' . trim($code));
        }

        $lines = $count->lines()->where('article_variant_id', $variant->id)->orderBy('id')->get();
        if ($lines->isEmpty()) {
            throw new RuntimeException('Variante ist nicht Teil dieser Inventur.');
        }
        $candidates = $lines->where('stock_state', StockState::Physical);
        if ($candidates->isEmpty()) {
            return $lines->firstOrFail();
        }
        $lot = $match->lot instanceof StockLot ? $this->lotStock->currentOf($match->lot) : null;
        if ($lot instanceof StockLot && $candidates->contains('stock_lot_id', $lot->id)) {
            $candidates = $candidates->where('stock_lot_id', $lot->id);
        }
        if ($candidates->count() > 1) {
            throw new RuntimeException((string) __('inventory.count_ui.scan_ambiguous'));
        }

        return $candidates->firstOrFail();
    }

    private function createCount(Warehouse $warehouse, StockCountType $type, ?int $createdBy): StockCount {
        /** @var StockCount $count */
        $count = StockCount::query()->create([
            'organization_id' => $warehouse->organization_id,
            'warehouse_id' => $warehouse->id,
            'status' => StockCountStatus::Counting->value,
            'count_type' => $type->value,
            'counted_at' => Carbon::now(),
            'created_by' => $createdBy,
        ]);

        return $count;
    }

    /**
     * Friert die Soll-Buckets eines Lagers ein – optional auf eine Variantenmenge
     * beschränkt (zyklische Inventur). Je Variante, Zustand und Eigentumsart eine
     * Zeile je Charge, Lagerplatz und Eigentümer mit Bestand; ohne Bestand bleibt
     * die eine Zeile „ohne Charge/ohne Platz“, damit sich Funde zählen lassen.
     * Eine Abfrage, bc-Summe in PHP (SQLite rechnete SUM() als Float).
     *
     * @param list<int>|null $variantIds
     */
    private function freezeBuckets(StockCount $count, Warehouse $warehouse, ?array $variantIds): void {
        $rows = StockMovement::query()
            ->where('warehouse_id', $warehouse->id)
            ->when($variantIds !== null, fn ($q) => $q->whereIn('article_variant_id', $variantIds ?? []))
            ->orderBy('id')
            ->toBase()
            ->get(['article_variant_id', 'stock_state', 'ownership_type', 'owner_ref', 'stock_lot_id', 'bin_id', 'qty_base']);

        $currentLot = $this->currentLots(array_values($rows->pluck('stock_lot_id')->filter()->unique()->map(static fn ($id): int => (int) $id)->all()));
        $buckets = [];
        foreach ($rows as $row) {
            $group = [(int) $row->article_variant_id, (string) $row->stock_state, (string) $row->ownership_type];
            // Bestand einer zusammengeführten Charge zählt bei ihrer Zielcharge; ohne bekannte Zielcharge ohne Charge.
            $detail = [$row->stock_lot_id !== null ? ($currentLot[(int) $row->stock_lot_id] ?? 0) : 0, (int) ($row->bin_id ?? 0), (string) ($row->owner_ref ?? '')];
            $groupKey = implode("\0", $group);
            $detailKey = implode("\0", $detail);
            $buckets[$groupKey] ??= ['group' => $group, 'details' => []];
            $buckets[$groupKey]['details'][$detailKey] ??= ['detail' => $detail, 'qty' => '0'];
            $buckets[$groupKey]['details'][$detailKey]['qty'] = bcadd($buckets[$groupKey]['details'][$detailKey]['qty'], NumberHelper::normalizeDecimalString((string) $row->qty_base), self::SCALE);
        }

        $variants = ArticleVariant::query()
            ->whereIn('id', array_unique(array_map(static fn (array $bucket): int => $bucket['group'][0], $buckets)))
            ->pluck('id')
            ->flip();
        $states = array_flip(array_map(static fn (StockState $state): string => $state->value, StockState::cases()));
        usort($buckets, static fn (array $a, array $b): int => [$a['group'][0], $states[$a['group'][1]] ?? 99, $a['group'][2]] <=> [$b['group'][0], $states[$b['group'][1]] ?? 99, $b['group'][2]]);

        foreach ($buckets as $bucket) {
            [$variantId, $state, $ownership] = $bucket['group'];
            if (! $variants->has($variantId)) {
                continue;
            }
            $details = array_values(array_filter($bucket['details'], static fn (array $entry): bool => bccomp($entry['qty'], '0', self::SCALE) !== 0));
            if ($details === []) {
                $details = [['detail' => [0, 0, ''], 'qty' => '0']];
            }
            usort($details, static fn (array $a, array $b): int => $a['detail'] <=> $b['detail']);
            foreach ($details as ['detail' => [$lotId, $binId, $ownerRef], 'qty' => $qty]) {
                $count->lines()->create([
                    'article_variant_id' => $variantId,
                    'stock_lot_id' => $lotId > 0 ? $lotId : null,
                    'bin_id' => $binId > 0 ? $binId : null,
                    'stock_state' => $state,
                    'ownership_type' => $ownership,
                    'owner_ref' => $ownerRef !== '' ? $ownerRef : null,
                    'book_qty' => bcadd($qty, '0', self::SCALE),
                ]);
            }
        }
    }

    /**
     * Charge → Charge, bei der ihr Bestand heute zählt (zusammengeführte folgen ihrer Zielcharge).
     *
     * @param list<int> $lotIds
     * @return array<int, int>
     */
    private function currentLots(array $lotIds): array {
        $current = [];
        foreach (array_chunk($lotIds, 500) as $chunk) {
            foreach (StockLot::query()->whereIn('id', $chunk)->get() as $lot) {
                $target = $lot->status === StockLotStatus::Merged ? $this->lotStock->currentOf($lot) : $lot;
                if ($target instanceof StockLot) {
                    $current[(int) $lot->id] = (int) $target->id;
                }
            }
        }

        return $current;
    }

    /**
     * Zählung abschließen (→ Prüfung), zur Korrektur wieder öffnen (→ Zählung)
     * oder verwerfen (→ abgebrochen, ohne Buchung) — MVP-1620.
     */
    public function transition(StockCount $count, StockCountStatus $target, ?int $actorId): StockCount {
        return DB::transaction(function () use ($count, $target, $actorId): StockCount {
            /** @var StockCount $locked */
            $locked = StockCount::query()->whereKey($count->id)->lockForUpdate()->firstOrFail();
            $this->assertStatusTransition($locked->status, $target);
            if ($target === StockCountStatus::Review && ! $locked->lines()->whereNotNull('counted_qty')->exists()) {
                throw new RuntimeException((string) __('inventory.count_ui.nothing_counted'));
            }
            $from = $locked->status;
            $locked->status = $target;
            $locked->save();
            AuditLog::query()->create([
                'organization_id' => $locked->organization_id,
                'user_id' => $actorId,
                'event' => 'inventory.countStatusChanged',
                'auditable_type' => MorphMap::stableKey(StockCount::class),
                'auditable_id' => $locked->id,
                'changes' => ['from' => $from->value, 'to' => $target->value],
            ]);

            return $locked;
        });
    }

    /** Erfasst die gezählte Menge einer Zeile. */
    public function recordCount(StockCountLine $line, string $countedQty, ?int $countedBy = null): StockCountLine {
        $line->counted_qty = NumberHelper::normalizeDecimalString($countedQty);
        $line->counted_by = $countedBy;
        $line->save();

        return $line;
    }

    /**
     * Gibt die geprüften Differenzen frei und bucht sie als Korrekturen. Jede
     * Differenz (counted − book) wird gegen den eingefrorenen Sollbestand als
     * eigene Korrekturbuchung gebucht, mit Charge, Lagerplatz und Eigentümer
     * der Zeile (MVP-1884) — physischer Eigenbestand bewertet
     * (MVP-1727): Mehrbestand wie ein manueller Eingang, Minderbestand nach
     * Verfahren. Die Vier-Augen-Prüfung misst den gebuchten Wert; greift sie,
     * rollt die Freigabe samt Buchungen zurück.
     */
    public function applyDifferences(StockCount $count, ?int $reviewedBy = null): StockCount {
        $warehouse = $count->warehouse;
        if ($warehouse === null) {
            throw new RuntimeException('Inventur ohne Lagerort.');
        }

        return DB::transaction(function () use ($count, $warehouse, $reviewedBy): StockCount {
            /** @var StockCount $locked */
            $locked = StockCount::query()->whereKey($count->id)->lockForUpdate()->firstOrFail();
            $this->assertStatusTransition($locked->status, StockCountStatus::Completed);

            $booked = [];
            foreach ($locked->lines()->with(['variant', 'bin'])->orderBy('id')->get() as $line) {
                if ($line->counted_qty === null || $line->applied) {
                    continue;
                }
                $variant = $line->variant;
                $difference = $line->difference();
                if ($variant !== null && $difference !== null && bccomp($difference, '0', self::SCALE) !== 0) {
                    $booked[] = [$line, $this->corrections->book(new StockPosting(
                        $variant, $warehouse, $line->stock_state, $difference, StockMovementType::Correction, $line->ownership_type,
                        ownerRef: $line->owner_ref,
                        idempotencyKey: self::LINE_KEY_PREFIX . $line->id,
                        actorUserId: $reviewedBy,
                        source: $locked,
                        stockLotId: $line->stock_lot_id,
                        bin: $line->bin,
                    ))];
                }
                $line->applied = true;
                $line->save();
            }

            $fourEyes = $this->assertFourEyes($locked, $warehouse, $reviewedBy, $booked);

            $locked->status = StockCountStatus::Completed;
            $locked->reviewed_by = $reviewedBy;
            $locked->completed_at = Carbon::now();
            $locked->save();

            // Grenzwert und Freigebende gehören ins Audit (Feature 048, Berechtigungen und Freigaben).
            AuditLog::query()->create([
                'organization_id' => $locked->organization_id,
                'user_id' => $reviewedBy,
                'event' => 'inventory.countApproved',
                'auditable_type' => MorphMap::stableKey(StockCount::class),
                'auditable_id' => $locked->id,
                'changes' => ['approved_by' => $reviewedBy] + $fourEyes,
            ]);

            $count->setRawAttributes($locked->getAttributes(), true);

            return $count;
        });
    }

    /**
     * Vier-Augen-Freigabe (MVP-1585): ist sie für die Organisation eingeschaltet,
     * gibt Differenzen ab dem Grenzwert nicht frei, wer sie gezählt hat. Der
     * Grenzwert misst den Bestandswert der Differenz je Zeile: den gebuchten Wert
     * der Korrektur (MVP-1727); eine Zeile ohne eigenen Bestandswert (anderer
     * Zustand, Fremdbestand) mit dem Stückwert des Verfahrens geschätzt.
     *
     * @param list<array{0: StockCountLine, 1: StockMovement}> $booked
     * @return array{four_eyes: bool, threshold: string, flagged_lines: int, counted_by: list<int>}
     */
    private function assertFourEyes(StockCount $count, Warehouse $warehouse, ?int $reviewedBy, array $booked): array {
        $organization = $count->organization;
        $registry = app(SettingsRegistry::class);
        $enabled = (bool) $registry->effective('inventory.four_eyes.count', $organization)->value;
        $threshold = NumberHelper::normalizeDecimalString((string) ($registry->effective('inventory.four_eyes.count_threshold', $organization)->value ?? '0'));
        $state = ['four_eyes' => $enabled, 'threshold' => $threshold, 'flagged_lines' => 0, 'counted_by' => []];
        if (! $enabled || ! $organization instanceof Organization) {
            return $state;
        }

        $limit = Decimal::of($threshold, self::SCALE);
        $valuation = app(InventoryValuationManager::class);
        foreach ($booked as [$line, $movement]) {
            $variant = $line->variant;
            if (! $variant instanceof ArticleVariant) {
                continue;
            }
            $value = $movement->cost_total?->getDecimal()
                ?? Decimal::of($valuation->forVariant($variant, $organization)->unitCost($variant, $warehouse), self::SCALE)
                    ->times(Decimal::of(DecimalQty::positive((string) $line->difference()), self::SCALE), self::SCALE);
            if ($value->greaterThanOrEqual($limit)) {
                $state['flagged_lines']++;
                if ($line->counted_by !== null) {
                    $state['counted_by'][] = (int) $line->counted_by;
                }
            }
        }
        $state['counted_by'] = array_values(array_unique($state['counted_by']));

        if ($state['flagged_lines'] > 0 && ($reviewedBy === null || in_array($reviewedBy, $state['counted_by'], true))) {
            throw new RuntimeException((string) __('inventory.count_ui.four_eyes_blocked'));
        }

        return $state;
    }
}
