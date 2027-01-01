<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PaymentProposalService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Billing\Sepa;

use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Models\Accounting\AccountingOpenItem;
use App\Models\Finance\{IncomingInvoiceRetention, PaymentRunItem};
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\Organization;
use App\Models\Supplier\Supplier;
use App\Services\Invoicing\GiroCode\GiroCodeCheck;
use App\Services\Invoicing\IncomingInvoiceCoverage;
use App\Services\Invoicing\Mail\IncomingInvoiceMailTrust;
use App\Services\Invoicing\Split\IncomingInvoiceSplitter;
use App\Services\Mail\Trust\SenderBankFingerprints;
use App\Support\Crypto\BlindIndex;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\{BankHelper, NumberHelper};
use CommonToolkit\ValueObjects\Money;
use Illuminate\Support\Collection;

/**
 * Zahlungsvorschlag (Feature 120, MVP-609).
 *
 * Vorschlag heißt Vorschlag: Hier entsteht nichts Buchhalterisches, sondern
 * eine Liste mit dem wirtschaftlichsten Ausführungsdatum je Rechnung. Ob und
 * was gezahlt wird, entscheidet der Mensch im nächsten Schritt.
 */
class PaymentProposalService {
    public function __construct(
        private readonly IncomingRetentionService $retentions,
        private readonly GiroCodeCheck $giroCodes,
        private readonly IncomingInvoiceCoverage $coverage,
        private readonly SenderBankFingerprints $senderBank,
        private readonly PendingRunPayments $pending,
    ) {}

    /**
     * Offene, zur Zahlung freigegebene Eingangsrechnungen mit Vorschlagswerten.
     * Was der Bankabgleich schon als bezahlt kennt, wird nicht noch einmal
     * vorgeschlagen (MVP-2016). Zahlbar ist, worauf der Bankabgleich eine
     * Zahlung zuordnet — Gutschrift und Mahnung sind keine Verbindlichkeit. Der
     * Rest einer Teilzahlung kommt wieder, sobald die Zahlung des Laufs
     * angekommen ist.
     *
     * @return Collection<int, array{invoice: IncomingEInvoice, supplier: Supplier|null, iban: string|null, bic: string|null, amount: float, gross: float, retained: float, paid: float, discount_percent: float|null, execute_on: CarbonImmutable, uses_discount: bool, blocked: string|null}>
     */
    public function proposals(?CarbonImmutable $today = null): Collection {
        $today = $today ?? Tz::today();
        $invoices = $this->coverage->assignable()
            ->map(static fn (array $row): IncomingEInvoice => $row['invoice'])
            ->filter(static fn (IncomingEInvoice $invoice): bool => $invoice->status === IncomingEInvoiceStatus::PaymentReleased)
            ->values();
        $holding = $this->pending->holdingAmong($invoices);

        return $invoices
            ->reject(static fn (IncomingEInvoice $invoice): bool => isset($holding[(int) $invoice->id]))
            ->map(fn (IncomingEInvoice $invoice): array => $this->proposal($invoice, $today, true))
            ->reject(static fn (array $proposal): bool => $proposal['blocked'] === 'already_paid')
            ->values();
    }

    /**
     * @param  CarbonImmutable|null  $today  Zahltag; im Lauf dessen Ausführungstag — nur dann gilt das Skonto
     * @return array{invoice: IncomingEInvoice, supplier: Supplier|null, iban: string|null, bic: string|null, amount: float, gross: float, retained: float, paid: float, discount_percent: float|null, execute_on: CarbonImmutable, uses_discount: bool, blocked: string|null}
     */
    public function proposalFor(IncomingEInvoice $invoice, ?CarbonImmutable $today = null): array {
        return $this->proposal($invoice, $today ?? Tz::today(), false);
    }

