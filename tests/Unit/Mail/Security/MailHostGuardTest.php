<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHostGuardTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Mail\Security;

use App\Contracts\Integration\NothingSent;
use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\Mail\Security\{MailHostGuard, MailHostRejectedException, MailServer};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Netzschutz für IMAP- und SMTP-Server: Speichern ohne DNS, Verbinden mit
 * (hier fest vorgegebenem) DNS, Freigabe für das eigene Netz, Klartext nur intern.
 */
final class MailHostGuardTest extends TestCase {
    /** @var array<string, list<string>> */
    private array $dns = [
        'localhost' => ['127.0.0.1', '::1'],
        'imap.example.test' => ['93.184.216.34'],
        'v6.example.test' => ['2606:2800:220:1:248:1893:25c8:1946'],
        'rebind.example.test' => ['10.0.0.5'],
        'mixed.example.test' => ['93.184.216.34', '127.0.0.1'],
        'metadata.example.test' => ['169.254.169.254'],
        'mapped.example.test' => ['::ffff:127.0.0.1'],
        'lan.example.test' => ['192.168.1.20'],
        'xn--bcher-kva.example.test' => ['93.184.216.35'],
        'garbage.example.test' => ['kein-ip'],
    ];

    /** @var HostResolver&object{lookups: list<string>} */
    private HostResolver $resolver;

    private MailHostGuard $guard;

    protected function setUp(): void {
        parent::setUp();
        config(['plugins.allow_private_network_opt_in' => true]);
        $this->resolver = new class($this->dns) implements HostResolver {
            /** @var list<string> */
            public array $lookups = [];

            /** @param array<string, list<string>> $dns */
            public function __construct(private readonly array $dns) {}

            public function resolve(string $host): array {
                $this->lookups[] = $host;

                return $this->dns[$host] ?? [];
            }
        };
        $this->guard = new MailHostGuard($this->resolver);
    }

    /** @return array<string, array{string}> */
    public static function internalLiterals(): array {
        return [
            'localhost' => ['localhost'],
            'Loopback v4' => ['127.0.0.1'],
            'Loopback v6' => ['::1'],
            'Loopback v6 in Klammern' => ['[::1]'],
            'privat 10/8' => ['10.0.0.5'],
            'privat 192.168/16' => ['192.168.1.10'],
            'Cloud-Metadaten' => ['169.254.169.254'],
            'IPv6 ULA' => ['fd00::1'],
            'IPv6 link-local' => ['fe80::1'],
            'IPv4-mapped' => ['::ffff:10.0.0.1'],
            'CGNAT' => ['100.100.100.200'],
            'Hex-Schreibweise' => ['0x7f000001'],
            'Dezimal-Schreibweise' => ['2130706433'],
            'Kurzform' => ['127.1'],
        ];
    }

    #[DataProvider('internalLiterals')]
    public function test_internal_targets_are_rejected_when_saving_and_connecting(string $host): void {
        $this->assertRejected(fn () => $this->guard->assertStorable(new MailServer($host, 993, 'ssl')), MailHostRejectedException::FIELD_HOST);
        $this->assertRejected(fn () => $this->guard->assertConnectable(new MailServer($host, 993, 'ssl')), MailHostRejectedException::FIELD_HOST);
        $this->assertSame([], $this->resolver->lookups, 'Ein internes Ziel wird ohne Namensauflösung abgewiesen.');
    }

    public function test_public_host_is_bound_to_the_checked_address(): void {
        $this->guard->assertStorable(new MailServer(' IMAP.example.test ', 993, 'ssl'));
        $this->assertSame([], $this->resolver->lookups, 'Speichern löst nicht auf.');

        $address = $this->guard->assertConnectable(new MailServer('IMAP.example.test', 993, 'ssl'));

        $this->assertSame(['imap.example.test'], $this->resolver->lookups);
        $this->assertSame('imap.example.test', $address->host);
        $this->assertSame('93.184.216.34', $address->ip);
        $this->assertSame('93.184.216.34', $address->socketHost());
        $this->assertSame(993, $address->port);
        $this->assertSame([
            'peer_name' => 'imap.example.test',
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'SNI_enabled' => true,
        ], $address->sslOptions());
    }

