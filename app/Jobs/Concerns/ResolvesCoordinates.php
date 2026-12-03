<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ResolvesCoordinates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\Concerns;

use App\Services\Support\Geo\{GeocodeResult, GeocodingException, NominatimGeocoder};
use Illuminate\Support\Facades\Log;

/**
 * Koordinaten nach dem Speichern (MVP-1954): das Formular wartet nicht auf den
 * Adress-Dienst, der Job holt sie nach. Antwortet der Dienst länger nicht, endet
 * der Job still — ohne Koordinaten bleibt der Datensatz nutzbar.
 */
trait ResolvesCoordinates {
    public int $tries = 5;

    public int $timeout = 120;

    public int $uniqueFor = 86400;

    /** Im Sync-Betrieb liefe der Abruf im Speichern mit. */
    protected static function queueAvailable(): bool {
        return config('queue.default') !== 'sync';
    }

    protected function locate(string $address): ?GeocodeResult {
        try {
            return app(NominatimGeocoder::class)->geocode($address, background: true);
        } catch (GeocodingException $e) {
            if ($this->attempts() < $this->tries) {
                // Der erste Abstand liegt hinter dem Ausfall-Merker (ServiceOutage).
                $this->release([90, 300, 1800, 7200][$this->attempts() - 1] ?? 7200);
            } else {
                Log::notice('Koordinaten nicht ermittelt: der Adress-Dienst antwortet nicht.', ['job' => static::class, 'error' => $e->getMessage()]);
            }

            return null;
        }
    }
}
