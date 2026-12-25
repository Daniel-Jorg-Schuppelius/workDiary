<?php
/*
 * Created on   : Thu Jul 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PluginHttpFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\Support;

use APIToolkit\API\Authentication\OAuth2\{OAuth2AuthorizationCodeGrant, OAuth2ClientCredentialsGrant, OAuth2GrantAbstract, OAuth2PasswordGrant};
use APIToolkit\API\Transport\RedirectGuard;
use APIToolkit\Contracts\Abstracts\API\ClientAbstract;
use App\Plugins\Contracts\SettingsField;
use App\Plugins\PluginManager;
use App\Support\UrlSafety;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;

/**
 * Baut die {@see PluginApiClient}-Instanzen der Plugins. Als Container-
 * Singleton ist die Factory der Austauschpunkt für Tests: dort ersetzt
 * {@see \Tests\Support\FakePluginHttp} den Guzzle-Transport durch einen
 * Mock-Handler (Guzzle-`MockHandler`-Muster statt `Http::fake()`).
 */
class PluginHttpFactory {
    /**
     * Bekannte API-Limits als Vorgabe für den Anfrageabstand (Sekunden), wenn
     * der Aufrufer keinen nennt. Plugins mit tarifabhängigem Limit (Toggl,
     * Etsy, Billbee, easybill, Clockify, BuchhaltungsButler) rechnen ihr
     * Intervall selbst aus und übergeben es explizit.
     */
    public const array DEFAULT_REQUEST_INTERVALS = [
        'lexoffice' => 0.5, // 2 Anfragen je Sekunde und API-Schlüssel
    ];

    public const float MAX_REQUEST_INTERVAL = 5.0;

    /**
     * `$requestInterval` (Sekunden) drosselt aufeinanderfolgende Requests
     * desselben Clients (Toolkit-Throttle) — für tarifgebundene API-Limits
     * (z. B. easybill 10/min, Billbee 2/s). Nennt der Aufrufer kein Intervall
     * (0), gilt für JEDES Plugin die Einstellung `request_interval` der
     * Organisation, ersatzweise die bekannte Vorgabe — so lässt sich ein
     * Ratenlimit im Betrieb entschärfen, ohne das Plugin anzufassen
     * (Lexoffice-429-Serie im Produktionslog 2026-09-03). Der Test-Fake
     * ignoriert das Intervall, damit Tests nicht real schlafen.
     */
    public function client(string $pluginId, string $baseUrl, float $requestInterval = 0.0, ?bool $allowPrivateNetwork = null): PluginApiClient {
        // Eine Entscheidung für Prüfung UND Weiterleitungs-Guard des Clients:
        // das Opt-in gilt nur, solange der Betreiber es erlaubt (ssrf-2).
        $allowPrivateNetwork = $this->privateNetworkAllowed($pluginId, $allowPrivateNetwork);
        $this->assertTargetAllowed($pluginId, $baseUrl, $allowPrivateNetwork);

        $client = new PluginApiClient($pluginId, $baseUrl, null, $allowPrivateNetwork);
        $interval = $requestInterval > 0 ? $requestInterval : self::configuredRequestInterval($pluginId);
        if ($interval > 0) {
            $client->setRequestInterval(min($interval, self::MAX_REQUEST_INTERVAL));
        }

        return $client;
    }

    /**
     * Anfrageabstand aus der Plugin-Einstellung `request_interval` der aktuellen
     * Organisation, sonst die bekannte Vorgabe des Plugins, sonst 0 (ungedrosselt).
     */
    public static function configuredRequestInterval(string $pluginId): float {
        $default = self::DEFAULT_REQUEST_INTERVALS[$pluginId] ?? 0.0;
        $value = PluginSettingsResolver::for($pluginId)->float('request_interval', $default);

        return max(0.0, min(self::MAX_REQUEST_INTERVAL, $value));
    }

