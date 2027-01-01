<?php
/*
 * Created on   : Fri Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PaymentAdapter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Posting\Adapters;

use App\Enums\Finance\{AllocationKind, PostingAccountRole, PostingSourceKind, SettlementKind};
use App\Models\Accounting\{AccountingAccount, AccountingOpenItem, AccountingPostingRule, AccountingTaxCode};
use App\Models\Finance\{BankTransaction, PaymentAllocation};
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Platform\Organization;
use App\Models\Travel\Expense;
use App\Services\Accounting\{DiscountTaxSplit, ForeignSettlement, ForeignSettlementCalculator, JournalService, OpenItemService};
use App\Services\Accounting\Posting\{PostingInboxService, PostingProposal, PostingProposalLine};
use App\Services\Finance\Datev\DatevBookingConfig;
use App\Support\{Formats, MorphMap, Tz};
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Bestätigte Zahlung → Bank an Forderung bzw. Verbindlichkeit an Bank
 * (Feature 125, MVP-674).
 *
 * Der Adapter **konsumiert** die vorhandene Zuordnung aus dem
 * Zahlungsabgleich ({@see PaymentAllocation}), er baut sie nicht nach. Ein
 * zweiter Matching-Bestand wäre eine zweite Wahrheit über dieselbe Zahlung.
 *
 * Ein Rückläufer erscheint im Bestand als Zuordnung mit **negativem** Betrag
 * (Chargeback). Der Adapter dreht dafür die Seiten — so entsteht die
 * Gegenbewegung, statt dass eine Buchung verschwindet.
 *
 * Lautet der Beleg auf eine fremde Währung (Feature 187), mindert die Zahlung
 * den Posten zum Buchkurs; der Unterschied zum geflossenen Geld steht als
 * Kursgewinn oder Kursverlust in derselben Buchung — eine Zahlung, ein Schlüssel.
 */
class PaymentAdapter extends AbstractPostingAdapter {
    public function kind(): PostingSourceKind {
        return PostingSourceKind::Payment;
    }

    /** @return Collection<int, Model> */
    public function candidates(Organization $organization, CarbonImmutable $from, CarbonImmutable $to): Collection {
        /** @var Collection<int, Model> $allocations */
        $allocations = PaymentAllocation::query()
            ->where('organization_id', $organization->id)
            ->whereNotNull('confirmed_at')
            ->whereHas('transaction', function ($query) use ($from, $to): void {
                $query->whereDate('booking_date', '>=', $from->toDateString())
                    ->whereDate('booking_date', '<=', $to->toDateString());
            })
            ->with(['transaction', 'allocatable'])
            ->orderBy('id')
            ->get();

        return $allocations;
    }

    /**
     * Liegt der Umsatz schon auf einem Klärungskonto, kommt das Geld der Zuordnung
     * von dort — von der Bank gebucht stünde es zweimal auf dem Bankkonto.
     *
     * @return array{account: ?AccountingAccount, blocker: ?string}|null
     */
    private function parkedOn(Organization $organization, BankTransaction $transaction): ?array {
        $entry = app(JournalService::class)->activeEntryForSource($organization, app(PostingInboxService::class)->clearingKey($transaction));
        if ($entry === null) {
            return null;
        }
        if (! $entry->status->isPosted()) {
            return ['account' => null, 'blocker' => (string) __('accounting.inbox.blocker.clearing_unposted')];
        }
        $entry->loadMissing('lines.account');
        $account = $entry->lines->map(static fn ($line): ?AccountingAccount => $line->account)
            ->first(static fn (?AccountingAccount $account): bool => $account?->is_clearing === true);

        return $account instanceof AccountingAccount ? ['account' => $account, 'blocker' => null] : null;
    }

