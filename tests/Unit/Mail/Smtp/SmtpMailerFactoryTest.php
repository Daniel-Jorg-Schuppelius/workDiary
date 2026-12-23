<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SmtpMailerFactoryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Mail\Smtp;

use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\Mail\Security\{MailHostRejectedException, MailServer};
use App\Services\Mail\Smtp\{SmtpEndpoint, SmtpMailerFactory};
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Tests\TestCase;

/**
 * SMTP-Transport je Konto: geprüfter Host, Bindung an die geprüfte Adresse,
 * Zertifikatsprüfung fest an, Verschlüsselungsart wie eingetragen. Der
 * Transport verbindet erst beim Senden, die Tests brauchen kein Netz.
 */
final class SmtpMailerFactoryTest extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        config(['plugins.allow_private_network_opt_in' => true]);
        $this->app->instance(HostResolver::class, new class implements HostResolver {
            public function resolve(string $host): array {
                return match ($host) {
                    'smtp.example.test' => ['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946'],
                    'v6.example.test' => ['2606:2800:220:1:248:1893:25c8:1946'],
                    'relay.example.test' => ['192.168.1.25'],
                    default => [],
                };
            }
        });
    }

    public function test_ssl_connects_encrypted_to_the_checked_address(): void {
        $mailConfig = config('mail');

        $transport = app(SmtpMailerFactory::class)->transport(new SmtpEndpoint(
            new MailServer('smtp.example.test', 465, MailServer::SSL),
            'konto@example.test',
            'geheim',
        ));

        $stream = $this->stream($transport);
        $this->assertSame('93.184.216.34', $stream->getHost());
        $this->assertSame(465, $stream->getPort());
        $this->assertTrue($stream->isTLS());
        $this->assertTrue($transport->isTlsRequired());
        $this->assertSame(SmtpMailerFactory::TIMEOUT_SECONDS, $stream->getTimeout());
        $this->assertSame([
            'peer_name' => 'smtp.example.test',
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'SNI_enabled' => true,
        ], $stream->getStreamOptions()['ssl']);
        $this->assertSame('konto@example.test', $transport->getUsername());
        $this->assertSame('geheim', $transport->getPassword());
        $this->assertSame($mailConfig, config('mail'), 'Die globale Mail-Konfiguration bleibt unberührt.');
    }

    public function test_tls_requires_starttls(): void {
        $transport = app(SmtpMailerFactory::class)->transport(new SmtpEndpoint(new MailServer('smtp.example.test', 587, MailServer::TLS)));

        $stream = $this->stream($transport);
        $this->assertFalse($stream->isTLS());
        $this->assertTrue($transport->isAutoTls());
        $this->assertTrue($transport->isTlsRequired());
        $this->assertSame(587, $stream->getPort());
        $this->assertSame('', $transport->getUsername(), 'Ohne Benutzername keine Anmeldung.');
    }

    public function test_none_is_plain_and_only_inside_the_own_network(): void {
        $factory = app(SmtpMailerFactory::class);

        $transport = $factory->transport(new SmtpEndpoint(new MailServer('relay.example.test', 25, MailServer::NONE, allowPrivateNetwork: true)));
        $stream = $this->stream($transport);
        $this->assertSame('192.168.1.25', $stream->getHost());
        $this->assertFalse($stream->isTLS());
        $this->assertFalse($transport->isAutoTls());
        $this->assertFalse($transport->isTlsRequired());

        $this->expectException(MailHostRejectedException::class);
        $factory->transport(new SmtpEndpoint(new MailServer('smtp.example.test', 25, MailServer::NONE, allowPrivateNetwork: true)));
    }

    public function test_ipv6_address_is_bracketed(): void {
        $transport = app(SmtpMailerFactory::class)->transport(new SmtpEndpoint(new MailServer('v6.example.test', 465, MailServer::SSL)), 10.0);

        $stream = $this->stream($transport);
        $this->assertSame('[2606:2800:220:1:248:1893:25c8:1946]', $stream->getHost());
        $this->assertSame(10.0, $stream->getTimeout());
    }

    public function test_local_domain_comes_from_the_mail_config(): void {
        config(['mail.mailers.smtp.local_domain' => 'app.example.test']);

        $transport = app(SmtpMailerFactory::class)->transport(new SmtpEndpoint(new MailServer('smtp.example.test', 465, MailServer::SSL)));

        $this->assertSame('app.example.test', $transport->getLocalDomain());
    }

    public function test_internal_server_is_rejected_before_a_transport_exists(): void {
        $factory = app(SmtpMailerFactory::class);

        foreach (['relay.example.test', '127.0.0.1', 'localhost', 'unbekannt.example.test'] as $host) {
            try {
                $factory->transport(new SmtpEndpoint(new MailServer($host, 587, MailServer::TLS)));
                $this->fail('Erwartet: Abweisung von ' . $host);
            } catch (MailHostRejectedException $e) {
                $this->assertSame(MailHostRejectedException::FIELD_HOST, $e->field);
            }
        }
    }

    public function test_password_is_hidden_in_debug_output(): void {
        $endpoint = new SmtpEndpoint(new MailServer('smtp.example.test', 465, MailServer::SSL), 'konto@example.test', 'geheim');

        $this->assertStringNotContainsString('geheim', print_r($endpoint, true));
    }

    private function stream(EsmtpTransport $transport): SocketStream {
        $stream = $transport->getStream();
        $this->assertInstanceOf(SocketStream::class, $stream);

        return $stream;
    }
}
