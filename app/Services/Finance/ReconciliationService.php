<?php
/*
 * Created on   : Sat Jun 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReconciliationService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\Billing\AccountPaymentSource;
use App\Enums\Finance\{AllocationKind, MatchStatus};
use App\Events\Invoicing\{InvoicePaymentReceived, InvoicePaymentReverted};
use App\Models\Billing\{CustomerAccountPayment, CustomerBillingAgreement};
use App\Models\Club\ClubFeeClaim;
use App\Models\Finance\{BankTransaction, PaymentAllocation, PaymentReconciliationEvent};
use App\Models\Invoicing\{IncomingEInvoice, Invoice, OnlinePayment};
use App\Models\Platform\User;
use App\Models\Travel\Expense;
use App\Modules\ModuleRegistry;
use App\Services\Billing\CustomerAccountStatementService;
use App\Services\Concerns\ResolvesActorId;
use App\Services\Finance\Contracts\AllocationTargetHandler;
use App\Services\Invoicing\Contracts\PaymentStatusProvider;
use App\Services\Invoicing\{IncomingInvoiceCoverage, InvoiceSettlement};
use App\Support\MorphMap;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Bestätigung und Rücknahme von Zahlungszuordnungen (Feature 045, „Priorität 3").
 *
 * Grundprinzip: Der Import ändert NICHTS an Belegen. Erst {@see confirm()} wirkt
 * auf die Ziele (Invoice.status/paid_on bzw. Expense.reimbursed_at). Der
 * Bankumsatz selbst wird NIE inhaltlich verändert — nur sein match_status.
 * Jede Aktion schreibt ein {@see PaymentReconciliationEvent} (Hash-Kette).
 */
class ReconciliationService implements PaymentStatusProvider {
    use ResolvesActorId;

    /** Zieltypen der Zuordnung, wie Formular und Vorschlag sie nennen (`typ:sqid`). */
    public const array TARGET_TYPES = [
        'invoice' => Invoice::class,
        'expense' => Expense::class,
        'account' => CustomerBillingAgreement::class,
        'fee' => ClubFeeClaim::class,
        'incoming' => IncomingEInvoice::class,
    ];

    /** Typname eines Ziels für Formular und Vorschlag. */
    public static function targetType(Model $target): string {
        return (string) array_search($target::class, self::TARGET_TYPES, true);
    }

    public function __construct(
        private readonly MatchingService $matching,
        private readonly InvoiceSettlement $settlement,
        private readonly DocumentCurrencyConverter $converter,
        private readonly IncomingInvoiceCoverage $incoming,
    ) {}

