<?php
/*
 * Created on   : Fri Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AbstractPostingAdapter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Posting\Adapters;

use App\Enums\Finance\{PostingAccountRole, TaxCodeDirection};
use App\Models\Accounting\{AccountingAccount, AccountingPostingRule, AccountingProfile, AccountingTaxCode, FixedAsset};
use App\Models\Accounting\AccountingEntry;
use App\Models\Finance\DatevBookingSource;
use App\Models\Platform\Organization;
use App\Services\Accounting\{ExchangeRateService, FiscalYearService};
use App\Services\Accounting\Posting\{PostingInboxWindow, PostingProposalLine, PostingRuleResolver, PostingSourceAdapter};
use App\Support\CarbonFmt;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Database\Eloquent\Model;

/**
 * Gemeinsame Mechanik der Quellenadapter (Feature 125, MVP-673):
 * Kontenauflösung über die Regeln, Blocker-Texte und der Dublettenschutz
 * gegen bereits übergebene Belege.
 */
abstract class AbstractPostingAdapter implements PostingSourceAdapter {
    public function __construct(protected readonly PostingRuleResolver $rules) {}

    public function changedSincePosting(Model $source, AccountingEntry $entry): bool {
        return false;
    }

    public function sourceKey(Model $source): string {
        return $this->kind()->keyPrefix() . ':' . $source->getKey();
    }

    /**
     * Konto für eine Rolle oder null. Der Aufrufer entscheidet, ob daraus ein
     * Blocker wird — manche Rollen sind fachlich optional (etwa die Steuer
     * bei einem steuerfreien Beleg).
     *
     * @param  array<string, mixed>  $context
     */
    protected function rule(Organization $organization, PostingAccountRole $role, array $context, CarbonImmutable $on): ?AccountingPostingRule {
        return $this->rules->resolve($organization, $this->kind(), $role, $context, $on);
    }

    /**
     * Blocker-Text für ein fehlendes Mapping — nennt Rolle und Merkmale.
     *
     * @param  array<string, mixed>  $context
     */
    protected function missingRuleBlocker(PostingAccountRole $role, array $context = []): string {
        $criteria = $context === []
            ? ''
            : ' (' . implode(', ', array_map(
                static fn (string $key, mixed $value): string => $key . '=' . (string) $value,
                array_keys($context),
                array_values($context),
            )) . ')';

        return (string) __('accounting.inbox.blocker.missing_rule', [
            'role' => $role->label(),
            'criteria' => $criteria,
        ]);
    }

    /**
     * Steuerkennzeichen der Regel in der Fassung des Belegtags — wie bei der
     * Handbuchung. Ohne gültige Fassung (Stichtag, stillgelegt) ein Blocker.
     *
     * @param  list<string>  $blockers
     */
    protected function taxCodeOn(?AccountingPostingRule $rule, CarbonImmutable $on, array &$blockers): ?AccountingTaxCode {
        $code = $rule?->taxCode;
        if (! $code instanceof AccountingTaxCode) {
            return null;
        }
        $valid = app(PostingInboxWindow::class)->remember(
            implode('|', ['taxcode', $code->id, $on->toDateString()]),
            static fn (): ?AccountingTaxCode => $code->versionOn($on),
        );
        if (! $valid instanceof AccountingTaxCode) {
            $blockers[] = (string) __('accounting.inbox.blocker.tax_code_not_valid', [
                'code' => $code->code,
                'role' => $rule->role->label(),
                'date' => CarbonFmt::fdate($on),
            ]);
        }

        return $valid;
    }

    /** Wird der Beleg noch hier gebucht? Übergebene Belege und solche vor dem Buchhaltungsstart nicht. */
    protected function isBookable(Organization $organization, Model $document, mixed $date): bool {
        return $date !== null
            && ! $this->alreadyHandedOver($document)
            && app(FiscalYearService::class)->periodFor($organization, CarbonImmutable::parse($date)->startOfDay()) !== null;
    }

    /**
     * Steuerkennzeichen einer Richtung zum Satz, in der Fassung des Belegtags.
     *
     * @param  numeric-string  $rate
     */
    protected function codeFor(Organization $organization, TaxCodeDirection $direction, string $rate, CarbonImmutable $on): ?AccountingTaxCode {
        return AccountingTaxCode::query()
            ->where('organization_id', $organization->id)
            ->where('direction', $direction->value)
            ->where('rate', $rate)
            ->whereNotNull('tax_account_id')
            ->validOn($on)
            ->orderByDesc('valid_from')
            ->with('taxAccount')
            ->first();
    }