    public function proposalFor(Organization $organization, Model $source): PostingProposal {
        assert($source instanceof PaymentAllocation);

        $transaction = $source->transaction;
        $bookedOn = CarbonImmutable::parse(
            $transaction instanceof BankTransaction ? $transaction->booking_date : Tz::today($organization),
        )->startOfDay();
        $blockers = [];
        $lines = [];
        $ruleVersions = [];

        // Die Währung führt der Bankumsatz. Ohne belegbare Umrechnung nach
        // BMF-Monatskursen (§ 16 Abs. 6 UStG) wäre eine Fremdwährungszahlung
        // eine Buchung, die einen CHF-Betrag als Euro ausgibt.
        $foreign = $transaction instanceof BankTransaction
            ? $this->foreignCurrencyBlocker($organization, $transaction->currency)
            : null;
        if ($foreign !== null) {
            $blockers[] = $foreign;
        }

        // `amount` ist decimal:2 — Vorzeichen und Betrag ohne Float-Umweg.
        $amount = NumberHelper::normalizeDecimalString((string) $source->amount);
        $isRefund = NumberHelper::isNegativePrecise($amount);
        $absolute = NumberHelper::roundPrecise(NumberHelper::absPrecise($amount), 2);

        if (NumberHelper::isZeroPrecise($absolute)) {
            $blockers[] = (string) __('accounting.inbox.blocker.no_amount');
        }

        $target = $source->allocatable;
        [$counterRole, $targetIsReceivable] = match (true) {
            $target instanceof Invoice => [PostingAccountRole::Receivable, true],
            $target instanceof Expense => [PostingAccountRole::EmployeePayable, false],
            $target instanceof IncomingEInvoice => [PostingAccountRole::Payable, false],
            default => [null, true],
        };

        if ($counterRole === null) {
            $blockers[] = (string) __('accounting.inbox.blocker.unsupported_target');
        }

        // Skonto ist keine Zahlung: Er mindert die Forderung ohne Geldfluss
        // und braucht deshalb ein eigenes Konto.
        $isDiscount = $source->kind === AllocationKind::Skonto;
        $moneyRole = $isDiscount ? PostingAccountRole::Discount : PostingAccountRole::Bank;

        // Ohne gebuchten Beleg bliebe dessen Posten offen und das Skonto ohne Steuerbezug.
        $payable = $target instanceof IncomingEInvoice ? app(ForeignSettlementCalculator::class)->openItem($organization, $target) : null;
        if ($target instanceof IncomingEInvoice && $payable === null && $this->isBookable($organization, $target, $target->issue_date)) {
            $blockers[] = (string) __('accounting.inbox.blocker.document_not_posted', ['number' => (string) $target->invoice_number]);
        }
        // Dasselbe auf der Ausgangsseite und bei Auslagen: Der später gebuchte Beleg fände seine Zahlung nicht mehr.
        // Gefragt ist die Buchung, nicht der Posten — eine Korrekturrechnung führt keinen eigenen.
        if (($target instanceof Invoice || $target instanceof Expense)
            && $this->isBookable($organization, $target, $target instanceof Invoice ? $target->issued_on : $target->date)
            && app(JournalService::class)->activeEntryForSource(
                $organization,
                ($target instanceof Invoice ? PostingSourceKind::SalesInvoice : PostingSourceKind::Expense)->keyPrefix() . ':' . $target->getKey(),
            )?->status->isPosted() !== true) {
            $blockers[] = (string) __($target instanceof Invoice ? 'accounting.inbox.blocker.receivable_not_posted' : 'accounting.inbox.blocker.expense_not_posted', ['number' => $this->targetLabel($target)]);
        }

        // Kursdifferenz nur gegen Geld in Buchwährung; ein Fremdwährungsumsatz ist oben schon gesperrt.
        $exchange = $foreign === null ? app(ForeignSettlementCalculator::class)->forPayment($organization, $source, $this->baseCurrency($organization)) : null;
        if ($exchange?->blocker !== null) {
            $blockers[] = $exchange->blocker;
            $exchange = null;
        }
        // Buchwert, der den Posten mindert; ohne Fremdwährung der Zahlbetrag selbst.
        $booked = $exchange->bookAmount ?? $absolute;
        $money = $isDiscount ? $booked : $absolute;

        // Geld auf einen ausgebuchten Posten lässt die Steuer im Monat der Zahlung wieder aufleben
        // (§ 17 Abs. 2 Nr. 1 Satz 2 UStG, MVP-2030): erst die Ausbuchung zu diesem Tag stornieren.
        if (! $isRefund && ($target instanceof Invoice || $target instanceof IncomingEInvoice || $target instanceof Expense)) {
            $item = $payable ?? app(ForeignSettlementCalculator::class)->openItem($organization, $target);
            if ($item instanceof AccountingOpenItem
                && NumberHelper::comparePrecise($booked, $item->open_amount?->getAmount() ?? '0.00', 2) > 0
                && app(OpenItemService::class)->writtenOff($item)->isPositive()) {
                $blockers[] = (string) __('accounting.inbox.blocker.written_off', [
                    'number' => (string) ($item->document_reference ?? $this->targetLabel($target)),
                    'date' => $bookedOn->format(Formats::date()),
                ]);
            }
        }

        // Erhaltenes Skonto hat sein Konto in den Einstellungen; die Regel nennt das gewährte.
        $receivedDiscount = $isDiscount && $target instanceof IncomingEInvoice;
        $moneyRule = $receivedDiscount ? null : $this->rule($organization, $moneyRole, [], $bookedOn);
        if ($moneyRule === null && ! $receivedDiscount) {
            $blockers[] = $this->missingRuleBlocker($moneyRole);
        }

        $counterRule = $counterRole !== null ? $this->rule($organization, $counterRole, [], $bookedOn) : null;
        if ($counterRole !== null && $counterRule === null && $payable === null) {
            $blockers[] = $this->missingRuleBlocker($counterRole);
        }

        $purpose = $transaction instanceof BankTransaction ? (string) $transaction->purpose : '';

        if (($moneyRule !== null || $receivedDiscount) && $counterRole !== null && ($counterRule !== null || $payable !== null)) {
            // Geldseite: Eingang beim Kunden ist Soll auf der Bank, eine
            // Erstattung an Mitarbeitende ist Haben — der Rückläufer dreht beides.
            $moneyOnDebit = $targetIsReceivable !== $isRefund;

            [$counterDebit, $counterCredit] = $moneyOnDebit ? ['0.00', $booked] : [$booked, '0.00'];
            // Die Verbindlichkeit zahlt das Konto, auf dem ihr Posten steht — auch wenn die Regel inzwischen ein anderes nennt.
            $counterLine = $payable?->account instanceof AccountingAccount
                ? $this->accountLine($counterRole, $payable->account, $counterDebit, $counterCredit, $purpose)
                : ($counterRule !== null ? $this->line(
                    $counterRole,
                    $counterRule,
                    $counterDebit,
                    $counterCredit,
                    $purpose,
                    $target instanceof IncomingEInvoice ? null : MorphMap::alias($target instanceof Invoice ? \App\Models\Customer\Customer::class : \App\Models\Platform\User::class),
                    $target instanceof Invoice ? $target->customer_id : ($target instanceof Expense ? $target->user_id : null),
                    taxCode: $this->taxCodeOn($counterRule, $bookedOn, $blockers),
                ) : null);

            // Skonto mindert auch die Steuer (§ 17 UStG) — dieselbe Teilung wie beim Ausgleich von Hand.
            $discountLines = match (true) {
                ! $isDiscount || $isRefund => [],
                $target instanceof Invoice => $this->discountLines($organization, $target, $money, $moneyRule, $bookedOn, $purpose),
                $payable instanceof AccountingOpenItem => $this->receivedDiscountLines($organization, $payable, $money, $purpose, $blockers),
                default => [],
            };

            // Die Skontozeilen tragen das Kennzeichen der Rechnung; das der Regel zählt nur ohne sie.
            $moneyLines = $discountLines !== [] || $moneyRule === null ? $discountLines : [$this->line(
                $moneyRole,
                $moneyRule,
                $moneyOnDebit ? $money : '0.00',
                $moneyOnDebit ? '0.00' : $money,
                $purpose,
                taxCode: $this->taxCodeOn($moneyRule, $bookedOn, $blockers),
            )];
            // Das Bankkonto führt sein eigenes Sachkonto; die Regel „Bank“ gilt für Konten ohne Angabe.
            if (! $isDiscount && $transaction instanceof BankTransaction) {
                $ledger = $this->parkedOn($organization, $transaction) ?? $this->rules->bankLedger($organization, $transaction, $bookedOn);
                if ($ledger['account'] instanceof AccountingAccount) {
                    $moneyLines = array_map(static fn (?PostingProposalLine $line): ?PostingProposalLine => $line?->withAccount($ledger['account']), $moneyLines);
                } else {
                    $blockers[] = (string) $ledger['blocker'];
                }
            }
            $exchangeLine = $exchange !== null ? $this->exchangeLine($organization, $exchange, $isRefund, $bookedOn, $blockers, $ruleVersions) : null;

            foreach ([...$moneyLines, $counterLine, $exchangeLine] as $line) {
                if ($line instanceof PostingProposalLine) {
                    $lines[] = $line;
                }
            }
            if ($moneyRule !== null) {
                $ruleVersions[] = $moneyRule->versionTag();
            }
            if ($counterRule !== null) {
                $ruleVersions[] = $counterRule->versionTag();
            }
        }

        return new PostingProposal(
            kind: $this->kind(),
            source: $source,
            sourceKey: $this->sourceKey($source),
            bookedOn: $bookedOn,
            memo: (string) __('accounting.inbox.memo.payment', [
                'kind' => $source->kind->label(),
                'target' => $this->targetLabel($target),
            ]),
            lines: $lines,
            blockers: array_values(array_unique($blockers)),
            documentOn: $bookedOn,
            documentReference: match (true) {
                $target instanceof Invoice => (string) $target->number,
                $target instanceof IncomingEInvoice => StringHelper::trimToNull((string) $target->invoice_number),
                default => null,
            },
            ruleVersion: implode(',', array_unique($ruleVersions)) ?: null,
            title: $this->targetLabel($target),
            extra: $this->settlementContext($source) + ($exchange !== null ? [ForeignSettlement::SNAPSHOT_KEY => $exchange->toSnapshot()] : []),
            followsOpenItem: $exchange !== null,
        );
    }