    /**
     * Client für Kern-Services außerhalb des Plugin-Systems (OSV/CSAF-Feeds,
     * Eurostat, Update-Check, Nominatim/OSRM, …) — gleiches Toolkit-Fundament
     * und derselbe Test-Fake wie die Plugins, nur mit neutralem User-Agent
     * `workDiary/<service>` statt `workDiary-plugin/<id>`. Zentralisierung
     * 2026-08 (Phase 65): Laravel-`Http::`-Direktnutzung abbauen.
     */
    public function coreClient(string $serviceId, string $baseUrl, float $requestInterval = 0.0, ?bool $allowPrivateNetwork = null): PluginApiClient {
        $client = $this->client($serviceId, $baseUrl, $requestInterval, $allowPrivateNetwork);
        $client->setUserAgent('workDiary/' . $serviceId);

        return $client;
    }

    /**
     * Baut den Client eines Provider-SDKs (eigene {@see ClientAbstract}-
     * Ableitung, z. B. `Orgamax\API\Client`) mit denselben Transport-Defaults
     * wie {@see PluginApiClient}. `$make` erhält den Guzzle-Transport:
     * produktiv `null` — das Toolkit baut ihn selbst inklusive Redirect-
     * Politik —, im Test den Mock-Handler aus {@see \Tests\Support\FakePluginHttp}.
     *
     * @template TClient of ClientAbstract
     *
     * @param  callable(GuzzleClient|null): TClient  $make
     * @return TClient
     */
    public function sdkClient(string $pluginId, string $baseUrl, callable $make, ?float $requestInterval = null): ClientAbstract {
        $allowPrivateNetwork = $this->privateNetworkAllowed($pluginId);
        $this->assertTargetAllowed($pluginId, $baseUrl, $allowPrivateNetwork);

        return $this->configureSdkClient($make($this->sdkTransport($baseUrl, $allowPrivateNetwork)), $pluginId, $requestInterval);
    }

    /**
     * Transport der SDK-Clients mit denselben Schranken wie {@see PluginApiClient}
     * (Vollscan 2026-10-21): Verbindung an die geprüften Adressen des Hosts gebunden
     * (sf-3), jede Weiterleitung geprüft (ssrf-1) und ohne Zugangsdaten, sobald sie
     * den Host verlässt. Der Test-Fake liefert hier den Mock-Handler.
     */
    protected function sdkTransport(string $baseUrl, bool $allowPrivateNetwork = false): ?GuzzleClient {
        $config = [
            'base_uri' => rtrim($baseUrl, '/'),
            'handler' => RedirectGuard::stack(),
            'allow_redirects' => ['max' => 5, 'strict' => true, 'referer' => false, 'on_redirect' => PluginApiClient::redirectGuard($allowPrivateNetwork)],
        ];
        if (! $allowPrivateNetwork) {
            $host = (string) parse_url($baseUrl, PHP_URL_HOST);
            $unresolved = false;
            $pin = UrlSafety::tolerantPinnedResolution($baseUrl, $unresolved);
            if ($unresolved) {
                Log::warning('Plugin-Abruf ohne Adressbindung: der Host löst gerade nicht auf.', ['host' => $host]);
            }
            if ($pin === null) {
                throw new PluginTargetBlockedException('Das Ziel der Verbindung zeigt auf eine interne Adresse — Abruf unterlassen.', 0, $host);
            }
            if ($pin !== []) {
                $config['curl'] = [CURLOPT_RESOLVE => $pin];
            }
        }

        return new GuzzleClient($config);
    }

    /**
     * @template TClient of ClientAbstract
     *
     * @param  TClient  $client
     * @return TClient
     */
    protected function configureSdkClient(ClientAbstract $client, string $pluginId, ?float $requestInterval = null): ClientAbstract {
        $client->setUserAgent('workDiary-plugin/' . $pluginId);
        // Derselbe Tarifabstand wie beim API-Client (Lexoffice-429 im Kontakt-Push, 2026-10-17);
        // ein SDK darf seine Untergrenze höher legen als die Einstellung.
        $interval = $requestInterval ?? self::configuredRequestInterval($pluginId);
        $client->setRequestInterval($interval > 0 ? max($interval, $client::MIN_INTERVAL) : 0.0);
        // Health-Kontext (W3c): reduziertes Timeout-Budget, max. 1 Retry.
        if (\App\Plugins\PluginHealthService::inHealthCheck()) {
            $client->setTimeout((float) config('plugins.health_timeout_seconds', 10));
            $client->setMaxRetries(1);
        } else {
            $client->setTimeout(10.0);
            $client->setMaxRetries(3);
        }

        return $client;
    }