    /**
     * Das Kennzeichen der Regel trägt die Zeile nur über {@see taxCodeOn()}.
     *
     * @param  numeric-string  $debit
     * @param  numeric-string  $credit
     * @param  string|null  $counterpartyType  Morph-Alias der Gegenpartei (`MorphMap::alias()`), nie der Klassenname
     * @param  numeric-string|null  $taxAmount
     */
    protected function line(
        PostingAccountRole $role,
        AccountingPostingRule $rule,
        string $debit,
        string $credit,
        ?string $memo = null,
        ?string $counterpartyType = null,
        ?int $counterpartyId = null,
        ?string $taxAmount = null,
        ?AccountingTaxCode $taxCode = null,
    ): ?PostingProposalLine {
        $account = $rule->account;
        if ($account === null) {
            return null;
        }
        [$debit, $credit] = $this->positiveSides($debit, $credit);

        return new PostingProposalLine(
            role: $role,
            account: $account,
            debit: $debit,
            credit: $credit,
            taxCodeId: $taxCode?->id,
            taxAmount: $taxAmount,
            memo: $memo,
            counterpartyType: $counterpartyType,
            counterpartyId: $counterpartyId,
            ruleVersion: $rule->versionTag(),
        );
    }

    /**
     * Zeile auf einem Konto, das nicht aus einer Regel kommt — etwa das
     * Steuerkonto eines Kennzeichens, das der Steuersatz bestimmt (MVP-1621/1622).
     *
     * @param  numeric-string  $debit
     * @param  numeric-string  $credit
     */
    protected function accountLine(PostingAccountRole $role, AccountingAccount $account, string $debit, string $credit, ?string $memo, ?string $ruleVersion = null): PostingProposalLine {
        [$debit, $credit] = $this->positiveSides($debit, $credit);

        return new PostingProposalLine(role: $role, account: $account, debit: $debit, credit: $credit, memo: $memo, ruleVersion: $ruleVersion);
    }

    /**
     * Das Journal führt nur positive Beträge; ein negativer (Storno, Gutschrift)
     * gehört auf die Gegenseite. Der Steuerbetrag behält das Vorzeichen seiner Wirkung.
     *
     * @param  numeric-string  $debit
     * @param  numeric-string  $credit
     * @return array{0: numeric-string, 1: numeric-string}
     */
    private function positiveSides(string $debit, string $credit): array {
        if (! NumberHelper::isNegativePrecise($debit) && ! NumberHelper::isNegativePrecise($credit)) {
            return [$debit, $credit];
        }
        $net = NumberHelper::subtractPrecise($debit, $credit, 2);

        return NumberHelper::isNegativePrecise($net) ? ['0.00', NumberHelper::negatePrecise($net)] : [$net, '0.00'];
    }

    /**
     * Ist die Quelle bereits in einem finalisierten DATEV-Stapel enthalten?
     * Dann hat sie ihr Konto schon außerhalb gefunden; ein zweites Mal wäre
     * eine zweite Wahrheit über denselben Vorgang.
     */
    protected function alreadyHandedOver(Model $source): bool {
        return app(PostingInboxWindow::class)->handedOver($source) ?? DatevBookingSource::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->whereHas('batch', fn ($query) => $query->where('status', 'exported'))
            ->exists();
    }

    /**
     * Blockergrund, wenn der Beleg nicht auf die Basiswährung lautet
     * (§ 16 Abs. 6 UStG verlangt eine belegbare Umrechnung nach
     * BMF-Monatskursen; die gibt es im MVP nicht). Lieber gar keine Buchung
     * als eine, die einen Fremdwährungsbetrag als Euro ausgibt.
     */
    protected function foreignCurrencyBlocker(Organization $organization, mixed $currency): ?string {
        if ($currency === null || $currency === '') {
            return null;
        }

        $code = $currency instanceof CurrencyCode ? $currency->value : strtoupper((string) $currency);
        $base = $this->baseCurrency($organization);

        if ($code === $base->value) {
            return null;
        }

        return (string) __('accounting.inbox.blocker.foreign_currency', [
            'currency' => $code,
            'base' => $base->value,
        ]);
    }

