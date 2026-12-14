<?php
/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PaymentAllocationsSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance\Gdpdu;

use App\Models\Finance\PaymentAllocation;
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Platform\Organization;
use App\Models\Travel\Expense;
use App\Support\Query\DateRange;
use Carbon\CarbonInterface;

/**
 * Zahlungszuordnungen (A16): bestätigte, aktive Zuordnungen zu Bankumsätzen
 * mit Buchungsdatum im Prüfungszeitraum — inkl. Chargeback-Kompensationen
 * (negativer Betrag, Grund im `note`-Feld: `RET#<id> <Grund>`, MVP-334).
 * Aufgehobene Zuordnungen (unmatch = SoftDelete) sind kein Bestand mehr.
 */
class PaymentAllocationsSection extends AbstractGdpduSection {
    public function key(): string {
        return 'payment_allocations';
    }

    public function definition(): array {
        return [
            'file' => 'zahlungszuordnungen.csv',
            'name' => 'Zahlungszuordnungen',
            'description' => 'Bestätigte Zahlungszuordnungen (inkl. Rückläufer-Kompensationen mit Grund) zu Bankumsätzen des Prüfungszeitraums, nach Buchungsdatum des Umsatzes.',
            'columns' => [
                ['name' => 'Buchungsdatum', 'type' => 'date'],
                ['name' => 'Bank_Betrag', 'type' => 'numeric', 'accuracy' => 2],
                ['name' => 'Waehrung', 'type' => 'alpha'],
                ['name' => 'Referenz', 'type' => 'alpha'],
                ['name' => 'Art', 'type' => 'alpha'],
                ['name' => 'Betrag', 'type' => 'numeric', 'accuracy' => 2],
                ['name' => 'Belegtyp', 'type' => 'alpha'],
                ['name' => 'Beleg', 'type' => 'alpha'],
                ['name' => 'Zugeordnet_am', 'type' => 'alpha'],
                ['name' => 'Grund', 'type' => 'alpha'],
                // Nur bei Zahlung in anderer Währung als der Beleg (MVP-2015).
                ['name' => 'Belegbetrag', 'type' => 'numeric', 'accuracy' => 2],
                ['name' => 'Belegwaehrung', 'type' => 'alpha'],
                ['name' => 'Kurs', 'type' => 'numeric', 'accuracy' => 6],
            ],
        ];
    }

    public function rows(Organization $organization, CarbonInterface $from, CarbonInterface $to): iterable {
        foreach (PaymentAllocation::query()
            ->where('payment_allocations.organization_id', $organization->id)
            ->whereHas('transaction', fn ($q) => $q->whereBetween('booking_date', DateRange::days($from, $to)))
            ->with(['transaction', 'allocatable'])
            ->orderBy('id')
            ->lazy() as $allocation) {
            $tx = $allocation->transaction;
            $allocatable = $allocation->allocatable;
            $document = match (true) {
                $allocatable instanceof Invoice => $this->str($allocatable->number),
                $allocatable instanceof Expense => 'E-' . $allocatable->id,
                $allocatable instanceof IncomingEInvoice => $this->str($allocatable->invoice_number),
                default => '',
            };
            yield [
                $this->date($tx?->booking_date),
                $this->num($tx?->signedAmount(), 2),
                $this->str($tx?->currency->value),
                $this->str($tx?->end_to_end_id),
                $this->str($allocation->kind->value),
                $this->num($allocation->amount, 2),
                $allocatable !== null ? class_basename($allocatable) : '',
                $document,
                $this->dateTime($allocation->confirmed_at),
                $this->str($allocation->note),
                $this->num($allocation->document_amount, 2),
                $this->str($allocation->document_currency?->value),
                $this->num($allocation->exchange_rate, 6),
            ];
        }
    }
}