    /**
     * Kursgewinn im Haben, Kursverlust im Soll (MVP-2018). Die Regel nennt das
     * Konto; ohne Regel gilt das eingestellte DATEV-Konto im Kontenplan. Ein
     * Rückläufer nimmt die Differenz auf ihrem ursprünglichen Konto zurück.
     *
     * @param  list<string>  $blockers
     * @param  list<string>  $ruleVersions
     */
    private function exchangeLine(Organization $organization, ForeignSettlement $exchange, bool $isRefund, CarbonImmutable $on, array &$blockers, array &$ruleVersions): ?PostingProposalLine {
        if (! $exchange->isGain() && ! $exchange->isLoss()) {
            return null;
        }
        $gain = $exchange->isGain() !== $isRefund;
        $role = $gain ? PostingAccountRole::ExchangeGain : PostingAccountRole::ExchangeLoss;
        $debit = $exchange->isLoss() ? NumberHelper::absPrecise($exchange->difference) : '0.00';
        $credit = $exchange->isGain() ? $exchange->difference : '0.00';
        $memo = (string) __('accounting.inbox.memo.exchange_difference', [
            'amount' => NumberHelper::toGermanFormat($exchange->documentAmount, 2) . ' ' . $exchange->currency->value,
        ]);

        $rule = $this->rule($organization, $role, [], $on);
        if ($rule !== null) {
            $ruleVersions[] = $rule->versionTag();

            return $this->line($role, $rule, $debit, $credit, $memo);
        }

        $config = DatevBookingConfig::forOrganization($organization);
        $number = $gain ? $config->exchangeGainAccount : $config->exchangeLossAccount;
        $account = AccountingAccount::query()->where('organization_id', $organization->id)->where('number', $number)->active()->first();
        if (! $account instanceof AccountingAccount) {
            $blockers[] = (string) __('accounting.open_items.error.counter_account_missing', ['kind' => $role->label(), 'account' => $number]);

            return null;
        }

        return $this->accountLine($role, $account, $debit, $credit, $memo);
    }