    /**
     * Fremdwährungsbeleg zum Monatskurs des Belegdatums in die Basiswährung
     * (§ 16 Abs. 6 UStG, MVP-1012). Die Rundungsdifferenz trägt die größte Zeile
     * der kleineren Seite; Kurs und Originalbetrag gehen in den Nachweis.
     *
     * @param  list<PostingProposalLine>  $lines
     * @param  array{rate: string, period: string|null, source: string|null}|null  $pinned  Kurs des Ursprungsbelegs, den ein Stornobeleg zurückdreht (MVP-2018)
     * @return array{lines: list<PostingProposalLine>, blocker: string|null, extra: array<string, mixed>}
     */
    protected function inBaseCurrency(Organization $organization, mixed $currency, CarbonImmutable $on, array $lines, ?array $pinned = null): array {
        $code = $currency instanceof CurrencyCode ? $currency : CurrencyCode::tryFrom(strtoupper((string) $currency));
        $base = $this->baseCurrency($organization);
        if ($code === null || $code === $base) {
            return ['lines' => $lines, 'blocker' => null, 'extra' => []];
        }
        $monthly = $pinned === null ? app(ExchangeRateService::class)->rateFor($organization, $code, $on) : null;
        $rate = $pinned !== null ? Decimal::of($pinned['rate'], 6) : $monthly?->rate;
        if ($rate === null) {
            return ['lines' => $lines, 'blocker' => (string) __('accounting.inbox.blocker.no_exchange_rate', [
                'currency' => $code->value, 'month' => $on->format('m/Y'), 'base' => $base->value,
            ]), 'extra' => []];
        }

        $convert = static fn (string $amount): string => Decimal::of($amount, 2)->dividedBy($rate, 2)->getValue();
        $converted = array_map(static fn (PostingProposalLine $line): PostingProposalLine => $line->withAmounts(
            $convert($line->debit),
            $convert($line->credit),
            $line->taxAmount !== null ? $convert($line->taxAmount) : null,
        ), $lines);

        $sum = static fn (array $items, string $side): Decimal => array_reduce($items, static fn (Decimal $carry, PostingProposalLine $line): Decimal => $carry->plus(Decimal::of($line->{$side}, 2)), Decimal::of('0', 2));
        $difference = $sum($converted, 'debit')->minus($sum($converted, 'credit'));
        if (! $difference->isZero()) {
            $side = $difference->isPositive() ? 'credit' : 'debit';
            $index = 0;
            foreach ($converted as $i => $candidate) {
                if (Decimal::of($candidate->{$side}, 2)->greaterThan(Decimal::of($converted[$index]->{$side}, 2))) {
                    $index = $i;
                }
            }
            $line = $converted[$index];
            $adjusted = Decimal::of($line->{$side}, 2)->plus($difference->abs())->getValue();
            $converted[$index] = $side === 'credit'
                ? $line->withAmounts($line->debit, $adjusted, $line->taxAmount)
                : $line->withAmounts($adjusted, $line->credit, $line->taxAmount);
        }

        return ['lines' => array_values($converted), 'blocker' => null, 'extra' => ['exchange_rate' => [
            'currency' => $code->value,
            'base' => $base->value,
            'period' => $pinned !== null ? $pinned['period'] : $monthly?->period->format('Y-m'),
            'rate' => $rate->getValue(),
            'source' => $pinned !== null ? $pinned['source'] : $monthly?->source,
            'original_total' => $sum($lines, 'debit')->getValue(),
            'accounts' => $this->documentAmountsByAccount($lines),
        ]]];
    }

    /**
     * Beträge in Belegwährung je Konto — aus ihnen liest der offene Posten seinen Belegbetrag (MVP-2017).
     *
     * @param  list<PostingProposalLine>  $lines
     * @return array<int, array{debit: string, credit: string}>
     */
    private function documentAmountsByAccount(array $lines): array {
        $accounts = [];
        foreach ($lines as $line) {
            $accounts[$line->account->id] ??= ['debit' => '0.00', 'credit' => '0.00'];
            $accounts[$line->account->id]['debit'] = NumberHelper::addPrecise($accounts[$line->account->id]['debit'], $line->debit, 2);
            $accounts[$line->account->id]['credit'] = NumberHelper::addPrecise($accounts[$line->account->id]['credit'], $line->credit, 2);
        }

        return $accounts;
    }

    protected function baseCurrency(Organization $organization): CurrencyCode {
        $profile = app(PostingInboxWindow::class)->remember('profile|' . $organization->id, static fn () => AccountingProfile::query()->where('organization_id', $organization->id)->first());

        return $profile instanceof AccountingProfile ? $profile->base_currency : CurrencyCode::Euro;
    }

    /**
     * Zeile aus dem Anlagenkonto oder — ohne Konto an der Anlage — aus der
     * Buchungsregel der Rolle (AfA und Abgang, Feature 133). Ein inaktives Anlagenkonto zählt wie keines.
     *
     * @param  numeric-string  $debit
     * @param  numeric-string  $credit
     * @param  list<string>  $blockers
     * @param  list<string>  $ruleVersions
     */
    protected function fixedAssetLine(
        Organization $organization,
        FixedAsset $asset,
        PostingAccountRole $role,
        ?AccountingAccount $explicit,
        string $debit,
        string $credit,
        CarbonImmutable $on,
        array &$blockers,
        array &$ruleVersions,
    ): ?PostingProposalLine {
        if ($explicit instanceof AccountingAccount && $explicit->is_active && (int) $explicit->organization_id === (int) $organization->id) {
            $ruleVersions[] = 'asset:' . $asset->getKey();

            return new PostingProposalLine(
                role: $role,
                account: $explicit,
                debit: $debit,
                credit: $credit,
                memo: $asset->displayNo() . ' ' . $asset->name,
                ruleVersion: 'asset:' . $asset->getKey(),
            );
        }

        $rule = $this->rule($organization, $role, [], $on);
        if ($rule === null) {
            $blockers[] = $this->missingRuleBlocker($role);

            return null;
        }

        $line = $this->line($role, $rule, $debit, $credit, $asset->displayNo() . ' ' . $asset->name, taxCode: $this->taxCodeOn($rule, $on, $blockers));
        if ($line instanceof PostingProposalLine) {
            $ruleVersions[] = $rule->versionTag();
        }

        return $line;
    }
}