    /**
     * Bestätigt eine oder mehrere Zuordnungen für einen Bankumsatz und setzt die
     * Wirkung auf die Ziele.
     *
     * `amount` ist der Anteil am Bankumsatz. Lautet der Beleg auf eine andere
     * Währung, nennt `document_amount` den damit ausgeglichenen Belegbetrag
     * (Feature 187, MVP-2015); ohne Angabe gilt der Vorschlag zum hinterlegten Kurs.
     *
     * @param  list<array{type: class-string<Invoice>|class-string<Expense>|class-string<CustomerBillingAgreement>|class-string<ClubFeeClaim>|class-string<IncomingEInvoice>, id: int, amount: float, document_amount?: float|null, kind?: AllocationKind, note?: string|null}>  $allocations
     */
    public function confirm(BankTransaction $transaction, array $allocations, ?User $actor = null): BankTransaction {
        if ($allocations === []) {
            throw new BankImportException('noAllocations', (string) __('bank.reconcile.error.no_allocations'), []);
        }
        $this->assertBooked($transaction);

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($transaction, $allocations, $actorId): BankTransaction {
            // Unter der Sperre neu lesen: ein zweiter Aufruf wartet und sieht dann den Stand des ersten.
            $transaction->newQueryWithoutScopes()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $transaction->refresh();
            if (! $transaction->match_status->isOpen()) {
                throw new BankImportException('alreadyMatched', (string) __('bank.reconcile.error.already_matched'), ['transaction_id' => $transaction->id]);
            }
            $this->assertWithinAmount($transaction, $allocations);

            $payloadTargets = [];

            foreach ($allocations as $alloc) {
                $target = $this->resolveTarget($transaction->organization_id, $alloc['type'], $alloc['id']);
                $this->assertDirection($transaction, $target);
                $amount = round((float) $alloc['amount'], 2);
                $document = $this->documentAmount($transaction, $target, $amount, $alloc['document_amount'] ?? null);
                if ($target instanceof Invoice && self::isPayout($target)) {
                    $this->assertPayable($target, $document['document_amount'] ?? $amount);
                    // Die Auszahlung steht wie ein Rückfluss: mit negativem Betrag an der Gutschrift.
                    $amount = -$amount;
                    $document = $document === [] ? [] : ['document_amount' => -$document['document_amount']] + $document;
                    $kind = AllocationKind::Payment;
                } else {
                    $kind = $alloc['kind'] ?? $this->deriveKind($target, $document['document_amount'] ?? $amount, $transaction);
                }

                /** @var PaymentAllocation $allocation */
                $allocation = PaymentAllocation::query()->create([
                    'organization_id' => $transaction->organization_id,
                    'bank_transaction_id' => $transaction->id,
                    'allocatable_type' => $target->getMorphClass(),
                    'allocatable_id' => $target->id,
                    'amount' => (string) $amount,
                    'document_amount' => isset($document['document_amount']) ? (string) $document['document_amount'] : null,
                    'document_currency' => $document['document_currency'] ?? null,
                    'exchange_rate' => $document['exchange_rate'] ?? null,
                    'kind' => $kind,
                    'note' => $alloc['note'] ?? null,
                    'confirmed_by_user_id' => $actorId,
                    'confirmed_at' => now(),
                ]);

                $this->applyEffect($target, $transaction, $actorId, $allocation);

                $payloadTargets[] = [
                    'allocation_id' => $allocation->id,
                    'target_type' => $target->getMorphClass(),
                    'target_id' => $target->id,
                    'amount' => (string) $amount,
                    'kind' => $kind->value,
                ] + ($document === [] ? [] : [
                    'document_amount' => (string) $document['document_amount'],
                    'document_currency' => $document['document_currency']->value,
                    'exchange_rate' => $document['exchange_rate'],
                ]);
            }

            // Ein Rest ohne Beleg bleibt sichtbar: Der Umsatz steht weiter offen.
            if ($this->unallocated($transaction)->isZero()) {
                $transaction->match_status = MatchStatus::Matched;
                $transaction->save();
            }

            $this->recordEvent($transaction, 'confirmed', $actorId, ['allocations' => $payloadTargets]);

            return $transaction->refresh();
        });
    }

    /**
     * Nimmt eine Zuordnung reversibel zurück: Allocation soft-deleten, die
     * Wirkung am Ziel nur dann zurücknehmen, wenn DIESE Zahlung die Wirkung
     * gesetzt hatte. Der Bankumsatz wird NIE verändert (nur match_status).
     */
    public function unmatch(PaymentAllocation $allocation, ?User $actor = null): PaymentAllocation {
        $actorId = $this->resolveActorId($actor);

        // Der Rückläufer hat diese Zahlung schon zurückgenommen; ohne sie zählte seine Kompensation doppelt.
        if ($this->isCompensated($allocation)) {
            throw new BankImportException('compensated', (string) __('bank.return.error.unmatch_compensated'), [
                'allocation_id' => $allocation->id,
            ]);
        }

        return DB::transaction(function () use ($allocation, $actorId): PaymentAllocation {
            $target = $allocation->allocatable;
            $transaction = $allocation->transaction;

            $allocation->delete(); // SoftDelete — reversibel, Nachweis bleibt.

            if ($target instanceof Invoice) {
                $this->revertInvoice($target);
            } elseif ($target instanceof Expense) {
                $this->revertExpense($target, $allocation);
            } elseif ($target instanceof IncomingEInvoice) {
                $this->revertIncomingInvoice($target);
            } elseif ($target instanceof CustomerBillingAgreement) {
                $this->revertAccount($allocation);
            } elseif ($target !== null && ($handler = $this->handlerFor($target)) !== null) {
                $handler->revert($allocation);
            }

            // Trägt keine Zuordnung mehr den ganzen Umsatz, ist er wieder offen.
            if ($transaction !== null) {
                $transaction->match_status = $this->unallocated($transaction)->isZero() ? MatchStatus::Matched : MatchStatus::Unmatched;
                $transaction->save();

                $this->recordEvent($transaction, 'unmatched', $actorId, [
                    'allocation_id' => $allocation->id,
                    'target_type' => $allocation->allocatable_type,
                    'target_id' => $allocation->allocatable_id,
                ]);
            }

            return $allocation;
        });
    }

    /**
     * Lastschrift-Rückläufer-Workflow (MVP-334, GoBD-konform): kompensiert die
     * ursprüngliche Zuordnung, statt sie zu löschen.
     *
     *  - Die ORIGINAL-Zuordnung bleibt unverändert aktiv (Historie: die
     *    Zahlung ist tatsächlich geflossen).
     *  - Auf dem Rückläufer-Umsatz entsteht eine Chargeback-Zuordnung mit
     *    NEGATIVEM Betrag auf dasselbe Ziel — die Deckungssumme sinkt, der
     *    offene Posten öffnet sich wieder (Invoice zurück auf issued/
     *    partially_paid, Expense-Erstattung zurückgenommen).
     *  - Der Grund (z. B. ISO-Rückgabecode AC04) wird an der Kompensation und
     *    im Hash-Ketten-Event dokumentiert.
     *
     * @throws BankImportException
     */
    public function processReturn(
        BankTransaction $returnTransaction,
        PaymentAllocation $original,
        ?string $reason = null,
        ?User $actor = null,
    ): BankTransaction {
        $this->assertBooked($returnTransaction);

        // Org-Isolation hart erzwingen (Whitebox-Konvention: nie über die
        // Mandantengrenze kompensieren).
        if ((int) $original->organization_id !== (int) $returnTransaction->organization_id) {
            throw new BankImportException('targetNotFound', (string) __('bank.reconcile.error.target_not_found'), [
                'allocation_id' => $original->id,
            ]);
        }

        if ((int) $original->bank_transaction_id === (int) $returnTransaction->id) {
            throw new BankImportException('invalidReturn', (string) __('bank.return.error.same_transaction'), [
                'allocation_id' => $original->id,
            ]);
        }

        if ($original->trashed() || $original->kind === AllocationKind::Chargeback) {
            throw new BankImportException('invalidReturn', (string) __('bank.return.error.not_compensatable'), [
                'allocation_id' => $original->id,
            ]);
        }

        // Idempotenz: dieselbe Original-Zuordnung darf nur einmal kompensiert
        // werden (Marker exakt bzw. mit Leerzeichen-Grenze — kein Präfix-Treffer
        // von RET#1 auf RET#10).
        if ($this->isCompensated($original)) {
            throw new BankImportException('invalidReturn', (string) __('bank.return.error.already_compensated'), [
                'allocation_id' => $original->id,
            ]);
        }

        $actorId = $this->resolveActorId($actor);
        $reason = trim((string) ($reason ?? '')) !== '' ? trim((string) $reason) : $returnTransaction->return_reason;

        return DB::transaction(function () use ($returnTransaction, $original, $reason, $actorId): BankTransaction {
            $target = $original->allocatable;
            if (! $target instanceof Invoice && ! $target instanceof Expense && ! $target instanceof IncomingEInvoice && ! $target instanceof CustomerBillingAgreement && ($target === null || $this->handlerFor($target) === null)) {
                throw new BankImportException('targetNotFound', (string) __('bank.reconcile.error.target_not_found'), [
                    'allocation_id' => $original->id,
                ]);
            }

            /** @var PaymentAllocation $compensation */
            $compensation = PaymentAllocation::query()->create([
                'organization_id' => $returnTransaction->organization_id,
                'bank_transaction_id' => $returnTransaction->id,
                'allocatable_type' => $original->allocatable_type,
                'allocatable_id' => $original->allocatable_id,
                'amount' => (string) round(-abs((float) $original->amount), 2),
                'document_amount' => $original->document_amount !== null ? (string) round(-abs((float) $original->document_amount), 2) : null,
                'document_currency' => $original->document_currency,
                'exchange_rate' => $original->exchange_rate,
                'kind' => AllocationKind::Chargeback,
                // Maschinenlesbarer Bezug auf die kompensierte Zuordnung +
                // dokumentierter Grund (GoBD-Nachvollziehbarkeit).
                'note' => trim('RET#' . $original->id . ' ' . (string) $reason),
                'confirmed_by_user_id' => $actorId,
                'confirmed_at' => now(),
            ]);

            if ($target instanceof Invoice) {
                $this->revertInvoice($target);
            } elseif ($target instanceof Expense) {
                $this->revertExpense($target, $original);
            } elseif ($target instanceof IncomingEInvoice) {
                $this->revertIncomingInvoice($target);
            } elseif ($target instanceof CustomerBillingAgreement) {
                // GoBD-Symmetrie: Original-Zahlung bleibt, der Rückläufer wird
                // als NEGATIVE Konto-Zahlung gebucht (Saldo öffnet sich wieder).
                app(CustomerAccountStatementService::class)->bookPayment($target, [
                    'paid_on' => $returnTransaction->booking_date,
                    'amount' => round(-abs((float) $original->coverage()), 2),
                    'source' => AccountPaymentSource::Bank,
                    'bank_transaction_id' => $returnTransaction->id,
                    'payment_allocation_id' => $compensation->id,
                    'note' => trim('RET#' . $original->id . ' ' . (string) $reason),
                ]);
            } else {
                // Modulziel (z. B. Beitragsforderung): das Modul kompensiert die gebuchte Zahlung selbst.
                $this->handlerFor($target)?->chargeback($original, $returnTransaction, $compensation, $reason);
            }

            // Bucht die Bank ihr Entgelt in derselben Summe zurück, bleibt es als Rest offen.
            $returnTransaction->match_status = $this->unallocated($returnTransaction)->isZero() ? MatchStatus::Matched : MatchStatus::Unmatched;
            $returnTransaction->save();

            $this->recordEvent($returnTransaction, 'return_processed', $actorId, [
                'compensation_allocation_id' => $compensation->id,
                'original_allocation_id' => $original->id,
                'original_transaction_id' => $original->bank_transaction_id,
                'target_type' => $original->allocatable_type,
                'target_id' => $original->allocatable_id,
                'amount' => (string) round(-abs((float) $original->amount), 2),
                'reason' => $reason,
            ]);

            return $returnTransaction->refresh();
        });
    }

    /** Markiert einen Umsatz geprüft als nicht zuordenbar. */
    public function markUnassignable(BankTransaction $transaction, ?User $actor = null): BankTransaction {
        return $this->setStatus($transaction, MatchStatus::Unassignable, 'unassignable', $actor);
    }

    /** Legt einen Umsatz bewusst beiseite (z. B. Bankgebühr, interner Umsatz). */
    public function ignore(BankTransaction $transaction, ?User $actor = null): BankTransaction {
        return $this->setStatus($transaction, MatchStatus::Ignored, 'ignored', $actor);
    }

    /**
     * Nimmt „beiseitegelegt“ zurück: Der Umsatz steht wieder offen, etwa wenn
     * seine Direktbuchung aufs Sachkonto verworfen wurde.
     */
    public function reopen(BankTransaction $transaction, ?User $actor = null): BankTransaction {
        return $this->setStatus($transaction, MatchStatus::Unmatched, 'reopened', $actor);
    }

    private function setStatus(BankTransaction $transaction, MatchStatus $status, string $event, ?User $actor): BankTransaction {
        $this->assertBooked($transaction);
        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($transaction, $status, $event, $actorId): BankTransaction {
            $transaction->match_status = $status;
            $transaction->save();
            $this->recordEvent($transaction, $event, $actorId, ['status' => $status->value]);

            return $transaction->refresh();
        });
    }

    /**
     * Vorläufige Umsätze (CAMT.052/054, PAIN; MVP-1274) werden nicht
     * abgeglichen — sonst zählte die Zahlung doppelt, sobald der verbindliche
     * Auszug sie noch einmal bringt.
     *
     * @throws BankImportException
     */
    /**
     * Geld lässt sich nur einmal verteilen: Die Anteile am Umsatz (Skonto ist
     * kein Geld) dürfen seinen Betrag nicht übersteigen.
     *
     * @param  list<array<string, mixed>>  $allocations
     */
    private function assertWithinAmount(BankTransaction $transaction, array $allocations): void {
        $sum = Decimal::zero(2);
        foreach ($allocations as $row) {
            if (($row['kind'] ?? null) !== AllocationKind::Skonto) {
                $sum = $sum->plus(Decimal::of((string) round((float) $row['amount'], 2), 2));
            }
        }
        // Frühere Zuordnungen desselben Umsatzes haben ihren Teil schon verbraucht.
        $amount = $this->unallocated($transaction);
        if ($sum->greaterThan($amount)) {
            throw new BankImportException('overAllocated', (string) __('bank.reconcile.error.over_allocated', [
                'sum' => $sum->format(),
                'amount' => $amount->format(),
            ]), ['transaction_id' => $transaction->id]);
        }
    }

    /**
     * Teil des Umsatzes, den keine Zuordnung trägt. Skonto ist kein Geld des Umsatzes.
     *
     * @param  iterable<PaymentAllocation>|null  $allocations  schon geladene Zuordnungen (Listen)
     */
    public function unallocated(BankTransaction $transaction, ?iterable $allocations = null): Decimal {
        $rest = Decimal::of((string) $transaction->amount, 2)->abs();
        foreach ($allocations ?? $transaction->allocations()->get() as $allocation) {
            if ($allocation->kind !== AllocationKind::Skonto) {
                $rest = $rest->minus(Decimal::of((string) $allocation->amount, 2)->abs());
            }
        }

        return $rest->isNegative() ? Decimal::zero(2) : $rest;
    }

    /** Der Rest des Umsatzes ist ohne Beleg gebucht: Der Umsatz ist erledigt. */
    public function closeRest(BankTransaction $transaction, ?User $actor = null): BankTransaction {
        return $this->setStatus($transaction, MatchStatus::Matched, 'rest_posted', $actor);
    }

    /**
     * Ein Geldeingang gleicht Forderungen aus, eine Belastung Verbindlichkeiten —
     * dieselbe Teilung wie bei den Vorschlägen ({@see MatchingService::suggestFor()}).
     */
    private function assertDirection(BankTransaction $transaction, Model $target): void {
        if (self::expectsCredit($target) !== $transaction->isCredit()) {
            throw new BankImportException('wrongDirection', (string) __(match (true) {
                self::isPayout($target) => 'bank.reconcile.error.credit_on_credit_note',
                $transaction->isCredit() => 'bank.reconcile.error.credit_on_payable',
                default => 'bank.reconcile.error.debit_on_receivable',
            }), ['transaction_id' => $transaction->id]);
        }
    }

    /** Erwartet das Ziel einen Geldeingang (Forderung) statt einer Belastung (Verbindlichkeit, Auszahlung)? */
    public static function expectsCredit(Model $target): bool {
        return ! $target instanceof Expense && ! $target instanceof IncomingEInvoice && ! self::isPayout($target);
    }

    /** Eine Korrekturrechnung nimmt kein Geld an; ihr Guthaben geht an den Kunden zurück. */
    private static function isPayout(Model $target): bool {
        return $target instanceof Invoice && $target->isCreditNote();
    }

    /** @param  float  $amount  in Belegwährung */
    private function assertPayable(Invoice $credit, float $amount): void {
        $rest = in_array($credit->status, Invoice::ISSUED_STATUSES, true) ? ($this->matching->payoutRests([$credit])[$credit->id] ?? 0.0) : 0.0;
        if ($amount > $rest + 0.005) {
            throw new BankImportException('payoutExceeds', (string) __('bank.reconcile.error.payout_exceeds', [
                'number' => (string) $credit->number,
                'rest' => Decimal::of((string) $rest, 2)->format(),
            ]), ['target_id' => $credit->id]);
        }
    }

    private function assertBooked(BankTransaction $transaction): void {
        if ($transaction->isProvisional()) {
            throw new BankImportException('provisional', (string) __('bank.reconcile.error.provisional'), [
                'transaction_id' => $transaction->id,
            ]);
        }
    }

    private function applyEffect(Model $target, BankTransaction $transaction, ?int $actorId = null, ?PaymentAllocation $allocation = null): void {
        if ($target instanceof Invoice) {
            $this->applyInvoiceEffect($target, $transaction, $actorId, $allocation);
        } elseif ($target instanceof CustomerBillingAgreement) {
            $this->applyAccountEffect($target, $transaction, $allocation);
        } elseif ($target instanceof Expense) {
            $this->applyExpenseEffect($target, $transaction);
        } elseif ($target instanceof IncomingEInvoice) {
            $this->applyIncomingInvoiceEffect($target, $transaction, $actorId, $allocation);
        } elseif ($allocation !== null && ($handler = $this->handlerFor($target)) !== null) {
            // Modulziel (Feature 159, MVP-851: Beitragsforderung): Zahlung buchen oder eine bereits gebuchte wiedererkennen.
            $handler->book($target, $transaction, $allocation);
        }
    }

    /** Zielbehandlung eines Moduls ({@see AllocationTargetHandler}), null = Kernziel oder unbekannt. */
    private function handlerFor(Model $target): ?AllocationTargetHandler {
        foreach (app(ModuleRegistry::class)->extensions(AllocationTargetHandler::class) as $class) {
            /** @var AllocationTargetHandler $handler */
            $handler = app($class);
            if ($handler->supports($target)) {
                return $handler;
            }
        }

        return null;
    }

    /**
     * Kundenkonto (Feature 098): die Wirkung einer bestätigten Zuordnung ist
     * eine Zahlung auf dem Konto (source=bank); die Sperr-Prüfung des
     * Zielmonats übernimmt bookPayment (ValidationException rollt die
     * gesamte Bestätigung zurück — erst Monat wiedereröffnen).
     */
    private function applyAccountEffect(CustomerBillingAgreement $agreement, BankTransaction $transaction, ?PaymentAllocation $allocation): void {
        app(CustomerAccountStatementService::class)->bookPayment($agreement, [
            'paid_on' => $transaction->booking_date,
            'amount' => $allocation !== null ? (float) $allocation->coverage() : 0.0,
            'source' => AccountPaymentSource::Bank,
            'bank_transaction_id' => $transaction->id,
            'payment_allocation_id' => $allocation?->id,
        ]);
    }

    /**
     * Rechnung gilt als bezahlt, sobald die Summe der aktiven Zuordnungen den
     * Rechnungsbetrag (abzüglich Skonto-Toleranz) deckt — dann status=paid und
     * paid_on=Buchungsdatum. Teilzahlung lässt den Status offen.
     */
    private function applyInvoiceEffect(Invoice $invoice, BankTransaction $transaction, ?int $actorId = null, ?PaymentAllocation $payment = null): void {
        // MVP-416: beleggenaue Skonto-Kondition (Frist gegen Buchungsdatum) statt Pauschale.
        $minWithSkonto = $this->matching->minAcceptableFor($invoice, $transaction->booking_date);
        // Statuswechsel nur über die gemeinsame Stelle: Zahlungen aller Quellen, nie an Entwurf oder Storno.
        $result = $this->settlement->sync($invoice, $transaction->booking_date, $minWithSkonto);

        if ($result->changed() && $result->isPaid()) {
            // Vollaudit 2026-07 (N12): akzeptierter Skontoabzug strukturiert als
            // Erlösschmälerung festhalten — eigener AllocationKind::Skonto-Satz,
            // Teil der Hash-Kette (skonto_accepted) und des Z3-Nachweises.
            // Basis ist der fällige Betrag: ein offener Einbehalt ist kein Skonto.
            $skonto = $this->settlement->shortfall($invoice);
            if ($skonto > $this->matching->centTolerance()) {
                $this->acceptDiscount($invoice, $transaction, $skonto, $actorId, $payment, (string) __('Skonto (Erlösschmälerung, automatisch bei Bezahlt-Setzung)'));
            }
        }
        if ($result->settleable) {
            InvoicePaymentReceived::dispatch($invoice);
        }
    }

    /**
     * Skonto als eigener Zuordnungssatz: mindert den Beleg, ohne dass Geld
     * fließt. In Fremdwährung gilt für den Bankbetrag der Kurs der Zahlung,
     * mit der das Skonto in Anspruch genommen wurde.
     */
    private function acceptDiscount(Invoice|IncomingEInvoice $target, BankTransaction $transaction, float $discount, ?int $actorId, ?PaymentAllocation $payment, string $note): void {
        $foreign = $payment?->isForeignCurrency() === true;
        $amount = $foreign && (float) $payment->document_amount !== 0.0
            ? round($discount * (float) $payment->amount / (float) $payment->document_amount, 2)
            : $discount;

        PaymentAllocation::query()->create([
            'organization_id' => $transaction->organization_id,
            'bank_transaction_id' => $transaction->id,
            'allocatable_type' => $target->getMorphClass(),
            'allocatable_id' => $target->id,
            'amount' => (string) $amount,
            'document_amount' => $foreign ? (string) $discount : null,
            'document_currency' => $foreign ? $payment->document_currency : null,
            'exchange_rate' => $foreign ? $payment->exchange_rate : null,
            'kind' => AllocationKind::Skonto,
            'note' => $note,
            'confirmed_by_user_id' => $actorId,
            'confirmed_at' => now(),
        ]);
        $this->recordEvent($transaction, 'skonto_accepted', $actorId, [
            ($target instanceof Invoice ? 'invoice_id' : 'incoming_einvoice_id') => $target->id,
            'amount' => (string) $discount,
        ]);
    }

    /**
     * Eingangsrechnung (MVP-2016): Der Beleg bekommt keinen Zahlstatus — die
     * Zuordnung selbst ist der Nachweis. Fehlt zum vollen Betrag höchstens das
     * Skonto des Lieferanten, wird es als eigener Satz festgehalten.
     */
    private function applyIncomingInvoiceEffect(IncomingEInvoice $invoice, BankTransaction $transaction, ?int $actorId, ?PaymentAllocation $payment): void {
        if ($payment?->kind === AllocationKind::Skonto) {
            return;
        }
        $open = $this->incoming->open($invoice)->toFloat();
        $discount = $this->incoming->discountOn($invoice, $transaction->booking_date)->toFloat();
        if ($open > $this->matching->centTolerance() && $open <= $discount + $this->matching->centTolerance()) {
            $this->acceptDiscount($invoice, $transaction, $open, $actorId, $payment, (string) __('bank.incoming.discount_note'));
        }
    }

    /** Fällt eine Zahlung weg, hat auch das daraus anerkannte Skonto keinen Grund mehr. */
    private function revertIncomingInvoice(IncomingEInvoice $invoice): void {
        if ($this->incoming->open($invoice)->toFloat() > $this->matching->centTolerance()) {
            $this->dropDiscounts($invoice);
        }
    }

    private function dropDiscounts(Invoice|IncomingEInvoice $target): void {
        PaymentAllocation::query()
            ->where('allocatable_type', $target->getMorphClass())
            ->where('allocatable_id', $target->id)
            ->where('kind', AllocationKind::Skonto)
            ->get()
            ->each(static fn (PaymentAllocation $skonto) => $skonto->delete());
    }

    private function applyExpenseEffect(Expense $expense, BankTransaction $transaction): void {
        if ($expense->reimbursed_at !== null) {
            return;
        }
        $expense->reimbursed_at = $transaction->booking_date;
        $expense->reimbursement_reference = $this->transactionReference($transaction);
        $expense->saveQuietly();
    }

    private function revertInvoice(Invoice $invoice): void {
        // Auch Teilzahlungen zurückdrehen: werden alle Zuordnungen entfernt,
        // darf die Rechnung nicht als „teilbezahlt" hängen bleiben
        // (Mahnwesen-relevant).
        // Nur zurücknehmen, wenn nach Wegfall dieser Zuordnung die Deckung fehlt (die Zuordnung ist bereits soft-deleted).
        // MVP-416: beleggenaue Kondition statt Pauschale; die Frist misst sich an der letzten Zahlung, die noch trägt.
        if (! $this->settlement->sync($invoice, null, $this->matching->minAcceptableFor($invoice, $this->lastPaymentDay($invoice)))->lowered()) {
            return; // weiterhin gedeckt oder nie bezahlt — Status bleibt bestehen.
        }

        // Vollaudit 2026-07 (N12): der automatische Skonto-Satz existiert nur
        // wegen der Deckung — fällt sie, wird er mit zurückgenommen (SoftDelete).
        $this->dropDiscounts($invoice);

        InvoicePaymentReverted::dispatch($invoice);
    }

    /** Buchungstag der letzten Bankzahlung auf die Rechnung, die kein Rückläufer zurückgenommen hat. */
    private function lastPaymentDay(Invoice $invoice): ?\Carbon\CarbonInterface {
        $allocations = PaymentAllocation::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('allocatable_type', $invoice->getMorphClass())
            ->where('allocatable_id', $invoice->id)
            ->where('kind', '!=', AllocationKind::Skonto->value)
            ->with('transaction')
            ->get();
        $returned = $allocations
            ->map(static fn (PaymentAllocation $allocation): ?int => preg_match('/^RET#(\d+)\b/', (string) $allocation->note, $match) === 1 ? (int) $match[1] : null)
            ->filter()
            ->all();

        return $allocations
            ->filter(static fn (PaymentAllocation $allocation): bool => (float) $allocation->amount > 0 && ! in_array((int) $allocation->id, $returned, true))
            ->map(static fn (PaymentAllocation $allocation): ?\Carbon\CarbonInterface => $allocation->transaction?->booking_date)
            ->filter()
            ->sort()
            ->last();
    }

    /** Hat ein Rückläufer diese Zuordnung schon zurückgenommen? Marker exakt oder mit Leerzeichen-Grenze (RET#1 trifft nicht RET#10). */
    private function isCompensated(PaymentAllocation $allocation): bool {
        $marker = 'RET#' . $allocation->id;

        return PaymentAllocation::query()
            ->where('organization_id', $allocation->organization_id)
            ->where('kind', AllocationKind::Chargeback)
            ->where('allocatable_type', $allocation->allocatable_type)
            ->where('allocatable_id', $allocation->allocatable_id)
            ->where(static fn ($query) => $query->where('note', $marker)->orWhere('note', 'like', $marker . ' %'))
            ->exists();
    }

    /**
     * Kundenkonto (Feature 098): die aus DIESER Zuordnung entstandene Zahlung
     * zurücknehmen (SoftDelete) und den Saldo neu rechnen. In gesperrten
     * Monaten nicht erlaubt — erst wiedereröffnen, sonst würde der
     * eingefrorene Snapshot stillschweigend falsch.
     */
    private function revertAccount(PaymentAllocation $allocation): void {
        $payment = CustomerAccountPayment::query()
            ->where('payment_allocation_id', $allocation->id)
            ->first();
        if ($payment === null) {
            return;
        }

        $agreement = $payment->agreement()->first();
        if ($agreement !== null) {
            $locked = $agreement->statements()
                ->where('year', $payment->paid_on->year)
                ->where('month', $payment->paid_on->month)
                ->where('locked', true)
                ->exists();
            if ($locked) {
                throw new BankImportException('invalidReturn', (string) __('customer-billing.confirm_reopen_first'), [
                    'allocation_id' => $allocation->id,
                ]);
            }
        }

        $payment->delete();

        if ($agreement !== null) {
            app(CustomerAccountStatementService::class)->recalculateOpen($agreement);
        }
    }

    private function revertExpense(Expense $expense, PaymentAllocation $allocation): void {
        if ($expense->reimbursed_at === null) {
            return;
        }
        $reference = $this->transactionReference($allocation->transaction);
        // Nur zurücknehmen, wenn DIESE Erstattung die Markierung gesetzt hat.
        if ($expense->reimbursement_reference === $reference || $expense->reimbursement_reference === null) {
            $expense->reimbursed_at = null;
            $expense->reimbursement_reference = null;
            $expense->saveQuietly();
        }
    }

    /** Summe der aktiven (nicht soft-deleted) Zuordnungen auf eine Rechnung. */
    /**
     * Bereits auf die Rechnung zugeordneter Zahlbetrag. Öffentlich, weil auch
     * der Girocode ihn braucht (MVP-600): Ein Code über den vollen Betrag auf
     * einer teilweise bezahlten Rechnung lädt zur Doppelzahlung ein.
     */
    public function allocatedSum(Invoice $invoice): float {
        $allocated = (float) PaymentAllocation::query()
            ->where('allocatable_type', MorphMap::alias(Invoice::class))
            ->where('allocatable_id', $invoice->id)
            // Vollaudit 2026-07 (N12): Skonto-Sätze sind Erlösschmälerung,
            // keine Zahlungsdeckung — sonst würde der Auto-Satz die Deckung verfälschen.
            ->where('kind', '!=', AllocationKind::Skonto->value)
            // Gedeckt wird der Beleg in seiner Währung (MVP-2015).
            ->sum(DB::raw(PaymentAllocation::COVERAGE_SQL));

        // MVP-707: Altrechnungen tragen den im Vorsystem bezahlten Betrag
        // unveränderlich im Beleg (Eröffnungs-OP = Rest). Ohne Geldfluss-Satz
        // (Bankumsatz/Kasse/Kundenkonto) ist das die eine Deckungs-Leseseite für
        // Mahnlauf, Girocode und spätere echte Zahlungen.
        $legacyPaid = data_get($invoice->import_metadata, 'paid_amount');
        if (is_string($legacyPaid) || is_numeric($legacyPaid)) {
            $allocated += (float) $legacyPaid;
        }

        // MVP-1067: Online-Zahlungen decken ohne Bankumsatz — die Auszahlung des
        // Anbieters läuft gegen Geldtransit, nicht gegen die Rechnung.
        $allocated += OnlinePayment::settledSumFor($invoice);

        return round($allocated, 2);
    }

    /**
     * Belegbetrag, Belegwährung und Kurs einer Zahlung in anderer Währung; leer bei gleicher Währung.
     *
     * @return array{}|array{document_amount: float, document_currency: CurrencyCode, exchange_rate: string}
     *
     * @throws BankImportException ohne Belegbetrag, wenn auch kein Kurs hinterlegt ist
     */
    private function documentAmount(BankTransaction $transaction, Invoice|Expense|CustomerBillingAgreement|ClubFeeClaim|IncomingEInvoice $target, float $amount, ?float $documentAmount): array {
        $currency = $target->currency ?? CurrencyCode::Euro;
        if ($currency === $transaction->currency) {
            return [];
        }
        $organization = $transaction->organization;
        $documentAmount ??= $organization !== null
            ? $this->converter->toDocument($organization, $amount, $transaction->currency, $currency, $transaction->booking_date)
            : null;
        if ($documentAmount === null || round($documentAmount, 2) <= 0.0 || $amount <= 0.0) {
            throw new BankImportException('documentAmountMissing', (string) __('bank.reconcile.error.document_amount_missing', [
                'currency' => $transaction->currency->value,
                'document' => $currency->value,
            ]), ['target_type' => $target->getMorphClass(), 'target_id' => $target->id]);
        }
        $documentAmount = round($documentAmount, 2);

        return [
            'document_amount' => $documentAmount,
            'document_currency' => $currency,
            'exchange_rate' => Decimal::of((string) $documentAmount, 2)->dividedBy(Decimal::of((string) $amount, 2), 6)->getValue(),
        ];
    }

    /** @param  float  $amount  in Belegwährung */
    private function deriveKind(Invoice|Expense|CustomerBillingAgreement|ClubFeeClaim|IncomingEInvoice $target, float $amount, BankTransaction $transaction): AllocationKind {
        if ($target instanceof Expense) {
            return AllocationKind::Reimbursement;
        }
        if ($target instanceof CustomerBillingAgreement) {
            return AllocationKind::Payment;
        }
        if ($target instanceof ClubFeeClaim) {
            return $this->matching->kindForInvoice($amount, $target->openAmount()->toFloat());
        }
        if ($target instanceof IncomingEInvoice) {
            $open = $this->incoming->open($target)->toFloat();

            return $this->matching->kindForInvoice($amount, $open, $open - $this->incoming->discountOn($target, $transaction->booking_date)->toFloat());
        }

        return $this->matching->kindForInvoice($amount, $target->total?->toFloat() ?? 0.0);
    }

    private function transactionReference(?BankTransaction $transaction): ?string {
        if ($transaction === null) {
            return null;
        }

        return $transaction->end_to_end_id ?? ('TX-' . $transaction->id);
    }

    private function resolveTarget(?int $organizationId, string $type, int $id): Invoice|Expense|CustomerBillingAgreement|ClubFeeClaim|IncomingEInvoice {
        $class = MorphMap::classFor($type);
        if ($class === null) {
            throw new InvalidArgumentException("Unbekannter Zieltyp {$type}.");
        }
        /** @var Invoice|Expense|CustomerBillingAgreement|ClubFeeClaim|IncomingEInvoice|null $target */
        $target = $class::query()->where('organization_id', $organizationId)->find($id);

        if ($target instanceof CustomerBillingAgreement && ! $target->active) {
            $target = null; // inaktives Kundenkonto nie bebuchen
        }
        // Nur eine freigegebene Eingangsrechnung ist eine Verbindlichkeit (MVP-2016).
        if ($target instanceof IncomingEInvoice && ! $this->incoming->isAssignable($target)) {
            $target = null;
        }

        if (! $target instanceof Invoice && ! $target instanceof Expense && ! $target instanceof CustomerBillingAgreement && ! $target instanceof ClubFeeClaim && ! $target instanceof IncomingEInvoice) {
            throw new BankImportException('targetNotFound', (string) __('bank.reconcile.error.target_not_found'), [
                'type' => $type,
                'id' => $id,
            ]);
        }

        return $target;
    }

    /** @param array<string, mixed> $payload */
    private function recordEvent(BankTransaction $transaction, string $event, ?int $actorId, array $payload): void {
        $transaction->record($event, $payload, $actorId);
    }

}
