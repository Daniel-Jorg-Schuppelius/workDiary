<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ServiceOutage.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Support\Geo;

use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Support\Facades\Cache;

/**
 * Ausfall-Merker der Karten-Dienste (Nominatim, OSRM): solange er steht, wartet
 * keine weitere Anfrage auf einen Dienst, der eben nicht geantwortet hat. Er gilt
 * je Dienst-Adresse, damit die eigene Adresse einer Organisation andere nicht trifft.
 */
final class ServiceOutage {
    public const int SECONDS = 60;

    public static function active(string $service, string $baseUrl): bool {
        return Cache::get(self::key($service, $baseUrl)) === 1;
    }

    public static function mark(string $service, string $baseUrl): void {
        Cache::put(self::key($service, $baseUrl), 1, self::SECONDS);
    }

    private static function key(string $service, string $baseUrl): string {
        return 'geo-outage:1:' . $service . ':' . CryptoHelper::hash(rtrim(mb_strtolower(trim($baseUrl)), '/'));
    }
}
