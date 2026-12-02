<?php
/*
 * Created on   : Fri Jun 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InventoryConflictResolver.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Integration\ExternalConflictStatus;
use App\Enums\Inventory\StockMovementType;
use App\Models\Article\ArticleVariant;
use App\Models\Audit\AuditLog;
use App\Models\Integration\PendingExternalConflict;
use App\Models\Inventory\{StockLot, StockMovement, StockSerial, Warehouse, WarehouseBin};
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Request};
use RuntimeException;

/**
 * Löst kompensationspflichtige Inventory-Outbox-Konflikte auf (Feature 048,
 * MVP-072). Eine lokal gebuchte Bewegung, deren externe Spiegelung endgültig
 * fehlgeschlagen ist, wird hier fachlich ausgeglichen — entweder durch
 * bewusstes Beibehalten des lokalen Standes oder durch eine **Gegenbuchung**
 * (niemals per DB-Rollback). Der Konflikt wird damit geschlossen.
 */
class InventoryConflictResolver {
    public const int SCALE = 4;

    /** Schlüssel der Gegenbuchung: `compensate:<id der Ursprungsbewegung>`. */
    public const string REVERSAL_KEY_PREFIX = 'compensate:';

    public function __construct(
        private readonly StockCorrection $corrections,
        private readonly LotService $lots,
        private readonly SerialReversal $serials,
    ) {}

    /** Behält den lokalen Stand ohne Gegenbuchung bei (externe Differenz akzeptiert) und schließt den Konflikt. */
    public function keepLocal(PendingExternalConflict $conflict, ?int $userId = null): void {
        $this->guard($conflict, ExternalConflictStatus::ResolvedLocal);
        $this->close($conflict, ExternalConflictStatus::ResolvedLocal, $userId);
    }

    /**
     * Gleicht die lokal gebuchte Bewegung durch eine betragsgleiche Gegenbuchung
     * im selben Bestandszustand aus und schließt den Konflikt.
     *
     * @throws RuntimeException Wenn die zugrunde liegende Bewegung fehlt.
     */
    public function compensate(PendingExternalConflict $conflict, ?int $userId = null): StockMovement {
        $this->guard($conflict, ExternalConflictStatus::Compensated);

        return DB::transaction(function () use ($conflict, $userId): StockMovement {
            $movement = StockMovement::query()->withoutGlobalScopes()->find($conflict->referenceable_id);
            if (! $movement instanceof StockMovement) {
                throw new RuntimeException('Zur Kompensation fehlt die lokale Bewegung.');
            }

            $variant = ArticleVariant::query()->withoutGlobalScopes()->find($movement->article_variant_id);
            $warehouse = Warehouse::query()->withoutGlobalScopes()->find($movement->warehouse_id);
            if (! $variant instanceof ArticleVariant || ! $warehouse instanceof Warehouse) {
                throw new RuntimeException('Zur Kompensation fehlt Variante oder Lagerort.');
            }

            $qtyBase = (string) $movement->qty_base;
            if (! is_numeric($qtyBase)) {
                throw new RuntimeException('Ungültiger Bewegungswert für die Kompensation.');
            }

            // Gegenbuchung: negierter Delta-Wert im selben Zustand hebt die ursprüngliche Wirkung auf, Idempotenz über
            // einen abgeleiteten Key. Bewertet (MVP-1727): ein zurückgenommener Abgang geht zu seinem Stückwert wieder
            // ein — so steht der Bestandswert wie vorher —, ohne Kostenwert wie ein manueller Eingang; ein
            // zurückgenommener Zugang geht nach Verfahren ab. Charge, Lagerplatz und Eigentümer kommen von der
            // Ursprungsbewegung (MVP-1884) — sonst stünde die Gegenbuchung bei „ohne Charge/ohne Platz“. Die
            // Seriennummer ebenso (MVP-1890): das Stück, das ging, kommt zurück, nicht ein namenloses.
            $reversed = bcmul($qtyBase, '-1', self::SCALE);
            // Seriennummern vor dem Bestand sperren; ihr Status folgt der Gegenbuchung (MVP-1903).
            $serials = $this->serials->lockFor($movement);
            $this->assertSerialNotDoubled($movement, $reversed);
            $posting = new StockPosting(
                $variant,
                $warehouse,
                $movement->stock_state,
                $reversed,
                StockMovementType::Correction,
                $movement->ownership_type,
                ownerRef: $movement->owner_ref,
                idempotencyKey: self::REVERSAL_KEY_PREFIX . $movement->id,
                actorUserId: $userId,
                source: $movement,
                stockLotId: $movement->stock_lot_id,
                stockSerialId: $movement->stock_serial_id,
                bin: $movement->bin_id !== null ? WarehouseBin::query()->withoutGlobalScopes()->find($movement->bin_id) : null,
            );
            $lot = $movement->stock_lot_id !== null ? StockLot::query()->withoutGlobalScopes()->find($movement->stock_lot_id) : null;
            // Ein zurückgenommener Abgang kommt in seine Charge zurück; ist sie inzwischen gesperrt, bleibt er mitgesperrt.
            $reversal = $posting->isValuedStock() && $lot instanceof StockLot && NumberHelper::isPositivePrecise($reversed, self::SCALE)
                ? $this->lots->holdArrival($lot, fn (): StockMovement => $this->corrections->book($posting, $movement->cost_unit))
                : $this->corrections->book($posting, $movement->cost_unit);
            $this->serials->apply($movement, $serials);

            $this->close($conflict, ExternalConflictStatus::Compensated, $userId);

            return $reversal;
        });
    }

