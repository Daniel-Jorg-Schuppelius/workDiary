<?php
/*
 * Created on   : Sun Jun 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : UrlSafetyTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Unit\Support;

use App\Support\UrlSafety;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class UrlSafetyTest extends TestCase {
    /** @return array<string, array{string, bool}> */
    public static function configTargets(): array {
        return [
            'public hostname'          => ['https://hooks.example.com/in', true],
            'http hostname'            => ['http://example.org/path', true],
            'nicht auflösbarer host'   => ['https://nicht-existent.invalid/x', true], // DNS erst zur Laufzeit
            'localhost'                => ['http://localhost/x', false],
            'loopback v4 literal'      => ['http://127.0.0.1/x', false],
            'loopback v6 literal'      => ['http://[::1]/x', false],
            'private 10.x literal'     => ['http://10.0.0.5/x', false],
            'private 192.168 literal'  => ['https://192.168.1.10/x', false],
            'cloud-metadata literal'   => ['http://169.254.169.254/latest/meta-data/', false],
            'kein schema'              => ['ftp://example.com/x', false],
            'leerer host'              => ['https:///pfad', false],
            'müll'                     => ['nonsense', false],
        ];
    }

    #[DataProvider('configTargets')]
    public function test_acceptable_external_http_url(string $url, bool $expected): void {
        $this->assertSame($expected, UrlSafety::isAcceptableExternalHttpUrl($url), $url);
    }

    public function test_runtime_check_blocks_ip_literals_in_internal_ranges(): void {
        // Laufzeit-Guard: IP-Literale lösen auf sich selbst auf → privat = blockiert.
        $this->assertFalse(UrlSafety::isPubliclyRoutableHttpUrl('http://127.0.0.1/x'));
        $this->assertFalse(UrlSafety::isPubliclyRoutableHttpUrl('http://10.1.2.3/x'));
        $this->assertFalse(UrlSafety::isPubliclyRoutableHttpUrl('http://169.254.169.254/'));
        $this->assertFalse(UrlSafety::isPubliclyRoutableHttpUrl('http://[::1]/x'));
        // Öffentliche IP-Literale sind erlaubt.
        $this->assertTrue(UrlSafety::isPubliclyRoutableHttpUrl('https://8.8.8.8/x'));
    }

    /** @return array<string, array{string, bool}> */
    public static function redirectTargets(): array {
        return [
            'relativer pfad'        => ['/diary/123', true],
            'relativ mit query'     => ['/notifications?tab=open', true],
            'same-origin absolut'   => ['https://app.local/diary', true],
            'fremder host'          => ['https://evil.example/phish', false],
            'protokoll-relativ'     => ['//evil.example/phish', false],
            'backslash-trick'       => ['/\\evil.example', false],
            'backslash-authority'   => ['https://evil.example\\@app.local', false],
            'tab-trick'             => ["/\t/evil.example", false],
            'zeilenumbruch'         => ["/diary\r\nLocation: https://evil.example", false],
            'userinfo'              => ['https://evil.example@app.local/diary', false],
            'fremdes schema'        => ['javascript://app.local/%0Aalert(1)', false],
            'leer'                  => ['', false],
        ];
    }

    #[DataProvider('redirectTargets')]
    public function test_same_origin_or_relative(string $url, bool $expected): void {
        $this->assertSame($expected, UrlSafety::isSameOriginOrRelative($url, 'app.local'), $url);
    }

    /**
     * Sicherheitsaudit 2026-09-17 (ssrf-5): Prüfung und Verbindung müssen
     * dieselbe Adresse benutzen, sonst wechselt ein Angreifer-DNS dazwischen.
     */
    /** sf-3: die tolerante Bindung übersteht eine DNS-Störung, aber kein Ziel im internen Netz. */
    public function test_tolerant_pinned_resolution_only_tolerates_an_unresolvable_host(): void {
        $unresolved = false;
        $this->assertSame([], UrlSafety::tolerantPinnedResolution('https://kein-eintrag.invalid/api', $unresolved));
        $this->assertTrue($unresolved, 'Ein Host ohne DNS-Eintrag läuft ungebunden weiter und wird gemeldet.');

        $this->assertNull(UrlSafety::tolerantPinnedResolution('https://127.0.0.1/api', $unresolved));
        $this->assertFalse($unresolved, 'Eine interne Adresse ist keine Störung, sondern das, was die Bindung verhindern soll.');

        $this->assertSame([], UrlSafety::tolerantPinnedResolution('https://93.184.216.34/api', $unresolved));
        $this->assertFalse($unresolved);
        $this->assertNull(UrlSafety::tolerantPinnedResolution('ftp://example.com/api', $unresolved));
    }

    /** Sicherheitsprüfung Welle 4 (Phase 206): IPv6 mit Zonen-ID löst nicht auf, curl verbindet aber. */
    public function test_ipv6_zone_ids_are_rejected(): void {
        foreach (['http://[::1%25lo]/', 'http://[fe80::1%25eth0]:8080/feed', 'http://[::ffff:127.0.0.1%251]/'] as $url) {
            $this->assertFalse(UrlSafety::isPubliclyRoutableHttpUrl($url), $url);
            $unresolved = false;
            $this->assertNull(UrlSafety::tolerantPinnedResolution($url, $unresolved), $url);
            $this->assertNull(UrlSafety::pinnedResolution($url), $url);
        }
        $this->assertTrue(UrlSafety::isPubliclyRoutableHttpUrl('https://[2606:4700:4700::1111]/'));
    }

    public function test_pinned_resolution_is_fail_closed(): void {
        $this->assertNull(UrlSafety::pinnedResolution('https://kein-eintrag.invalid/hook'));
        $this->assertNull(UrlSafety::pinnedResolution('https://127.0.0.1/hook'));
        $this->assertNull(UrlSafety::pinnedResolution('ftp://example.com/hook'));

        // IP-Literale sind bereits die Zieladresse — nichts zu binden.
        $this->assertSame([], UrlSafety::pinnedResolution('https://93.184.216.34/hook'));
        // Ausdrücklich freigegebenes internes Ziel bleibt erreichbar.
        $this->assertSame([], UrlSafety::pinnedResolution('http://192.168.0.5:8080/hook', true));
    }

    public function test_a_name_resolving_into_a_blocked_range_is_rejected_and_pinned_to_nothing(): void {
        UrlSafety::resolveHostsUsing(static fn (string $host): array => $host === 'api.github.com' ? ['64:ff9b::1414:7748'] : ['93.184.216.34']);

        $this->assertFalse(UrlSafety::isPubliclyRoutableHttpUrl('https://api.github.com/user'));
        $this->assertNull(UrlSafety::pinnedResolution('https://api.github.com/user'));
        $this->assertTrue(UrlSafety::isPubliclyRoutableHttpUrl('https://gitlab.com/api/v4'));
    }

    /**
     * Sicherheitsaudit 2026-09-17 (ssrf-7): CGNAT, NAT64, 6to4 und Teredo
     * gelten der PHP-Filterprüfung als öffentlich, führen aber ins interne Netz
     * (100.100.100.200 ist der Metadatendienst von Alibaba Cloud).
     */
    public function test_transition_and_carrier_ranges_are_not_public(): void {
        foreach ([
            'http://100.100.100.200/latest/meta-data/',
            'http://198.18.0.1/',
            'http://192.0.0.1/',
            'http://[64:ff9b::7f00:1]/',
            'http://[2002:7f00:1::]/',
            'http://[2001:0:1::]/',
            'http://[fec0::1]/',
        ] as $url) {
            $this->assertFalse(UrlSafety::isPubliclyRoutableHttpUrl($url), $url . ' darf nicht als öffentlich gelten.');
            $this->assertNull(UrlSafety::pinnedResolution($url), $url . ' darf nicht gebunden werden.');
        }
    }

    /** Konsolidierungs-Audit 2026-10-21, ko-05: Betreiber-Vorgabe ja, Org-Adresse nur mit Opt-in und Instanzschalter. */
    public function test_operator_target_allows_private_network_only_for_the_default_or_with_opt_in(): void {
        config(['routing.osrm.base_url' => 'http://localhost:5000/', 'plugins.allow_private_network_opt_in' => true]);
        $organization = new \App\Models\Platform\Organization(['settings' => []]);
        app()->instance('currentOrganization', $organization);

        $this->assertTrue(UrlSafety::operatorTargetAllowed('http://localhost:5000', 'routing.osrm.base_url'));
        $this->assertFalse(UrlSafety::operatorTargetAllowed('http://10.0.0.5:5000', 'routing.osrm.base_url'));

        $organization->settings = ['routing' => ['allow_private_network' => true]];
        $this->assertTrue(UrlSafety::operatorTargetAllowed('http://10.0.0.5:5000', 'routing.osrm.base_url'));

        config(['plugins.allow_private_network_opt_in' => false]);
        $this->assertFalse(UrlSafety::operatorTargetAllowed('http://10.0.0.5:5000', 'routing.osrm.base_url'));
        $this->assertTrue(UrlSafety::operatorTargetAllowed('http://localhost:5000/', 'routing.osrm.base_url'));
    }

    /** Die Regel steht an einer Stelle; eine vierte Kopie ohne Instanzschalter war der Befund. */
    public function test_private_network_setting_is_read_only_by_url_safety(): void {
        $hits = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || str_ends_with($file->getPathname(), 'app/Support/UrlSafety.php')) {
                continue;
            }
            if (str_contains((string) file_get_contents($file->getPathname()), "'routing.allow_private_network'")) {
                $hits[] = $file->getPathname();
            }
        }

        $this->assertSame([], $hits, 'routing.allow_private_network nur über UrlSafety::operatorTargetAllowed() lesen.');
    }
}
