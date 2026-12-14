<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceCoverage.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Enums\Billing\DocumentKind;
use App\Enums\Finance\AllocationKind;
use App\Enums\Invoicing\{IncomingEInvoiceStatus, RetentionStatus};
use App\Models\Finance\{IncomingInvoiceRetention, PaymentAllocation};
use App\Models\Invoicing\IncomingEInvoice;
use App\Support\MorphMap;
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Deckung einer Eingangsrechnung aus dem Zahlungsabgleich (Feature 187,
 * MVP-2016). Der Beleg führt keinen Zahlstatus: Was bezahlt ist, sagen die
 * Bankzuordnungen — gerechnet wird in Belegwährung.
 */
final class IncomingInvoiceCoverage {
    /**
     * Freigegebene Eingangsrechnungen mit offenem Betrag, auf die sich eine
     * Zahlung zuordnen lässt. Der Bestand wächst mit jeder freigegebenen
     * Rechnung, deshalb kommen Zuordnungen und Einbehalte gesammelt.
     *
     * @return Collection<int, array{invoice: IncomingEInvoice, open: Money}>
     */
    public function assignable(): Collection {
        $invoices = $this->payables()->orderBy('due_date')->get();
        $allocated = PaymentAllocation::query()
            ->where('allocatable_type', MorphMap::alias(IncomingEInvoice::class))
            ->groupBy('allocatable_id')
            ->selectRaw('allocatable_id, SUM(' . PaymentAllocation::COVERAGE_SQL . ') AS covered')
            ->pluck('covered', 'allocatable_id');
        $retained = IncomingInvoiceRetention::query()
            ->where('status', RetentionStatus::Open->value)
            ->groupBy('incoming_einvoice_id')
            ->selectRaw('incoming_einvoice_id, SUM(amount) AS retained')
            ->pluck('retained', 'incoming_einvoice_id');

        return $invoices
            ->map(fn (IncomingEInvoice $invoice): array => [
                'invoice' => $invoice,
                'open' => $this->gross($invoice)
                    ->minus($this->money($invoice, $retained[$invoice->id] ?? null))
                    ->minus($this->money($invoice, $allocated[$invoice->id] ?? null)),
            ])
            ->filter(static fn (array $row): bool => $row['open']->isPositive())
            ->values();
    }

    /** Lässt sich eine Zahlung auf diese Eingangsrechnung zuordnen? */
    public function isAssignable(IncomingEInvoice $invoice): bool {
        return $this->payables()->whereKey($invoice->getKey())->exists() && $this->open($invoice)->isPositive();
    }

    /**
     * Nicht freigegebene Rechnungen sind noch keine Verbindlichkeit.
     *
     * @return Builder<IncomingEInvoice>
     */
    private function payables(): Builder {
        return IncomingEInvoice::query()
            ->purchases()
            ->whereIn('status', [IncomingEInvoiceStatus::Approved, IncomingEInvoiceStatus::PaymentReleased])
            ->whereIn('kind', [DocumentKind::Invoice->value, DocumentKind::DownPayment->value, DocumentKind::Expense->value, DocumentKind::Other->value])
            ->whereNotNull('amount_gross');
    }

    /** Offen: Brutto abzüglich offener Einbehalte und aller Zuordnungen samt Skonto. */
    public function open(IncomingEInvoice $invoice): Money {
        $retained = $invoice->retentions()->where('status', RetentionStatus::Open->value)->sum('amount');

        return $this->gross($invoice)->minus($this->money($invoice, $retained))->minus($this->allocated($invoice));
    }

    /** Bereits zugeordnet, in Belegwährung — mit oder ohne anerkanntes Skonto. */
    public function allocated(IncomingEInvoice $invoice, bool $withDiscount = true): Money {
        $sum = PaymentAllocation::query()
            ->where('allocatable_type', $invoice->getMorphClass())
            ->where('allocatable_id', $invoice->getKey())
            ->when(! $withDiscount, static fn (Builder $query) => $query->where('kind', '!=', AllocationKind::Skonto->value))
            ->selectRaw('SUM(' . PaymentAllocation::COVERAGE_SQL . ') AS covered')
            ->value('covered');

        return $this->money($invoice, $sum);
    }

    /** Skonto, das der Lieferant am Zahlungstag noch gewährt. */
    public function discountOn(IncomingEInvoice $invoice, CarbonInterface $paidOn): Money {
        $gross = $this->gross($invoice);
        $days = (int) ($invoice->discount_days ?? 0);
        if ($days <= 0 || $invoice->issue_date === null || $invoice->discount_percent === null
            || $paidOn->toDateString() > CarbonImmutable::parse($invoice->issue_date)->addDays($days)->toDateString()) {
            return Money::zero($gross->getCurrency(), 2);
        }

        return $gross->percentage(NumberHelper::normalizeDecimalString((string) $invoice->discount_percent));
    }

    private function gross(IncomingEInvoice $invoice): Money {
        return $invoice->amount_gross ?? $this->money($invoice, null);
    }

    /** Summe aus der Datenbank in der Währung der Rechnung. */
    private function money(IncomingEInvoice $invoice, mixed $sum): Money {
        return Money::of(NumberHelper::normalizeDecimalString((string) ($sum ?? '0')), $invoice->currency ?? CurrencyCode::Euro, 2);
    }
}
