<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ClaimRmaService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Claims;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimRmaStatus};
use App\Enums\Inventory\StockState;
use App\Enums\Numbering\NumberScope;
use App\Models\Claims\{ClaimCase, ClaimInspection, ClaimRmaReturn};
use App\Models\Platform\User;
use App\Services\Claims\Contracts\RmaStockHandler;
use App\Services\Concerns\AssertsStatusTransition;
use App\Services\Numbering\NumberSequenceService;
use App\Support\Database\DeadlockRetry;
use Illuminate\Support\Facades\DB;

/**
 * RMA-/Rückläuferprozess (Feature 072, MVP-250): Rücksendenummer,
 * Wareneingang in Quarantäne (Bestandszustand quality/blocked/damaged),
 * Prüfung inkl. Seriennummernabgleich, Verwendungsentscheidung mit
 * idempotenten Lagerbuchungen. Bestandshoheit bleibt beim Ledger —
 * dieser Service bucht nur nachvollziehbare Bewegungen.
 */
class ClaimRmaService {
    use AssertsStatusTransition;

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly RmaStockHandler $stock,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function announce(ClaimCase $case, array $attributes): ClaimRmaReturn {
        return DB::transaction(fn(): ClaimRmaReturn => $case->rmaReturns()->create(array_merge($attributes, [
            'organization_id' => $case->organization_id,
            'rma_number' => $this->numbers->next($case->organization_id, NumberScope::Rma),
            'status' => ClaimRmaStatus::Announced->value,
        ])));
    }