    /**
     * Erhaltenes Skonto an einer Eingangsrechnung: dieselben Konten und dieselbe
     * Steuerteilung wie beim Ausgleich des Postens von Hand.
     *
     * @param  numeric-string  $amount
     * @param  list<string>  $blockers
     * @return list<PostingProposalLine>
     */
    private function receivedDiscountLines(Organization $organization, AccountingOpenItem $item, string $amount, string $memo, array &$blockers): array {
        $openItems = app(OpenItemService::class);
        $account = $openItems->counterAccount($organization, SettlementKind::Discount, $item->direction);
        if (! $account instanceof AccountingAccount) {
            $blockers[] = $openItems->missingCounterAccountMessage($organization, SettlementKind::Discount, $item->direction);

            return [];
        }
        $rows = $openItems->discountLines($organization, $item, $account, $amount);
        $accounts = AccountingAccount::query()->whereIn('id', array_column($rows, 'accounting_account_id'))->get()->keyBy('id');

        $lines = [];
        foreach ($rows as $row) {
            $rowAccount = $accounts->get((int) $row['accounting_account_id']);
            if ($rowAccount instanceof AccountingAccount) {
                $isTax = isset($row['memo']);
                $side = static fn (string $key): string => NumberHelper::normalizeDecimalString((string) ($row[$key] ?? '0.00'));
                $lines[] = $this->accountLine($isTax ? PostingAccountRole::TaxInput : PostingAccountRole::Discount, $rowAccount, $side('debit'), $side('credit'), $isTax ? (string) $row['memo'] : $memo)
                    ->withTax(isset($row['accounting_tax_code_id']) ? (int) $row['accounting_tax_code_id'] : null, isset($row['tax_amount']) ? $side('tax_amount') : null);
            }
        }

        return $lines;
    }

