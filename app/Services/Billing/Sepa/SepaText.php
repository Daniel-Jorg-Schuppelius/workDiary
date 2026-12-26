<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SepaText.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Billing\Sepa;

use CommonToolkit\Helper\Data\StringHelper;

/**
 * Texte einer Zahllauf-Position im SEPA-Zeichensatz.
 *
 * Belegnummern und Zwecke tragen Zeichen, die eine Bank zurückweist („RE–2026/1“, „ä“). Umgeschrieben wird vor dem
 * Kürzen: aus „ä“ werden zwei Zeichen, und ein erst danach zu langer Text lehnt die ganze Datei ab.
 */
final class SepaText {
    /** Kennung ohne Angabe nach DK Anlage 3. */
    public const string NOT_PROVIDED = 'NOTPROVIDED';

    public const int PURPOSE_LENGTH = 140;

    public const int IDENTIFIER_LENGTH = 35;

    /** Verwendungszweck (<Ustrd>): SEPA kennt genau eine Zeile mit 140 Zeichen. */
    public static function purpose(?string $text): string {
        return rtrim(mb_substr(StringHelper::toSepaRestrictedCharset($text), 0, self::PURPOSE_LENGTH));
    }

    /** Länge nach der Umschrift — sie entscheidet, ob ein Verwendungszweck passt. */
    public static function length(?string $text): int {
        return mb_strlen(StringHelper::toSepaRestrictedCharset($text));
    }

    /** Ende-zu-Ende-Referenz: 35 Zeichen, kein „/“ am Rand und kein „//“ — sonst {@see NOT_PROVIDED}. */
    public static function identifier(?string $value): string {
        $value = (string) preg_replace('#/{2,}#', '/', StringHelper::toSepaRestrictedCharset($value));
        $value = trim(mb_substr(trim($value, '/ '), 0, self::IDENTIFIER_LENGTH), '/ ');

        return $value === '' ? self::NOT_PROVIDED : $value;
    }

    /** Bleibt vom Namen nach der Umschrift ein Buchstabe oder eine Ziffer? Aus „—“ wird sonst ein Empfänger namens „-“. */
    public static function hasName(?string $name): bool {
        return preg_match('/[A-Za-z0-9]/', StringHelper::toSepaRestrictedCharset($name)) === 1;
    }
}
