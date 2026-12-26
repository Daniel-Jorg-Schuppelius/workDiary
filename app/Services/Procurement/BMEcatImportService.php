<?php
/*
 * Created on   : Sat Jun 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BMEcatImportService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Procurement;

use App\Models\Supplier\SupplierCatalogSource;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use ERechnungToolkit\Entities\Bmecat\{BmecatArticle, BmecatCatalog, BmecatPrice};
use ERechnungToolkit\Parsers\BmecatParser;
use Illuminate\Support\Facades\{DB, Log};
use RuntimeException;

/**
 * Importiert einen BMEcat-Produktkatalog (XML, 1.2 oder 2005) in die
 * Katalogartikel einer Quelle (Feature 050, „Später": strukturierte
 * Katalogformate). Das Parsen übernimmt seit C7 (Vollscan 2026-08-23) der
 * {@see BmecatParser} des erechnung-toolkits (v0.12); dieser Service mappt die
 * Toolkit-Entities auf die normalisierten Datensätze des
 * {@see CatalogItemUpserter}.
 *
 * `T_NEW_CATALOG` ist der vollständige Katalog: was fehlt, wird abgekündigt.
 * `T_UPDATE_PRODUCTS` und `T_UPDATE_PRICES` nennen nur Geändertes — der übrige
 * Bestand bleibt, ausgelistete Artikel (`mode="delete"`) werden abgekündigt.
 */
class BMEcatImportService {
    private const string TRANSACTION_PRICES = 'T_UPDATE_PRICES';

    private const array UPDATE_TRANSACTIONS = ['T_UPDATE_PRODUCTS', self::TRANSACTION_PRICES];

    /** Preisarten, die als Einkaufspreis gelten, in dieser Rangfolge. */
    private const array PURCHASE_PRICE_TYPES = ['net_customer', 'net_list'];

    /** Bruttolistenpreis und unverbindliche Preisempfehlung — nie der Einkaufspreis. */
    private const array RETAIL_PRICE_TYPES = ['gros_list', 'nrp'];

    public function __construct(
        private readonly CatalogItemUpserter $upserter = new CatalogItemUpserter,
        private readonly BmecatParser $parser = new BmecatParser
    ) {}

    /**
     * @return array{rows: int, created: int, updated: int, unchanged: int, price_changed: int, discontinued: int}
     *
     * @throws RuntimeException Bei ungültigem XML oder ohne Artikelelemente.
     */
    public function import(SupplierCatalogSource $source, string $content): array {
        try {
            $catalog = $this->parser->parse($content);
        } catch (RuntimeException $e) {
            // Toolkit-Fehler (kaputtes XML, fremdes Wurzelelement, unbekannte
            // Version) → eine übersetzte Nutzer-Meldung.
            throw new RuntimeException((string) __('procurement.catalog.error.invalid_xml'), previous: $e);
        }

        // Nicht-fatale Parser-Warnungen loggen (Muster DatanormImportService).
        if ($catalog->getWarnings() !== []) {
            Log::warning('BMEcat import warnings', [
                'source_id' => $source->id,
                'count' => count($catalog->getWarnings()),
                'warnings' => array_slice($catalog->getWarnings(), 0, 20),
            ]);
        }

        if ($catalog->getArticles() === [] && $catalog->getDeletedArticles() === []) {
            throw new RuntimeException((string) __('procurement.catalog.error.no_articles'));
        }

        // Eine Datei, die nur Auslistungen nennt, ist auch ohne Transaktionsangabe kein leerer Vollkatalog.
        if (in_array($catalog->getTransaction(), self::UPDATE_TRANSACTIONS, true) || $catalog->getArticles() === []) {
            return DB::transaction(function () use ($source, $catalog, $content): array {
                $summary = $this->upserter->persist($source, $this->updateRecords($source, $catalog), $content, snapshot: false);

                $ids = $source->items()->pluck('id', 'external_no');
                $deleted = array_map(static fn (BmecatArticle $a): ?int => $ids->get($a->getArticleNumber()), $catalog->getDeletedArticles());
                $summary['discontinued'] += $this->upserter->discontinue(array_values(array_filter($deleted, is_int(...))));

                return $summary;
            });
        }

        return $this->upserter->persist($source, array_map(fn (BmecatArticle $article): array => $this->record($article, $catalog), $catalog->getArticles()), $content);
    }

