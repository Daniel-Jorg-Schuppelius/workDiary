<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExpenseInvoicingService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Expense;

use App\Enums\Expense\ExpenseStatus;
use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\Organization;
use App\Models\Travel\Expense;
use App\Services\Inventory\Contracts\ExchangeRateSource;
use CommonToolkit\Enums\{CurrencyCode, RoundingMode};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\{Decimal, Money};
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Verknüpft genehmigte, weiterberechenbare Spesen mit einer Rechnung.
 *
 * - Akzeptiert ausschließlich Spesen im Status {@see ExpenseStatus::Approved}
 *   mit `billable=true`, deren Kunde zur Rechnung passt (direkt über
 *   `customer_id` oder über den Kunden des verknüpften Projekts).
 * - Erzeugt pro Spese eine {@see \App\Models\Invoicing\InvoiceItem} mit gesetztem
 *   `expense_id` (Menge 1, Einzelpreis = Netto der Spese, beim Kleinunternehmer
 *   Brutto, in der Währung der Rechnung). Position führt fort, wo die Rechnung
 *   aktuell endet.
 * - Setzt den Spesen-Status auf {@see ExpenseStatus::Invoiced} und ruft am
 *   Ende `Invoice::recalculate()` auf.
 */
class ExpenseInvoicingService {
    public function __construct(private readonly ExchangeRateSource $rates) {}

    /**
     * Liefert eine Query über Spesen, die einer Rechnung hinzugefügt werden
     * dürfen. Filtert nach passendem Kunden und Status `Approved`.
     *
     * @return Builder<Expense>
     */
    public function availableForInvoice(Invoice $invoice): Builder {
        $customerId = $invoice->customer_id;

        $query = Expense::query()
            ->with(['category:id,label,icon,color', 'user:id,name'])
            ->where('billable', true)
            ->where('status', ExpenseStatus::Approved->value)
            ->where(function (Builder $q) use ($customerId): void {
                $q->where('customer_id', $customerId)
                    ->orWhere(function (Builder $q2) use ($customerId): void {
                        $q2->whereNull('customer_id')
                            ->whereHas('project', fn(Builder $p) => $p->where('customer_id', $customerId));
                    });
            });
        $query->orderBy('date');

        return $query;
    }

    /**
     * @param  Collection<int, Expense>  $expenses
     *
     * @throws ValidationException Spese in anderer Währung ohne Kurs; dann wird keine der Spesen übernommen
     */
    public function addToInvoice(Invoice $invoice, Collection $expenses): Invoice {
        if ($invoice->status !== InvoiceStatus::Draft) {
            throw new RuntimeException(__('Spesen können nur einem Rechnungsentwurf hinzugefügt werden.'));
        }

        return DB::transaction(function () use ($invoice, $expenses): Invoice {
            $invoice->loadMissing(['items', 'customer']);
            $organization = $invoice->organization()->firstOrFail();
            $position = (int) ($invoice->items->max('position') ?? 0);

            foreach ($expenses as $expense) {
                if ($expense->status !== ExpenseStatus::Approved) {
                    continue;
                }
                if (! $expense->billable) {
                    continue;
                }
                if (! $this->matchesCustomer($expense, (int) $invoice->customer_id)) {
                    continue;
                }
                // Die Position einer stornierten Rechnung bleibt am Beleg, hält die Spese aber nicht mehr (MVP-1521).
                if ($expense->invoiceItem()->whereHas('invoice', fn (Builder $q) => $q->where('status', '!=', InvoiceStatus::Cancelled->value))->exists()) {
                    continue;
                }

                $description = $this->describe($expense);

                $invoice->items()->create([
                    'expense_id' => $expense->id,
                    'service_date' => $expense->date->toDateString(),
                    'description' => $description,
                    'quantity' => '1.00',
                    'unit' => (string) __('invoicing.unit_piece'),
                    'unit_price' => $this->price($expense, $organization, $invoice->documentCurrency()),
                    'position' => ++$position,
                ]);

                $expense->status = ExpenseStatus::Invoiced;
                $expense->saveQuietly();
            }

            $invoice->load('items');
            $invoice->recalculate();
            $invoice->save();

            return $invoice;
        });
    }

    /**
     * Die Vorsteuer der Auslage zieht der Betrieb selbst, die Rechnung setzt ihre Steuer auf das Netto. Ein
     * Kleinunternehmer (§ 19 UStG) zieht keine Vorsteuer und berechnet das Brutto weiter.
     */
    private function price(Expense $expense, Organization $organization, CurrencyCode $currency): Money {
        $smallBusiness = (string) data_get((array) ($organization->settings ?? []), 'einvoice.small_business', '0') === '1';
        $net = $expense->amount_net;
        $price = ($smallBusiness || $net === null || $net->isZero() ? $expense->amount_gross : $net) ?? Money::zero($currency);
        if ($price->getCurrency() === $currency) {
            return $price;
        }
        // Null ist in jeder Währung null — dafür braucht es keinen Kurs.
        if ($price->isZero()) {
            return Money::zero($currency);
        }

        $rate = $this->rates->rate($organization, $price->getCurrency(), $currency, $expense->date);
        if (! $rate instanceof Decimal || ! $rate->isPositive()) {
            throw ValidationException::withMessages(['expense_ids' => (string) __('expenses.error.exchange_rate_missing', [
                'expense' => (string) $expense->description,
                'currency' => $price->getCurrency()->value,
                'target' => $currency->value,
                'month' => $expense->date->format('m/Y'),
            ])]);
        }

        $scale = $currency->getDefaultFractionDigits();

        return Money::of(NumberHelper::dividePrecise($price->getAmount(), $rate->getValue(), $scale, RoundingMode::HalfUp), $currency, $scale);
    }

    private function matchesCustomer(Expense $expense, int $customerId): bool {
        if ((int) $expense->customer_id === $customerId) {
            return true;
        }
        if ($expense->customer_id === null && $expense->project_id !== null) {
            $expense->loadMissing('project');

            return $expense->project !== null && (int) $expense->project->customer_id === $customerId;
        }

        return false;
    }

    private function describe(Expense $expense): string {
        $expense->loadMissing('category');
        $parts = [];
        if ($expense->category !== null) {
            $parts[] = $expense->category->label;
        }
        if ($expense->vendor !== null && $expense->vendor !== '') {
            $parts[] = (string) $expense->vendor;
        }
        $parts[] = $expense->date->format('d.m.Y');

        $line = implode(' · ', $parts);
        if ((string) $expense->description !== '') {
            $line .= ' — ' . $expense->description;
        }

        return $line;
    }
}
