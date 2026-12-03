<?php
/*
 * Created on   : Tue Nov 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CheckValuationBookCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Inventory;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Enums\Inventory\{OwnershipType, StockState, ValuationMethod};
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{StockMovement, StockValuation, StockValuationLayer, Warehouse};
use App\Models\Platform\Organization;
use App\Services\Inventory\{InventoryLedger, InventoryValuationManager, ManualStockReceipt, ValuationMethodResolver, ValuationService};
use App\Settings\SettingsRegistry;
use App\Support\Database\DeadlockRetry;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Abgleich des Bewertungsbuchs (Feature 048, MVP-1736): je Variante und Lager
 * der physische Eigenbestand des Lagerbuchs gegen das Buch des wirksamen
 * Verfahrens — Durchschnitt die geführte Menge, FIFO/FEFO die Restmenge der
 * Schichten; im Negativbestand steht ein Schichtbuch auf null (MVP-1867).
 * Unbewertete Zugänge früherer Stände (manueller Eingang vor
 * MVP-1709, Korrekturen vor MVP-1727, Chargen-Eingang beim Durchschnitt vor
 * MVP-1735) ließen das Buch unter dem Bestand. `--align` trägt die fehlende
 * Menge ohne Lagerbewegung nach, zur Preisfolge des manuellen Eingangs
 * (geschätzt), und hält das im Audit des Lagers fest. Idempotent: ein
 * angeglichenes Buch hat keine Lücke mehr.
 *
 * Dazu (MVP-1876): Buch über Bestand, Durchschnitt null oder negativ bei
 * positivem Bestand und eine Buchwährung neben der Standardwährung der
 * Organisation. `--repair` behebt, was sich herleiten lässt — das Buch sinkt
 * auf den Bestand, der Durchschnitt kommt aus dem Journal —, auditiert am
 * Lager; alles andere wird nur genannt. Gelöscht wird nichts. FIFO/FEFO senken
 * die Schichten der Charge, der die Menge fehlt, wenn Chargensaldo und
 * Schichtrest sie eindeutig nennen; sonst in Verfahrensfolge, und das Ergebnis
 * sagt es (MVP-1891).
 */
final class CheckValuationBookCommand extends Command {
    use IteratesModuleOrganizations;

    private const int SCALE = 4;

    protected $signature = 'inventory:valuation-check
        {--align : Fehlende Menge zum geschätzten Stückwert ins Bewertungsbuch nachtragen}
        {--repair : Buch über Bestand senken und einen Durchschnitt ≤ 0 aus dem Journal herleiten}
        {--dry-run : Mit --align oder --repair nur anzeigen, was geschähe}
        ' . self::ORGANIZATION_OPTION;

    protected $description = 'Prüft das Bewertungsbuch je Variante und Lager gegen den Eigenbestand; --align trägt fehlende Menge geschätzt nach (MVP-1736), --repair behebt herleitbare Fehler (MVP-1876)';