    /**
     * Wareneingang (MVP-250): bucht bei Artikel-/Mengenbezug idempotent in
     * den gewählten Quarantäne-Zustand; Seriennummern werden als Rückläufer
     * markiert (Statuswechsel, Bestandswirkung nur über den Ledger).
     *
     * Lager, Variante, Menge, Seriennummer und Charge lassen sich hier noch
     * ergänzen (Portal-Rücksendungen kommen ohne Lagerbezug, MVP-1576).
     *
     * @param array<string, mixed> $attributes warehouse_id?, article_id?, article_variant_id?, stock_serial_id?, stock_lot_id?, qty?, stock_state?, condition_note?
     */
    public function receive(ClaimRmaReturn $rma, User $actor, array $attributes): ClaimRmaReturn {
        $requested = $attributes['stock_state'] ?? StockState::Quality;
        $state = $requested instanceof StockState ? $requested : StockState::tryFrom((string) $requested);
        if ($state === null || ! in_array($state, StockState::quarantine(), true)) {
            throw new \InvalidArgumentException('Unzulässiger Quarantäne-Zustand: ' . ($state->value ?? (string) $requested));
        }

        return DB::transaction(function () use ($rma, $actor, $attributes, $state): ClaimRmaReturn {
            // Der Eingang ist gebucht, sobald er einmal erfasst ist: ein zweiter würde Menge und Variante an der Buchung vorbei ändern.
            $rma->newQueryWithoutScopes()->whereKey($rma->getKey())->lockForUpdate()->firstOrFail();
            $rma->refresh();
            if ($rma->status !== ClaimRmaStatus::Announced) {
                throw new \RuntimeException((string) __('Der Wareneingang dieser Rücksendung ist bereits erfasst.'));
            }
            $rma->fill([
                'warehouse_id' => $attributes['warehouse_id'] ?? $rma->warehouse_id,
                'article_id' => $attributes['article_id'] ?? $rma->article_id,
                'article_variant_id' => $attributes['article_variant_id'] ?? $rma->article_variant_id,
                'stock_serial_id' => $attributes['stock_serial_id'] ?? $rma->stock_serial_id,
                'stock_lot_id' => $attributes['stock_lot_id'] ?? $rma->stock_lot_id,
                'serial_no' => $attributes['serial_no'] ?? $rma->serial_no,
                'qty' => $attributes['qty'] ?? $rma->qty,
                'stock_state' => $state,
                'condition_note' => $attributes['condition_note'] ?? $rma->condition_note,
            ]);
            $this->stock->lockStock($rma);
            $rma->forceFill([
                'status' => ClaimRmaStatus::Received->value,
                'received_at' => now(),
                'received_by' => $actor->id,
            ])->save();

            $rma->refresh();
            $rma->stockBooked = $this->stock->bookReturn($rma, $state->value, $actor);

            return $rma;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Prüfung (MVP-250): Ergebnis + Befund; bei Seriennummernbezug wird
     * dokumentiert, ob die Nummer je an den Fall-Kunden geliefert wurde.
     *
     * @param array<string, mixed> $attributes result, findings?
     */
    public function inspect(ClaimRmaReturn $rma, User $inspector, array $attributes): ClaimInspection {
        $result = (string) ($attributes['result'] ?? '');
        if (! in_array($result, ClaimInspection::RESULTS, true)) {
            throw new \InvalidArgumentException('Unbekanntes Prüfergebnis: ' . $result);
        }

        return DB::transaction(function () use ($rma, $inspector, $attributes, $result): ClaimInspection {
            $serialChecked = false;
            $serialResult = null;
            $case = $rma->claimCase;
            $serial = trim((string) ($rma->serial_no ?? $case->serial_no ?? ''));
            if ($serial !== '' && $case?->customer !== null) {
                $serialChecked = true;
                $serialResult = $this->stock->wasShippedTo((int) $rma->organization_id, $serial, $case->customer)
                    ? 'shipped_to_customer'
                    : 'not_shipped_to_customer';
            }

            $inspection = $rma->inspections()->create([
                'organization_id' => $rma->organization_id,
                'result' => $result,
                'findings' => $attributes['findings'] ?? null,
                'serial_checked' => $serialChecked,
                'serial_check_result' => $serialResult,
                'inspected_by' => $inspector->id,
                'inspected_at' => now(),
            ]);

            if ($rma->status === ClaimRmaStatus::Received) {
                $rma->forceFill(['status' => ClaimRmaStatus::Inspecting->value])->save();
            }

            return $inspection;
        });
    }

    /**
     * Verwendungsentscheidung (MVP-250): Wiedereinlagerung, Reparatur,
     * Rückgabe an Lieferant oder Kunde, Verschrottung oder Entsorgung —
     * jede bestandswirksame Folge als idempotente Ledger-Buchung. Nach der
     * Reparatur (MVP-1902) folgt genau eine weitere Entscheidung.
     */
    public function decideDisposition(ClaimRmaReturn $rma, User $actor, ClaimRmaDisposition $disposition, ?string $note = null): ClaimRmaReturn {
        if ($rma->status === ClaimRmaStatus::Announced) {
            throw new \RuntimeException((string) __('Ohne Wareneingang gibt es keine Verwendungsentscheidung.'));
        }

        return DB::transaction(function () use ($rma, $actor, $disposition, $note): ClaimRmaReturn {
            // Jede Entscheidung bucht mit eigenem Schlüssel: eine zweite würde dieselbe Ware erneut bewegen.
            $rma->newQueryWithoutScopes()->whereKey($rma->getKey())->lockForUpdate()->firstOrFail();
            $rma->refresh();
            $allowed = $rma->status->allowedDispositions();
            if ($allowed === []) {
                throw new \RuntimeException((string) __('Über diese Rücksendung ist bereits entschieden.'));
            }
            if (! in_array($disposition, $allowed, true)) {
                throw new \RuntimeException((string) __('claims.rma.error.already_in_repair'));
            }
            $target = $disposition === ClaimRmaDisposition::Repair ? ClaimRmaStatus::InRepair : ClaimRmaStatus::Completed;
            $this->assertStatusTransition($rma->status, $target);
            $rma->stockBooked = $this->stock->applyDisposition($rma, $disposition, $actor);

            $rma->forceFill([
                'status' => $target->value,
                'disposition' => $disposition->value,
                'disposition_note' => $note,
                'disposed_at' => now(),
                'disposed_by' => $actor->id,
            ])->save();

            return $rma;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * „Reparatur“ schloss die Rücksendung vor MVP-1902 ab, obwohl ihre Ware in Quarantäne blieb. Öffnet sie für die
     * Folgeentscheidung; ohne Ware in Quarantäne bleibt sie abgeschlossen. Mit `$apply` false nur die Auskunft.
     */
    public function reopenRepair(ClaimRmaReturn $rma, bool $apply): bool {
        return DB::transaction(function () use ($rma, $apply): bool {
            $rma->newQueryWithoutScopes()->whereKey($rma->getKey())->lockForUpdate()->firstOrFail();
            $rma->refresh();
            if ($rma->status !== ClaimRmaStatus::Completed || $rma->disposition !== ClaimRmaDisposition::Repair || ! $this->stock->heldInQuarantine($rma)) {
                return false;
            }
            if ($apply) {
                $this->assertStatusTransition($rma->status, ClaimRmaStatus::InRepair);
                $rma->forceFill(['status' => ClaimRmaStatus::InRepair->value])->save();
            }

            return true;
        });
    }
}