    /**
     * Ein Artikel als Upsert-Datensatz. `pack_size`/`base_qty` '1' sind
     * BMEcat-seitig nicht belegt und bleiben App-Regel.
     *
     * @param  int|null  $knownQuantity  Preisbezugsmenge aus der letzten vollen Übertragung
     * @return array<string, mixed>
     */
    private function record(BmecatArticle $article, BmecatCatalog $catalog, ?int $knownQuantity = null): array {
        $price = $this->purchasePrice($article);

        return [
            'external_no' => $article->getArticleNumber(),
            'name' => $article->getName(),
            'description' => $article->getDescriptionLong(),
            'gtin' => $article->getEan(),
            'manufacturer_no' => $article->getManufacturerArticleNumber(),
            'manufacturer' => $article->getManufacturerName(),
            'classification_system' => $article->getClassificationSystem(),
            'classification_code' => $article->getClassificationGroupId(),
            'image_url' => $article->getImageUrl(),
            'datasheet_url' => $article->getDatasheetUrl(),
            'purchase_price' => $price === null ? null : $this->unitPrice($price, $knownQuantity),
            'currency' => ($price?->getCurrency() ?? $catalog->getCurrency() ?? CurrencyCode::Euro)->value,
            'pack_size' => '1',
            'base_qty' => '1',
            'price_unit_amount' => $price === null ? 1 : $this->storedQuantity($price, $knownQuantity),
            'tiers' => $this->tiers($article, $price, $knownQuantity),
        ];
    }

    /**
     * Datensätze einer Änderungsdatei: nur belegte Felder, damit der Upsert
     * nichts löscht. Eine reine Preisdatei nennt weder Stammdaten noch die
     * Bezugsmenge des Preises — sie gilt nur für bekannte Artikel, und deren
     * gespeicherte Bezugsmenge gilt weiter.
     *
     * @return list<array<string, mixed>>
     */
    private function updateRecords(SupplierCatalogSource $source, BmecatCatalog $catalog): array {
        $pricesOnly = $catalog->getTransaction() === self::TRANSACTION_PRICES;
        $known = $source->items()->pluck('price_unit_amount', 'external_no');

        $records = [];
        foreach ($catalog->getArticles() as $article) {
            $isKnown = $known->has($article->getArticleNumber());
            if ($pricesOnly && ! $isKnown) {
                continue;
            }

            $record = $this->record($article, $catalog, $pricesOnly ? (int) $known->get($article->getArticleNumber()) : null);
            unset($record['pack_size'], $record['base_qty']);
            if ($article->getDescriptionShort() === '' && $isKnown) {
                unset($record['name']);
            }
            if ($record['purchase_price'] === null) {
                // Ohne Preis je Bestelleinheit bleibt der bisherige Preisstand vollständig stehen.
                unset($record['currency'], $record['price_unit_amount'], $record['tiers']);
            }

            $records[] = array_filter($record, static fn (mixed $value): bool => $value !== null && $value !== '');
        }

        return $records;
    }

    /**
     * Der Preis, der als Einkaufspreis gilt: Kundenpreis vor Nettolistenpreis,
     * sonst der erste, der nicht ausdrücklich ein Endkundenpreis ist.
     */
    private function purchasePrice(BmecatArticle $article): ?BmecatPrice {
        $price = $article->getPrice(self::PURCHASE_PRICE_TYPES);
        if ($price !== null) {
            return $price;
        }

        foreach ($article->getPrices() as $candidate) {
            if ($candidate->getAmount() !== null && ! in_array($candidate->getPriceType(), self::RETAIL_PRICE_TYPES, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Preis je Bestelleinheit (45,00 je 100 → 0,45); null, solange die
     * Bezugsmenge unbekannt ist.
     */
    private function unitPrice(BmecatPrice $price, ?int $knownQuantity): ?string {
        if ($price->getPriceQuantity() === null && $knownQuantity !== null && $knownQuantity > 0) {
            $price = new BmecatPrice($price->getAmount(), $price->getCurrency(), $price->getPriceType(), $price->getLowerBound(), $price->getPriceFactor(), (string) $knownQuantity);
        }

        return $price->getUnitPrice(CatalogItemUpserter::SCALE)?->getAmount();
    }

    /**
     * Bezugsmenge für spätere Preisdateien, die sie nicht nennen. 0 = unbekannt
     * oder keine ganze Zahl; eine solche Preisdatei ändert den Preis dann nicht.
     */
    private function storedQuantity(BmecatPrice $price, ?int $knownQuantity): int {
        $quantity = $price->getPriceQuantity();

        return $quantity === null ? $knownQuantity ?? 0 : (ctype_digit($quantity) ? (int) $quantity : 0);
    }

    /**
     * Mengenstaffeln (LOWER_BOUND > 1) der Preisart, die den Einkaufspreis
     * stellt; der Basispreis steht am Artikel. `min_qty` mit Skala 4, damit die
     * Staffel-Signatur des Upserters bei unveränderten Wiederholungsimporten
     * stabil bleibt.
     *
     * @return list<array{min_qty: string, unit_price: string}>
     */
    private function tiers(BmecatArticle $article, ?BmecatPrice $base, ?int $knownQuantity): array {
        $tiers = [];
        foreach ($article->getScalePrices() as $price) {
            $unitPrice = $price->getPriceType() === $base?->getPriceType() ? $this->unitPrice($price, $knownQuantity) : null;
            if ($unitPrice !== null) {
                $tiers[] = ['min_qty' => NumberHelper::toUSFormat($price->getLowerBound(), 4), 'unit_price' => $unitPrice];
            }
        }

        return $tiers;
    }
}
