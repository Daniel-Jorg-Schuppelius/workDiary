<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NullExchangeRateSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory\Contracts;

use App\Models\Platform\Organization;
use Carbon\CarbonInterface;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Decimal;

final class NullExchangeRateSource implements ExchangeRateSource {
    public function rate(Organization $organization, CurrencyCode $from, CurrencyCode $to, CarbonInterface $on): ?Decimal {
        return null;
    }
}
