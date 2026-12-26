<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ProtocolImapConnectorTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\MailClient\Imap;

use App\Models\MailClient\MailAccount;
use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\Mail\Security\{MailHostAddress, MailHostRejectedException, MailServer};
use App\Services\MailClient\Imap\Protocol\ProtocolImapConnector;
use ReflectionMethod;
use Tests\TestCase;
use Webklex\PHPIMAP\Connection\Protocols\Protocol;

/**
 * Verbindungsaufbau des IMAP-Adapters (MVP-2037): Zertifikat und Name werden
 * immer geprüft, `peer_name` ist der eingetragene Host, gebunden wird an die
 * geprüfte IP; unverschlüsselt oder unauflösbar wird abgewiesen, bevor eine
 * Verbindung entsteht.
 */
final class ProtocolImapConnectorTest extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        $this->app->instance(HostResolver::class, new class implements HostResolver {
            public function resolve(string $host): array {
                return [];
            }
        });
    }

    /** @return array<string, mixed> */
    private static function socketOptions(Protocol $protocol): array {
        $method = new ReflectionMethod(Protocol::class, 'defaultSocketOptions');

        return $method->invoke($protocol, 'tcp');
    }

    public function test_tls_context_always_verifies_the_entered_host(): void {
        $address = new MailHostAddress('imap.example.test', '93.184.216.34', 993);

        foreach ([MailServer::SSL => 'ssl', MailServer::TLS => 'starttls'] as $encryption => $mode) {
            $protocol = app(ProtocolImapConnector::class)->protocol($address, $encryption);

            $this->assertSame($mode, $protocol->getEncryption());
            $ssl = self::socketOptions($protocol)['ssl'];
            $this->assertTrue($ssl['verify_peer']);
            $this->assertTrue($ssl['verify_peer_name']);
            $this->assertFalse($ssl['allow_self_signed']);
            $this->assertSame('imap.example.test', $ssl['peer_name']);
        }
    }

    public function test_plaintext_and_unresolved_hosts_are_refused_without_connecting(): void {
        $account = (new MailAccount)->forceFill([
            'email_address' => 'erika@example.test',
            'imap_host' => 'imap.example.test',
            'imap_port' => 143,
            'imap_encryption' => 'none',
            'password' => 'geheim',
        ]);
        $connector = app(ProtocolImapConnector::class);

        foreach (['none' => 143, 'ssl' => 993] as $encryption => $port) {
            $account->forceFill(['imap_encryption' => $encryption, 'imap_port' => $port]);
            try {
                $connector->open($account);
                $this->fail('Abgewiesen erwartet: ' . $encryption);
            } catch (MailHostRejectedException $e) {
                $this->assertStringNotContainsString('geheim', $e->getMessage());
            }
        }
    }
}
