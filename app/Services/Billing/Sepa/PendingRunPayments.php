<?php
/*
 * Created on   : Fri Jan 01 2027
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PendingRunPayments.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Billing\Sepa;

use App\Enums\Finance\{AllocationKind, PaymentRunStatus};
use App\Models\Finance\{PaymentAllocation, PaymentRun, PaymentRunItem};
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Support\Tz;
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Bindet ein Zahllauf den Beleg noch?
 *
 * Entwurf und freigegebener Lauf binden immer. Ein ausgeführter bindet, bis seine Zahlung auf dem Konto angekommen
 * und dem Beleg zugeordnet ist; danach entscheidet der offene Betrag, ob ein Rest erneut in einen Lauf darf. Ein
 * Rückläufer lässt die ursprüngliche Zuordnung stehen: Die Zahlung gilt als angekommen, der Beleg ist wieder offen.
 */
final class PendingRunPayments {
    public function runHolding(IncomingEInvoice|Invoice $document): ?PaymentRun {
        return $this->holdingAmong(collect([$document]))[(int) $document->getKey()] ?? null;
    }

    /**
     * @template TDocument of IncomingEInvoice|Invoice
     *
     * @param  Collection<int, TDocument>  $documents  Belege einer Art
     * @return array<int, PaymentRun> Beleg-ID → bindender Lauf
     */
    public function holdingAmong(Collection $documents): array {
        $first = $documents->first();
        if ($first === null) {
            return [];
        }
        $column = $first instanceof Invoice ? 'invoice_id' : 'incoming_einvoice_id';
        $items = PaymentRunItem::query()
            ->whereIn($column, $documents->map(static fn (IncomingEInvoice|Invoice $document): int => (int) $document->getKey())->all())
            ->whereHas('run', static fn (Builder $run) => $run->where('status', '!=', PaymentRunStatus::Cancelled->value))
            ->with('run')
            ->get()
            ->groupBy($column);
        if ($items->isEmpty()) {
            return [];
        }
        $payments = $this->bankPayments($first->getMorphClass(), array_values(array_map(intval(...), $items->keys()->all())));

        $holding = [];
        foreach ($items as $id => $positions) {
            $run = $this->holding($positions, $payments[(int) $id] ?? []);
            if ($run !== null) {
                $holding[(int) $id] = $run;
            }
        }

        return $holding;
    }

    /**
     * Von der jüngsten Ausführung zurück: Was seit ihr ankam, muss sie und alle späteren decken.
     *
     * @param  Collection<int, PaymentRunItem>  $positions  Positionen des Belegs in nicht stornierten Läufen
     * @param  list<array{booked: string, confirmed: CarbonInterface, amount: numeric-string}>  $payments
     */
    private function holding(Collection $positions, array $payments): ?PaymentRun {
        $pending = $positions->first(static fn (PaymentRunItem $item): bool => $item->run?->isExported() !== true || $item->run->exported_at === null);
        if ($pending !== null) {
            return $pending->run;
        }

        $due = '0.00';
        foreach ($positions->sortByDesc(static fn (PaymentRunItem $item): int => (int) $item->run?->exported_at?->getTimestamp()) as $item) {
            $run = $item->run;
            $exportedAt = $run?->exported_at;
            if ($run === null || $exportedAt === null) {
                continue;
            }
            $due = NumberHelper::addPrecise($due, NumberHelper::normalizeDecimalString((string) $item->amount), 2);
            $exportedOn = Tz::day($exportedAt)->toDateString();
            $arrived = '0.00';
            foreach ($payments as $payment) {
                // Gebucht ab dem Tag der Datei und erst danach zugeordnet: Eine frühere Teilzahlung hat die Position
                // schon gemindert und ist nicht ihre Ausführung — auch nicht, wenn sie am selben Tag gebucht wurde.
                if ($payment['booked'] >= $exportedOn && $payment['confirmed']->greaterThanOrEqualTo($exportedAt)) {
                    $arrived = NumberHelper::addPrecise($arrived, $payment['amount'], 2);
                }
            }
            if (NumberHelper::comparePrecise($arrived, $due, 2) < 0) {
                return $run;
            }
        }

        return null;
    }

    /**
     * Geld vom Konto je Beleg. Skonto ist kein Geld, und die Gegenzeile eines Rückläufers nimmt die Zahlung nicht zurück.
     *
     * @param  list<int>  $ids
     * @return array<int, list<array{booked: string, confirmed: CarbonInterface, amount: numeric-string}>>
     */
    private function bankPayments(string $type, array $ids): array {
        $allocations = PaymentAllocation::query()
            ->where('allocatable_type', $type)
            ->whereIn('allocatable_id', $ids)
            ->whereNotIn('kind', [AllocationKind::Skonto->value, AllocationKind::Chargeback->value])
            ->with('transaction:id,booking_date')
            ->get();

        $payments = [];
        foreach ($allocations as $allocation) {
            $amount = NumberHelper::normalizeDecimalString($allocation->coverage());
            $booked = $allocation->transaction?->booking_date;
            if ($booked === null || $allocation->created_at === null || NumberHelper::comparePrecise($amount, '0', 2) <= 0) {
                continue;
            }
            $payments[(int) $allocation->allocatable_id][] = [
                'booked' => $booked->toDateString(),
                'confirmed' => $allocation->created_at,
                'amount' => $amount,
            ];
        }

        return $payments;
    }
}
