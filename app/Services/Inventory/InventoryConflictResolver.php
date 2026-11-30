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
use App\Models\Inventory\{StockLot, StockMovement, Warehouse, WarehouseBin};
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\NumberHelper;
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

    public function __construct(
        private readonly StockCorrection $corrections,
        private readonly LotService $lots,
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
            // Ursprungsbewegung (MVP-1884) — sonst stünde die Gegenbuchung bei „ohne Charge/ohne Platz“.
            $reversed = bcmul($qtyBase, '-1', self::SCALE);
            $posting = new StockPosting(
                $variant,
                $warehouse,
                $movement->stock_state,
                $reversed,
                StockMovementType::Correction,
                $movement->ownership_type,
                ownerRef: $movement->owner_ref,
                idempotencyKey: 'compensate:' . $movement->id,
                actorUserId: $userId,
                source: $movement,
                stockLotId: $movement->stock_lot_id,
                bin: $movement->bin_id !== null ? WarehouseBin::query()->withoutGlobalScopes()->find($movement->bin_id) : null,
            );
            $lot = $movement->stock_lot_id !== null ? StockLot::query()->withoutGlobalScopes()->find($movement->stock_lot_id) : null;
            // Ein zurückgenommener Abgang kommt in seine Charge zurück; ist sie inzwischen gesperrt, bleibt er mitgesperrt.
            $reversal = $posting->isValuedStock() && $lot instanceof StockLot && NumberHelper::isPositivePrecise($reversed, self::SCALE)
                ? $this->lots->holdArrival($lot, fn (): StockMovement => $this->corrections->book($posting, $movement->cost_unit))
                : $this->corrections->book($posting, $movement->cost_unit);

            $this->close($conflict, ExternalConflictStatus::Compensated, $userId);

            return $reversal;
        });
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
