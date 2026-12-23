<?php
/*
 * Created on   : Sun Jun 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : UrlSafety.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\UnsafeTargetException;
use CommonToolkit\Helper\Data\{IPHelper, WebLinkHelper};

/**
 * SSRF-Schutz für ausgehende, von Nutzern konfigurierte Ziel-URLs (z. B.
 * Webhooks). Lässt nur öffentlich routbare http(s)-Ziele zu und blockiert
 * Loopback, private (RFC1918), link-local (inkl. Cloud-Metadata 169.254.169.254)
 * und reservierte Bereiche — sowohl bei der Konfiguration als auch zur Laufzeit
 * (gegen DNS-Rebinding).
 */
final class UrlSafety {
    /** @var (\Closure(string): list<string>)|null */
    private static ?\Closure $resolver = null;

    /**
     * Ersetzt die DNS-Auflösung, `null` stellt sie wieder her. Für Tests: das
     * Netz des Läufers soll das Urteil nicht ändern (GitHub-Läufer lösen
     * `api.github.com` mal öffentlich, mal in einen gesperrten Bereich auf).
     *
     * @param  (\Closure(string): list<string>)|null  $resolver
     */
    public static function resolveHostsUsing(?\Closure $resolver): void {
        self::$resolver = $resolver;
    }

    /**
     * Schnelle Konfigurationszeit-Prüfung OHNE DNS-Auflösung (nicht blockierend):
     * gültiges http(s)-Ziel, dessen Host kein offensichtlich internes Ziel ist
     * (Loopback-Name oder IP-Literal im privaten/reservierten Bereich). Die
     * verbindliche, DNS-Rebinding-sichere SSRF-Prüfung erfolgt zur Laufzeit in
     * {@see isPubliclyRoutableHttpUrl}. Hier bewusst keine DNS-Auflösung, damit
     * das Speichern eines Endpunkts nicht auf langsamen/timenden DNS-Lookups hängt.
     */
    public static function isAcceptableExternalHttpUrl(string $url): bool {
        $parts = parse_url(trim($url));
        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return false;
        }

        if (in_array($host, ['localhost', 'localhost.localdomain', 'ip6-localhost'], true)) {
            return false;
        }