    /**
     * @param  bool  $payable  die Rechnung kommt schon aus den zahlbaren des Bankabgleichs
     * @return array{invoice: IncomingEInvoice, supplier: Supplier|null, iban: string|null, bic: string|null, amount: float, gross: float, retained: float, paid: float, discount_percent: float|null, execute_on: CarbonImmutable, uses_discount: bool, blocked: string|null}
     */
    private function proposal(IncomingEInvoice $invoice, CarbonImmutable $today, bool $payable): array {
        $supplier = $this->supplierFor($invoice);
        [$iban, $bic] = $this->bankDetails($invoice, $supplier);

        $grossMoney = $invoice->amount_gross;
        $gross = round($grossMoney?->toFloat() ?? 0.0, 2);
        $discountDate = $this->discountDate($invoice);
        $usesDiscount = $discountDate !== null
            && $discountDate->greaterThanOrEqualTo($today)
            && (float) ($invoice->discount_percent ?? 0) > 0;

        // Wie Invoice::skontoAmount(): der Skontobetrag wird exakt gerechnet,
        // gerundet und abgezogen — Überweisung und Skontobuchung passen zueinander.
        $amount = $usesDiscount && $grossMoney !== null
            ? $grossMoney->minusPercentage(NumberHelper::normalizeDecimalString((string) $invoice->discount_percent))->toFloat()
            : $gross;
        // Einbehalte (MVP-953) mindern die Zahlung; Skonto gilt auf den vollen Betrag.
        $retained = (float) $this->retentions->retainedAmount($invoice);
        // Teilzahlungen aus dem Bankabgleich ebenso (MVP-2016).
        $paid = $this->coverage->allocated($invoice)->toFloat();
        $amount = round($amount - $retained - $paid, 2);

        // Skontotermin schlägt Nettotermin — er ist der teurere, wenn man ihn
        // verpasst. Ohne Skonto wird zum Fälligkeitstag gezahlt, nie früher.
        $executeOn = $usesDiscount
            ? $discountDate
            : $this->dueDate($invoice, $today);

        return [
            'invoice' => $invoice,
            'supplier' => $supplier,
            'iban' => $iban,
            'bic' => $bic,
            'amount' => $amount,
            'gross' => $gross,
            'retained' => $retained,
            'paid' => $paid,
            'discount_percent' => $usesDiscount ? (float) $invoice->discount_percent : null,
            'execute_on' => $executeOn->lessThan($today) ? $today : $executeOn,
            'uses_discount' => $usesDiscount,
            'blocked' => $this->blockingReason($invoice, $supplier, $iban, $amount, $paid, $payable),
        ];
    }

    /**
     * Warum diese Position (noch) nicht zahlbar ist. Ohne IBAN gibt es keine
     * Überweisung — das darf nicht erst die Bank feststellen. Und eine
     * Rechnungs-IBAN, die vom Stammsatz abweicht, ist ein klassischer
     * Rechnungsbetrugs-Vektor (Vollscan 2026-08-23, E3): Blocker, bis ein
     * Berechtigter die Abweichung auditiert bestätigt hat.
     */
    private function blockingReason(IncomingEInvoice $invoice, ?Supplier $supplier, ?string $iban, float $amount, float $paid, bool $payable): ?string {
        if ($paid > 0.0 && $amount <= 0) {
            return 'already_paid';
        }
        // Dieselbe Abgrenzung wie im Bankabgleich: Eine Gutschrift oder Mahnung ginge sonst als Überweisung hinaus.
        if (! $payable && $amount > 0 && ! $this->coverage->isAssignable($invoice)) {
            return 'not_payable';
        }
        // Die SEPA-Überweisung lautet immer auf Euro; der Fremdbetrag ginge sonst 1:1 hinaus.
        if ($invoice->currency !== null && $invoice->currency !== CurrencyCode::Euro) {
            return 'foreign_currency';
        }
        if ($iban === null || $iban === '') {
            return 'missing_iban';
        }
        if (! self::isValidIban($iban)) {
            return 'invalid_iban';
        }
        if (! SepaText::hasName($this->payeeName($invoice, $supplier))) {
            return 'missing_name';
        }
        if ($amount <= 0) {
            return 'zero_amount';
        }
        if ($this->ibanDiffersFromMaster($invoice, $supplier)) {
            return 'iban_differs';
        }
        $hold = $this->paymentHold($invoice, $supplier);
        if ($hold !== null) {
            return $hold;
        }
        // Strittige Verbindlichkeit (MVP-1559): gezahlt wird erst, wenn das Kennzeichen am offenen Posten zurückgenommen ist.
        $disputed = AccountingOpenItem::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('source_type', $invoice->getMorphClass())
            ->where('source_id', $invoice->getKey())
            ->disputed()
            ->exists();
        if ($disputed) {
            return 'disputed';
        }

        return null;
    }