    /**
     * Baut den OAuth2-Client-Credentials-Grant (php-api-toolkit ≥ v2.3.3)
     * eines Plugins gegen den vollständigen Token-Endpunkt — mit denselben
     * Transport-Defaults wie {@see PluginApiClient}; auch hier ersetzen
     * Tests den Guzzle-Transport über {@see \Tests\Support\FakePluginHttp}.
     */
    public function clientCredentialsGrant(string $pluginId, string $clientId, string $clientSecret, string $tokenUrl): OAuth2ClientCredentialsGrant {
        $this->assertTargetAllowed($pluginId, $tokenUrl);

        return $this->configureGrant(new OAuth2ClientCredentialsGrant($clientId, $clientSecret, $tokenUrl), $pluginId);
    }

    /**
     * Passwort-Grant (RFC 6749 Abschnitt 4.3) eines Kerndienstes gegen den
     * Token-Endpunkt — Transport-Defaults und SSRF-Schranke wie
     * {@see coreClient()}; Tests ersetzen den Transport über
     * {@see \Tests\Support\FakePluginHttp}.
     */
    public function passwordGrant(string $serviceId, string $clientId, string $clientSecret, string $tokenUrl): OAuth2PasswordGrant {
        $this->assertTargetAllowed($serviceId, $tokenUrl, $this->privateNetworkAllowed($serviceId));

        $grant = $this->configureGrant(new OAuth2PasswordGrant($clientId, $clientSecret, $tokenUrl), $serviceId);
        $grant->setUserAgent('workDiary/' . $serviceId);

        return $grant;
    }

    /**
     * Authorization-Code-Grant (OAuth2/OpenID Connect) eines Kerndienstes
     * gegen Authorize- und Token-Endpunkt — Transport-Defaults und SSRF-
     * Schranke wie {@see coreClient()}; Tests ersetzen den Transport über
     * {@see \Tests\Support\FakePluginHttp}.
     */
    public function authorizationCodeGrant(string $serviceId, string $clientId, string $clientSecret, string $authorizeUrl, string $tokenUrl, string $redirectUri): OAuth2AuthorizationCodeGrant {
        $this->assertTargetAllowed($serviceId, $tokenUrl, $this->privateNetworkAllowed($serviceId));

        $grant = $this->configureGrant(new OAuth2AuthorizationCodeGrant($clientId, $clientSecret, $authorizeUrl, $tokenUrl, $redirectUri), $serviceId);
        $grant->setUserAgent('workDiary/' . $serviceId);

        return $grant;
    }

    /**
     * Transport-Defaults analog {@see PluginApiClient}: User-Agent, Timeout 10 s, kein Throttling.
     *
     * @template TGrant of OAuth2GrantAbstract
     *
     * @param  TGrant  $grant
     * @return TGrant
     */
    protected function configureGrant(OAuth2GrantAbstract $grant, string $pluginId): OAuth2GrantAbstract {
        $grant->setUserAgent('workDiary-plugin/' . $pluginId);
        $grant->setTimeout(10.0);
        $grant->setRequestInterval(0.0);
        $grant->setMaxRetries(3);

        return $grant;
    }

