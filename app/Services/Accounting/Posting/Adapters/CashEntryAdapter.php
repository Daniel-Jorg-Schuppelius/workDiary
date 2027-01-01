<?php
/*
 * Created on   : Fri Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CashEntryAdapter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Posting\Adapters;

use App\Enums\Finance\{OpenItemDirection, PostingAccountRole, PostingSourceKind, SettlementKind, TaxCodeDirection};
use App\Models\Accounting\{AccountingAccount, AccountingOpenItem, AccountingTaxCode, AccountingTransfer};
use App\Models\Finance\{CashEntry, CashRegister};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\Organization;
use App\Services\Accounting\InternalTransferService;
use App\Services\Accounting\Posting\{PostingProposal, PostingProposalLine};
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Kassenbucheintrag → Kasse an Gegenkonto (Einnahme) bzw. Gegenkonto an Kasse
 * (Ausgabe), Feature 125, MVP-673.
 *
 * Das Gegenkonto hängt an der Kasse und der Richtung; ohne passende Regel
 * bleibt der Eintrag blockiert. Ein Klärungskonto wird hier bewusst nicht
 * automatisch gezogen — die Kasse ist der Ort, an dem geraten am teuersten ist.
 */
class CashEntryAdapter extends AbstractPostingAdapter {
    public function kind(): PostingSourceKind {
        return PostingSourceKind::CashEntry;
    }

    /** @return Collection<int, Model> */
    public function candidates(Organization $organization, CarbonImmutable $from, CarbonImmutable $to): Collection {
        /** @var Collection<int, Model> $entries */
        $entries = CashEntry::query()
            ->where('organization_id', $organization->id)
            ->whereDate('booked_on', '>=', $from->toDateString())
            ->whereDate('booked_on', '<=', $to->toDateString())
            ->with('register')
            ->orderBy('booked_on')
            ->get();

        return $entries;
    }

    public function proposalFor(Organization $organization, Model $source): PostingProposal {
        assert($source instanceof CashEntry);

        $bookedOn = CarbonImmutable::parse($source->booked_on)->startOfDay();
        $blockers = [];
        $lines = [];
        $ruleVersions = [];
        $extra = [];

        // Die Währung führt die Kasse, nicht der einzelne Eintrag.
        $foreign = $this->foreignCurrencyBlocker($organization, $source->register?->currency);
        if ($foreign !== null) {
            $blockers[] = $foreign;
        }

        if ($this->alreadyHandedOver($source)) {
            $blockers[] = (string) __('accounting.inbox.blocker.handed_over');
        }

        $amount = $source->amount?->getAmount() ?? '0.00';
        if (NumberHelper::isZeroPrecise($amount)) {
            $blockers[] = (string) __('accounting.inbox.blocker.no_amount');
        }

        // Ein Storno spiegelt seinen Ursprungsbeleg: dieselben Konten, Gegenseite.
        $origin = $source->reversal_of_id !== null ? ($source->reversalOf ?? $source) : $source;
        $reversal = ! $origin->is($source);
        $isIncome = $origin->direction === CashEntry::DIRECTION_IN;
        $memo = (string) $source->purpose;
        $context = [
            'cash_register_id' => (string) $source->cash_register_id,
            'direction' => (string) $origin->direction,
        ];

        $cashRule = $this->rule($organization, PostingAccountRole::Cash, $context, $bookedOn)
            ?? $this->rule($organization, PostingAccountRole::Cash, ['cash_register_id' => (string) $source->cash_register_id], $bookedOn)
            ?? $this->rule($organization, PostingAccountRole::Cash, [], $bookedOn);
        if ($cashRule === null) {
            $blockers[] = $this->missingRuleBlocker(PostingAccountRole::Cash, $context);
        } else {
            $cashIn = $source->direction === CashEntry::DIRECTION_IN;
            $line = $this->line(
                PostingAccountRole::Cash,
                $cashRule,
                $cashIn ? $amount : '0.00',
                $cashIn ? '0.00' : $amount,
                $memo,
                taxCode: $this->taxCodeOn($cashRule, $bookedOn, $blockers),
            );
            if ($line instanceof PostingProposalLine) {
                $lines[] = $line;
                $ruleVersions[] = $cashRule->versionTag();
            }
        }

        $invoice = $isIncome && $origin->invoice_id !== null ? $origin->invoice : null;
        $transfer = $reversal ? app(InternalTransferService::class)->existingFor($organization, $origin, null) : null;

        if ($invoice instanceof Invoice) {
            // Barzahlung einer Rechnung: Der Erlös steht schon in der Rechnungsbuchung.
            $account = $this->receivableAccount($organization, $invoice, $bookedOn);
            if (! $account instanceof AccountingAccount) {
                $blockers[] = (string) __('accounting.inbox.blocker.receivable_not_posted', ['number' => (string) $invoice->number]);
            } else {
                $lines[] = $this->accountLine(PostingAccountRole::Receivable, $account, '0.00', self::signed($amount, $reversal), $memo);
                $extra = [
                    'settles_source_type' => MorphMap::alias(Invoice::class),
                    'settles_source_id' => (int) $invoice->id,
                    'settlement_kind' => ($reversal ? SettlementKind::Reversal : SettlementKind::Payment)->value,
                ];
            }
        } elseif ($transfer instanceof AccountingTransfer) {
            // Der Ursprungsbeleg lief über eine interne Umbuchung: Das Storno führt das Geld auf ihr anderes Konto zurück.
            $other = $isIncome ? $transfer->fromAccount : $transfer->toAccount;
            if ($other instanceof AccountingAccount) {
                $lines[] = $this->accountLine(PostingAccountRole::Bank, $other, $isIncome ? '0.00' : self::signed($amount, $reversal), $isIncome ? self::signed($amount, $reversal) : '0.00', $memo);
            }
        } else {
            array_push($lines, ...$this->counterLines($organization, $origin, $amount, $reversal, $context, $bookedOn, $memo, $blockers, $ruleVersions));
        }

        return new PostingProposal(
            kind: $this->kind(),
            source: $source,
            sourceKey: $this->sourceKey($source),
            bookedOn: $bookedOn,
            memo: (string) __('accounting.inbox.memo.cash_entry', [
                'purpose' => $memo,
                'register' => (string) ($source->register instanceof CashRegister ? $source->register->name : '—'),
            ]),
            lines: $lines,
            blockers: array_values(array_unique($blockers)),
            documentOn: $bookedOn,
            documentReference: 'KB-' . $source->seq_no,
            ruleVersion: implode(',', array_unique($ruleVersions)) ?: null,
            title: $memo,
            extra: $extra,
        );
    }

