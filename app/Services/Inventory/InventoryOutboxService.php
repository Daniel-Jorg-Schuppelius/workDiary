<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InventoryOutboxService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Contracts\OutboxTransitionService;
use App\Enums\Integration\ExternalConflictStatus;
use App\Enums\Inventory\OutboxStatus;
use App\Jobs\Inventory\InventoryOutboxDeliveryJob;
use App\Models\Integration\{IntegrationInboxItem, PendingExternalConflict};
use App\Models\Inventory\{InventoryOutboxEntry, StockMovement};
use App\Services\Concerns\ManagesOutboxTransitions;
use App\Services\Integration\OutboxFailureCases;

/**
 * Persistierte Outbox für die externe Bestandsführung (Feature 048, MVP-072).
 * Stellt sicher, dass jede lokal gebuchte Bewegung höchstens einen externen
 * Zustellauftrag erzeugt (Idempotenz über `idempotency_key`) und reicht
 * Statusübergänge bis zur Bestätigung bzw. Kompensationspflicht durch.
 *
 * @implements OutboxTransitionService<InventoryOutboxEntry>
 */
class InventoryOutboxService implements OutboxTransitionService {
    /** @use ManagesOutboxTransitions<InventoryOutboxEntry> */
    use ManagesOutboxTransitions;

    /**
     * Reiht eine Operation idempotent ein. Existiert bereits ein Eintrag mit
     * demselben Schlüssel, wird dieser zurückgegeben (keine Doppelzustellung).
     *
     * @param array<string, mixed> $payload
     */
    public function enqueue(int $organizationId, ?string $pluginId, string $operation, array $payload, string $idempotencyKey, ?int $stockMovementId = null): InventoryOutboxEntry {
        return $this->enqueueOutboxEntry(
            InventoryOutboxEntry::class,
            InventoryOutboxDeliveryJob::class,
            $organizationId,
            $idempotencyKey,
            [
                'plugin_id' => $pluginId,
                'operation' => $operation,
                'payload' => $payload,
                'stock_movement_id' => $stockMovementId,
            ],
        );
    }

    /** Reiht eine bereits gebuchte Bewegung zur externen Spiegelung ein. */
    public function enqueueForMovement(StockMovement $movement, ?string $pluginId): InventoryOutboxEntry {
        $key = $movement->idempotency_key ?? ('movement:' . $movement->id);

        return $this->enqueue(
            (int) $movement->organization_id,
            $pluginId,
            (string) $movement->movement_type->value,
            [
                'article_variant_id' => $movement->article_variant_id,
                'warehouse_id' => $movement->warehouse_id,
                'stock_state' => $movement->stock_state->value,
                'movement_type' => $movement->movement_type->value,
                'qty_base' => $movement->qty_base,
                'occurred_at' => $movement->occurred_at->toIso8601String(),
                // Feature 078 (MVP-321): Serial/Referenz für externe Zustellung.
                'stock_movement_id' => $movement->id,
                'stock_serial_id' => $movement->stock_serial_id,
            ],
            $key,
            $movement->id,
        );
    }

    /**
     * Sichtbarer Konflikt statt stillem Verlust: die lokale Bewegung gilt, der Fremdbestand ist veraltet. Je Bewegung
     * gibt es höchstens einen offenen.
     */
    public function openConflict(InventoryOutboxEntry $entry, string $reason, bool $notExecuted): ?PendingExternalConflict {
        if ($entry->stock_movement_id === null) {
            return null;
        }

        return PendingExternalConflict::query()->withoutGlobalScopes()->firstOrCreate([
            'organization_id' => $entry->organization_id,
            'conflict_type' => PendingExternalConflict::TYPE_INVENTORY_OUTBOX,
            'referenceable_type' => (new StockMovement())->getMorphClass(),
            'referenceable_id' => $entry->stock_movement_id,
            'status' => ExternalConflictStatus::Open,
        ], [
            'plugin_id' => $entry->plugin_id ?? 'inventory',
            'external_id' => null,
            'local_snapshot' => $entry->payload,
            'remote_snapshot' => [
                IntegrationInboxItem::SNAPSHOT_OUTBOX_OUTCOME => OutboxFailureCases::outcome($entry, $notExecuted),
                'reason' => mb_substr($reason, 0, 190),
            ],
            'diff_fields' => null,
        ]);
    }

    protected function outboxStatusEnum(): string {
        return OutboxStatus::class;
    }
}
