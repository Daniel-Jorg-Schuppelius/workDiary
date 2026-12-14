<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExchangeDifferenceBuilder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Models\Accounting\AccountingOpenItemSettlement;
use App\Models\Platform\Organization;
use App\Services\Accounting\JournalService;
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\{Builder, Collection};

/**
 * Realisierte Kursdifferenzen im Zeitraum (Feature 187, MVP-2020) — aus den
 * gebuchten Ausgleichen, nicht aus den Erfolgskonten: Nur der Ausgleich kennt
 * Belegwährung und Beleg. Eine Rückbuchung mindert die Seite, die sie zurücknimmt.
 */
final class ExchangeDifferenceBuilder {
    public function __construct(private readonly JournalService $journal) {}

    /**
     * @return array{
     *   rows: Collection<int, AccountingOpenItemSettlement>,
     *   currencies: array<string, array{count: int, gain: Money, loss: Money, net: Money}>,
     *   totals: array{count: int, gain: Money, loss: Money, net: Money},
     *   currency: CurrencyCode|null
     * }
     */
    public function build(Organization $organization, CarbonImmutable $from, CarbonImmutable $to, ?CurrencyCode $currency = null): array {
        $settlements = AccountingOpenItemSettlement::query()
            ->where('organization_id', $organization->id)
            ->whereNotNull('exchange_difference')
            ->where('exchange_difference', '!=', 0)
            ->whereBetween('booked_on', DateRange::days($from, $to))
            ->whereHas('openItem', static fn (Builder $item) => $item->whereNotNull('document_currency'))
            ->with(['entry', 'openItem.counterparty'])
            ->orderBy('booked_on')
            ->orderBy('id')
            ->get();

        $base = $this->journal->baseCurrency($organization);
        $empty = ['count' => 0, 'gain' => Money::zero($base, 2), 'loss' => Money::zero($base, 2), 'net' => Money::zero($base, 2)];
        $currencies = [];
        foreach ($settlements as $settlement) {
            $code = $settlement->openItem->document_currency->value ?? '';
            $currencies[$code] = $this->add($currencies[$code] ?? $empty, $settlement);
        }
        ksort($currencies);

        $rows = $currency === null
            ? $settlements
            : $settlements->filter(static fn (AccountingOpenItemSettlement $settlement): bool => $settlement->openItem?->document_currency === $currency)->values();

        return [
            'rows' => $rows,
            'currencies' => $currencies,
            'totals' => $rows->reduce(fn (array $sum, AccountingOpenItemSettlement $settlement): array => $this->add($sum, $settlement), $empty),
            'currency' => $currency,
        ];
    }

    /**
     * @param  array{count: int, gain: Money, loss: Money, net: Money}  $sum
     * @return array{count: int, gain: Money, loss: Money, net: Money}
     */
    private function add(array $sum, AccountingOpenItemSettlement $settlement): array {
        $difference = $settlement->exchange_difference;
        if ($difference === null) {
            return $sum;
        }
        $isGain = $difference->isPositive() !== $settlement->kind->reopens();

        return [
            'count' => $sum['count'] + 1,
            'gain' => $isGain ? $sum['gain']->plus($difference) : $sum['gain'],
            'loss' => $isGain ? $sum['loss'] : $sum['loss']->minus($difference),
            'net' => $sum['net']->plus($difference),
        ];
    }
}