    /**
     * @param  numeric-string  $value
     * @return numeric-string
     */
    private static function signed(string $value, bool $reversal): string {
        return $reversal ? NumberHelper::negatePrecise($value) : $value;
    }

    /**
     * Gegenseite eines Barumsatzes: bei Einnahme Erlös, bei Ausgabe Aufwand. Der
     * Kassenbetrag ist brutto — mit Steuersatz stehen Netto und Steuer getrennt.
     *
     * @param  numeric-string  $amount
     * @param  bool  $reversal  Storno: dieselben Konten mit umgekehrtem Vorzeichen
     * @param  array<string, string>  $context
     * @param  list<string>  $blockers
     * @param  list<string>  $ruleVersions
     * @return list<PostingProposalLine>
     */
    private function counterLines(Organization $organization, CashEntry $origin, string $amount, bool $reversal, array $context, CarbonImmutable $on, string $memo, array &$blockers, array &$ruleVersions): array {
        $isIncome = $origin->direction === CashEntry::DIRECTION_IN;
        $rate = $origin->tax_rate?->isPositive() === true ? NumberHelper::roundPrecise($origin->tax_rate->getNumericValue(), 2) : null;
        $net = $amount;
        $tax = '0.00';
        $code = null;

        if ($rate !== null) {
            $code = $this->codeFor($organization, $isIncome ? TaxCodeDirection::Output : TaxCodeDirection::Input, $rate, $on);
            if (! $code?->taxAccount instanceof AccountingAccount) {
                $blockers[] = (string) __($isIncome ? 'accounting.inbox.blocker.missing_output_tax_code' : 'accounting.inbox.blocker.missing_input_tax_code', ['rate' => $rate]);

                return [];
            }
            $net = Decimal::of($amount, 2)->times(Decimal::of('100', 0))->dividedBy(Decimal::of('100', 0)->plus(Decimal::of($rate, 2)), 2)->getValue();
            $tax = NumberHelper::subtractPrecise($amount, $net, 2);
        }

        $role = $isIncome ? PostingAccountRole::Revenue : PostingAccountRole::Expense;
        $rule = $this->rule($organization, $role, $context + ($rate !== null ? ['tax_rate' => $rate] : []), $on)
            ?? $this->rule($organization, $role, [], $on);
        if ($rule === null) {
            $blockers[] = $this->missingRuleBlocker($role, $context);

            return [];
        }

        $lines = [];
        $lineCode = $code instanceof AccountingTaxCode ? $code : $this->taxCodeOn($rule, $on, $blockers);
        $line = $this->line($role, $rule, $isIncome ? '0.00' : self::signed($net, $reversal), $isIncome ? self::signed($net, $reversal) : '0.00', $memo)
            ?->withTax($lineCode?->id, $code instanceof AccountingTaxCode ? self::signed($tax, $reversal) : null);
        if ($line instanceof PostingProposalLine) {
            $lines[] = $line;
            $ruleVersions[] = $rule->versionTag();
        }
        if ($code?->taxAccount instanceof AccountingAccount) {
            $lines[] = $this->accountLine(
                $isIncome ? PostingAccountRole::TaxOutput : PostingAccountRole::TaxInput,
                $code->taxAccount,
                $isIncome ? '0.00' : self::signed($tax, $reversal),
                $isIncome ? self::signed($tax, $reversal) : '0.00',
                $memo,
                'taxcode:' . $code->id,
            );
        }

        return $lines;
    }

    /**
     * Konto, auf dem die Forderung der Rechnung steht: das ihres offenen Postens.
     * Eine Rechnung, die hier nicht gebucht wird (übergeben, vor dem
     * Buchhaltungsstart), nimmt das Forderungskonto der Zahlungen.
     */
    private function receivableAccount(Organization $organization, Invoice $invoice, CarbonImmutable $on): ?AccountingAccount {
        $item = AccountingOpenItem::query()
            ->where('organization_id', $organization->id)
            ->where('direction', OpenItemDirection::Receivable->value)
            ->where('source_type', MorphMap::alias(Invoice::class))
            ->where('source_id', $invoice->id)
            ->with('account')
            ->orderByDesc('id')
            ->first();
        if ($item?->account instanceof AccountingAccount) {
            return $item->account;
        }

        return $this->isBookable($organization, $invoice, $invoice->issued_on)
            ? null
            : $this->rules->resolve($organization, PostingSourceKind::Payment, PostingAccountRole::Receivable, [], $on)?->account;
    }
}