    /**
     * Skontozeilen mit Steuerberichtigung: je Steuerkennzeichen der Nettobetrag
     * auf dem Skontokonto der Regel (mit `tax_rate` im Kontext, damit eine Regel
     * je Satz greift) und die Steuer auf dem Steuerkonto. Leer, wenn die
     * Rechnung keinen offenen Posten mit Steuerbezug hat — dann bleibt es bei
     * der einen Skontozeile.
     *
     * @param  numeric-string  $amount
     * @return list<PostingProposalLine>
     */
    private function discountLines(Organization $organization, Invoice $invoice, string $amount, AccountingPostingRule $fallback, CarbonImmutable $on, string $memo): array {
        $item = AccountingOpenItem::query()
            ->where('organization_id', $organization->id)
            ->where('source_type', $invoice->getMorphClass())
            ->where('source_id', $invoice->getKey())
            ->orderByDesc('id')
            ->first();
        if (! $item instanceof AccountingOpenItem) {
            return [];
        }

        $lines = [];
        foreach (app(DiscountTaxSplit::class)->split($item, $amount) as $part) {
            $code = $part['tax_code'];
            $taxed = $code instanceof AccountingTaxCode && ! $part['tax']->isZero();
            $rule = $taxed
                ? ($this->rule($organization, PostingAccountRole::Discount, ['tax_rate' => (string) $code->rate], $on) ?? $fallback)
                : $fallback;

            $lines[] = $this->line(PostingAccountRole::Discount, $rule, $part['net']->getAmount(), '0.00', $memo)
                ?->withTax($taxed ? $code->id : null, $taxed ? $part['tax']->negated()->getAmount() : null);
            if ($taxed && $code->taxAccount instanceof AccountingAccount) {
                $lines[] = new PostingProposalLine(PostingAccountRole::TaxOutput, $code->taxAccount, $part['tax']->getAmount(), '0.00', memo: $code->code);
            }
        }

        return array_values(array_filter($lines));
    }

    /**
     * Zusatzangaben für den OPOS-Ausgleich: Welcher Beleg wird ausgeglichen,
     * mit welcher Art — und aus welcher Zuordnung stammt das.
     *
     * @return array<string, mixed>
     */
    public function settlementContext(PaymentAllocation $allocation): array {
        $target = $allocation->allocatable;
        if (! $target instanceof Model) {
            return [];
        }

        return [
            'settles_source_type' => $target->getMorphClass(),
            'settles_source_id' => $target->getKey(),
            'settlement_kind' => $this->settlementKind($allocation)->value,
            'payment_allocation_id' => $allocation->id,
        ];
    }

    private function settlementKind(PaymentAllocation $allocation): SettlementKind {
        if (NumberHelper::isNegativePrecise(NumberHelper::normalizeDecimalString((string) $allocation->amount))) {
            return SettlementKind::Reversal;
        }

        return match ($allocation->kind) {
            AllocationKind::Skonto => SettlementKind::Discount,
            AllocationKind::Overpayment => SettlementKind::Overpayment,
            AllocationKind::Chargeback => SettlementKind::Reversal,
            default => SettlementKind::Payment,
        };
    }

    private function targetLabel(mixed $target): string {
        return match (true) {
            $target instanceof Invoice => (string) $target->number,
            $target instanceof Expense => (string) $target->description,
            $target instanceof IncomingEInvoice => (string) ($target->invoice_number ?? $target->seller_name ?? '—'),
            default => '—',
        };
    }
}
