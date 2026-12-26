<?php
/*
 * Created on   : Thu Sep 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NameTokenMatcher.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Reselling\Marketplace;

use CommonToolkit\Helper\Data\CompanyNameHelper;

/**
 * Firmennamen im Reselling vergleichen ({@see CompanyNameHelper}, MVP-2115):
 * Rechtsform, Reihenfolge und die Füllwörter des Reselling zählen nicht.
 * „Muster" trifft „Muster GmbH & Co. KG", „Wendt Fliesen" trifft „Fliesen
 * Wendt"; ein Kern-Token muss mindestens vier Zeichen haben (sonst träfe
 * „GSR" jede Firma mit diesem Kürzel).
 */
final class NameTokenMatcher {
    /** Füllwörter der Reselling-Namen (Ort, Branche, Anrede) zusätzlich zu {@see CompanyNameHelper::STOPWORDS}. */
    public const array STOPWORDS = [
        'service', 'services', 'berlin', 'haus', 'herr', 'frau', 'fam', 'familie',
        'dienstleistungen', 'dienstleistung', 'gruppe', 'group', 'company', 'die', 'der', 'das', 'von',
    ];

    /** @return list<string> */
    public static function significantTokens(string $name): array {
        return CompanyNameHelper::coreTokens($name, self::STOPWORDS);
    }

    public static function matches(string $a, string $b): bool {
        return CompanyNameHelper::sameCompany($a, $b, extraStopwords: self::STOPWORDS);
    }

    /**
     * Nennt der Text den Namen (Konsolidierungs-Audit 2026-11-02, kon-01)?
     * Kern-Tokens als Wörter oder die leerzeichenfreie Form des Namens bzw.
     * eines Alias (Firma, Matchcode) als Wort oder Wortfolge, nie als Teilwort.
     *
     * @param  list<string|null>  $aliases  weitere Schreibweisen (Firma laut Anbieter, Matchcode)
     */
    public static function mentionedIn(string $name, string $text, array $aliases = []): bool {
        return CompanyNameHelper::mentionedIn($name, $text, $aliases, self::STOPWORDS);
    }
}
