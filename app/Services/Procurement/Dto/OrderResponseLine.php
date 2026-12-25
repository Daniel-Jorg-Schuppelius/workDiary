<?php
/*
 * Created on   : Fri Oct 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderResponseLine.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Procurement\Dto;

use CommonToolkit\ValueObjects\Money;
use ERechnungToolkit\Helper\DecimalText;

/** Zeile einer Lieferantenantwort; zugeordnet über Zeilennummer oder Lieferanten-SKU. */
final class OrderResponseLine {
    /**
     * @param numeric-string|null $unitPrice Dezimalwert je Einheit in Bestellwährung, siehe {@see pricePerUnit()}
     * @param string|null $deliveryDate Y-m-d
     */
    public function __construct(
        public readonly ?string $lineId,
        public readonly ?string $sellerItemId,
        public readonly ?float $quantity,
        public readonly ?string $unitPrice,
        public readonly ?string $deliveryDate,
    ) {}

    /**
     * Preis je Einheit mit vier Nachkommastellen, wie ihn die Bestellzeile führt.
     * Lieferanten nennen ihn auch je 100 oder 1.000 Einheiten (openTRANS
     * PRICE_QUANTITY, GAEB PriceBasis); fehlt die Angabe, gilt er je Einheit.
     *
     * @return numeric-string|null
     */
    public static function pricePerUnit(?Money $price, float|string|null $priceBasis): ?string {
        if ($price === null) {
            return null;
        }
        $basis = is_string($priceBasis) ? DecimalText::parseBaseQuantity($priceBasis) : $priceBasis;

        return ($basis === null ? $price : $price->withScale(12)->dividedBy($basis))->withScale(4)->getAmount();
    }
}
