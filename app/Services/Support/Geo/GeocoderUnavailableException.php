<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : GeocoderUnavailableException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Support\Geo;

/** Der Adress-Dienst antwortet nicht (Verbindung, Zeitlimit, 502–504) oder gilt noch als ausgefallen. */
final class GeocoderUnavailableException extends GeocodingException {}
