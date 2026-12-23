<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SmtpMailSenderTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\MailClient\Smtp;

use App\Enums\MailClient\MailSendOutcome;
use App\Models\MailClient\MailAccount;
use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\MailClient\Dto\{MailAddress, OutgoingMail, RemoteAttachment};
use App\Services\MailClient\Smtp\{OutgoingMimeBuilder, SmtpMailSender};
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Tests\TestCase;

/**
 * SMTP-Versand je Konto (MVP-2037): Stufe eines Fehlers im Code
 * (`smtp_<stufe>[:<SMTP-Code>]`), `unknown` nur nach der Übergabe, Transport
 * und Absender je Konto, Bcc nur im Umschlag. Ohne Netz: der Dialog läuft
 * gegen {@see ScriptedSmtpStream}, Hosts werden nur aufgelöst, nie verbunden.
 */
final class SmtpMailSenderTest extends TestCase {
    private const string GREETING = "220 smtp.example.test ESMTP\r\n250-smtp.example.test\r\n250 AUTH PLAIN\r\n";

    protected function setUp(): void {
        parent::setUp();
        $this->app->instance(HostResolver::class, new class implements HostResolver {
            public function resolve(string $host): array {
                return match ($host) {
                    'smtp-a.example.test' => ['93.184.216.34'],
                    'smtp-b.example.test' => ['93.184.216.35'],
                    default => [],
                };
            }
        });
    }

    private function sender(): SmtpMailSender {
        return app(SmtpMailSender::class);
    }

    private function transport(ScriptedSmtpStream $stream): EsmtpTransport {
        $transport = new EsmtpTransport('smtp.example.test', 465, true, null, null, $stream);
        $transport->setUsername('erika@example.test');
        $transport->setPassword('geheim');

        return $transport;
    }

    /** @param array<string, mixed> $attributes */
    private function account(array $attributes): MailAccount {
        return (new MailAccount)->forceFill($attributes + [
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'password' => 'geheim',
        ]);
    }

    /**
     * @param list<MailAddress> $to
     * @param list<MailAddress> $bcc
     */
    private static function mail(string $from, array $to = [], array $bcc = []): OutgoingMail {
        return new OutgoingMail(new MailAddress($from), $to, 'Betreff', '<id3@example.test>', bcc: $bcc);
    }

    public function test_accepted_dialog_sends_envelope_and_dot_stuffed_data(): void {
        $stream = new ScriptedSmtpStream(self::GREETING . "235 ok\r\n250 sender\r\n250 rcpt\r\n250 rcpt\r\n354 go\r\n250 queued\r\n221 bye\r\n");
        $transport = $this->transport($stream);

        $result = $this->sender()->deliver($transport, 'erika@example.test', ['max@example.test', 'geheim@example.test'], "Subject: x\n\n.Zeile\n", 'id1@example.test');

        $this->assertSame(MailSendOutcome::Accepted, $result->outcome);
        $this->assertSame('id1@example.test', $result->internetMessageId);
        $this->assertNull($result->errorCode);
        $this->assertSame("Subject: x\n\n.Zeile\n", $result->sentMime);
        $this->assertStringContainsString("MAIL FROM:<erika@example.test>\r\nRCPT TO:<max@example.test>\r\nRCPT TO:<geheim@example.test>\r\nDATA\r\n", $stream->written);
        $this->assertStringContainsString("Subject: x\r\n\r\n..Zeile\r\n\r\n.\r\nQUIT\r\n", $stream->written);
    }

    /** @return array<string, array{0: string, 1: MailSendOutcome, 2: string}> */
    public static function failures(): array {
        $auth = self::GREETING . "235 ok\r\n";

        return [
            'Verbindung' => ["554 no service\r\n", MailSendOutcome::Rejected, 'smtp_connect:554'],
            'Anmeldung' => [self::GREETING . "535 5.7.8 bad credentials\r\n250 reset\r\n", MailSendOutcome::Rejected, 'smtp_auth:535'],
            'MAIL FROM' => [$auth . "550 sender refused\r\n", MailSendOutcome::Rejected, 'smtp_sender:550'],
            'RCPT TO' => [$auth . "250 ok\r\n550 no such user\r\n", MailSendOutcome::Rejected, 'smtp_recipient:550'],
            'DATA' => [$auth . "250 ok\r\n250 ok\r\n554 no data\r\n", MailSendOutcome::Rejected, 'smtp_data:554'],
            'Inhalt 5xx' => [$auth . "250 ok\r\n250 ok\r\n354 go\r\n552 too big\r\n", MailSendOutcome::Rejected, 'smtp_message:552'],
            'Inhalt 4xx' => [$auth . "250 ok\r\n250 ok\r\n354 go\r\n451 try later\r\n", MailSendOutcome::Rejected, 'smtp_message:451'],
            'Abbruch nach DATA' => [$auth . "250 ok\r\n250 ok\r\n354 go\r\n", MailSendOutcome::Unknown, 'smtp_unknown'],
        ];
    }

