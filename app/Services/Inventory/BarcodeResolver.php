<?php
/*
 * Created on   : Fri Jun 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BarcodeResolver.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\BarcodeMatchType;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Asset\Asset;
use App\Models\Inventory\{StockLot, StockSerial};

/**
 * Löst einen gescannten Code (Feature 048, E5) zur passenden Entität auf:
 * Seriennummer → Charge → Varianten-GTIN/SKU → Artikel-GTIN. Liefert immer die
 * bestandsführende Variante mit, sofern bestimmbar. Alle Abfragen sind
 * organisationsweit gescoped (BelongsToOrganization).
 */
class BarcodeResolver {
    public function resolve(string $code): BarcodeMatch {
        $code = trim($code);
        if ($code === '') {
            return new BarcodeMatch(BarcodeMatchType::Unknown);
        }

        // Eindeutig ist eine Seriennummer nur je Artikel: bei mehreren Treffern wird nicht geraten.
        $serials = StockSerial::query()->where('serial_no', $code)->orderBy('id')->limit(2)->get();
        if ($serials->count() > 1) {
            return new BarcodeMatch(BarcodeMatchType::Ambiguous);
        }
        $serial = $serials->first();
        if ($serial instanceof StockSerial) {
            $variant = $serial->variant;

            return new BarcodeMatch(
                BarcodeMatchType::Serial,
                variant: $variant instanceof ArticleVariant ? $variant : null,
                serial: $serial,
                article: $serial->article,
            );
        }

        $lot = StockLot::query()->where('lot_no', $code)->first();
        if ($lot instanceof StockLot) {
            $variant = $lot->variant;

            return new BarcodeMatch(
                BarcodeMatchType::Lot,
                variant: $variant instanceof ArticleVariant ? $variant : null,
                lot: $lot,
            );
        }

        $variant = ArticleVariant::query()
            ->where(fn ($q) => $q->whereIdentifier('gtin', $code)->orWhere('sku', $code))
            ->first();
        if ($variant instanceof ArticleVariant) {
            return new BarcodeMatch(BarcodeMatchType::Variant, variant: $variant, article: $variant->article);
        }

        $article = Article::query()->whereIdentifier('gtin', $code)->first();
        if ($article instanceof Article) {
            return new BarcodeMatch(BarcodeMatchType::Article, variant: $this->defaultVariant($article), article: $article);
        }

        $asset = Asset::findByCode($code);
        if ($asset instanceof Asset) {
            return new BarcodeMatch(BarcodeMatchType::Asset, asset: $asset);
        }

        return new BarcodeMatch(BarcodeMatchType::Unknown);
    }

    private function defaultVariant(Article $article): ?ArticleVariant {
        return ArticleVariant::query()
            ->where('article_id', $article->id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
    }
}
