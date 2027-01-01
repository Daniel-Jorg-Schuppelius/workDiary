<?php
/*
 * Created on   : Sat Jun 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MatchingService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\Finance\{AllocationKind, TransactionDirection};
use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Club\ClubFeeClaim;
use App\Models\Finance\{BankTransaction, PaymentAllocation};
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Platform\Organization;
use App\Models\Travel\Expense;
use App\Services\Finance\Banking\ReferenceExtractor;
use App\Services\Invoicing\{DunningService, IncomingInvoiceCoverage};
use App\Support\Crypto\BlindIndex;
use App\Support\MorphMap;
use Carbon\CarbonInterface;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Score-basierte Zuordnungsvorschläge (Feature 045, „Priorität 3").
 *
 * Das Matching nutzt AUSSCHLIESSLICH unverschlüsselte Ableitungen des
 * Bankumsatzes (extracted_refs, counterparty_iban_hash, amount, dates) — die
 * verschlüsselten PII-Felder (Name/IBAN/Zweck) werden NICHT durchsucht.
 *
 * Regeln (alle org-scoped über das Modell-Scope):
 *  - Gutschrift (credit) ⇒ offene Rechnungen (Status nicht paid/cancelled).
 *  - Lastschrift (debit)  ⇒ freigegebene, noch nicht erstattete Spesen,
 *    freigegebene, noch offene Eingangsrechnungen (MVP-2016) und
 *    Korrekturrechnungen mit noch nicht ausgezahltem Guthaben.
 *  - Teil-, Abschlags- und Schlussrechnung zählen wie die Rechnung
 *    ({@see Invoice::RECEIVABLE_TYPES}).
 *  - Fremdwährung (currency != Beleg-Währung) ⇒ Betrag gegen den offenen
 *    Belegbetrag zum hinterlegten Kurs (MVP-2015); passt er nicht, bleibt der
 *    Vorschlag „manuell zu klären“ (Score gedeckelt).
 *  - Cent-Toleranz und Skonto-Toleranz je Organisation (MVP-1623, Vorgabe ±0,02 bzw. 3 %).
 *
 * @phpstan-type Suggestion array{target: Model, kind: AllocationKind, score: int, reasons: list<string>, open_amount: float, foreign_currency: bool, currency: CurrencyCode, document_amount: float|null}
 * @phpstan-type Payable array{invoice: IncomingEInvoice, open: Money, iban_hashes: list<string>}
 * @phpstan-type ForeignMatch array{open: float, amount: float|null, kind: AllocationKind, reason: string|null}
 */
class MatchingService {
    /** Vorgabe der Cent-Toleranz für „Betrag passt" (Rundungsdifferenz). */
    public const float DEFAULT_CENT_TOLERANCE = 0.02;

    /** Vorgabe des Skontoabzugs, der ohne Kondition am Beleg noch als Vollzahlung gilt (Prozent). */
    public const float DEFAULT_SKONTO_PERCENT = 3.0;

    public const int SCORE_REFERENCE = 60;

    public const int SCORE_AMOUNT_EXACT = 30;

    public const int SCORE_AMOUNT_SKONTO = 18;

    /** Bankbetrag passt zum offenen Belegbetrag nach Umrechnung — schwächer als ein centgenauer Treffer. */
    public const int SCORE_AMOUNT_CONVERTED = 24;

    public const int SCORE_IBAN = 25;

    public const int SCORE_DATE_NEAR = 10;

    public function __construct(
        private readonly \App\Services\Invoicing\RetentionService $retentions,
        private readonly DocumentCurrencyConverter $converter,
        private readonly IncomingInvoiceCoverage $incoming,
    ) {}

    /** @var array<string, float> Einstellungen je Organisation, einmal je Instanz gelesen (Abgleich prüft je Kandidat). */
    private array $settings = [];

    /** Cent-Toleranz der Organisation (`finance.reconciliation.cent_tolerance`, Feature 045). */
    public function centTolerance(): float {
        return $this->setting('finance.reconciliation.cent_tolerance', self::DEFAULT_CENT_TOLERANCE);
    }

    /** Skontoabzug in Prozent, der ohne Skontokondition am Beleg als Vollzahlung gilt (`finance.reconciliation.skonto_percent`). */
    public function skontoPercent(): float {
        return $this->setting('finance.reconciliation.skonto_percent', self::DEFAULT_SKONTO_PERCENT);
    }

