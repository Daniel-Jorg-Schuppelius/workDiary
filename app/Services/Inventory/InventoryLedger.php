<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InventoryLedger.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\{OwnershipType, StockMovementType, StockState};
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{StockLot, StockMovement, StockSerial, Warehouse, WarehouseBin};
use App\Support\Database\DeadlockRetry;
use App\Support\DecimalQty;
use Closure;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\{Carbon, Collection, Str};
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Lokale Lager-Engine (Feature 048, MVP-067): schreibt das append-only Journal
 * und leitet Salden ausschließlich daraus ab (Summe signierter Mengen je
 * Bucket). Verfügbarkeit = physisch − reserviert − gesperrt − QS. Abgänge und
 * Reservierungen prüfen die Verfügbarkeit; negativer Bestand ist nur mit
 * ausdrücklicher Freigabe möglich. Alle Beträge dezimal (bcmath).
 */
class InventoryLedger {
    public const int SCALE = 4;

    /** Schlüsselpräfix mehrteiliger Abgänge ohne eigenen Schlüssel: hält die Teile für {@see issueOf()} zusammen. */
    public const string ISSUE_GROUP_PREFIX = 'issue:';

    /** Schlüssel des Umlagerungszugangs je TransferOut-Bewegung: `transfer-in:<id des Abgangs>`. */
    public const string TRANSFER_IN_KEY_PREFIX = 'transfer-in:';

    /** @var array<int, \App\Enums\Inventory\InventoryMode|null> */
    private array $modeCache = [];

    public function __construct(private readonly LotStockReader $lotStock) {}