    /**
     * Rechnungs-IBAN passt zu keiner hinterlegten Bankverbindung des
     * Lieferanten und ist noch nicht bestätigt. Alle Bankverbindungen zählen
     * (MVP-1108), nicht nur die primäre. Ohne Bankverbindung in den
     * Stammdaten zählt, was der Absender der Rechnung bisher genannt hat
     * (Feature 214, MVP-2060) — für jede Eingangsrechnung, gleich welchen Wegs.
     */
    public function ibanDiffersFromMaster(IncomingEInvoice $invoice, ?Supplier $supplier): bool {
        $invoiceIban = BankHelper::normalizeIBAN(trim((string) ($invoice->creditor_iban ?? '')));
        if ($invoiceIban === null || self::confirmedFor($invoice, $invoiceIban)) {
            return false;
        }
        if ($supplier !== null) {
            // Der Sammellieferant (MVP-1109) hat keine Bankverbindung: jede Rechnungs-IBAN ist zu bestätigen.
            if ($supplier->is_collective) {
                return true;
            }
            $known = $supplier->bankAccounts()->withoutGlobalScopes()->whereNotNull('iban_hash')->pluck('iban_hash')->all();
            if ($known !== []) {
                return array_intersect($known, BlindIndex::ibanCandidates($invoiceIban)) === [];
            }
        }
        $organization = Organization::query()->find($invoice->organization_id);
        if (! $organization instanceof Organization) {
            return false;
        }
        if ($supplier !== null && $this->senderBank->contradictsSupplier($organization, $supplier, $invoiceIban)) {
            return true;
        }

        return $invoice->sender_email !== null && $invoice->sender_email !== ''
            && $this->senderBank->contradicts($organization, (string) $invoice->sender_email, $invoiceIban);
    }

    /**
     * Die Bestätigung einer abweichenden Rechnungs-IBAN gilt nur für genau
     * die bestätigte IBAN (Sicherheitsprüfung Feature 208, M4): jede spätere
     * Änderung sperrt wieder. Abdruck als geschlüsselter Blind-Index.
     */
    public static function confirmedFor(IncomingEInvoice $invoice, ?string $iban): bool {
        $hash = $invoice->creditor_iban_confirmed_hash;

        return $invoice->creditor_iban_confirmed_at !== null
            && is_string($hash) && $hash !== ''
            && in_array($hash, BlindIndex::ibanCandidates($iban), true);
    }

    /** GiroCode-IBAN weicht ab und ist nicht bestätigt (MVP-1663) — sperrt Vorschlag und Freigabe des Laufs. */
    public function giroCodeUnconfirmed(IncomingEInvoice $invoice): bool {
        return $this->giroCodes->requiresConfirmation($invoice, $this->supplierFor($invoice));
    }

    /**
     * Gründe, die eine Zahlung zur Rechnung anhalten — auch die Auszahlung
     * ihrer Einbehalte (Feature 208, N1): rotes Echtheitsurteil der
     * Herkunfts-Mail ohne Freigabe, GiroCode-Abweichung ohne Bestätigung oder
     * unentschiedene Sammel-PDF.
     */
    public function paymentHold(IncomingEInvoice $invoice, ?Supplier $supplier = null): ?string {
        // Echtheit (Feature 214, MVP-2096): Zweifel am Absender betreffen den Zahlungsempfänger — bis zur Freigabe dieser Fassung.
        if (IncomingInvoiceMailTrust::holds($invoice)) {
            return 'mail_trust_red';
        }
        $supplier ??= $this->supplierFor($invoice);
        // GiroCode (MVP-1663): IBAN im Code ≠ Rechnungs-IBAN bzw. Lieferanten-Bankverbindung, oder neu — bis zur Bestätigung.
        if ($this->giroCodes->requiresConfirmation($invoice, $supplier)) {
            return 'girocode_differs';
        }
        // Sammel-PDF (MVP-1662): unentschiedene Grenzen bzw. aufgeteilt — gezahlt werden die Teile.
        if (IncomingInvoiceSplitter::isHolding($invoice) || $invoice->isSplitBundle()) {
            return 'bundle_unresolved';
        }

        return null;
    }

    /**
     * Was die Zahlung einer Position im Lauf jetzt anhält (MVP-2118): alle Gründe des Vorschlags, dazu eine
     * seit dem Zusammenstellen geänderte IBAN, ein gesunkener offener Betrag (Zahlung, Einbehalt) und ein
     * Skonto, dessen Frist am Ausführungstag abgelaufen ist.
     */
    public function itemHold(PaymentRunItem $item): ?string {
        $retention = $item->retention;
        $invoice = $item->incomingEInvoice ?? $retention?->incomingEInvoice;
        if ($invoice === null) {
            return null;
        }
        if ($retention !== null) {
            [$iban] = $this->bankDetails($invoice, $this->supplierFor($invoice));
            $reason = $this->retentionHold($retention);
        } else {
            $proposal = $this->proposalFor($invoice, $item->run?->executionDay());
            $iban = $proposal['iban'];
            $reason = $proposal['blocked'];
            // Positionen lauten immer auf Euro; Fremdwährung hält blockingReason() vorher an.
            if ($reason === null && Money::of((string) $item->amount, CurrencyCode::Euro)->greaterThan(Money::ofFloat($proposal['amount'], CurrencyCode::Euro))) {
                $reason = 'amount_changed';
            }
            // Kein stilles Umrechnen: Den Betrag passt ein Mensch an, oder die Position geht heraus.
            if ($reason === null && $item->discount_percent !== null && ! $proposal['uses_discount']) {
                $reason = 'discount_expired';
            }
        }
        if ($reason === null && BankHelper::normalizeIBAN((string) $item->iban) !== BankHelper::normalizeIBAN((string) $iban)) {
            $reason = 'iban_changed';
        }

        return $reason;
    }