    public function test_ipv6_address_is_bracketed_for_the_socket(): void {
        $address = $this->guard->assertConnectable(new MailServer('v6.example.test', 465, 'ssl'));

        $this->assertSame('[2606:2800:220:1:248:1893:25c8:1946]', $address->socketHost());
        $this->assertSame('v6.example.test', $address->sslOptions()['peer_name']);
    }

    public function test_public_ip_literal_needs_no_lookup(): void {
        $address = $this->guard->assertConnectable(new MailServer('[2606:2800:220:1:248:1893:25c8:1946]', 993, 'tls'));

        $this->assertSame([], $this->resolver->lookups);
        $this->assertSame('2606:2800:220:1:248:1893:25c8:1946', $address->host);
        $this->assertSame('[2606:2800:220:1:248:1893:25c8:1946]', $address->socketHost());
    }

    /** @return array<string, array{string}> */
    public static function namesResolvingInside(): array {
        return [
            'DNS auf privates Netz' => ['rebind.example.test'],
            'eine von zwei Adressen intern' => ['mixed.example.test'],
            'DNS auf Cloud-Metadaten' => ['metadata.example.test'],
            'DNS auf IPv4-mapped Loopback' => ['mapped.example.test'],
            'Resolver liefert keine Adresse' => ['garbage.example.test'],
        ];
    }

    #[DataProvider('namesResolvingInside')]
    public function test_a_name_resolving_inside_is_stored_but_never_connected(string $host): void {
        $this->guard->assertStorable(new MailServer($host, 993, 'ssl'));

        $this->assertRejected(fn () => $this->guard->assertConnectable(new MailServer($host, 993, 'ssl')), MailHostRejectedException::FIELD_HOST);
    }

    public function test_unresolvable_name_is_rejected_at_runtime(): void {
        $this->guard->assertStorable(new MailServer('unbekannt.example.test', 993, 'ssl'));

        $e = $this->assertRejected(fn () => $this->guard->assertConnectable(new MailServer('unbekannt.example.test', 993, 'ssl')), MailHostRejectedException::FIELD_HOST);
        $this->assertSame(__('mail.host_guard.unresolved', ['host' => 'unbekannt.example.test']), $e->getMessage());
    }

    public function test_private_network_needs_opt_in_and_operator_permission(): void {
        $lan = new MailServer('lan.example.test', 143, 'tls', allowPrivateNetwork: true);
        $literal = new MailServer('192.168.1.20', 143, 'tls', allowPrivateNetwork: true);

        $this->guard->assertStorable($literal);
        $this->assertSame('192.168.1.20', $this->guard->assertConnectable($lan)->ip);
        $this->assertSame('192.168.1.20', $this->guard->assertConnectable($literal)->ip);
        $this->assertSame('127.0.0.1', $this->guard->assertConnectable(new MailServer('127.0.0.1', 1025, 'ssl', allowPrivateNetwork: true))->ip);

        config(['plugins.allow_private_network_opt_in' => false]);

        $e = $this->assertRejected(fn () => $this->guard->assertStorable($literal), MailHostRejectedException::FIELD_HOST);
        $this->assertStringNotContainsString(__('mail.field.private_network'), $e->getMessage(), 'Ohne Betreiberfreigabe kein Hinweis auf die Freigabe.');
        $this->assertRejected(fn () => $this->guard->assertConnectable($lan), MailHostRejectedException::FIELD_HOST);
    }

    public function test_rejection_names_the_opt_in_when_the_operator_allows_it(): void {
        $e = $this->assertRejected(fn () => $this->guard->assertStorable(new MailServer('10.0.0.5', 993, 'ssl')), MailHostRejectedException::FIELD_HOST);

        $this->assertStringContainsString(__('mail.field.private_network'), $e->getMessage());
    }