    /**
     * SSRF-Schranke für **jedes** über diese Factory gebaute Ziel
     * (Sicherheitsscan 2026-08-23, S-10).
     *
     * Die Basis-URLs von Kimai, OpenProject, Clockify, Toggl, SevDesk,
     * Easybill, Lexoffice, RemoteSupport und CTI sind org-seitig frei
     * setzbar. Ein Health-Check auf `http://127.0.0.1:<port>` war damit ein
     * Portscan-Orakel, und beim Lexoffice-Dateidownload wurde der
     * Antwort-Body unverändert an den Browser durchgereicht — also keine
     * blinde SSRF, sondern eine mit Antwort. Der Juli-Fix hatte nur
     * WebDAV/CalDAV/Zammad/JTL/CardDAV einzeln nachgerüstet; hier sitzt die
     * Prüfung an der **einen** Stelle, durch die alle gehen.
     *
     * **Selbst gehostete Ziele sind erlaubt — aber ausdrücklich.** Wer eine
     * eigene Kimai-, OpenProject- oder Ollama-Instanz im Netz betreibt,
     * setzt am Plugin `allow_private_network`. Das ist dasselbe auditierte
     * Opt-in wie bei JTL/CardDAV.
     */
    protected function assertTargetAllowed(string $pluginId, string $baseUrl, ?bool $allowPrivateNetwork = null): void {
        if (trim($baseUrl) === '') {
            return;
        }

        UrlSafety::assertAcceptableExternalBaseUrl(
            $baseUrl,
            $this->privateNetworkAllowed($pluginId, $allowPrivateNetwork),
            'Plugin ' . $pluginId,
            (string) __('plugins.url_guard.subject.target'),
            fn (): string => $this->privateNetworkHint($pluginId),
        );
    }

    /**
     * Wie sich ein Ziel im eigenen Netz freigeben lässt: über die Plugin-Einstellung
     * `allow_private_network`, wo es sie gibt und der Betreiber das Opt-in zulässt,
     * sonst nur über die Betreiber-Liste `plugins.private_network_targets`.
     */
    private function privateNetworkHint(string $pluginId): string {
        $field = collect(app(PluginManager::class)->find($pluginId)?->settingsSchema() ?? [])
            ->map(static fn (array|SettingsField $f): SettingsField => SettingsField::fromArray($f))
            ->first(static fn (SettingsField $f): bool => $f->key === 'allow_private_network');

        return $field instanceof SettingsField && (bool) config('plugins.allow_private_network_opt_in', true)
            ? (string) __('plugins.url_guard.hint_setting', ['setting' => $field->label])
            : (string) __('plugins.url_guard.hint_operator');
    }

    /**
     * Auditiertes Opt-in für Ziele im privaten Netz.
     *
     * Zwei Quellen: die Plugin-Einstellung `allow_private_network` (Org-Ebene)
     * und die Betreiber-Liste `plugins.private_network_targets` — letztere für
     * Kern-Dienste ohne Plugin-Einstellungen, etwa ein selbst gehostetes
     * Nominatim/OSRM. Rufer mit eigener Kennung (KI-Verbindungen:
     * `is_local`) geben den Wert direkt mit.
     */
    /**
     * Endgültige Entscheidung über Ziele im privaten Netz: das Opt-in des
     * Aufrufers ODER des Plugins — aber nur, solange der Betreiber-Schalter
     * `plugins.allow_private_network_opt_in` es zulässt. Vorher wirkte der
     * Schalter nur an den Einstellungsmasken; KI-Verbindungen (`is_local`),
     * Nominatim/OSRM-Overrides und das GitLab-Plugin gingen daran vorbei
     * (Sicherheitsaudit 2026-09-17, ssrf-2).
     */
    protected function privateNetworkAllowed(string $pluginId, ?bool $requested = null): bool {
        $wanted = $requested ?? $this->allowsPrivateNetwork($pluginId);
        if (! $wanted) {
            return false;
        }

        // Betreiber-Liste (Kern-Dienste wie ein eigenes Nominatim) bleibt
        // wirksam: sie ist die Vorgabe des Betreibers, nicht die eines Mandanten.
        if (in_array($pluginId, (array) config('plugins.private_network_targets', []), true)) {
            return true;
        }

        return (bool) config('plugins.allow_private_network_opt_in', true);
    }

    protected function allowsPrivateNetwork(string $pluginId): bool {
        if (in_array($pluginId, (array) config('plugins.private_network_targets', []), true)) {
            return true;
        }

        try {
            return PluginSettingsResolver::for($pluginId)->bool('allow_private_network', false);
        } catch (\Throwable) {
            // Kein Plugin-Kontext (Kern-Services, Installationslauf): dann
            // bleibt es bei der strengen Prüfung.
            return false;
        }
    }

}