        // IP-Literal? Dann muss es bereits hier öffentlich sein (kein DNS nötig).
        $literal = trim($host, '[]');
        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            return self::isPubliclyRoutableIp($literal);
        }

        if (self::isNumericHostForm($literal)) {
            return false;
        }

        return true; // Hostname: finale Prüfung (DNS) erfolgt zur Laufzeit.
    }

    /**
     * Gemeinsamer Basis-URL-Guard der Plugins mit allow_private_network-Toggle
     * (Vollaudit 2026-07, M48) — ersetzt drei Kopien (JTL/CardDAV/GitLab).
     * AUS (Default): Ziel muss öffentlich routbar sein (DNS-Rebinding-sicher);
     * AN: private/interne Adressen sind bewusst freigegeben, es bleiben
     * Schema- (http/https), Host- und FILTER_VALIDATE_URL-Grundprüfung.
     */
    /**
     * @param  string|null  $subject  übersetzte Bezeichnung mit Artikel (Vorgabe: die Basis-URL)
     * @param  string|(\Closure(): string)|null  $privateHint  Weg zur Freigabe; als Closure erst im Fehlerfall ermittelt
     */
    public static function assertAcceptableExternalBaseUrl(
        string $url,
        bool $allowPrivateNetwork,
        string $errorPrefix,
        ?string $subject = null,
        string|\Closure|null $privateHint = null,
    ): void {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = (string) parse_url($url, PHP_URL_HOST);
        $subject ??= (string) __('plugins.url_guard.subject.base');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || ! WebLinkHelper::isUrl($url)) {
            throw new UnsafeTargetException((string) __('plugins.url_guard.invalid', ['prefix' => $errorPrefix, 'subject' => $subject]));
        }

        if (! $allowPrivateNetwork && ! self::isPubliclyRoutableHttpUrl($url)) {
            $hint = $privateHint instanceof \Closure ? $privateHint() : $privateHint;

            throw new UnsafeTargetException(
                __('plugins.url_guard.private', ['prefix' => $errorPrefix, 'subject' => $subject])
                . ' ' . ($hint ?? __('plugins.url_guard.hint_default'))
            );
        }
    }

    /**
     * Verbindliche Laufzeit-Prüfung: gültiges http(s)-Ziel, dessen Host zu
     * ausschließlich öffentlichen IPs auflöst (DNS-Rebinding-sicher).
     */
    public static function isPubliclyRoutableHttpUrl(string $url): bool {
        $parts = parse_url(trim($url));
        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return false;
        }

        $host = (string) ($parts['host'] ?? '');
        if ($host === '') {
            return false;
        }

        // Reihenfolge: ein gültiges IP-Literal ist auch „numerisch", muss aber
        // durch die reguläre Prüfung — sonst wäre jeder Webhook auf eine bloße
        // öffentliche IP abgewiesen. Verworfen werden nur Schreibweisen, die
        // FILTER_VALIDATE_IP NICHT als Adresse anerkennt, libcurl aber schon.
        $literal = trim($host, '[]');
        if (filter_var($literal, FILTER_VALIDATE_IP) === false && self::isNumericHostForm($literal)) {
            return false;
        }
        // IPv6 mit Zonen-ID (`[fe80::1%25eth0]`) löst nicht auf, curl verbindet aber.
        if (str_starts_with($host, '[') && filter_var($literal, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return false;
        }

        // Blockiert wird ausschließlich, was zu einem internen/privaten Ziel
        // auflöst. Ein nicht auflösbarer Host ist KEIN SSRF-Ziel (es gibt nichts
        // Internes zu erreichen) – die Verbindung scheitert dann ohnehin harmlos.
        foreach (self::resolveHost($host) as $ip) {
            if (! self::isPubliclyRoutableIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Schnelle Konfigurationszeit-Prüfung eines bloßen Hostnamens (FTP/SFTP)
     * OHNE DNS-Auflösung: kein Loopback-Name und kein IP-Literal im privaten/
     * reservierten Bereich. Die verbindliche Prüfung erfolgt zur Laufzeit in
     * {@see isPubliclyRoutableHost}.
     */
    public static function isAcceptableExternalHost(string $host): bool {
        $host = strtolower(trim($host));
        if ($host === '' || in_array($host, ['localhost', 'localhost.localdomain', 'ip6-localhost'], true)) {
            return false;
        }

        $literal = trim($host, '[]');
        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            return self::isPubliclyRoutableIp($literal);
        }

        if (self::isNumericHostForm($literal)) {
            return false;
        }

        return true;
    }

    /**
     * Verbindliche Laufzeit-Prüfung eines bloßen Hostnamens (FTP/SFTP): der
     * Host muss zu ausschließlich öffentlichen IPs auflösen (DNS-Rebinding-
     * sicher). Ein nicht auflösbarer Host ist kein SSRF-Ziel und bleibt zulässig.
     */
    public static function isPubliclyRoutableHost(string $host): bool {
        $host = trim($host);
        if (! self::isAcceptableExternalHost($host)) {
            return false;
        }

        foreach (self::resolveHost($host) as $ip) {
            if (! self::isPubliclyRoutableIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Darf ein vom Betreiber eingerichteter Dienst (Routing, Tourenplanung,
     * Geocoding) diese Basis-URL im privaten Netz ansprechen? Die Vorgabe aus
     * `$configKey` ja — ein selbst gehosteter Server ist der Normalfall. Eine
     * Adresse, die eine Organisation gesetzt hat, nur mit ihrem Opt-in
     * `routing.allow_private_network` und nur, wenn die Instanz Opt-ins
     * zulässt (`plugins.allow_private_network_opt_in`, wie bei den Plugins).
     * Sicherheitsscan 2026-08-23, S-10; Konsolidierungs-Audit 2026-10-21, ko-05.
     */
    public static function operatorTargetAllowed(string $base, string $configKey): bool {
        $operatorDefault = rtrim((string) config($configKey, ''), '/');
        if ($operatorDefault !== '' && rtrim($base, '/') === $operatorDefault) {
            return true;
        }
        if (! (bool) config('plugins.allow_private_network_opt_in', true)) {
            return false;
        }

        return (bool) Setting::get('routing.allow_private_network', false);
    }

    /**
     * Sicheres Redirect-Ziel? Nur absolute http(s)-URLs auf demselben Host bzw.
     * relative Pfade (beginnend mit „/", aber kein protokoll-relatives „//host").
     * Verhindert Open-Redirects auf fremde Domains.
     *
     * Browser lesen URLs anders als parse_url(): ein Backslash beendet bei
     * http(s) die Authority (`https://evil\@app` geht zu evil), Tabs und
     * Zeilenumbrüche werden entfernt (`/\t/evil` wird `//evil`). Solche Werte
     * sind deshalb nie ein gültiges Ziel (Sicherheitsaudit 2026-09-17).
     */
    public static function isSameOriginOrRelative(string $url, string $appHost): bool {
        $url = trim($url);
        if ($url === '' || str_contains($url, '\\') || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }
        if (str_starts_with($url, '//')) {
            return false;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }

        $host = $parts['host'] ?? null;
        if ($host === null) {
            return str_starts_with($url, '/') && ! isset($parts['scheme']); // relativer Pfad
        }

        return in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && strcasecmp($host, $appHost) === 0;
    }

    /**
     * Sieht der Host aus wie eine Zahl — ist aber kein gültiges IP-Literal?
     *
     * **Der Kern des Befunds S-03 (Sicherheitsscan 2026-08-23).** `inet_aton`
     * und damit libcurl nehmen eine IPv4-Adresse auch in Hex-, Oktal- oder
     * Kurzform entgegen: `0xa9fea9fe`, `0251.0376.0251.0376` und `127.1` sind
     * für die Bibliothek 169.254.169.254 bzw. 127.0.0.1. `FILTER_VALIDATE_IP`
     * lehnt diese Schreibweisen ab, `gethostbynamel()` löst sie nicht auf — die
     * Prüfschleife lief also über eine **leere** Adressliste und endete
     * fail-open. Der Cloud-Metadatendienst war damit über jede
     * UrlSafety-geschützte Senke erreichbar.
     *
     * Solche Hosts werden deshalb abgewiesen statt geraten: ein echter
     * Rechnername sieht nie so aus, und eine gültige Adresse ist vorher schon
     * über `FILTER_VALIDATE_IP` erkannt worden.
     */
    private static function isNumericHostForm(string $host): bool {
        $host = rtrim(trim($host), '.');

        if ($host === '') {
            return false;
        }

        $parts = explode('.', $host);

        // Mehr als vier Teile kann keine IPv4-Schreibweise sein.
        if (count($parts) > 4) {
            return false;
        }

        foreach ($parts as $part) {
            if (preg_match('/^(?:0[xX][0-9a-fA-F]+|[0-9]+)$/', $part) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Bindet eine geprüfte URL an die soeben aufgelöste Adresse
     * (Sicherheitsaudit 2026-09-17, ssrf-5): Ohne diese Kopplung löst cURL beim
     * Verbinden erneut auf, und ein Angreifer-DNS mit TTL 0 antwortet der
     * Prüfung öffentlich und dem Verbindungsaufbau mit 127.0.0.1 bzw.
     * 169.254.169.254 (DNS-Rebinding).
     *
     * Rückgabe sind Einträge für `CURLOPT_RESOLVE` (`host:port:ip`). Zur
     * Laufzeit fail-closed: löst der Host nicht auf oder zeigt eine seiner
     * Adressen nach innen, gibt es KEINE Bindung und damit keinen Abruf.
     * IP-Literale und (bei `$allowPrivateNetwork`) ausdrücklich erlaubte
     * interne Ziele brauchen keine Bindung — dort ist nichts zu wechseln bzw.
     * das interne Ziel ist gewollt.
     *
     * @return list<string>|null null = nicht bindbar ⇒ Abruf unterlassen
     */
    public static function pinnedResolution(string $url, bool $allowPrivateNetwork = false): ?array {
        return self::computePins($url, $allowPrivateNetwork);
    }

    /**
     * Bindung für Abrufe, die eine DNS-Störung überstehen sollen
     * (Sicherheitsaudit 2026-10-04, sf-3): wie {@see pinnedResolution()}, aber
     * ein Host, der gerade nicht auflöst, ergibt eine leere Bindung statt null —
     * der Abruf läuft dann ungebunden, `$unresolved` meldet es. Zeigt eine
     * aufgelöste Adresse nach innen, bleibt es bei null: genau diesen Wechsel
     * soll die Bindung verhindern.
     *
     * @param-out bool $unresolved
     * @return list<string>|null null = Ziel zeigt nach innen ⇒ Abruf unterlassen
     */
    public static function tolerantPinnedResolution(string $url, bool &$unresolved = false): ?array {
        $pins = self::computePins($url, false, $unresolved);

        return $unresolved ? [] : $pins;
    }

    /**
     * @param-out bool $unresolved
     * @return list<string>|null
     */
    private static function computePins(string $url, bool $allowPrivateNetwork, bool &$unresolved = false): ?array {
        $unresolved = false;
        $parts = parse_url(trim($url));
        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }

        $rawHost = (string) ($parts['host'] ?? '');
        $host = trim($rawHost, '[]');
        if ($host === '' || (str_starts_with($rawHost, '[') && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false)) {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            // IP-Literal: nichts zu binden — die Prüfung galt bereits der Zieladresse.
            return $allowPrivateNetwork || self::isPubliclyRoutableIp($host) ? [] : null;
        }

        $port = (int) ($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80));
        $ips = self::resolveHost($host);
        if ($ips === []) {
            $unresolved = true;

            return $allowPrivateNetwork ? [] : null;
        }

        if (! $allowPrivateNetwork) {
            foreach ($ips as $ip) {
                if (! self::isPubliclyRoutableIp($ip)) {
                    return null;
                }
            }
        }

        return [$host . ':' . $port . ':' . implode(',', $ips)];
    }

    /**
     * Zusätzlich gesperrte Bereiche, die `FILTER_FLAG_NO_PRIV_RANGE`/
     * `NO_RES_RANGE` durchlassen (Sicherheitsaudit 2026-09-17, ssrf-7):
     * Provider-NAT und Übergangstechniken führen genauso ins interne Netz wie
     * 10/8 — 100.100.100.200 ist der Metadatendienst von Alibaba Cloud.
     *
     * @var list<string>
     */
    private const array EXTRA_BLOCKED_RANGES = [
        '100.64.0.0/10',   // CGNAT (RFC 6598), u. a. Alibaba-Metadaten
        '198.18.0.0/15',   // Benchmarking (RFC 2544)
        '192.0.0.0/24',    // IETF-Protokollzuweisungen (RFC 6890)
        '192.31.196.0/24', // AS112-v4
        '192.52.193.0/24', // AMT
        '192.175.48.0/24', // Direct Delegation AS112
        '64:ff9b::/96',    // NAT64 (RFC 6052)
        '64:ff9b:1::/48',  // lokales NAT64 (RFC 8215)
        '2002::/16',       // 6to4
        '2001::/32',       // Teredo
        '2001:10::/28',    // ORCHID
        '2001:20::/28',    // ORCHIDv2
        'fec0::/10',       // site-local (veraltet, wird noch geroutet)
        '::ffff:0:0/96',   // IPv4-mapped — die v4-Adresse dahinter prüft niemand
    ];

    /**
     * Öffentlich erreichbare Adresse? Toolkit-Prüfung plus die Bereiche, die
     * sie durchlässt ({@see EXTRA_BLOCKED_RANGES}).
     */
    private static function isPubliclyRoutableIp(string $ip): bool {
        if (! IPHelper::isPublicIP($ip)) {
            return false;
        }

        foreach (self::EXTRA_BLOCKED_RANGES as $range) {
            if (IPHelper::isInRange($ip, $range)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Auflösung des Hosts in IP-Adressen (v4 + v6). Ist der Host bereits eine
     * IP-Literal-Angabe, wird diese direkt geprüft.
     *
     * @return list<string>
     */
    private static function resolveHost(string $host): array {
        $host = trim($host, '[]'); // IPv6-Literale wie [::1]
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        if (self::$resolver !== null) {
            return array_values(array_unique((self::$resolver)($host)));
        }

        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = $v4;
        }
        $aaaa = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaa)) {
            foreach ($aaaa as $record) {
                if (! empty($record['ipv6'])) {
                    $ips[] = (string) $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
