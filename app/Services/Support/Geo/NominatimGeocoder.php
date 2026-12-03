<?php
/*
 * Created on   : Sun May 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NominatimGeocoder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Support\Geo;

use App\Exceptions\UnsafeTargetException;
use App\Models\Platform\GeocodeCache;
use App\Plugins\Support\{PluginHttpFactory, PluginTargetBlockedException};
use App\Support\UrlSafety;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, Log};
use Psr\Http\Client\NetworkExceptionInterface;

/**
 * Forward geocoding via Nominatim with persistent cache and rate limit.
 *
 * The Nominatim usage policy requires:
 *  - identifying User-Agent (we add config('routing.nominatim.user_agent'))
 *  - max 1 req/s when using the public instance — keep the throttle for
 *    self-hosted too so backfill commands cannot floods the local service.
 *
 * Ein Formular wartet nur kurz ({@see INTERACTIVE_SECONDS}, ein Versuch); Jobs und
 * Befehle (`$background`) nutzen das eingestellte Zeitlimit. Antwortet der Dienst
 * nicht, gilt er für {@see ServiceOutage::SECONDS} als ausgefallen.
 */
class NominatimGeocoder {
    public const float INTERACTIVE_SECONDS = 4.0;

    public const float CONNECT_SECONDS = 2.0;

    private const string SERVICE = 'nominatim';

    public function __construct(
        /** @var array<string, mixed> */
        private array $config,
        private readonly PluginHttpFactory $http,
    ) {}

    /** @throws GeocodingException */
    public function geocode(string $query, bool $background = false): ?GeocodeResult {
        $query = trim($query);
        if ($query === '') {
            return null;
        }

        // Der Cache gilt je Anbieter: eine org-eigene Nominatim-URL darf nicht
        // die Koordinaten der ganzen Installation setzen (ssrf-4).
        $hash = GeocodeCache::hashFor($query, (string) ($this->config['base_url'] ?? ''));

        /** @var GeocodeCache|null $cached */
        $cached = GeocodeCache::query()->where('query_hash', $hash)->first();
        if ($cached instanceof GeocodeCache && ! $cached->isExpired()) {
            return new GeocodeResult(
                lat: (float) $cached->lat,
                lng: (float) $cached->lng,
                displayName: $cached->address_formatted,
                raw: $cached->raw ?? [],
                provider: $cached->provider,
                fromCache: true,
            );
        }

        if (ServiceOutage::active(self::SERVICE, (string) ($this->config['base_url'] ?? ''))) {
            throw new GeocoderUnavailableException('Nominatim is marked as unreachable.');
        }

        $this->throttle();

        $result = $this->fetch($query, $background);
        if ($result === null) {
            return null;
        }

        $ttlDays = (int) (config('routing.cache.ttl_days') ?? 365);
        GeocodeCache::query()->updateOrCreate(
            ['query_hash' => $hash],
            [
                'query' => $query,
                'address_formatted' => $result->displayName,
                'lat' => $result->lat,
                'lng' => $result->lng,
                'provider' => $result->provider,
                'raw' => $result->raw,
                'expires_at' => Carbon::now()->addDays($ttlDays),
            ]
        );

        return $result;
    }

    private function fetch(string $query, bool $background): ?GeocodeResult {
        $base = (string) ($this->config['base_url'] ?? '');
        $userAgent = (string) ($this->config['user_agent'] ?? 'workDiary');
        $email = (string) ($this->config['email'] ?? '');
        $timeout = max(1.0, (float) ($this->config['timeout'] ?? 8));

        try {
            $client = $this->http->coreClient(
                self::SERVICE,
                $base,
                allowPrivateNetwork: UrlSafety::operatorTargetAllowed($base, 'routing.nominatim.base_url'),
            );
            $client->setUserAgent($userAgent);
            $client->setConnectTimeout(self::CONNECT_SECONDS);
            $client->setTimeout($background ? $timeout : min($timeout, self::INTERACTIVE_SECONDS));
            if (! $background) {
                $client->setMaxRetries(1);
            }

            $response = $client->getResponse(rtrim($base, '/') . '/search', array_filter([
                'q' => $query,
                'format' => 'jsonv2',
                'limit' => 1,
                'addressdetails' => 1,
                'email' => $email !== '' ? $email : null,
            ], static fn($v): bool => $v !== null));
        } catch (NetworkExceptionInterface $e) {
            ServiceOutage::mark(self::SERVICE, $base);

            throw new GeocoderUnavailableException('Nominatim unreachable: ' . $e->getMessage(), 0, $e);
        } catch (UnsafeTargetException|PluginTargetBlockedException $e) {
            throw new GeocodingException('Nominatim target not allowed: ' . $e->getMessage(), 0, $e);
        }

        if (in_array($response->status(), [502, 503, 504], true)) {
            ServiceOutage::mark(self::SERVICE, $base);

            throw new GeocoderUnavailableException('Nominatim returned HTTP ' . $response->status());
        }
        if (! $response->successful()) {
            throw new GeocodingException('Nominatim returned HTTP ' . $response->status());
        }

        /** @var list<array<string, mixed>> $body */
        $body = $response->json() ?? [];
        if ($body === []) {
            return null;
        }

        $first = $body[0];
        if (! isset($first['lat'], $first['lon'])) {
            Log::warning('Nominatim response missing lat/lon', ['query' => $query]);

            return null;
        }

        return new GeocodeResult(
            lat: (float) $first['lat'],
            lng: (float) $first['lon'],
            displayName: isset($first['display_name']) ? (string) $first['display_name'] : null,
            raw: $first,
        );
    }

    private function throttle(): void {
        $rate = max(1, (int) ($this->config['rate_limit_per_sec'] ?? 1));
        $key = 'routing:nominatim:last_call';
        $lastCall = (float) (Cache::get($key) ?? 0.0);
        $now = microtime(true);
        $minGap = 1.0 / $rate;
        $delta = $now - $lastCall;
        if ($delta < $minGap) {
            $sleepUs = (int) (($minGap - $delta) * 1_000_000);
            if ($sleepUs > 0) {
                usleep($sleepUs);
            }
        }
        Cache::put($key, microtime(true), 60);
    }
}