    /** Schreibt eine Buchung append-only; idempotent über (org, idempotency_key). */
    public function post(StockPosting $posting): StockMovement {
        $orgId = $posting->variant->organization_id;

        // Vollaudit 2026-07 (M24, MVP-066): read_only-Modus greift zentral —
        // eine Org mit gespiegeltem Fremdbestand darf lokal NICHT buchen
        // (paralleles Schreiben in zwei führende Bestände ist unzulässig).
        // Der external-Modus bleibt hier bewusst offen: dessen Spiegel-Syncs
        // buchen über genau diesen Ledger.
        $this->assertNotReadOnly($orgId);
        $this->assertPlaceUsable($posting);

        return DB::transaction(function () use ($posting, $orgId): StockMovement {
            // Ungesperrt: eine Sperre auf einen Schlüssel, den es noch nicht gibt, hielte fremde Buchungen mit
            // benachbarten Schlüsseln auf. Parallele Aufrufe fängt der Unique-Index ab (catch unten).
            $key = $posting->idempotencyKey;
            if ($key !== null && $orgId !== null) {
                $existing = $this->findByIdempotencyKey($orgId, $key);
                if ($existing !== null) {
                    return $existing; // Doppelbuchung verhindert
                }
            }

            try {
                $movement = StockMovement::query()->create([
                    'organization_id' => $orgId,
                    'article_variant_id' => $posting->variant->id,
                    'warehouse_id' => $posting->warehouse->id,
                    'bin_id' => $posting->bin?->id,
                    'stock_lot_id' => $posting->stockLotId,
                    'stock_serial_id' => $posting->stockSerialId,
                    'stock_state' => $posting->state->value,
                    'ownership_type' => $posting->ownership->value,
                    'owner_ref' => $posting->ownerRef,
                    'movement_type' => $posting->type->value,
                    'qty_base' => $posting->signedQty,
                    'original_qty' => $posting->originalQty,
                    'original_unit' => $posting->originalUnit,
                    'occurred_at' => Carbon::now(),
                    'actor_user_id' => $posting->actorUserId,
                    'source_type' => $posting->source?->getMorphClass(),
                    'source_id' => $posting->source?->getKey(),
                    'idempotency_key' => $posting->idempotencyKey,
                    'cost_unit' => $posting->costUnit,
                    'cost_total' => $posting->costTotal,
                    'currency' => $posting->currency,
                    'foreign_unit_amount' => $posting->conversion?->unitCost->getAmount(),
                    'foreign_currency' => $posting->conversion?->unitCost->getCurrency()->value,
                    'exchange_rate' => $posting->conversion?->rate,
                    'valuation_difference_amount' => $posting->valuationDifference,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // Rennen um den Schlüssel verloren: die Buchung des anderen gilt. Jeder andere Datenbankfehler geht
                // weiter — nach einer Verklemmung ist die Transaktion schon zurückgerollt (MVP-1926).
                $existing = $key !== null && $orgId !== null ? $this->findByIdempotencyKey($orgId, $key, lock: true) : null;
                // In einem anderen Topf gebucht: das Buch dieses Topfs hätte sich ohne Bewegung verändert.
                if ($existing === null
                    || (int) $existing->article_variant_id !== (int) $posting->variant->id
                    || (int) $existing->warehouse_id !== (int) $posting->warehouse->id) {
                    throw $e;
                }

                return $existing;
            }

            // Zentraler Spiegel (Feature 078): jedes physische Delta wandert bei externer
            // Bestandsführung in die Outbox. Lazy (Provider-Resolver-Zyklus); Replays spiegeln nicht erneut.
            app(ExternalStockMirror::class)->mirrorMovement($movement);

            return $movement;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Zentraler Modus-Guard (Vollaudit 2026-07, M24): blockt lokale Buchungen
     * im read_only-Modus. Ergebnis je Org auf der Instanz gecacht (nicht
     * static — Org-IDs wiederholen sich zwischen Requests/Tests) — post()
     * läuft in Massenpfaden (Import, Fertigung).
     */
    private function assertNotReadOnly(?int $orgId): void {
        if ($orgId === null) {
            return;
        }

        if (! array_key_exists($orgId, $this->modeCache)) {
            $organization = \App\Models\Platform\Organization::query()->find($orgId);
            $this->modeCache[$orgId] = $organization !== null
                ? app(InventoryProviderResolver::class)->modeFor($organization)
                : null;
        }

        if ($this->modeCache[$orgId] === \App\Enums\Inventory\InventoryMode::ReadOnly) {
            throw new RuntimeException((string) __('Bestandsführung ist read-only — lokale Buchungen sind gesperrt (führendes System ist extern).'));
        }
    }

    /**
     * Lagerort-/Lagerplatz-Guard (MVP-706): ein gesperrter oder inaktiver Ort
     * nimmt keine Zu-/Abgänge und Reservierungen an; Korrekturen (Inventur)
     * und Reservierungsfreigaben bleiben möglich, damit ein gesperrter Platz
     * bereinigt werden kann, ebenso Chargensperren — sie bewegen keine Ware.
     * Ein Platz muss zum gebuchten Lagerort gehören —
     * sonst wäre der Bucket (Lager, Platz) widersprüchlich.
     */
    private function assertPlaceUsable(StockPosting $posting): void {
        $bin = $posting->bin;
        if ($bin !== null && $bin->warehouse_id !== $posting->warehouse->id) {
            throw new RuntimeException((string) __('inventory.error.bin_foreign'));
        }

        if (in_array($posting->type, [StockMovementType::Correction, StockMovementType::ReleaseReservation, StockMovementType::LotBlock, StockMovementType::LotRelease], true)) {
            return;
        }

        $warehouse = $posting->warehouse;
        if ($warehouse->blocked || ! $warehouse->active) {
            throw new RuntimeException((string) __('inventory.error.warehouse_unusable', ['name' => $warehouse->name]));
        }
        if ($bin !== null && ! $bin->isUsable()) {
            throw new RuntimeException((string) __('inventory.error.bin_unusable', ['code' => $bin->code]));
        }
    }

    /**
     * Die unter dem Schlüssel der Buchung schon gebuchte Bewegung — eine Bewertung fragt vor dem Rechnen, damit eine
     * Wiederholung das Buch nicht zweimal bewegt. Der Bestand muss gesperrt sein. Ohne Schlüssel oder Organisation null.
     */
    public function posted(StockPosting $posting): ?StockMovement {
        return $this->earlier($posting->variant, $posting->warehouse, $posting->idempotencyKey);
    }

    /**
     * Frühere Buchung zu einem Schlüssel: im gesperrten Topf der jüngste Stand, sonst ungesperrt in der Organisation.
     * Eine Sperre über den Schlüssel selbst verklemmte gleichzeitige Buchungen verschiedener Töpfe, wenn es ihn noch
     * nicht gibt.
     */
    private function earlier(ArticleVariant $variant, Warehouse $warehouse, ?string $key): ?StockMovement {
        $orgId = $variant->organization_id;
        if ($key === null || $orgId === null) {
            return null;
        }
        $inPot = StockMovement::query()->withoutGlobalScopes()
            ->where('article_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('idempotency_key', $key)
            ->lockForUpdate()
            ->first();

        return $inPot instanceof StockMovement ? $inPot : $this->findByIdempotencyKey($orgId, $key);
    }

    private function findByIdempotencyKey(int $orgId, string $key, bool $lock = false): ?StockMovement {
        $query = StockMovement::query()
            ->where('organization_id', $orgId)
            ->where('idempotency_key', $key);
        if ($lock) {
            $query->lockForUpdate();
        }

        /** @var StockMovement|null */
        return $query->first();
    }

    /**
     * Saldo eines Bestandszustands (optional je Eigentumsart) in Basiseinheit; `$forUpdate` sperrt die Bewegungen
     * (nur in einer Transaktion sinnvoll, Sperrfolge Bestand vor Buch).
     *
     * @return numeric-string
     */
    public function balance(ArticleVariant $variant, Warehouse $warehouse, StockState $state, ?OwnershipType $ownership = null, ?WarehouseBin $bin = null, bool $forUpdate = false): string {
        if ($forUpdate) {
            $values = $this->movementsForUpdate($variant, $warehouse)
                ->filter(static fn (\stdClass $row): bool => $row->stock_state === $state->value
                    && ($ownership === null || $row->ownership_type === $ownership->value)
                    && ($bin === null || (int) $row->bin_id === (int) $bin->id))
                ->pluck('qty_base');
        } else {
            $values = StockMovement::query()
                ->where('article_variant_id', $variant->id)
                ->where('warehouse_id', $warehouse->id)
                ->where('stock_state', $state->value)
                ->when($ownership !== null, fn ($q) => $q->where('ownership_type', $ownership?->value))
                ->when($bin !== null, fn ($q) => $q->where('bin_id', $bin?->id))
                ->pluck('qty_base');
        }

        $sum = '0';
        foreach ($values as $value) {
            $sum = bcadd($sum, NumberHelper::normalizeDecimalString((string) $value), self::SCALE);
        }

        return bcadd($sum, '0', self::SCALE);
    }

    /**
     * Bewegungen des Topfs (Variante, Lager), gesperrt gelesen. Gesucht wird nur über diese beiden Spalten: mit
     * Organisation, Zustand, Platz oder Charge als Bedingung nähme MariaDB weitere Indizes dazu und sperrte fremde
     * Töpfe mit, bis zu allen Bewegungen der Organisation (MVP-1944) — der Aufrufer filtert selbst.
     *
     * @return Collection<int, \stdClass>
     */
    public function movementsForUpdate(ArticleVariant $variant, Warehouse $warehouse): Collection {
        return StockMovement::query()->withoutGlobalScopes()
            ->where('article_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->lockForUpdate()
            ->toBase()
            ->get(['bin_id', 'stock_lot_id', 'stock_state', 'ownership_type', 'owner_ref', 'qty_base']);
    }

    /**
     * Salden ALLER Varianten eines Lagers je Bestandszustand in einem Durchlauf
     * (Vollscan 2026-08-23, A4): die Lagerübersicht rief sonst je Variante
     * viermal balance() auf — jeder Aufruf ein Volldurchlauf des Buckets.
     * Eine Query über die Skalarspalten, bc-Summe in PHP (exakt auf MariaDB
     * wie SQLite — SUM() würde in SQLite als Float rechnen).
     *
     * @return array<int, array<string, numeric-string>> variant_id → [state => Saldo]
     */
    public function balancesByVariant(Warehouse $warehouse): array {
        $sums = [];
        $rows = StockMovement::query()
            ->where('warehouse_id', $warehouse->id)
            ->toBase()
            ->get(['article_variant_id', 'stock_state', 'qty_base']);
        foreach ($rows as $row) {
            $variantId = (int) $row->article_variant_id;
            $state = (string) $row->stock_state;
            $sums[$variantId][$state] = bcadd(
                $sums[$variantId][$state] ?? '0',
                NumberHelper::normalizeDecimalString((string) $row->qty_base),
                self::SCALE,
            );
        }

        return $sums;
    }

    /**
     * Fremdbestand ALLER Varianten eines Lagers je Eigentumsart und Eigentümer (Bestandsübersicht, MVP-1888);
     * Bewegungen ohne Eigentümer bilden je Eigentumsart einen eigenen Topf.
     *
     * @return array<int, array<string, array{ownership: OwnershipType, owner_ref: string|null, balances: array<string, numeric-string>}>> variant_id → Topf
     */
    public function foreignBalancesByVariant(Warehouse $warehouse): array {
        $pots = [];
        $rows = StockMovement::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('ownership_type', '!=', OwnershipType::Own->value)
            ->toBase()
            ->get(['article_variant_id', 'ownership_type', 'owner_ref', 'stock_state', 'qty_base']);
        foreach ($rows as $row) {
            $variantId = (int) $row->article_variant_id;
            $ownerRef = $row->owner_ref !== null ? (string) $row->owner_ref : null;
            $key = $row->ownership_type . '|' . ($ownerRef ?? '');
            $pots[$variantId][$key] ??= ['ownership' => OwnershipType::from((string) $row->ownership_type), 'owner_ref' => $ownerRef, 'balances' => []];
            $state = (string) $row->stock_state;
            $pots[$variantId][$key]['balances'][$state] = bcadd(
                $pots[$variantId][$key]['balances'][$state] ?? '0',
                NumberHelper::normalizeDecimalString((string) $row->qty_base),
                self::SCALE,
            );
        }

        return $pots;
    }

    /**
     * Saldo je Lagerplatz (MVP-706) für einen Bestandszustand; Schlüssel 0 =
     * Bewegungen ohne Platz. Eine Query, bc-Summe in PHP (wie balancesByVariant).
     *
     * @return array<int, numeric-string> bin_id|0 → Saldo
     */
    public function balancesByBin(ArticleVariant $variant, Warehouse $warehouse, StockState $state = StockState::Physical): array {
        $sums = [];
        $rows = StockMovement::query()
            ->where('article_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('stock_state', $state->value)
            ->toBase()
            ->get(['bin_id', 'qty_base']);
        foreach ($rows as $row) {
            $binId = (int) ($row->bin_id ?? 0);
            $sums[$binId] = bcadd($sums[$binId] ?? '0', NumberHelper::normalizeDecimalString((string) $row->qty_base), self::SCALE);
        }
        ksort($sums);

        return $sums;
    }

    /**
     * Physische Salden ALLER Varianten eines Lagers je Lagerplatz in einem
     * Durchlauf (Bestandsübersicht, MVP-706). Schlüssel 0 = ohne Platz.
     *
     * @return array<int, array<int, numeric-string>> variant_id → [bin_id|0 => Saldo]
     */
    public function binBalancesByVariant(Warehouse $warehouse): array {
        $sums = [];
        $rows = StockMovement::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('stock_state', StockState::Physical->value)
            ->toBase()
            ->get(['article_variant_id', 'bin_id', 'qty_base']);
        foreach ($rows as $row) {
            $variantId = (int) $row->article_variant_id;
            $binId = (int) ($row->bin_id ?? 0);
            $sums[$variantId][$binId] = bcadd(
                $sums[$variantId][$binId] ?? '0',
                NumberHelper::normalizeDecimalString((string) $row->qty_base),
                self::SCALE,
            );
        }

        return $sums;
    }

    /**
     * Verfügbar auf einem Lagerplatz = physisch − reserviert − gesperrt − QS,
     * jeweils nur Bewegungen dieses Platzes (MVP-706).
     *
     * @return numeric-string
     */
    public function availableInBin(ArticleVariant $variant, Warehouse $warehouse, WarehouseBin $bin, ?OwnershipType $ownership = null): string {
        $result = $this->balance($variant, $warehouse, StockState::Physical, $ownership, $bin);
        foreach ([StockState::Reserved, StockState::Blocked, StockState::Quality] as $state) {
            $result = bcsub($result, $this->balance($variant, $warehouse, $state, $ownership, $bin), self::SCALE);
        }

        return $result;
    }

    /**
     * Verfügbar aus einem Saldensatz von {@see balancesByVariant()}.
     *
     * @param  array<string, numeric-string>  $balances  state → Saldo
     * @return numeric-string
     */
    public static function availableFromBalances(array $balances): string {
        $result = bcadd($balances[StockState::Physical->value] ?? '0', '0', self::SCALE);
        foreach ([StockState::Reserved, StockState::Blocked, StockState::Quality] as $state) {
            $result = bcsub($result, $balances[$state->value] ?? '0', self::SCALE);
        }

        return $result;
    }

    /**
     * Verfügbar = physisch − reserviert − gesperrt − QS; ohne Eigentumsart über alle.
     *
     * @return numeric-string
     */
    public function available(ArticleVariant $variant, Warehouse $warehouse, ?OwnershipType $ownership = null): string {
        $physical = $this->balance($variant, $warehouse, StockState::Physical, $ownership);
        $result = $physical;
        foreach ([StockState::Reserved, StockState::Blocked, StockState::Quality] as $state) {
            $result = bcsub($result, $this->balance($variant, $warehouse, $state, $ownership), self::SCALE);
        }

        return $result;
    }

    /**
     * Sperrt den Bestand der Variante in mehreren Lagern in aufsteigender Lager-ID ({@see availableForUpdate()}) und
     * liefert die Lager in dieser Folge — wer danach Bücher sperrt, nimmt dieselbe Folge (MVP-1738).
     *
     * @return list<Warehouse>
     */
    public function lockStock(ArticleVariant $variant, Warehouse ...$warehouses): array {
        $ordered = [];
        foreach ($warehouses as $warehouse) {
            $ordered[(int) $warehouse->id] = $warehouse;
        }
        ksort($ordered);
        foreach ($ordered as $warehouse) {
            $this->availableForUpdate($variant, $warehouse);
        }

        return array_values($ordered);
    }

    /**
     * Sperrt mehrere Töpfe vorab in fester Folge (Variante, dann Lager), je Topf einmal. Wege über mehrere Positionen
     * rufen das vor der ersten Buchung: sonst hielte einer den ersten Topf und wartete auf den zweiten, ein anderer
     * umgekehrt — oder er hielte nach der ersten Position schon die Audit-Kette (MVP-1926).
     *
     * @param  iterable<array{0: ArticleVariant, 1: Warehouse}>  $pots
     */
    public function lockPots(iterable $pots): void {
        $ordered = [];
        foreach ($pots as [$variant, $warehouse]) {
            $ordered[sprintf('%020d:%020d', $variant->id, $warehouse->id)] = [$variant, $warehouse];
        }
        ksort($ordered);
        foreach ($ordered as [$variant, $warehouse]) {
            $this->availableForUpdate($variant, $warehouse);
        }
    }

    /**
     * Sperrt den Bestand einer Variante in allen Lagern, aufsteigend über den Topf-Index. Wege, die eine Charge
     * ändern, sperren so den Bestand vor der Charge: welche Lager sie hat, ist vorher nicht bekannt (MVP-1926).
     */
    public function lockVariant(int $variantId): void {
        // Ohne Organisations-Scope: die Variante gehört genau einer, und der Topf-Index soll die Sperrfolge bestimmen.
        StockMovement::query()->withoutGlobalScopes()
            ->where('article_variant_id', $variantId)
            ->orderBy('warehouse_id')
            ->orderBy('stock_state')
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');
    }

    /**
     * Wie {@see available()}, sperrt aber die zugrunde liegenden Bewegungszeilen
     * des Buckets (`SELECT … FOR UPDATE`). Nur innerhalb einer Transaktion sinnvoll:
     * konkurrierende Abgänge/Reservierungen serialisieren so über denselben Bestand
     * und können nicht beide gegen denselben Saldo buchen (kein Überverkauf).
     * Mit Eigentumsart zählt nur deren Bestand (MVP-1868), mit Eigentümer nur dessen Ware (MVP-1877); gesperrt wird
     * immer der ganze Bucket, damit die Sperrfolge für alle Abgänge dieselbe bleibt.
     *
     * @return numeric-string
     */
    public function availableForUpdate(ArticleVariant $variant, Warehouse $warehouse, ?WarehouseBin $bin = null, ?OwnershipType $ownership = null, ?string $ownerRef = null): string {
        $result = '0';
        foreach ($this->movementsForUpdate($variant, $warehouse) as $row) {
            if (! in_array($row->stock_state, [StockState::Physical->value, StockState::Reserved->value, StockState::Blocked->value, StockState::Quality->value], true)
                || ($bin !== null && (int) $row->bin_id !== (int) $bin->id)
                || ($ownership !== null && $row->ownership_type !== $ownership->value)
                || ($ownerRef !== null && $row->owner_ref !== $ownerRef)) {
                continue;
            }
            $qty = NumberHelper::normalizeDecimalString((string) $row->qty_base);
            $result = $row->stock_state === StockState::Physical->value
                ? bcadd($result, $qty, self::SCALE)
                : bcsub($result, $qty, self::SCALE);
        }

        return bcadd($result, '0', self::SCALE);
    }

    // ── Semantische Buchungen ───────────────────────────────────────────
    // `$bin` (MVP-706) und `$entered` (MVP-1584, Eingabe in Artikeleinheit) sind optionale letzte Argumente;
    // `$qty` ist immer die Menge in Basiseinheit. `$ownerRef` nennt den Eigentümer von Fremdbestand
    // ({@see StockOwner}, MVP-1877): Abgang und Reservierung prüfen dann dessen Ware, ohne ihn die Eigentumsart.

    public function receipt(ArticleVariant $variant, Warehouse $warehouse, string $qty, OwnershipType $ownership = OwnershipType::Own, ?string $idempotencyKey = null, ?int $actorUserId = null, ?WarehouseBin $bin = null, ?EnteredQuantity $entered = null, ?Model $source = null, ?string $ownerRef = null, ?StockSerial $serial = null): StockMovement {
        return $this->post(new StockPosting($variant, $warehouse, StockState::Physical, DecimalQty::positive($qty), StockMovementType::Receipt, $ownership, ownerRef: $ownerRef, idempotencyKey: $idempotencyKey, originalQty: $entered?->originalQty, originalUnit: $entered?->originalUnit, actorUserId: $actorUserId, source: $source, stockSerialId: $serial?->id, bin: $bin));
    }

    /**
     * Abgang je Charge (E3): gewählte Charge oder FEFO-Zuteilung
     * ({@see LotStockReader::allocate()}), je Teil eine Bewegung. Ein Teil
     * behält den Schlüssel, mehrere tragen `<schlüssel>#1` … — eine
     * Wiederholung liefert den früheren Abgang, statt neu zuzuteilen.
     * `$costing` bewertet jeden Teil vor seiner Buchung (Bewertungsverfahren).
     * `$requireLot` (chargenpflichtiger Artikel) weist eine Zuteilung mit
     * einem Teil ohne Charge ab, bevor etwas gebucht ist. `$source` ist der
     * fachliche Beleg jeder Teilbewegung (z. B. der Materialverbrauch).
     * `$type` bucht den Abgang einer Umlagerung als TransferOut (MVP-1726).
     *
     * @param  (Closure(StockLot|null, numeric-string): array{unit: numeric-string, total: numeric-string, currency?: string})|null  $costing
     */
    public function issue(ArticleVariant $variant, Warehouse $warehouse, string $qty, OwnershipType $ownership = OwnershipType::Own, bool $allowNegative = false, ?string $idempotencyKey = null, ?int $actorUserId = null, ?WarehouseBin $bin = null, ?StockLot $lot = null, ?Closure $costing = null, bool $requireLot = false, ?EnteredQuantity $entered = null, ?Model $source = null, StockMovementType $type = StockMovementType::Issue, ?string $ownerRef = null): StockIssue {
        $qty = DecimalQty::positive($qty);

        // Prüfung, Zuteilung und Buchung in einer Transaktion; der Bestand ist auch ohne Bestandsprüfung zuerst gesperrt,
        // sonst stünde bei freigegebenem Negativbestand die Buchsperre davor (Folge Bestand → Charge → Buch).
        return DB::transaction(function () use ($variant, $warehouse, $qty, $ownership, $allowNegative, $idempotencyKey, $actorUserId, $bin, $lot, $costing, $requireLot, $entered, $source, $type, $ownerRef): StockIssue {
            $this->availableForUpdate($variant, $warehouse);
            if ($idempotencyKey !== null && $variant->organization_id !== null) {
                $earlier = $this->earlier($variant, $warehouse, $idempotencyKey);
                $parts = $earlier !== null ? [$earlier] : $this->issueParts(fn (string $key): ?StockMovement => $this->earlier($variant, $warehouse, $key), $idempotencyKey);
                if ($parts !== []) {
                    return new StockIssue($parts);
                }
            }

            $this->guardSufficient($variant, $warehouse, $qty, $allowNegative, $bin, $ownership, $ownerRef);
            $parts = $this->lotStock->allocate($variant, $warehouse, $qty, $bin, $lot, $allowNegative, $ownership, $ownerRef)->parts;
            if ($requireLot && in_array(null, array_column($parts, 'lot'), true)) {
                throw new RuntimeException((string) __('inventory.error.lot_required'));
            }
            if (count($parts) > 1) {
                $idempotencyKey ??= self::ISSUE_GROUP_PREFIX . Str::uuid()->toString();
            }

            $movements = [];
            foreach ($parts as $index => ['lot' => $partLot, 'qty' => $partQty]) {
                $cost = $costing !== null ? $costing($partLot, $partQty) : null;
                $movement = $this->post(new StockPosting(
                    $variant, $warehouse, StockState::Physical, DecimalQty::negative($partQty), $type, $ownership,
                    ownerRef: $ownerRef,
                    idempotencyKey: $idempotencyKey !== null && count($parts) > 1 ? $idempotencyKey . '#' . ($index + 1) : $idempotencyKey,
                    originalQty: $entered?->originalFor($partQty),
                    originalUnit: $entered?->originalUnit,
                    actorUserId: $actorUserId,
                    source: $source,
                    costUnit: $cost['unit'] ?? null,
                    costTotal: $cost['total'] ?? null,
                    currency: $cost['currency'] ?? null,
                    stockLotId: $partLot?->id,
                    bin: $bin,
                ));
                $movements[] = $movement->setRelation('lot', $partLot);
            }

            return new StockIssue($movements);
        }, DeadlockRetry::ATTEMPTS);
    }

    /** Alle Bewegungen des Abgangs, zu dem eine Abgangsbewegung gehört (z. B. für eine Rückbuchung je Charge). */
    public function issueOf(StockMovement $movement): StockIssue {
        $orgId = $movement->organization_id;
        if ($orgId !== null && preg_match('/^(.+)#\d+$/', (string) $movement->idempotency_key, $match) === 1) {
            // Gebuchte Teile ändern sich nicht mehr — ungesperrt lesen.
            $parts = $this->issueParts(fn (string $key): ?StockMovement => $this->findByIdempotencyKey($orgId, $key), $match[1]);
            foreach ($parts as $part) {
                if ($part->id === $movement->id) {
                    return new StockIssue($parts);
                }
            }
        }

        return new StockIssue([$movement]);
    }

    /**
     * Teile eines mehrteiligen Abgangs: `<schlüssel>#1`, `#2` … lückenlos.
     *
     * @param  Closure(string): (StockMovement|null)  $find
     * @return list<StockMovement>
     */
    private function issueParts(Closure $find, string $key): array {
        $parts = [];
        while (($part = $find($key . '#' . (count($parts) + 1))) !== null) {
            $parts[] = $part;
        }

        return $parts;
    }

    public function reserve(ArticleVariant $variant, Warehouse $warehouse, string $qty, OwnershipType $ownership = OwnershipType::Own, ?string $idempotencyKey = null, ?int $actorUserId = null, ?WarehouseBin $bin = null, ?EnteredQuantity $entered = null, ?string $ownerRef = null): StockMovement {
        return DB::transaction(function () use ($variant, $warehouse, $qty, $ownership, $idempotencyKey, $actorUserId, $bin, $entered, $ownerRef): StockMovement {
            $this->guardSufficient($variant, $warehouse, $qty, false, $bin, $ownership, $ownerRef);

            return $this->post(new StockPosting($variant, $warehouse, StockState::Reserved, DecimalQty::positive($qty), StockMovementType::Reserve, $ownership, ownerRef: $ownerRef, idempotencyKey: $idempotencyKey, originalQty: $entered?->originalQty, originalUnit: $entered?->originalUnit, actorUserId: $actorUserId, bin: $bin));
        }, DeadlockRetry::ATTEMPTS);
    }

    public function releaseReservation(ArticleVariant $variant, Warehouse $warehouse, string $qty, OwnershipType $ownership = OwnershipType::Own, ?string $idempotencyKey = null, ?int $actorUserId = null, ?WarehouseBin $bin = null, ?EnteredQuantity $entered = null, ?string $ownerRef = null): StockMovement {
        return $this->post(new StockPosting($variant, $warehouse, StockState::Reserved, DecimalQty::negative($qty), StockMovementType::ReleaseReservation, $ownership, ownerRef: $ownerRef, idempotencyKey: $idempotencyKey, originalQty: $entered?->originalQty, originalUnit: $entered?->originalUnit, actorUserId: $actorUserId, bin: $bin));
    }

    /**
     * Zugang einer Umlagerung (MVP-1726) zu einer TransferOut-Bewegung: gleiche Charge, Menge und Kosten im Ziellager.
     * Der Schlüssel hängt am Abgang — eine Wiederholung liefert den früheren Zugang. `$valuationDifference` ist die
     * Bewertungsdifferenz, wenn der Zugang im Ziellager eine Unterdeckung ausgleicht (MVP-1875).
     *
     * @param  numeric-string|null  $valuationDifference
     */
    public function transferIn(ArticleVariant $variant, StockMovement $out, Warehouse $to, ?EnteredQuantity $entered = null, ?string $valuationDifference = null): StockMovement {
        $qty = DecimalQty::positive((string) $out->qty_base);

        return $this->post(new StockPosting(
            $variant, $to, StockState::Physical, $qty, StockMovementType::TransferIn, $out->ownership_type,
            ownerRef: $out->owner_ref,
            idempotencyKey: self::TRANSFER_IN_KEY_PREFIX . $out->id,
            originalQty: $entered?->originalFor($qty),
            originalUnit: $entered?->originalUnit,
            actorUserId: $out->actor_user_id,
            costUnit: $out->cost_unit?->getAmount(),
            costTotal: $out->cost_total?->getAmount(),
            currency: $out->cost_total?->getCurrency()->value,
            stockLotId: $out->stock_lot_id,
            valuationDifference: $valuationDifference,
        ));
    }

    public function finishedGoodReceipt(ArticleVariant $variant, Warehouse $warehouse, string $qty, OwnershipType $ownership = OwnershipType::Own, ?string $idempotencyKey = null, ?int $actorUserId = null, ?WarehouseBin $bin = null): StockMovement {
        return $this->post(new StockPosting($variant, $warehouse, StockState::Physical, DecimalQty::positive($qty), StockMovementType::FinishedGoodReceipt, $ownership, idempotencyKey: $idempotencyKey, actorUserId: $actorUserId, bin: $bin));
    }

    /**
     * Signierte Menge auf einen Zustand, unbewertet — Inventurdifferenz und Gegenbuchung laufen über {@see StockCorrection}
     * (MVP-1727); aus `app/` ruft ihn niemand (Gate `StockCorrectionRuleTest`, MVP-1739).
     */
    public function correction(ArticleVariant $variant, Warehouse $warehouse, StockState $state, string $signedQty, OwnershipType $ownership = OwnershipType::Own, ?string $idempotencyKey = null, ?int $actorUserId = null, ?WarehouseBin $bin = null): StockMovement {
        return $this->post(new StockPosting($variant, $warehouse, $state, NumberHelper::normalizeDecimalString($signedQty), StockMovementType::Correction, $ownership, idempotencyKey: $idempotencyKey, actorUserId: $actorUserId, bin: $bin));
    }

    private function guardSufficient(ArticleVariant $variant, Warehouse $warehouse, string $qty, bool $allowNegative, ?WarehouseBin $bin, OwnershipType $ownership, ?string $ownerRef = null): void {
        if ($allowNegative) {
            return;
        }
        // Mit Platz zählt nur der Bestand dieses Platzes (kein Abgang „aus dem Nachbarregal"), und nur der der
        // gebuchten Eigentumsart: Kundenware deckt keinen Abgang aus Eigenbestand (MVP-1868).
        if (bccomp($this->availableForUpdate($variant, $warehouse, $bin, $ownership), DecimalQty::positive($qty), self::SCALE) < 0) {
            throw new RuntimeException('Nicht genügend verfügbarer Bestand (negativer Bestand nicht freigegeben).');
        }
        if ($ownerRef === null) {
            return;
        }
        // Ware eines anderen Eigentümers deckt den Abgang nicht (MVP-1877); die Prüfung der Eigentumsart davor hält
        // auch Abgänge ohne Eigentümer im Bestand.
        $owned = $this->availableForUpdate($variant, $warehouse, $bin, $ownership, $ownerRef);
        if (bccomp($owned, DecimalQty::positive($qty), self::SCALE) < 0) {
            throw new RuntimeException((string) __('inventory.error.insufficient_owner', ['available' => NumberHelper::toGermanFormat($owned, self::SCALE, trimTrailingZeros: true)]));
        }
    }

}