    /** Was die Auszahlung eines Einbehalts anhält — beim Zusammenstellen wie im Lauf. */
    public function retentionHold(IncomingInvoiceRetention $retention): ?string {
        $invoice = $retention->incomingEInvoice;
        if ($invoice === null) {
            return null;
        }
        $supplier = $this->supplierFor($invoice);
        [$iban] = $this->bankDetails($invoice, $supplier);

        // Ausgezahlt wird der Einbehalt selbst: Zahlungen auf die Rechnung zählen hier nicht.
        return $this->blockingReason($invoice, $supplier, $iban, (float) $retention->amount, 0.0, true);
    }

    /**
     * Abdruck der Lage, die jemand im Zahlungsvorschlag bestätigt (N2):
     * Rechnungs-IBAN, GiroCode-IBAN, Lieferant. Geht als verstecktes Feld
     * mit und wird unter Sperre verglichen — ändert sich dazwischen etwas,
     * gilt die Bestätigung nicht.
     */
    public function confirmationToken(IncomingEInvoice $invoice): string {
        $reading = (array) $invoice->girocode;

        return BlindIndex::of(implode('|', [
            BankHelper::normalizeIBAN(trim((string) ($invoice->creditor_iban ?? ''))) ?? '',
            BankHelper::normalizeIBAN(is_string($reading['iban'] ?? null) ? $reading['iban'] : null) ?? '',
            (string) $this->supplierFor($invoice)?->id,
            (string) $invoice->id,
        ]));
    }

    /** Zahlungsempfänger: der Verkäufer der Rechnung, sonst der Name des zugeordneten Lieferanten. */
    public function payeeName(IncomingEInvoice $invoice, ?Supplier $supplier): string {
        $name = trim((string) ($invoice->seller_name ?? ''));

        return $name !== '' ? $name : trim((string) ($supplier->name ?? ''));
    }

    private static function isValidIban(string $iban): bool {
        return BankHelper::checkIBAN(BankHelper::normalizeIBAN($iban) ?? '');
    }

    /** @return array{0: string|null, 1: string|null} */
    private function bankDetails(IncomingEInvoice $invoice, ?Supplier $supplier): array {
        // Die Rechnung gewinnt vor dem Stammsatz: Sie ist der jüngere Beleg,
        // und eine geänderte Bankverbindung steht dort zuerst.
        $iban = trim((string) ($invoice->creditor_iban ?? ''));
        $bic = trim((string) ($invoice->creditor_bic ?? ''));

        if ($iban === '' && $supplier !== null) {
            $account = $supplier->primaryBankAccount();
            $iban = trim((string) ($account->iban ?? ''));
            $bic = trim((string) ($account->bic ?? ''));
        }

        return [$iban === '' ? null : $iban, $bic === '' ? null : $bic];
    }

    /** Lieferant, den der Zahlungsvorschlag für die Rechnung annimmt (für Bestätigung und Gegenprobe). */
    public function supplierFor(IncomingEInvoice $invoice): ?Supplier {
        // Feste Zuordnung (MVP-1108) zuerst; die Heuristik bleibt für Altbestand.
        if ($invoice->supplier_id !== null) {
            return $invoice->supplier;
        }
        // USt-ID vor Name (Vollscan 2026-08-23, E3): sie ist das stabilere
        // Merkmal — der Name kommt frei formatiert aus der Rechnung.
        $vatId = trim((string) ($invoice->seller_vat_id ?? ''));
        if ($vatId !== '') {
            $byVat = Supplier::query()->whereIdentifier('vat_id', $vatId)->first();
            if ($byVat !== null) {
                return $byVat;
            }
        }

        $name = trim((string) ($invoice->seller_name ?? ''));
        if ($name === '') {
            return null;
        }

        return Supplier::query()->where('name', $name)->first();
    }

    /** Skontotermin = Rechnungsdatum + Skontotage. */
    private function discountDate(IncomingEInvoice $invoice): ?CarbonImmutable {
        $days = (int) ($invoice->discount_days ?? 0);
        if ($days <= 0 || $invoice->issue_date === null) {
            return null;
        }

        return CarbonImmutable::parse($invoice->issue_date)->addDays($days);
    }

    private function dueDate(IncomingEInvoice $invoice, CarbonImmutable $today): CarbonImmutable {
        return $invoice->due_date !== null
            ? CarbonImmutable::parse($invoice->due_date)
            : $today;
    }
}
