<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquiryFormState.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Sales\WebInquiry;

use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Cache, Crypt};
use Illuminate\Support\Str;

/**
 * Verschlüsselter Formularzustand der Website-Anfrage (Feature 219,
 * MVP-2074): `formId|nonce|issuedAt` mit dem APP_KEY. Eingebettet fehlen oft
 * Cookies — deshalb keine Sitzung. Prüft Mindestzeit (Menschen brauchen
 * länger als drei Sekunden), Höchstalter und dass jeder Zustand nur einmal
 * eingeht.
 */
final class WebInquiryFormState {
    public const int MIN_SECONDS = 3;

    public const int TTL = 4 * 3600;

    public static function issue(int $formId, int $issuedAt): string {
        return Crypt::encryptString($formId . '|' . Str::random(32) . '|' . $issuedAt);
    }

    /** Echt, zum Formular, alt genug, nicht abgelaufen und noch nicht verbraucht? */
    public static function accept(string $token, int $formId, int $now): bool {
        if ($token === '' || strlen($token) > 1024) {
            return false;
        }
        try {
            $parts = explode('|', Crypt::decryptString($token));
        } catch (DecryptException) {
            return false;
        }
        if (count($parts) !== 3 || (int) $parts[0] !== $formId || strlen($parts[1]) !== 32) {
            return false;
        }
        $age = $now - (int) $parts[2];
        if ($age < self::MIN_SECONDS || $age > self::TTL) {
            return false;
        }

        // Nur ein Eingang je Zustand; der Schlüssel hält bis zum Ablauf des Zustands.
        return Cache::add('web-inquiry-nonce:' . CryptoHelper::hash($parts[1]), 1, self::TTL);
    }
}