    public function handle(InventoryLedger $ledger, InventoryValuationManager $valuation, ValuationMethodResolver $methods, ManualStockReceipt $receipts, ValuationService $average, SettingsRegistry $settings): int {
        $align = (bool) $this->option('align');
        $repair = (bool) $this->option('repair');
        $dryRun = (bool) $this->option('dry-run');
        $gaps = 0;

        $failures = $this->forEachOrganization(function (Organization $organization) use ($ledger, $valuation, $methods, $receipts, $average, $settings, $align, $repair, $dryRun, &$gaps): void {
            $rows = [];
            foreach ($this->deviations($organization, $methods) as [$variant, $warehouse, $method, $physical, $booked, $target]) {
                $difference = $target->minus($booked);
                if ($difference->isPositive()) {
                    $gaps++;
                    $result = match (true) {
                        ! $align => 'fehlt im Buch — mit --align nachtragen',
                        $dryRun => 'würde geschätzt nachgetragen',
                        default => $this->align($organization, $variant, $warehouse, $ledger, $valuation, $receipts),
                    };
                } else {
                    $result = $repair
                        ? $this->lower($organization, $variant, $warehouse, $ledger, $valuation, ! $dryRun)
                        : 'Buch über Bestand — mit --repair senken';
                }
                $rows[] = $this->row($variant, $warehouse, $method->value, $physical->getValue(), $booked->getValue(), $difference->getValue(), $result);
            }

            foreach ($this->brokenAverages($organization, $methods) as [$variant, $warehouse, $book]) {
                $rows[] = $this->row($variant, $warehouse, ValuationMethod::MovingAverage->value, '—', NumberHelper::normalizeDecimalString((string) $book->qty), '—', $this->repairAverage($variant, $warehouse, $average, $repair && ! $dryRun, $repair));
            }

            $base = CurrencyCode::tryFrom(strtoupper((string) $settings->effective('invoicing.default_currency', $organization)->value)) ?? CurrencyCode::Euro;
            foreach ($this->foreignBooks($organization, $methods, $base) as [$variant, $warehouse, $method, $currency, $qty]) {
                $rows[] = $this->row($variant, $warehouse, $method->value, '—', $qty, '—', "Buchwährung {$currency} statt {$base->value} — nur Meldung; Zugänge werden zum Kurs umgerechnet");
            }

            if ($rows === []) {
                $this->line(sprintf('Organisation #%d: Bewertungsbuch und Eigenbestand stimmen überein.', $organization->id));

                return;
            }
            $this->line(sprintf('Organisation #%d: %d Abweichung(en).', $organization->id, count($rows)));
            $this->table(['Variante', 'SKU', 'Lager', 'Verfahren', 'Eigenbestand', 'Bewertungsbuch', 'Differenz', 'Ergebnis'], $rows);
        });

        if ($gaps > 0) {
            $this->warn('Hinweis: Nachgetragene Mengen sind geschätzt bewertet — Einkaufspreis der Variante, sonst Durchschnitt des Lagers, sonst 0; kein belegter Einstandswert.');
            if (! $align || $dryRun) {
                $this->line('Probelauf — nachgetragen wird erst mit --align (ohne --dry-run).');
            }
        }
        if ($repair && $dryRun) {
            $this->line('Probelauf — repariert wird erst mit --repair (ohne --dry-run).');
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<string> */
    private function row(ArticleVariant $variant, Warehouse $warehouse, string $method, string $stock, string $booked, string $difference, string $result): array {
        return ['#' . $variant->id, (string) $variant->sku, '#' . $warehouse->id, $method, $stock, $booked, $difference, $result];
    }

    /**
     * Bestand vor Buch gesperrt neu lesen (Sperrfolge wie Abgang und Umlagerung), dann das Buch des Verfahrens anheben;
     * eine Wiederholung findet keine Lücke mehr.
     */
    private function align(Organization $organization, ArticleVariant $variant, Warehouse $warehouse, InventoryLedger $ledger, InventoryValuationManager $valuation, ManualStockReceipt $receipts): string {
        $added = DB::transaction(function () use ($organization, $variant, $warehouse, $ledger, $valuation, $receipts): string {
            $physical = $ledger->balance($variant, $warehouse, StockState::Physical, OwnershipType::Own, forUpdate: true);
            $strategy = $valuation->forVariant($variant, $organization);
            $unitCost = $receipts->defaultUnitCost($strategy, $variant, $warehouse, $organization);
            $added = $strategy->raiseBook($variant, $warehouse, $physical, $unitCost);
            if (NumberHelper::isPositivePrecise($added, self::SCALE)) {
                $warehouse->audit('inventory.valuationAligned', [
                    'article_variant_id' => $variant->id,
                    'method' => $strategy->method()->value,
                    'qty' => $added,
                    'unit_cost' => $unitCost->withScale(self::SCALE)->getAmount(),
                    'currency' => $unitCost->getCurrency()->value,
                    'estimated' => true,
                ]);
            }

            return $added;
        }, DeadlockRetry::ATTEMPTS);

        return NumberHelper::isPositivePrecise($added, self::SCALE) ? "nachgetragen: {$added} (geschätzt)" : 'inzwischen ausgeglichen';
    }

    /**
     * Bestand vor Buch gesperrt neu lesen, dann das Buch auf den Bestand senken; eine Wiederholung findet keinen Überhang
     * mehr. Ohne `$apply` dasselbe Urteil ohne Schreiben (MVP-1891).
     */
    private function lower(Organization $organization, ArticleVariant $variant, Warehouse $warehouse, InventoryLedger $ledger, InventoryValuationManager $valuation, bool $apply): string {
        $removed = DB::transaction(function () use ($organization, $variant, $warehouse, $ledger, $valuation, $apply): array {
            $physical = $ledger->balance($variant, $warehouse, StockState::Physical, OwnershipType::Own, forUpdate: $apply);
            $strategy = $valuation->forVariant($variant, $organization);
            $removed = $strategy->lowerBook($variant, $warehouse, $physical, $apply);
            if ($apply && NumberHelper::isPositivePrecise($removed['qty'], self::SCALE)) {
                $warehouse->audit('inventory.valuationRepaired', [
                    'article_variant_id' => $variant->id,
                    'method' => $strategy->method()->value,
                    'repair' => 'book_lowered',
                    'qty' => $removed['qty'],
                    'value' => $removed['value'],
                    'stock' => $physical,
                    // Nur bei Chargenbezug: gesenkte Menge je Charge, leer = Verfahrensfolge.
                    ...($removed['lots'] !== null ? ['lots' => $removed['lots']] : []),
                ]);
            }

            return $removed;
        }, DeadlockRetry::ATTEMPTS);
        if (! NumberHelper::isPositivePrecise($removed['qty'], self::SCALE)) {
            return 'inzwischen ausgeglichen';
        }
        $lots = match (true) {
            $removed['lots'] === null => '',
            $removed['lots'] === [] => ' — Charge der fehlenden Menge nicht eindeutig, Schichten in Verfahrensfolge',
            default => ' — Charge hergeleitet: ' . implode(', ', array_map(
                static fn (string $lotNo, string $qty): string => ($lotNo !== '' ? $lotNo : 'ohne Charge') . ' ' . $qty,
                array_keys($removed['lots']),
                array_values($removed['lots']),
            )),
        };

        return ($apply ? 'gesenkt: ' : 'würde gesenkt: ') . $removed['qty'] . $lots;
    }

    private function repairAverage(ArticleVariant $variant, Warehouse $warehouse, ValuationService $average, bool $apply, bool $repair): string {
        $result = DB::transaction(function () use ($variant, $warehouse, $average, $apply): ?array {
            $result = $average->repairAverage($variant, $warehouse, $apply);
            if ($apply && $result !== null && $result['to'] !== null) {
                $warehouse->audit('inventory.valuationRepaired', [
                    'article_variant_id' => $variant->id,
                    'method' => ValuationMethod::MovingAverage->value,
                    'repair' => 'average_from_journal',
                    'from' => $result['from'],
                    'to' => $result['to'],
                ]);
            }

            return $result;
        }, DeadlockRetry::ATTEMPTS);

        return match (true) {
            $result === null => 'inzwischen ausgeglichen',
            $result['to'] === null => "Durchschnitt {$result['from']} bei positivem Bestand — aus dem Journal nicht eindeutig, nur Meldung",
            $apply => "Durchschnitt repariert: {$result['from']} → {$result['to']}",
            $repair => "Durchschnitt {$result['from']} würde {$result['to']} (aus dem Journal)",
            default => "Durchschnitt {$result['from']} bei positivem Bestand — mit --repair aus dem Journal: {$result['to']}",
        };
    }

    /**
     * Varianten und Lager, deren Eigenbestand vom Buch des wirksamen Verfahrens abweicht (Verfahrenswahl wie
     * {@see InventoryValuationManager::forVariant()}). Der Sollstand eines Schichtbuchs ist nie negativ.
     *
     * @return list<array{0: ArticleVariant, 1: Warehouse, 2: ValuationMethod, 3: Decimal, 4: Decimal, 5: Decimal}> … Bestand, Buch, Sollstand des Buchs
     */
    private function deviations(Organization $organization, ValuationMethodResolver $methods): array {
        $physical = $this->physicalStock($organization);
        $average = $this->sums(StockValuation::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->toBase()->get(['article_variant_id', 'warehouse_id', 'qty_on_hand as qty']));
        $layered = $this->sums(StockValuationLayer::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->toBase()->get(['article_variant_id', 'warehouse_id', 'qty_remaining as qty']));

        $keys = array_unique([...array_keys($physical), ...array_keys($average), ...array_keys($layered)]);
        sort($keys, SORT_NATURAL);
        [$variants, $warehouses] = $this->subjects($organization, $keys);

        $out = [];
        $zero = Decimal::zero(self::SCALE);
        foreach ($keys as $key) {
            [$variantId, $warehouseId] = array_map(intval(...), explode(':', $key));
            $variant = $variants->get($variantId);
            $warehouse = $warehouses->get($warehouseId);
            if (! $variant instanceof ArticleVariant || ! $warehouse instanceof Warehouse) {
                continue;
            }
            $method = $methods->methodForVariant($variant, $organization);
            $booked = ($method === ValuationMethod::MovingAverage ? $average : $layered)[$key] ?? $zero;
            $stock = $physical[$key] ?? $zero;
            // Buch 0 bei Bestand −5 ist bei FIFO/FEFO der erwartete Stand, kein „Buch über Bestand“.
            $target = $method === ValuationMethod::MovingAverage ? $stock : Decimal::max($stock, $zero);
            if (! $target->minus($booked)->isZero()) {
                $out[] = [$variant, $warehouse, $method, $stock, $booked, $target];
            }
        }

        return $out;
    }

    /**
     * Durchschnittsbücher mit positivem Bestand und einem Durchschnitt von null oder darunter.
     *
     * @return list<array{0: ArticleVariant, 1: Warehouse, 2: \stdClass}>
     */
    private function brokenAverages(Organization $organization, ValuationMethodResolver $methods): array {
        $books = StockValuation::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('qty_on_hand', '>', 0)
            ->where('avg_cost', '<=', 0)
            ->orderBy('id')
            ->toBase()
            ->get(['article_variant_id', 'warehouse_id', 'qty_on_hand as qty']);
        [$variants, $warehouses] = $this->subjects($organization, array_values($books->map(static fn (\stdClass $book): string => (int) $book->article_variant_id . ':' . (int) $book->warehouse_id)->all()));

        $out = [];
        foreach ($books as $book) {
            $variant = $variants->get((int) $book->article_variant_id);
            $warehouse = $warehouses->get((int) $book->warehouse_id);
            if ($variant instanceof ArticleVariant && $warehouse instanceof Warehouse && $methods->methodForVariant($variant, $organization) === ValuationMethod::MovingAverage) {
                $out[] = [$variant, $warehouse, $book];
            }
        }

        return $out;
    }

    /**
     * Bücher mit Bestand in einer anderen Währung als der Standardwährung der Organisation — je Verfahren das Buch,
     * das führt.
     *
     * @return list<array{0: ArticleVariant, 1: Warehouse, 2: ValuationMethod, 3: string, 4: string}> … Währung, Menge
     */
    private function foreignBooks(Organization $organization, ValuationMethodResolver $methods, CurrencyCode $base): array {
        /** @var array<string, array{0: int, 1: int, 2: bool, 3: string, 4: Decimal}> $books */
        $books = [];
        $average = StockValuation::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)->where('currency', '!=', $base->value)->where('qty_on_hand', '!=', 0)
            ->orderBy('id')->toBase()->get(['article_variant_id', 'warehouse_id', 'currency', 'qty_on_hand as qty']);
        $layered = StockValuationLayer::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)->where('currency', '!=', $base->value)->where('qty_remaining', '>', 0)
            ->orderBy('id')->toBase()->get(['article_variant_id', 'warehouse_id', 'currency', 'qty_remaining as qty']);
        foreach ([[$average, true], [$layered, false]] as [$rows, $isAverage]) {
            foreach ($rows as $row) {
                $key = (int) $row->article_variant_id . ':' . (int) $row->warehouse_id . ':' . ($isAverage ? 'a' : 'l') . ':' . $row->currency;
                $qty = Decimal::of(NumberHelper::normalizeDecimalString((string) $row->qty), self::SCALE);
                $books[$key] = [(int) $row->article_variant_id, (int) $row->warehouse_id, $isAverage, (string) $row->currency, isset($books[$key]) ? $books[$key][4]->plus($qty) : $qty];
            }
        }
        [$variants, $warehouses] = $this->subjects($organization, array_map(static fn (array $book): string => $book[0] . ':' . $book[1], array_values($books)));

        $out = [];
        foreach ($books as [$variantId, $warehouseId, $isAverage, $currency, $qty]) {
            $variant = $variants->get($variantId);
            $warehouse = $warehouses->get($warehouseId);
            if (! $variant instanceof ArticleVariant || ! $warehouse instanceof Warehouse) {
                continue;
            }
            $method = $methods->methodForVariant($variant, $organization);
            if (($method === ValuationMethod::MovingAverage) === $isAverage) {
                $out[] = [$variant, $warehouse, $method, $currency, $qty->getValue()];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $keys  "variante:lager"
     * @return array{0: \Illuminate\Database\Eloquent\Collection<int, ArticleVariant>, 1: \Illuminate\Database\Eloquent\Collection<int, Warehouse>}
     */
    private function subjects(Organization $organization, array $keys): array {
        $variantIds = array_values(array_unique(array_map(static fn (string $key): int => (int) explode(':', $key)[0], $keys)));

        return [
            ArticleVariant::query()->withoutGlobalScopes()
                ->with(['article' => static fn ($query) => $query->withoutGlobalScopes()])
                ->whereIn('id', $variantIds)
                ->get()
                ->keyBy('id'),
            Warehouse::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->get()->keyBy('id'),
        ];
    }

    /**
     * Physischer Eigenbestand je Variante und Lager aus dem Lagerbuch, exakt summiert (SUM() rechnet in SQLite als Float).
     *
     * @return array<string, Decimal> "variante:lager" → Menge
     */
    private function physicalStock(Organization $organization): array {
        $sums = [];
        StockMovement::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('stock_state', StockState::Physical->value)
            ->where('ownership_type', OwnershipType::Own->value)
            ->toBase()
            ->select(['id', 'article_variant_id', 'warehouse_id', 'qty_base as qty'])
            ->lazyById(2000)
            ->each(function (\stdClass $row) use (&$sums): void {
                $this->add($sums, $row);
            });

        return $sums;
    }

    /**
     * @param  iterable<\stdClass>  $rows
     * @return array<string, Decimal>
     */
    private function sums(iterable $rows): array {
        $sums = [];
        foreach ($rows as $row) {
            $this->add($sums, $row);
        }

        return $sums;
    }

    /** @param array<string, Decimal> $sums */
    private function add(array &$sums, \stdClass $row): void {
        $key = (int) $row->article_variant_id . ':' . (int) $row->warehouse_id;
        $qty = Decimal::of(NumberHelper::normalizeDecimalString((string) $row->qty), self::SCALE);
        $sums[$key] = isset($sums[$key]) ? $sums[$key]->plus($qty) : $qty;
    }
}
