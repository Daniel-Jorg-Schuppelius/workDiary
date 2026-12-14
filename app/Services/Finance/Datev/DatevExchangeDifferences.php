<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevExchangeDifferences.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance\Datev;

use App\Enums\Finance\{AllocationKind, DatevBatchStatus};
use App\Models\Finance\{DatevBookingSource, PaymentAllocation};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\Organization;
use App\Support\{MorphMap, Tz};
use App\Support\Query\DateRange;
use Carbon\CarbonInterface;
use CommonToolkit\Enums\RoundingMode;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\{Carbon, Collection};

/**
 * Kursdifferenzen im Faktura-Stapel (Feature 187, MVP-2019).
 *
 * Der Stapel übergibt die Fremdwährungsrechnung zum Monatskurs ihres
 * Belegdatums; die Zahlung bucht die Kanzlei aus dem Bankauszug. Übrig bleibt
 * auf dem Debitor der Kursunterschied — diese Zeile gleicht ihn aus.
 *
 * Der Buchwert einer Zahlung folgt aus der Reihenfolge der Zuordnungen: Die
 * aufgelaufene Deckung wird zum übergebenen Betrag umgerechnet, die Zahlung
 * trägt den Zuwachs. So bleibt nach der letzten Teilzahlung kein Cent stehen.
 *
 * @phpstan-type HandedOver array{amount: numeric-string, document_amount: numeric-string, debtor_account: string}
 */
final class DatevExchangeDifferences {
    /**
     * Zahlungen des Zeitraums auf übergebene oder mitübergebene
     * Fremdwährungsrechnungen, deren Kursdifferenz noch in keinem Stapel steht.
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @param  list<int>  $invoiceIds  Rechnungen desselben Laufs
     * @return Collection<int, PaymentAllocation>
     */
    public function collect(Organization $organization, array $period, array $invoiceIds): Collection {
        $alias = MorphMap::alias(Invoice::class);

        return PaymentAllocation::query()
            ->where('organization_id', $organization->id)
            ->where('allocatable_type', $alias)
            ->whereNotNull('document_amount')
            ->whereNotNull('confirmed_at')
            ->where('kind', '!=', AllocationKind::Skonto->value)
            ->whereHas('transaction', function (Builder $query) use ($period): void {
                if (! empty($period['from'])) {
                    $query->where('booking_date', '>=', Carbon::parse($period['from'])->toDateString());
                }
                if (! empty($period['to'])) {
                    $query->where('booking_date', '<', DateRange::dayAfter(Carbon::parse($period['to'])));
                }
            })
            ->where(fn (Builder $query) => $query
                ->whereIn('allocatable_id', $invoiceIds)
                ->orWhereIn('allocatable_id', $this->activeSources($organization)
                    ->where('source_type', $alias)
                    ->where('is_reversal', false)
                    ->whereNotNull('exchange_rate')
                    ->select('source_id')))
            ->whereNotIn('id', $this->activeSources($organization)
                ->where('source_type', MorphMap::alias(PaymentAllocation::class))
                ->where('is_reversal', false)
                ->select('source_id'))
            ->with(['transaction', 'allocatable'])
            ->orderBy('id')
            ->get();
    }

    /**
     * Gelöste Zuordnungen, deren Kursdifferenz schon übergeben ist: Ihre Zeile
     * geht als Generalumkehr zurück, sonst stünde sie neben der neuen.
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @return Collection<int, PaymentAllocation>
     */
    public function collectReversals(Organization $organization, array $period): Collection {
        $alias = MorphMap::alias(PaymentAllocation::class);
        $from = $period['from'] ?? null;
        $to = $period['to'] ?? null;

        return PaymentAllocation::onlyTrashed()
            ->where('organization_id', $organization->id)
            ->where(function (Builder $query) use ($from, $to, $organization): void {
                if ($from !== null) {
                    $query->where('deleted_at', '>=', Tz::dayBounds($from, $from, $organization)[0]);
                }
                if ($to !== null) {
                    $query->where('deleted_at', '<=', Tz::dayBounds($to, $to, $organization)[1]);
                }
            })
            ->whereIn('id', DatevBookingSource::query()
                ->where('source_type', $alias)
                ->where('is_reversal', false)
                ->whereHas('batch', fn (Builder $query) => $query->where('organization_id', $organization->id)->where('status', DatevBatchStatus::Exported->value))
                ->select('source_id'))
            ->whereNotIn('id', $this->activeSources($organization)->where('source_type', $alias)->where('is_reversal', true)->select('source_id'))
            ->with(['transaction', 'allocatable'])
            ->orderBy('id')
            ->get();
    }

    /**
     * Was für eine Rechnung schon übergeben ist; null, wenn sie in keinem Stapel
     * steht oder noch unverändert als Buchwährung übergeben wurde.
     *
     * @return HandedOver|null
     */
    public function handedOver(Invoice $invoice): ?array {
        $rows = DatevBookingSource::query()
            ->where('source_type', $invoice->getMorphClass())
            ->where('source_id', $invoice->getKey())
            ->where('is_reversal', false)
            ->whereHas('batch', fn (Builder $query) => $query->whereIn('status', [DatevBatchStatus::Draft->value, DatevBatchStatus::Exported->value]))
            ->orderBy('id')
            ->get();
        $first = $rows->first();
        if ($first === null || $first->exchange_rate === null) {
            return null;
        }

        return [
            'amount' => $this->sum($rows->pluck('amount')->all()),
            'document_amount' => $this->sum($rows->pluck('document_amount')->all()),
            'debtor_account' => (string) $first->debtor_account,
        ];
    }

    /**
     * Kursdifferenz einer Zahlung in Buchwährung, positiv = Gewinn.
     *
     * @param  HandedOver  $handedOver
     * @return numeric-string
     */
    public function difference(PaymentAllocation $allocation, array $handedOver): string {
        if (NumberHelper::isZeroPrecise($handedOver['document_amount'])) {
            return '0.00';
        }
        $before = $this->sum(PaymentAllocation::query()
            ->where('allocatable_type', $allocation->allocatable_type)
            ->where('allocatable_id', $allocation->allocatable_id)
            ->whereNotNull('document_amount')
            ->where('id', '<', $allocation->id)
            ->pluck('document_amount')
            ->all());
        $after = NumberHelper::addPrecise($before, $this->decimal($allocation->document_amount), 2);
        $book = fn (string $covered): string => NumberHelper::dividePrecise(
            NumberHelper::multiplyPrecise($handedOver['amount'], $this->decimal($covered), 4),
            $handedOver['document_amount'],
            2,
            RoundingMode::HalfUp,
        );

        return NumberHelper::subtractPrecise($this->decimal($allocation->amount), NumberHelper::subtractPrecise($book($after), $book($before), 2), 2);
    }

    /** @return Builder<DatevBookingSource> */
    private function activeSources(Organization $organization): Builder {
        return DatevBookingSource::query()->whereHas('batch', fn (Builder $query) => $query
            ->where('organization_id', $organization->id)
            ->whereIn('status', [DatevBatchStatus::Draft->value, DatevBatchStatus::Exported->value]));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return numeric-string
     */
    private function sum(array $values): string {
        return NumberHelper::sumPrecise(array_map(fn (mixed $value): string => $this->decimal($value), $values), 2);
    }

    /** @return numeric-string */
    private function decimal(mixed $value): string {
        return NumberHelper::normalizeDecimalString((string) ($value ?? '0'));
    }
}