    #[DataProvider('failures')]
    public function test_each_stage_names_its_failure(string $replies, MailSendOutcome $outcome, string $code): void {
        $stream = new ScriptedSmtpStream($replies);
        $transport = $this->transport($stream);

        $result = $this->sender()->deliver($transport, 'erika@example.test', ['max@example.test'], "Subject: x\r\n\r\nText\r\n", 'id2@example.test');

        $this->assertSame($outcome, $result->outcome);
        $this->assertSame($code, $result->errorCode);
        $this->assertSame('id2@example.test', $result->internetMessageId);
        // Nur ein offener Ausgang hält die Mail fest: Sie könnte schon im Umlauf sein.
        $this->assertSame($outcome === MailSendOutcome::Unknown ? "Subject: x\r\n\r\nText\r\n" : null, $result->sentMime);
        // Der Transport ist sauber beendet: sein Destruktor schreibt nichts mehr auf den geschlossenen Strom.
        $written = $stream->written;
        unset($transport);
        $this->assertSame($written, $stream->written);
    }

    public function test_each_account_gets_its_own_transport_and_identity(): void {
        $config = config('mail');
        $a = $this->account(['email_address' => 'anna@example.test', 'smtp_host' => 'smtp-a.example.test', 'username' => null, 'password' => 'geheim-a']);
        $b = $this->account(['email_address' => 'bernd@example.test', 'smtp_host' => 'smtp-b.example.test', 'username' => 'login-b', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'password' => 'geheim-b']);

        $transportA = $this->sender()->transport($a);
        $transportB = $this->sender()->transport($b);

        $this->assertNotSame($transportA, $transportB);
        $this->assertSame('anna@example.test', $transportA->getUsername());
        $this->assertSame('geheim-a', $transportA->getPassword());
        $this->assertSame('login-b', $transportB->getUsername());
        $this->assertSame('geheim-b', $transportB->getPassword());
        $streamA = $transportA->getStream();
        $streamB = $transportB->getStream();
        $this->assertInstanceOf(SocketStream::class, $streamA);
        $this->assertInstanceOf(SocketStream::class, $streamB);
        $this->assertSame(['93.184.216.34', 465, true], [$streamA->getHost(), $streamA->getPort(), $streamA->isTLS()]);
        $this->assertSame(['93.184.216.35', 587, false], [$streamB->getHost(), $streamB->getPort(), $streamB->isTLS()]);
        $this->assertTrue($transportB->isTlsRequired());
        $this->assertSame($config, config('mail'), 'Die globale Mail-Konfiguration bleibt unberührt.');
    }

    public function test_refusals_before_any_connection(): void {
        $a = $this->account(['email_address' => 'anna@example.test', 'smtp_host' => 'smtp-a.example.test']);
        $max = [new MailAddress('max@example.test')];

        $foreign = $this->sender()->send($a, self::mail('bernd@example.test', $max));
        $this->assertSame([MailSendOutcome::Rejected, 'smtp_sender_identity', 'id3@example.test'], [$foreign->outcome, $foreign->errorCode, $foreign->internetMessageId]);

        $this->assertSame('smtp_recipient', $this->sender()->send($a, self::mail('anna@example.test'))->errorCode);
        $this->assertSame('smtp_invalid_message', $this->sender()->send($a, self::mail('anna@example.test', [new MailAddress('kein adresse')]))->errorCode);

        $plain = $this->account(['email_address' => 'anna@example.test', 'smtp_host' => 'smtp-a.example.test', 'smtp_port' => 25, 'smtp_encryption' => 'none']);
        $this->assertSame('smtp_host_rejected', $this->sender()->send($plain, self::mail('anna@example.test', $max))->errorCode);

        $unknown = $this->account(['email_address' => 'anna@example.test', 'smtp_host' => 'unbekannt.example.test']);
        $this->assertSame('smtp_host_rejected', $this->sender()->send($unknown, self::mail('anna@example.test', [], $max))->errorCode);
        $this->assertSame('smtp_host_rejected', $this->sender()->check($unknown));
    }

    public function test_mime_keeps_bcc_out_of_the_header_and_threads_valid_ids(): void {
        $mime = app(OutgoingMimeBuilder::class)->build(new OutgoingMail(
            new MailAddress('anna@example.test', 'Anna Beispiel'),
            [new MailAddress('max@example.test')],
            'Re: Angebot',
            '<neu1@example.test>',
            cc: [new MailAddress('cc@example.test')],
            bcc: [new MailAddress('verdeckt@example.test')],
            textBody: 'Hallo',
            htmlBody: '<p>Hallo <img src="cid:logo1@example.test"></p>',
            attachments: [new RemoteAttachment('logo.png', mimeType: 'image/png', contentId: '<logo1@example.test>', isInline: true, content: 'PNG')],
            inReplyTo: '<alt1@example.test>',
            references: ['<start@example.test>', 'kein-id', '<alt1@example.test>'],
        ), CarbonImmutable::parse('2026-12-17 10:00:00', 'UTC'));

        [$head] = explode("\r\n\r\n", $mime, 2);
        $this->assertStringContainsString("Message-ID: <neu1@example.test>\r\n", $head);
        $this->assertStringContainsString("In-Reply-To: <alt1@example.test>\r\n", $head);
        $this->assertStringContainsString("References: <start@example.test> <alt1@example.test>\r\n", $head);
        $this->assertStringContainsString('Date: Thu, 17 Dec 2026 10:00:00 +0000', $head);
        $this->assertStringContainsString('Cc: cc@example.test', $head);
        $this->assertStringNotContainsString('verdeckt@example.test', $mime);
        $this->assertStringNotContainsString('kein-id', $mime);
        $this->assertStringContainsString('Content-ID: <logo1@example.test>', $mime);
    }
}
