<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExchangeRateSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory\Contracts;

use App\Models\Platform\Organization;
use Carbon\CarbonInterface;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Decimal;

/**
 * Umrechnungskurs für den Einstand eines Zugangs in Fremdwährung (MVP-1874, MVP-863): definiert vom Lager, gebunden
 * von der Finanzschnittstelle ({@see \App\Services\Accounting\StockReceiptExchangeRates}). Null-Bindung: kein Kurs —
 * der Zugang wird abgewiesen, nie 1:1 gebucht.
 */
interface ExchangeRateSource {
    /** Einheiten von `$from` je Einheit von `$to` am Buchungstag, sechs Stellen; null ohne gepflegten Kurs. */
    public function rate(Organization $organization, CurrencyCode $from, CurrencyCode $to, CarbonInterface $on): ?Decimal;
}
