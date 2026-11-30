<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StockReceiptExchangeRates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Accounting\AccountingProfile;
use App\Models\Platform\Organization;
use App\Services\Inventory\Contracts\ExchangeRateSource;
use Carbon\CarbonInterface;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Decimal;

/**
 * Monatskurse der Buchhaltung für den Wareneingang in Fremdwährung (MVP-1874). Die Kurse stehen je Einheit der
 * Basiswährung; zwischen zwei Fremdwährungen wird über sie gerechnet.
 */
final class StockReceiptExchangeRates implements ExchangeRateSource {
    private const int SCALE = 6;

    public function __construct(private readonly ExchangeRateService $rates) {}

    public function rate(Organization $organization, CurrencyCode $from, CurrencyCode $to, CarbonInterface $on): ?Decimal {
        $profile = AccountingProfile::query()->where('organization_id', $organization->id)->first();
        $base = $profile instanceof AccountingProfile ? $profile->base_currency : CurrencyCode::Euro;

        $perBase = fn (CurrencyCode $currency): ?Decimal => $currency === $base
            ? Decimal::one(self::SCALE)
            : $this->rates->rateFor($organization, $currency, $on)?->rate;
        $source = $perBase($from);
        $target = $perBase($to);

        return $source instanceof Decimal && $target instanceof Decimal && $target->isPositive() && $source->isPositive()
            ? $source->dividedBy($target, self::SCALE)
            : null;
    }
}
