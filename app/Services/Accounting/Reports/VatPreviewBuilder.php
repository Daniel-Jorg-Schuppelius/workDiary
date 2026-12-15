<?php
/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : VatPreviewBuilder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Enums\Finance\{AccountType, OpenItemDirection, PostingAccountRole, SettlementKind, TaxCodeDirection};
use App\Models\Accounting\{AccountingAccount, AccountingEntry, AccountingOpenItem, AccountingPostingRule, AccountingTaxCode};
use App\Models\Platform\Organization;
use App\Services\Accounting\TaxationMethodResolver;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Money;

/**
 * Umsatzsteuer-Vorschau: Bemessungsgrundlagen und Steuer je Steuerkonto
 * (Feature 125, MVP-676).
 *
 * Eine **prüfbare Vorschau**, keine Erklärung — sie kennzeichnet Methode,
 * Zeitraum und ungeklärte Fälle.
 */
class VatPreviewBuilder extends AbstractAccountingReportBuilder {
    public function __construct(private readonly TaxationMethodResolver $taxation) {}

    /**
     * @return array{rows: list<array<string, mixed>>, method: \App\Enums\Finance\TaxationMethod, output: numeric-string, input: numeric-string, payable: numeric-string, unclear: list<string>}
     */
    public function build(Organization $organization, CarbonImmutable $from, CarbonImmutable $to): array {
        $method = $this->taxation->at($organization, $to);
        $rows = [];
        $output = '0.00';
        $input = '0.00';

        // Steuerkonten sind die, die als solche BENANNT sind: über ein
        // Steuerkennzeichen oder eine Buchungsregel mit Steuerrolle. Aus der
        // Kontoart allein ließe sich das nicht ableiten — nicht jedes
        // Passivkonto ist Umsatzsteuer.
        $codes = AccountingTaxCode::query()->where('organization_id', $organization->id)->get(['tax_account_id', 'input_tax_account_id', 'direction']);
        // Die Steuer nach § 13b und auf den innergemeinschaftlichen Erwerb entsteht mit der Rechnung, auch bei Ist-Versteuerung (MVP-1621).
        $selfAssessedAccountIds = $codes->where('direction', TaxCodeDirection::SelfAssessed)->pluck('tax_account_id')->filter()->map(intval(...))->all();
        $taxAccountIds = $codes->pluck('tax_account_id')
            ->merge($codes->pluck('input_tax_account_id'))
            ->filter()
            ->merge(AccountingPostingRule::query()
                ->where('organization_id', $organization->id)
                ->whereIn('role', [PostingAccountRole::TaxOutput->value, PostingAccountRole::TaxInput->value])
                ->pluck('accounting_account_id'))
            ->unique()
            ->all();

        $accounts = AccountingAccount::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $taxAccountIds)
            ->orderBy('number')
            ->get();

        $sums = $this->sumsByAccount($organization, $from, $to);

        // Ist-Versteuerung (§ 20 UStG): Die Umsatzsteuer entsteht erst mit der
        // Vereinnahmung — also zählen die Zahlungen, nicht die Belegbuchung.
        // Die Vorsteuer bleibt davon unberührt und kommt weiter aus den
        // Buchungen.
        ['tax' => $collected, 'unclear' => $unclear] = $method->followsPayments()
            ? $this->collectedOutputTax($organization, $from, $to)
            : ['tax' => [], 'unclear' => []];

        foreach ($accounts as $account) {
            $debit = $sums[$account->id]['debit'] ?? '0.00';
            $credit = $sums[$account->id]['credit'] ?? '0.00';

            // Umsatzsteuer steht im Haben eines Passivkontos, Vorsteuer im Soll
            // eines Aktivkontos — die Kontoart entscheidet, nicht die Nummer.
            $isOutput = $account->type === AccountType::Liability;

            if ($isOutput && $method->followsPayments() && ! in_array((int) $account->id, $selfAssessedAccountIds, true)) {
                $amount = $collected[$account->id] ?? '0.00';
                if (NumberHelper::isZeroPrecise($amount)) {
                    continue;
                }
            } else {
                if (NumberHelper::isZeroPrecise($debit) && NumberHelper::isZeroPrecise($credit)) {
                    continue;
                }

                $amount = $isOutput ? NumberHelper::subtractPrecise($credit, $debit, 2) : NumberHelper::subtractPrecise($debit, $credit, 2);
            }

            $rows[] = [
                'account' => $account,
                'direction' => $isOutput ? 'output' : 'input',
                'amount' => $amount,
            ];

            $isOutput
                ? $output = NumberHelper::addPrecise($output, $amount, 2)
                : $input = NumberHelper::addPrecise($input, $amount, 2);
        }

