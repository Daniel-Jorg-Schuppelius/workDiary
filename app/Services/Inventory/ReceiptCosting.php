<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReceiptCosting.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Contracts\Inventory\InventoryValuationStrategy;
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\Warehouse;
use App\Models\Platform\Organization;
use App\Services\Inventory\Contracts\ExchangeRateSource;
use App\Settings\SettingsRegistry;
use App\Support\Tz;
use Carbon\CarbonInterface;
use CommonToolkit\Enums\{CurrencyCode, RoundingMode};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\{Decimal, Money};
use RuntimeException;

/**
 * Einstand eines Zugangs in der Währung des Bewertungsbuchs (MVP-1874). Ein Buch mit Bestand behält seine Währung,
 * ein leeres führt die Standardwährung der Organisation; ein Einstand in anderer Währung wird zum Kurs des
 * Buchungstags (Ortstag der Organisation) umgerechnet. Ein am Beleg genannter Kurs gilt vor dem Monatskurs der Quelle (MVP-1887). Ohne Kurs
 * wird der Zugang abgewiesen — nie 1:1 gebucht.
 */
final class ReceiptCosting {
    private const int SCALE = 4;

    /** Stellen der Spalte `stock_movements.exchange_rate`. */
    public const int RATE_SCALE = 6;

    public function __construct(
        private readonly ExchangeRateSource $rates,
        private readonly SettingsRegistry $settings,
    ) {}

    public function bookCurrency(InventoryValuationStrategy $strategy, ArticleVariant $variant, Warehouse $warehouse, Organization $organization): CurrencyCode {
        return $strategy->bookCurrency($variant, $warehouse)
            ?? CurrencyCode::tryFrom(strtoupper((string) $this->settings->effective('invoicing.default_currency', $organization)->value))
            ?? CurrencyCode::Euro;
    }

    /**
     * @param  Money  $unitCost  Einstand je Basiseinheit in der Währung des Belegs
     * @param  Decimal|null  $rate  am Beleg genannter Kurs: Einheiten der Belegwährung je Einheit der Buchwährung
     * @return array{0: Money, 1: ReceiptConversion|null} Einstand in Buchwährung und, wenn umgerechnet, seine Herkunft
     */
    public function inBookCurrency(InventoryValuationStrategy $strategy, ArticleVariant $variant, Warehouse $warehouse, Organization $organization, Money $unitCost, ?CarbonInterface $on = null, ?Decimal $rate = null): array {
        $book = $this->bookCurrency($strategy, $variant, $warehouse, $organization);
        $on ??= Tz::today($organization);
        $converted = $this->convert($organization, $unitCost, $book, $on, $rate);
        if ($converted === null) {
            throw new RuntimeException((string) __('inventory.error.exchange_rate_missing', [
                'currency' => $unitCost->getCurrency()->value,
                'book' => $book->value,
                'month' => $on->format('m/Y'),
            ]));
        }

        return $converted;
    }

    /**
     * Wie {@see inBookCurrency()}, ohne Kurs aber null — für geschätzte Einstände (Inventur, Nachtrag), die nicht
     * scheitern dürfen.
     *
     * @return array{0: Money, 1: ReceiptConversion|null}|null
     */
    public function convert(Organization $organization, Money $unitCost, CurrencyCode $book, CarbonInterface $on, ?Decimal $rate = null): ?array {
        $unitCost = $unitCost->withScale(self::SCALE);
        if ($unitCost->getCurrency() === $book) {
            return [$unitCost, null];
        }
        // Null ist in jeder Währung null — dafür braucht es keinen Kurs.
        if ($unitCost->isZero()) {
            return [Money::zero($book, self::SCALE), null];
        }

        // Ein Belegkurs, der auf sechs Stellen zu null wird, ist keiner.
        $rate = $rate?->withScale(self::RATE_SCALE);
        if (! $rate instanceof Decimal || ! $rate->isPositive()) {
            $rate = $this->rates->rate($organization, $unitCost->getCurrency(), $book, $on);
        }
        if (! $rate instanceof Decimal || ! $rate->isPositive()) {
            return null;
        }

        return [
            Money::of(NumberHelper::dividePrecise($unitCost->getAmount(), $rate->getValue(), self::SCALE, RoundingMode::HalfUp), $book, self::SCALE),
            new ReceiptConversion($unitCost, $rate),
        ];
    }
}