    public function test_plaintext_only_inside_the_own_network(): void {
        // Ohne Freigabe nie Klartext, auch nicht zu einem öffentlichen Server.
        $this->assertRejected(fn () => $this->guard->assertStorable(new MailServer('imap.example.test', 143, 'none')), MailHostRejectedException::FIELD_ENCRYPTION);
        $this->assertRejected(fn () => $this->guard->assertConnectable(new MailServer('imap.example.test', 143, 'none')), MailHostRejectedException::FIELD_ENCRYPTION);

        // Mit Freigabe: öffentliches Literal schon beim Speichern, öffentlicher Name beim Verbinden abgewiesen.
        $this->assertRejected(fn () => $this->guard->assertStorable(new MailServer('93.184.216.34', 143, 'none', allowPrivateNetwork: true)), MailHostRejectedException::FIELD_ENCRYPTION);
        $this->guard->assertStorable(new MailServer('imap.example.test', 143, 'none', allowPrivateNetwork: true));
        $this->assertRejected(fn () => $this->guard->assertConnectable(new MailServer('imap.example.test', 143, 'none', allowPrivateNetwork: true)), MailHostRejectedException::FIELD_ENCRYPTION);
        $this->assertRejected(fn () => $this->guard->assertConnectable(new MailServer('mixed.example.test', 143, 'none', allowPrivateNetwork: true)), MailHostRejectedException::FIELD_ENCRYPTION);

        // Intern mit Freigabe: erlaubt.
        $this->guard->assertStorable(new MailServer('lan.example.test', 25, 'none', allowPrivateNetwork: true));
        $this->assertSame('192.168.1.20', $this->guard->assertConnectable(new MailServer('lan.example.test', 25, 'none', allowPrivateNetwork: true))->ip);
        $this->assertSame('127.0.0.1', $this->guard->assertConnectable(new MailServer('localhost', 25, 'none', allowPrivateNetwork: true))->ip);
    }

    /** @return array<string, array{int}> */
    public static function invalidPorts(): array {
        return ['null' => [0], 'negativ' => [-1], 'zu groß' => [65536]];
    }

    #[DataProvider('invalidPorts')]
    public function test_port_must_be_between_1_and_65535(int $port): void {
        $this->assertRejected(fn () => $this->guard->assertStorable(new MailServer('imap.example.test', $port, 'ssl')), MailHostRejectedException::FIELD_PORT);
        $this->assertRejected(fn () => $this->guard->assertConnectable(new MailServer('imap.example.test', $port, 'ssl')), MailHostRejectedException::FIELD_PORT);
    }

    public function test_unknown_encryption_is_rejected(): void {
        foreach (['starttls', 'SSL', ''] as $encryption) {
            $this->assertRejected(fn () => $this->guard->assertStorable(new MailServer('imap.example.test', 993, $encryption)), MailHostRejectedException::FIELD_ENCRYPTION);
        }
    }

    /** @return array<string, array{string}> */
    public static function malformedHosts(): array {
        return [
            'leer' => [''],
            'mit Port' => ['imap.example.test:993'],
            'mit Schema' => ['imaps://imap.example.test'],
            'Leerzeichen' => ['imap example.test'],
            'Zeilenumbruch' => ["imap.example.test\r\nRCPT TO:<x@example.test>"],
            'IPv6 mit Zone' => ['fe80::1%eth0'],
        ];
    }

    #[DataProvider('malformedHosts')]
    public function test_malformed_host_is_rejected(string $host): void {
        $this->assertRejected(fn () => $this->guard->assertStorable(new MailServer($host, 993, 'ssl')), MailHostRejectedException::FIELD_HOST);
        $this->assertRejected(fn () => $this->guard->assertConnectable(new MailServer($host, 993, 'ssl')), MailHostRejectedException::FIELD_HOST);
        $this->assertSame([], $this->resolver->lookups);
    }

    public function test_international_name_is_resolved_and_verified_in_ascii(): void {
        $address = $this->guard->assertConnectable(new MailServer('Bücher.example.test', 993, 'ssl'));

        $this->assertSame(['xn--bcher-kva.example.test'], $this->resolver->lookups);
        $this->assertSame('xn--bcher-kva.example.test', $address->sslOptions()['peer_name']);
    }

    /** @param \Closure(): mixed $call */
    private function assertRejected(\Closure $call, string $field): MailHostRejectedException {
        try {
            $call();
        } catch (MailHostRejectedException $e) {
            $this->assertSame($field, $e->field, $e->getMessage());
            $this->assertInstanceOf(NothingSent::class, $e);

            return $e;
        }

        $this->fail('Erwartet: MailHostRejectedException am Feld ' . $field);
    }
}