    private function setting(string $key, float $default): float {
        $organization = app()->bound('currentOrganization') ? app('currentOrganization') : null;
        $memo = ($organization instanceof \App\Models\Platform\Organization ? $organization->id : 0) . ':' . $key;

        return $this->settings[$memo] ??= max(0.0, (float) (\App\Support\Setting::get($key, $default) ?? $default));
    }

    /**
     * Liefert die besten Zuordnungsvorschläge für einen Bankumsatz.
     *
     * @param  list<Payable>|null  $payables  {@see payables()}, wenn viele Umsätze nacheinander gefragt werden
     * @return list<Suggestion>
     */
    public function suggestFor(BankTransaction $transaction, int $limit = 5, ?array $payables = null): array {
        $suggestions = $transaction->isCredit()
            ? array_merge($this->suggestInvoices($transaction), $this->suggestAccountAgreements($transaction), $this->suggestFeeClaims($transaction))
            : array_merge($this->suggestExpenses($transaction), $this->suggestIncomingInvoices($transaction, $payables ?? $this->payables()), $this->suggestCreditNotes($transaction));

        usort($suggestions, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($suggestions, 0, $limit);
    }

    /**
     * Kundenkonten (Feature 098, Konto-Modus): Gutschriften matchen gegen den
     * erwarteten Monatsabschlag und den Kundennamen in Gegenpartei/Verwendungszweck.
     *
     * @return list<Suggestion>
     */
    private function suggestAccountAgreements(BankTransaction $transaction): array {
        $amount = (float) $transaction->amount;
        $results = [];

        $agreements = \App\Models\Billing\CustomerBillingAgreement::query()
            ->where('active', true)
            ->where('mode', \App\Enums\Billing\BillingAgreementMode::Account->value)
            ->with('customer:id,name')
            ->get();

        foreach ($agreements as $agreement) {
            $score = 0;
            $reasons = [];

            $expected = $agreement->expected_monthly_amount?->toFloat();
            if ($expected !== null && abs($amount - $expected) <= $this->centTolerance()) {
                $score += self::SCORE_AMOUNT_EXACT;
                $reasons[] = 'amount';
            }

            $customerName = trim((string) ($agreement->customer->name ?? ''));
            $haystack = mb_strtolower(($transaction->counterparty_name ?? '') . ' ' . ($transaction->purpose ?? ''));
            if ($customerName !== '' && mb_strlen($customerName) >= 4 && str_contains($haystack, mb_strtolower($customerName))) {
                $score += self::SCORE_IBAN; // gleiche Gewichtung wie ein Kontoinhaber-Treffer
                $reasons[] = 'customer_name';
            }

            if ($score <= 0) {
                continue;
            }

            $foreignCurrency = $agreement->currency !== $transaction->currency;
            if ($foreignCurrency) {
                $reasons[] = 'foreign_currency';
            }

            $latest = $agreement->statements()->orderByDesc('year')->orderByDesc('month')->first();
            $converted = $foreignCurrency && $agreement->organization !== null
                ? $this->converter->toDocument($agreement->organization, $amount, $transaction->currency, $agreement->currency, $transaction->booking_date)
                : null;

            $results[] = [
                'target' => $agreement,
                'kind' => AllocationKind::Payment,
                'score' => $foreignCurrency ? min($score, self::SCORE_REFERENCE) : $score,
                'reasons' => array_values(array_unique($reasons)),
                'open_amount' => $latest?->balance?->toFloat() ?? 0.0,
                'foreign_currency' => $foreignCurrency,
                'currency' => $agreement->currency,
                'document_amount' => $converted,
            ];
        }

        return $results;
    }

    /**
     * Beitragsforderungen (Feature 159, MVP-851): Referenz = Nummer der Forderung,
     * Betrag gegen den Restbetrag, Fälligkeit nahe dem Buchungsdatum.
     *
     * @return list<Suggestion>
     */
    private function suggestFeeClaims(BankTransaction $transaction): array {
        $amount = (float) $transaction->amount;
        $refs = $this->normalizedRefs($transaction);
        $results = [];
        $claims = ClubFeeClaim::query()->open()->with('account:id,name')->get();
        foreach ($claims as $claim) {
            $open = $claim->openAmount()->toFloat();
            if ($open <= 0.0) {
                continue;
            }
            $score = 0;
            $reasons = [];
            if ($this->referenceMatches($claim->number, $refs)) {
                $score += self::SCORE_REFERENCE;
                $reasons[] = 'reference';
            }
            $foreign = $this->foreignMatch($transaction, $claim);
            [$amountScore, $amountReason] = $foreign !== null ? $this->scoreForeign($foreign) : $this->scoreAmount($amount, $open);
            if ($amountScore > 0) {
                $score += $amountScore;
                $reasons[] = $amountReason;
            }
            if ($this->dateNear($claim->due_on, $transaction->booking_date)) {
                $score += self::SCORE_DATE_NEAR;
                $reasons[] = 'date';
            }
            if ($score <= 0) {
                continue;
            }
            $results[] = $this->suggestion($claim, $score, $reasons, $open, $claim->currency, $foreign, $this->kindForInvoice($amount, $open));
        }

        return $results;
    }

    /**
     * @return list<Suggestion>
     */
    private function suggestInvoices(BankTransaction $transaction): array {
        $amount = (float) $transaction->amount;
        $refs = $this->normalizedRefs($transaction);
        $results = [];

        /** @var \Illuminate\Database\Eloquent\Collection<int, Invoice> $invoices */
        $invoices = Invoice::query()
            ->whereNotIn('status', [InvoiceStatus::Paid, InvoiceStatus::Cancelled])
            ->whereIn('type', Invoice::RECEIVABLE_TYPES)
            ->get();

        foreach ($invoices as $invoice) {
            $score = 0;
            $reasons = [];

            if ($this->referenceMatches($invoice->number, $refs)) {
                $score += self::SCORE_REFERENCE;
                $reasons[] = 'reference';
            }

            $total = $invoice->total?->toFloat() ?? 0.0;
            $minAcceptable = $this->minAcceptableFor($invoice, $transaction->booking_date);
            $foreign = $this->foreignMatch($transaction, $invoice);
            [$amountScore, $amountReason] = $foreign !== null ? $this->scoreForeign($foreign) : $this->scoreAmount($amount, $total, $minAcceptable);
            if ($amountScore > 0) {
                $score += $amountScore;
                $reasons[] = $amountReason;
            }

            if ($this->dateNear($invoice->issued_on, $transaction->booking_date)) {
                $score += self::SCORE_DATE_NEAR;
                $reasons[] = 'date';
            }

            // Gegenpartei-IBAN gegen Kunden-Bankverbindung (Hash-Abgleich).
            if ($this->customerIbanMatches($invoice, $transaction)) {
                $score += self::SCORE_IBAN;
                $reasons[] = 'iban';
            }

            if ($score <= 0) {
                continue;
            }

            $results[] = $this->suggestion($invoice, $score, $reasons, $foreign['open'] ?? $total, $invoice->currency, $foreign, $this->kindForInvoice($amount, $total, $minAcceptable));
        }

        return $results;
    }

    /**
     * Korrekturrechnungen mit Guthaben: Eine Belastung zahlt es an den Kunden aus.
     *
     * @return list<Suggestion>
     */
    private function suggestCreditNotes(BankTransaction $transaction): array {
        /** @var \Illuminate\Database\Eloquent\Collection<int, Invoice> $credits */
        $credits = Invoice::query()
            ->whereIn('status', Invoice::ISSUED_STATUSES)
            ->where('type', Invoice::TYPE_CREDIT_NOTE)
            ->get()
            ->keyBy('id');
        if ($credits->isEmpty()) {
            return [];
        }

        $amount = (float) $transaction->amount;
        $refs = $this->normalizedRefs($transaction);
        $results = [];
        foreach ($this->payoutRests($credits) as $id => $rest) {
            $credit = $credits->get($id);
            if ($rest <= 0.0 || ! $credit instanceof Invoice) {
                continue;
            }
            $score = 0;
            $reasons = [];
            if ($this->referenceMatches($credit->number, $refs)) {
                $score += self::SCORE_REFERENCE;
                $reasons[] = 'reference';
            }
            $foreign = $this->foreignMatch($transaction, $credit, $rest);
            // Ausgezahlt wird ohne Abzug: kein Skonto auf das Guthaben.
            [$amountScore, $amountReason] = $foreign !== null ? $this->scoreForeign($foreign) : $this->scoreAmount($amount, $rest, $rest);
            if ($amountScore > 0) {
                $score += $amountScore;
                $reasons[] = $amountReason;
            }
            if ($this->customerIbanMatches($credit, $transaction)) {
                $score += self::SCORE_IBAN;
                $reasons[] = 'iban';
            }
            if ($score <= 0) {
                continue;
            }

            $results[] = $this->suggestion($credit, $score, $reasons, $rest, $credit->documentCurrency(), $foreign, AllocationKind::Payment);
        }

        return $results;
    }

    /**
     * Noch nicht ausgezahltes Guthaben je Korrekturrechnung, in Belegwährung.
     *
     * @param  iterable<Invoice>  $credits
     * @return array<int, float> Schlüssel = Rechnungs-ID
     */
    public function payoutRests(iterable $credits): array {
        $totals = [];
        foreach ($credits as $credit) {
            $totals[(int) $credit->id] = abs($credit->total?->toFloat() ?? 0.0);
        }
        $paidOut = PaymentAllocation::query()
            ->where('allocatable_type', MorphMap::alias(Invoice::class))
            ->whereIn('allocatable_id', array_keys($totals))
            ->groupBy('allocatable_id')
            ->selectRaw('allocatable_id, SUM(' . PaymentAllocation::COVERAGE_SQL . ') AS covered')
            ->pluck('covered', 'allocatable_id');

        $rests = [];
        foreach ($totals as $id => $total) {
            $rests[$id] = max(0.0, round($total - abs((float) ($paidOut[$id] ?? 0.0)), 2));
        }

        return $rests;
    }

    /**
     * @return list<Suggestion>
     */
    private function suggestExpenses(BankTransaction $transaction): array {
        $amount = (float) $transaction->amount;
        $refs = $this->normalizedRefs($transaction);
        $results = [];

        /** @var \Illuminate\Database\Eloquent\Collection<int, Expense> $expenses */
        // Erstattet wird nur Verauslagtes; Firmenkarte und Barkasse sind Firmenmittel (MVP-1623).
        $expenses = Expense::query()
            ->where('status', \App\Enums\Expense\ExpenseStatus::Approved->value)
            ->whereIn('payment_method', \App\Enums\Expense\PaymentMethod::reimbursableValues())
            ->whereNull('reimbursed_at')
            ->get();

        foreach ($expenses as $expense) {
            $score = 0;
            $reasons = [];

            if ($refs !== [] && $this->referenceMatches((string) $expense->id, $refs)) {
                $score += self::SCORE_REFERENCE;
                $reasons[] = 'reference';
            }

            $gross = ($expense->amount_gross?->toFloat() ?? 0.0);
            $foreign = $this->foreignMatch($transaction, $expense);
            [$amountScore, $amountReason] = $foreign !== null ? $this->scoreForeign($foreign) : $this->scoreAmount($amount, $gross);
            if ($amountScore > 0) {
                $score += $amountScore;
                $reasons[] = $amountReason;
            }

            if ($score <= 0) {
                continue;
            }

            $results[] = $this->suggestion($expense, $score, $reasons, $gross, $expense->currency, $foreign, AllocationKind::Reimbursement);
        }

        return $results;
    }

    /**
     * Freigegebene Eingangsrechnungen mit offenem Rest (Feature 187, MVP-2016):
     * Rechnungsnummer, Betrag (auch mit Skonto des Lieferanten) und die IBAN
     * auf dem Beleg.
     *
     * @param  list<Payable>  $payables
     * @return list<Suggestion>
     */
    private function suggestIncomingInvoices(BankTransaction $transaction, array $payables): array {
        $amount = (float) $transaction->amount;
        $refs = $this->normalizedRefs($transaction);
        $results = [];

        foreach ($payables as ['invoice' => $invoice, 'open' => $openMoney, 'iban_hashes' => $ibanHashes]) {
            $currency = $invoice->currency ?? CurrencyCode::Euro;
            $open = $openMoney->toFloat();
            $discount = $this->incoming->discountOn($invoice, $transaction->booking_date)->toFloat();
            $minAcceptable = round($open - $discount, 2);
            $score = 0;
            $reasons = [];

            if ($this->referenceMatches($invoice->invoice_number, $refs)) {
                $score += self::SCORE_REFERENCE;
                $reasons[] = 'reference';
            }

            $foreign = $this->foreignMatch($transaction, $invoice, $open);
            [$amountScore, $amountReason] = $foreign !== null ? $this->scoreForeign($foreign) : $this->scoreAmount($amount, $open, $minAcceptable);
            if ($amountScore > 0) {
                $score += $amountScore;
                $reasons[] = $amountReason;
            }

            if ($transaction->counterparty_iban_hash !== null
                && in_array($transaction->counterparty_iban_hash, $ibanHashes, true)) {
                $score += self::SCORE_IBAN;
                $reasons[] = 'iban';
            }

            // Datumsnähe allein träfe jede offene Eingangsrechnung — sie stützt nur einen anderen Treffer.
            if ($score <= 0) {
                continue;
            }
            if ($this->dateNear($invoice->due_date ?? $invoice->issue_date, $transaction->booking_date)) {
                $score += self::SCORE_DATE_NEAR;
                $reasons[] = 'date';
            }

            $results[] = $this->suggestion($invoice, $score, $reasons, $open, $currency, $foreign, $this->kindForInvoice($amount, $open, $minAcceptable));
        }

        return $results;
    }

    /**
     * Zuordenbare Eingangsrechnungen samt IBAN-Hashes. Der Bestand wächst mit
     * jeder Rechnung — wer viele Umsätze durchgeht, holt ihn einmal.
     *
     * @return list<Payable>
     */
    public function payables(): array {
        return array_values($this->incoming->assignable()
            ->map(static fn (array $row): array => $row + ['iban_hashes' => BlindIndex::ibanCandidates($row['invoice']->creditor_iban)])
            ->all());
    }

    /**
     * Belegbetrag, den ein Umsatz an diesem Beleg ausgleicht — Vorbelegung der
     * freien Belegsuche. Null bei gleicher Währung oder ohne hinterlegten Kurs.
     *
     * @param  float|null  $open  offener Betrag, falls schon bekannt
     */
    public function documentAmountFor(BankTransaction $transaction, Invoice|Expense|ClubFeeClaim|IncomingEInvoice $target, ?float $open = null): ?float {
        return $this->foreignMatch($transaction, $target, $open)['amount'] ?? null;
    }

    /**
     * Passt der Bankbetrag zum offenen Betrag in fremder Belegwährung (MVP-2015)?
     * Null, wenn Umsatz und Beleg auf dieselbe Währung lauten.
     *
     * Der Kurs schwankt, deshalb zählt der nächstliegende Betrag — offener Rest
     * oder Rest abzüglich Skonto — innerhalb der Kursabweichung der
     * Organisation als ausgeglichen. Darüber hinaus gilt der umgerechnete
     * Betrag als Teil- oder Überzahlung; ohne hinterlegten Kurs bleibt der
     * Belegbetrag leer und ist von Hand anzugeben.
     *
     * @param  float|null  $open  offener Betrag einer Eingangsrechnung, falls schon bekannt
     * @return ForeignMatch|null
     */
    private function foreignMatch(BankTransaction $transaction, Invoice|Expense|ClubFeeClaim|IncomingEInvoice $target, ?float $open = null): ?array {
        $currency = $target->currency ?? CurrencyCode::Euro;
        if ($currency === $transaction->currency) {
            return null;
        }

        $paidOn = $transaction->booking_date;
        $discount = 0.0;
        if ($target instanceof Invoice && $target->isCreditNote()) {
            // Auszahlung: offen ist das noch nicht ausgezahlte Guthaben.
            $open ??= $this->payoutRests([$target])[$target->id] ?? 0.0;
        } elseif ($target instanceof Invoice) {
            $payable = $this->retentions->payableAmountOf($target);
            $open = $payable - app(DunningService::class)->paidAmount($target)->toFloat();
            $discount = $target->hasSkonto() ? $payable - $this->minAcceptableFor($target, $paidOn) : 0.0;
        } elseif ($target instanceof IncomingEInvoice) {
            $open ??= $this->incoming->open($target)->toFloat();
            $discount = $this->incoming->discountOn($target, $paidOn)->toFloat();
        } else {
            $open = $target instanceof ClubFeeClaim ? $target->openAmount()->toFloat() : ($target->amount_gross?->toFloat() ?? 0.0);
        }
        $open = round($open, 2);

        $organization = $transaction->organization;
        $converted = $organization instanceof Organization && $open > 0.0
            ? $this->converter->toDocument($organization, (float) $transaction->amount, $transaction->currency, $currency, $paidOn)
            : null;
        if ($converted === null) {
            return ['open' => $open, 'amount' => null, 'kind' => AllocationKind::Partial, 'reason' => null];
        }

        $candidates = ['exchange_rate' => $open] + ($discount > 0.0 && $discount < $open ? ['skonto' => round($open - $discount, 2)] : []);
        uasort($candidates, static fn (float $a, float $b): int => abs($converted - $a) <=> abs($converted - $b));
        $reason = (string) array_key_first($candidates);
        $nearest = $candidates[$reason];
        if (abs($converted - $nearest) <= $nearest * $this->converter->tolerancePercent() / 100) {
            return ['open' => $open, 'amount' => $nearest, 'kind' => AllocationKind::Payment, 'reason' => $reason];
        }

        return ['open' => $open, 'amount' => $converted, 'kind' => $converted > $open ? AllocationKind::Overpayment : AllocationKind::Partial, 'reason' => null];
    }

    /**
     * @param  ForeignMatch  $match
     * @return array{0: int, 1: string}
     */
    private function scoreForeign(array $match): array {
        return match ($match['reason']) {
            null => [0, ''],
            'skonto' => [self::SCORE_AMOUNT_SKONTO, 'skonto'],
            default => [self::SCORE_AMOUNT_CONVERTED, $match['reason']],
        };
    }

    /**
     * @param  list<string>  $reasons
     * @param  ForeignMatch|null  $foreign  null = Beleg in der Währung des Umsatzes
     * @return Suggestion
     */
    private function suggestion(Model $target, int $score, array $reasons, float $open, CurrencyCode $currency, ?array $foreign, AllocationKind $kind): array {
        // Ohne Treffer zum Kurs kein belastbarer Vorschlag: anzeigen, aber nie vor einen passenden Betrag stellen.
        $unclear = $foreign !== null && $foreign['reason'] === null;
        if ($unclear) {
            $reasons[] = 'foreign_currency';
            $score = min($score, self::SCORE_REFERENCE);
        }

        return [
            'target' => $target,
            'kind' => $foreign !== null && $kind !== AllocationKind::Reimbursement ? $foreign['kind'] : $kind,
            'score' => $score,
            'reasons' => array_values(array_unique($reasons)),
            'open_amount' => round($open, 2),
            'foreign_currency' => $foreign !== null,
            'currency' => $currency,
            'document_amount' => $foreign['amount'] ?? null,
        ];
    }

    /**
     * Auto-Split-Vorschlag für Sammelbuchungen (Toolkit-Folgepaket 2): je
     * gespeichertem TransactionDetail wird EIN Zuordnungsvorschlag gegen die
     * offenen Posten ermittelt — mit DERSELBEN Kandidatenlogik wie das
     * Einzel-Matching ({@see suggestFor}), nur mit Betrag, EndToEndId,
     * Gegenpartei-IBAN-Hash und Verwendungszweck-Referenzen des Details.
     * Match-Schlüssel damit implizit: Betrag + EndToEndId (reference+amount),
     * dann Gegenpartei-IBAN + Verwendungszweck-Heuristik (extracted refs).
     * Jedes Ziel wird nur EINMAL je Split vorgeschlagen (bester Score zuerst).
     *
     * @param  list<Payable>|null  $payables
     * @return list<array{index: int, detail: array<string, mixed>, suggestion: Suggestion|null}>
     */
    public function suggestSplitFor(BankTransaction $transaction, ?array $payables = null): array {
        $details = $transaction->transactionDetails();
        if (count($details) < 2) {
            return [];
        }

        $payables ??= $this->payables();
        $rows = [];
        $taken = [];
        foreach ($details as $index => $detail) {
            $suggestion = null;
            foreach ($this->suggestFor($this->detailProbe($transaction, $detail), payables: $payables) as $candidate) {
                $key = $candidate['target']::class . '#' . $candidate['target']->getKey();
                if (isset($taken[$key])) {
                    continue;
                }
                $taken[$key] = true;
                $suggestion = $candidate;
                break;
            }

            $rows[] = [
                'index' => $index,
                'detail' => $detail,
                'suggestion' => $suggestion,
            ];
        }

        return $rows;
    }

    /**
     * Rückläufer-Kandidaten je Einzeltransaktion einer Sammel-Rücklastschrift
     * (Toolkit-Folgepaket 2): nur Rückgaben (is_return bzw. Rückgabegrund)
     * werden betrachtet; je Detail läuft {@see suggestReturnOrigins} mit
     * Betrag, EndToEndId und Mandatsreferenz DES DETAILS, sodass
     * {@see ReconciliationService::processReturn()} je ursprünglicher
     * Zuordnung vorgeschlagen werden kann.
     *
     * @return array<int, list<array{allocation: PaymentAllocation, score: int, reasons: list<string>}>> Detail-Index ⇒ Kandidaten.
     */
    public function suggestReturnOriginsForDetails(BankTransaction $returnTransaction, int $limit = 5): array {
        $result = [];
        foreach ($returnTransaction->transactionDetails() as $index => $detail) {
            // Altbestand trägt nur den Grund, neue Einträge auch das Kennzeichen (eine Rückgabe braucht keinen Grund).
            if (($detail['is_return'] ?? false) !== true && ($detail['return_reason'] ?? '') === '') {
                continue;
            }

            $origins = $this->suggestReturnOrigins($this->detailProbe($returnTransaction, $detail), $limit);
            if ($origins !== []) {
                $result[$index] = $origins;
            }
        }

        return $result;
    }

    /**
     * Nicht persistierte Kopie des Bankumsatzes mit den Werten EINES
     * TransactionDetails (Betrag, Richtung aus dem Vorzeichen, Referenzen,
     * IBAN-Hash, Zweck-Referenzen) — so laufen Split- und Rückläufer-Matching
     * über exakt dieselbe Kandidatenlogik wie das Einzel-Matching.
     *
     * @param  array<string, mixed>  $detail
     */
    private function detailProbe(BankTransaction $transaction, array $detail): BankTransaction {
        $signed = (float) ($detail['amount'] ?? 0.0);
        $endToEnd = isset($detail['end_to_end_id']) && is_string($detail['end_to_end_id']) ? $detail['end_to_end_id'] : null;
        $purpose = isset($detail['purpose']) && is_string($detail['purpose']) ? $detail['purpose'] : null;

        $probe = $transaction->replicate();
        // replicate() lässt den Primärschlüssel aus — für die Selbst-Ausschluss-
        // Klausel in suggestReturnOrigins wird er explizit mitgegeben.
        $probe->id = $transaction->id;
        $probe->amount = NumberHelper::toUSFormat(abs($signed), 2);
        $probe->direction = $signed < 0 ? TransactionDirection::Debit : TransactionDirection::Credit;
        $probe->end_to_end_id = $endToEnd;
        $probe->mandate_ref = isset($detail['mandate_ref']) && is_string($detail['mandate_ref']) ? $detail['mandate_ref'] : null;
        $probe->counterparty_iban_hash = isset($detail['counterparty_iban_hash']) && is_string($detail['counterparty_iban_hash']) ? $detail['counterparty_iban_hash'] : null;
        $probe->extracted_refs = ReferenceExtractor::extract($purpose, $endToEnd);
        $probe->return_reason = isset($detail['return_reason']) && is_string($detail['return_reason']) ? $detail['return_reason'] : null;

        return $probe;
    }

    /**
     * Kandidaten für die Rückläufer-Kompensation (MVP-334): aktive, noch nicht
     * kompensierte Zuordnungen derselben Organisation, deren Betrag zum
     * Rückläufer passt; End-to-End-Referenz bzw. Mandatsreferenz des
     * ursprünglichen Umsatzes erhöhen den Score. Nur unverschlüsselte
     * Ableitungen (amount, end_to_end_id, mandate_ref) werden verglichen.
     *
     * @return list<array{allocation: PaymentAllocation, score: int, reasons: list<string>}>
     */
    public function suggestReturnOrigins(BankTransaction $returnTransaction, int $limit = 5): array {
        $amount = abs((float) $returnTransaction->amount);
        $results = [];

        /** @var \Illuminate\Database\Eloquent\Collection<int, PaymentAllocation> $allocations */
        $allocations = PaymentAllocation::query()
            ->where('organization_id', $returnTransaction->organization_id)
            ->where('kind', '!=', AllocationKind::Chargeback->value)
            ->where('bank_transaction_id', '!=', $returnTransaction->id)
            ->with('transaction')
            ->get();

        foreach ($allocations as $allocation) {
            $score = 0;
            $reasons = [];

            if (abs(abs((float) $allocation->amount) - $amount) <= $this->centTolerance()) {
                $score += self::SCORE_AMOUNT_EXACT;
                $reasons[] = 'amount';
            }

            $originalTx = $allocation->transaction;
            if ($originalTx !== null) {
                if ($returnTransaction->end_to_end_id !== null
                    && $originalTx->end_to_end_id === $returnTransaction->end_to_end_id
                ) {
                    $score += self::SCORE_REFERENCE;
                    $reasons[] = 'reference';
                }
                if ($returnTransaction->mandate_ref !== null
                    && $originalTx->mandate_ref === $returnTransaction->mandate_ref
                ) {
                    $score += self::SCORE_IBAN;
                    $reasons[] = 'mandate';
                }
                if ($this->dateNear($originalTx->booking_date, $returnTransaction->booking_date)) {
                    $score += self::SCORE_DATE_NEAR;
                    $reasons[] = 'date';
                }
            }

            if ($score <= 0) {
                continue;
            }

            $results[] = [
                'allocation' => $allocation,
                'score' => $score,
                'reasons' => array_values(array_unique($reasons)),
            ];
        }

        usort($results, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $limit);
    }

    /**
     * Beleggenaue Skonto-Untergrenze (MVP-416): Mit hinterlegter Kondition
     * gilt total − Skontobetrag als Vollzahlung, sofern das Zahlungsdatum
     * innerhalb der Frist liegt (ohne bekanntes Datum: Kondition zählt).
     * Nach Fristablauf zählt der volle Betrag. Ohne Kondition bleibt die
     * pauschale Skonto-Toleranz der Organisation als Fallback.
     */
    public function minAcceptableFor(Invoice $invoice, ?\Carbon\CarbonInterface $paymentDate = null): float {
        // Sicherheitseinbehalt (Feature 113, MVP-602) zuerst abziehen: Er ist
        // vertragsgemäß NICHT fällig. Ohne diesen Abzug meldet der Abgleich
        // bei jedem Bauvorgang dauerhaft eine Unterzahlung — und der Kunde hat
        // korrekt gezahlt. Skonto rechnet danach auf dem geminderten Betrag,
        // denn Skonto gilt auf den Zahlbetrag, nicht auf die Sicherheit.
        $total = round(($invoice->total?->toFloat() ?? 0.0) - $this->retentions->openAmountOf($invoice), 2);

        if ($invoice->hasSkonto()) {
            $deadline = $invoice->skontoDeadline();
            $withinDeadline = $deadline === null || $paymentDate === null || $paymentDate->lessThanOrEqualTo($deadline);

            return $withinDeadline ? round($total - $invoice->skontoAmount()->toFloat(), 2) : $total;
        }

        return $total * (1 - $this->skontoPercent() / 100);
    }

    /**
     * Bewertet die Betragsnähe: exakt (±Cent-Toleranz) oder mit zulässigem
     * Skonto — beleggenau, wenn `$minAcceptable` übergeben wird (MVP-416),
     * sonst pauschal bis zur Skonto-Toleranz der Organisation.
     *
     * @return array{0: int, 1: string}
     */
    private function scoreAmount(float $paid, float $due, ?float $minAcceptable = null): array {
        if ($due <= 0.0) {
            return [0, ''];
        }
        if (abs($paid - $due) <= $this->centTolerance()) {
            return [self::SCORE_AMOUNT_EXACT, 'amount'];
        }

        $minWithSkonto = $minAcceptable ?? $due * (1 - $this->skontoPercent() / 100);
        if ($paid < $due && $paid >= $minWithSkonto - $this->centTolerance()) {
            return [self::SCORE_AMOUNT_SKONTO, 'skonto'];
        }

        return [0, ''];
    }

    /** Voll/Über/Teil anhand des gezahlten gegen den offenen Betrag (beleggenaues Skonto via `$minAcceptable`). */
    public function kindForInvoice(float $paid, float $due, ?float $minAcceptable = null): AllocationKind {
        $minWithSkonto = $minAcceptable ?? $due * (1 - $this->skontoPercent() / 100);
        if ($paid + $this->centTolerance() >= $due) {
            return $paid - $due > $this->centTolerance() ? AllocationKind::Overpayment : AllocationKind::Payment;
        }
        if ($paid >= $minWithSkonto - $this->centTolerance()) {
            return AllocationKind::Payment; // Skontozahlung gilt als Vollzahlung.
        }

        return AllocationKind::Partial;
    }

    /** @param list<string> $refs */
    private function referenceMatches(?string $number, array $refs): bool {
        if ($number === null || $number === '' || $refs === []) {
            return false;
        }
        $normalized = ReferenceExtractor::normalize($number);

        return in_array($normalized, $refs, true);
    }

    /** @return list<string> Normalisierte Belegnummern-Kandidaten des Umsatzes. */
    private function normalizedRefs(BankTransaction $transaction): array {
        $refs = [];
        foreach ($transaction->extracted_refs ?? [] as $ref) {
            $refs[] = ReferenceExtractor::normalize((string) $ref);
        }

        return array_values(array_unique(array_filter($refs, static fn(string $r): bool => $r !== '')));
    }

    private function dateNear(?CarbonInterface $reference, CarbonInterface $booking, int $days = 45): bool {
        return $reference !== null
            && $reference->copy()->startOfDay()->diffInDays($booking->copy()->startOfDay(), true) <= $days;
    }

    private function customerIbanMatches(Invoice $invoice, BankTransaction $transaction): bool {
        $hash = $transaction->counterparty_iban_hash;
        if ($hash === null) {
            return false;
        }

        foreach ($invoice->customer->bankAccounts as $account) {
            if (in_array($hash, BlindIndex::ibanCandidates($account->iban), true)) {
                return true;
            }
        }

        return false;
    }
}
