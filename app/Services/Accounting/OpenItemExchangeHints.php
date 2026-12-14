<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OpenItemExchangeHints.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Enums\Finance\OpenItemDirection;
use App\Models\Accounting\{AccountingExchangeRate, AccountingOpenItem};
use App\Models\Platform\Organization;
use App\Services\Finance\DocumentCurrencyConverter;
use App\Support\Tz;
use CommonToolkit\Enums\RoundingMode;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Money;

/**
 * Hinweis am offenen Fremdwährungsposten (Feature 187, MVP-2021): Weicht der
 * jüngste hinterlegte Kurs stärker als die eingestellte Kursabweichung vom Kurs
 * des Belegs ab, steht daneben, was der Rest heute wert wäre. Reine Anzeige —
 * bewertet oder gebucht wird damit nichts.
 */
final class OpenItemExchangeHints {
    public function __construct(
        private readonly ExchangeRateService $rates,
        private readonly DocumentCurrencyConverter $converter,
    ) {}

    /**
     * @param  iterable<AccountingOpenItem>  $items
     * @return array<int, array{value: Money, difference: Money, percent: float, adverse: bool, period: \Illuminate\Support\Carbon}>
     */
    public function for(Organization $organization, iterable $items): array {
        $threshold = $this->converter->tolerancePercent();
        $today = Tz::today($organization);
        /** @var array<string, AccountingExchangeRate|null> $latest */
        $latest = [];
        $hints = [];

        foreach ($items as $item) {
            $currency = $item->document_currency;
            $open = $item->open_amount;
            if ($currency === null || $open === null || $item->document_open_amount === null || ! $open->isPositive() || ! $item->status->isOpen()) {
                continue;
            }
            if (! array_key_exists($currency->value, $latest)) {
                $latest[$currency->value] = $this->rates->latestFor($organization, $currency, $today);
            }
            $rate = $latest[$currency->value]?->rate;
            if ($rate === null || ! $rate->isPositive()) {
                continue;
            }

            $value = Money::of(NumberHelper::dividePrecise($item->document_open_amount->getAmount(), $rate->getValue(), 2, RoundingMode::HalfUp), $open->getCurrency(), 2);
            $difference = $value->minus($open);
            $percent = round($difference->toFloat() / $open->toFloat() * 100, 1);
            if (abs($percent) <= $threshold) {
                continue;
            }

            $hints[(int) $item->getKey()] = [
                'value' => $value,
                'difference' => $difference,
                'percent' => $percent,
                'adverse' => $item->direction === OpenItemDirection::Receivable ? $difference->isNegative() : $difference->isPositive(),
                'period' => $latest[$currency->value]->period,
            ];
        }

        return $hints;
    }
}