    /**
     * Eine Seriennummer gibt es einmal (MVP-1890). Nimmt die Gegenbuchung einen Abgang zurück, darf das Stück seither
     * nicht auf anderem Weg wieder eingegangen sein — sonst stünde es doppelt im Bestand. Gemessen an den Bewegungen
     * der Seriennummer im selben Zustand ab der Ursprungsbewegung: frühere Bewegungen tragen die Seriennummer nicht
     * durchgängig (Wareneingang, Auslieferung), ihr Gesamtsaldo wäre kein Maß.
     *
     * @param numeric-string $reversed
     */
    private function assertSerialNotDoubled(StockMovement $movement, string $reversed): void {
        if ($movement->stock_serial_id === null || ! NumberHelper::isPositivePrecise($reversed, self::SCALE)) {
            return;
        }
        $since = Decimal::sum(
            StockMovement::query()->withoutGlobalScopes()
                ->where('organization_id', $movement->organization_id)
                ->where('stock_serial_id', $movement->stock_serial_id)
                ->where('stock_state', $movement->stock_state->value)
                ->where('id', '>=', $movement->id)
                ->lockForUpdate()
                ->pluck('qty_base')
                ->map(static fn ($qty): Decimal => Decimal::of((string) $qty, self::SCALE))
                ->all(),
            self::SCALE,
        );
        if ($since->plus(Decimal::of($reversed, self::SCALE))->isPositive()) {
            $serial = StockSerial::query()->withoutGlobalScopes()->find($movement->stock_serial_id);
            throw new RuntimeException((string) __('inventory.conflict.error.serial_in_stock', ['serial' => $serial->serial_no ?? '#' . $movement->stock_serial_id]));
        }
    }

    /** @param list<string> $types Konfliktarten, für die es diesen Weg gibt. */
    private function guard(PendingExternalConflict $conflict, ExternalConflictStatus $target, array $types = [PendingExternalConflict::TYPE_INVENTORY_OUTBOX]): void {
        if (! in_array($conflict->conflict_type, $types, true)) {
            throw new RuntimeException((string) __('inventory.conflict.error.wrong_type'));
        }
        if (! $conflict->status->canTransitionTo($target)) {
            throw new RuntimeException((string) __('inventory.conflict.error.already_resolved'));
        }
    }

    /** Eine Stelle für Stand, Person, Zeitpunkt und Protokoll jeder Entscheidung (ohne Schnappschuss-Inhalte). */
    private function close(PendingExternalConflict $conflict, ExternalConflictStatus $status, ?int $userId): void {
        $conflict->forceFill([
            'status' => $status,
            'resolved_by' => $userId,
            'resolved_at' => Carbon::now(),
        ])->save();

        AuditLog::create([
            'organization_id' => $conflict->organization_id,
            'user_id' => $userId,
            'event' => 'integration.conflict_resolved',
            'auditable_type' => MorphMap::stableKey($conflict::class),
            'auditable_id' => $conflict->getKey(),
            'changes' => [
                'status' => $status->value,
                'conflict_type' => $conflict->conflict_type,
                'plugin_id' => $conflict->plugin_id,
                'external_id' => $conflict->external_id,
                'diff_fields' => $conflict->diff_fields,
            ],
            'ip' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 255),
        ]);
    }
}