        return [
            'rows' => $rows,
            'method' => $method,
            'output' => $output,
            'input' => $input,
            'payable' => NumberHelper::subtractPrecise($output, $input, 2),
            'unclear' => $unclear,
        ];
    }

    /**
     * Vereinnahmte Umsatzsteuer je Steuerkonto (Ist-Versteuerung).
     *
     * Der Steueranteil einer Zahlung ist **anteilig**: Eine Teilzahlung trägt
     * nicht den vollen Steuerbetrag des Belegs. Gerechnet wird je Steuerzeile
     * der Ursprungsbuchung mit dem Verhältnis Ausgleich zu Ursprungsbetrag —
     * eine Rundung auf der Summe würde bei mehreren Steuersätzen abweichen.
     *
     * Dazu kommt die Steuer, die in der Geldbuchung selbst steht: Einnahmen ohne
     * offenen Posten (Barverkauf, Anzahlung) und die Minderung durch ein Skonto
     * oder eine Gutschrift in der ausgleichenden Buchung.
     *
     * @return array{tax: array<int, numeric-string>, unclear: list<string>} Kontoschlüssel → vereinnahmte Steuer
     */
    private function collectedOutputTax(Organization $organization, CarbonImmutable $from, CarbonImmutable $to): array {
        $collected = [];
        $settlements = $this->settlementsInPeriod($organization, $from, $to);
        $cashEntries = $this->cashEffectiveEntries($organization, $from, $to, $settlements);

        foreach ($cashEntries as $entry) {
            foreach ($entry->lines as $line) {
                if ($line->account?->type === AccountType::Liability) {
                    $collected[$line->account->id] = NumberHelper::subtractPrecise($collected[$line->account->id] ?? '0.00', $line->signedAmount()->getAmount(), 2);
                }
            }
        }

        foreach ($settlements as $settlement) {
            $item = $settlement->openItem;
            $entry = $item?->entry;
            // Vereinnahmt wird nur über Forderungen; eine Verbindlichkeit trägt keine eigene Umsatzsteuer.
            if (! $item instanceof AccountingOpenItem || $entry === null || $entry->isOpeningBalance() || $item->direction !== OpenItemDirection::Receivable) {
                continue;
            }

            $original = $item->original_amount;
            if ($original === null || $original->isZero()) {
                continue;
            }

            // Eine Rückbuchung nimmt die vereinnahmte Steuer wieder heraus.
            $this->collectDocument($collected, $entry, $settlement->amount ?? Money::zero($item->currency), $original, $settlement->kind === SettlementKind::Reversal);
        }

        ['documents' => $documents, 'unknown' => $withoutDocument] = $this->paymentsWithoutItem($cashEntries, $settlements, AccountType::Asset);
        foreach ($documents as $document) {
            $this->collectDocument($collected, $document['entry'], $document['part'], $document['whole'], $document['reversal']);
        }

        return ['tax' => $collected, 'unclear' => [
            ...($withoutDocument === [] ? [] : [$this->paymentsWithoutDocumentMessage($withoutDocument)]),
            ...$this->openClearingMessages($organization, $to),
        ]];
    }

    /**
     * Steuerzeilen eines Belegs im Verhältnis der Zahlung.
     *
     * @param  array<int, numeric-string>  $collected
     */
    private function collectDocument(array &$collected, AccountingEntry $document, Money $part, Money $whole, bool $reversal): void {
        foreach ($document->lines as $line) {
            $account = $line->account;
            $tax = $line->signedAmount()->negated();
            if ($account === null || $account->type !== AccountType::Liability || $tax->isZero()) {
                continue;
            }

            $share = $this->proRata($tax->getAmount(), $part, $whole);
            $collected[$account->id] = NumberHelper::addPrecise($collected[$account->id] ?? '0.00', $reversal ? NumberHelper::negatePrecise($share) : $share, 2);
        }
    }
}
