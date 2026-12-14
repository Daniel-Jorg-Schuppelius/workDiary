<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ForeignSettlement.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting;

use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;

/**
 * Wirkung einer Zahlung auf einen Fremdwährungsposten (Feature 187, MVP-2018):
 * Buchwert, der den Posten mindert, und die Kursdifferenz zum Geldbetrag —
 * oder der Grund, warum sich beides nicht bestimmen lässt.
 */
final readonly class ForeignSettlement {
    /** Schlüssel im Nachweis der Buchung; {@see OpenItemService} liest ihn beim Ausgleich. */
    public const string SNAPSHOT_KEY = 'settlement_exchange';

    /**
     * @param  numeric-string  $documentAmount  Betrag in Belegwährung, ohne Vorzeichen
     * @param  numeric-string  $bookAmount  Buchwert in Buchwährung, ohne Vorzeichen
     * @param  numeric-string  $difference  Kursdifferenz in Buchwährung, positiv = Gewinn
     * @param  numeric-string|null  $rate  Belegwährung je Einheit der Buchwährung bei der Zahlung
     */
    public function __construct(
        public CurrencyCode $currency,
        public CurrencyCode $base,
        public string $documentAmount,
        public string $bookAmount,
        public string $difference,
        public ?string $rate = null,
        public ?string $blocker = null,
    ) {}

    public static function blocked(CurrencyCode $currency, CurrencyCode $base, string $blocker): self {
        return new self($currency, $base, '0.00', '0.00', '0.00', null, $blocker);
    }

    public function isGain(): bool {
        return NumberHelper::isPositivePrecise($this->difference);
    }

    public function isLoss(): bool {
        return NumberHelper::isNegativePrecise($this->difference);
    }

    /** @return array<string, string|null> */
    public function toSnapshot(): array {
        return [
            'currency' => $this->currency->value,
            'base' => $this->base->value,
            'document_amount' => $this->documentAmount,
            'book_amount' => $this->bookAmount,
            'difference' => $this->difference,
            'rate' => $this->rate,
        ];
    }
}
