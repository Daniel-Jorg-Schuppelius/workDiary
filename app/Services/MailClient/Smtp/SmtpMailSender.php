<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SmtpMailSender.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Smtp;

use App\Enums\MailClient\MailSendOutcome;
use App\Models\MailClient\MailAccount;
use App\Services\Mail\Security\{MailHostRejectedException, MailServer};
use App\Services\Mail\Smtp\{SmtpEndpoint, SmtpMailerFactory};
use App\Services\MailClient\Dto\{OutgoingMail, SendResult};
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\{LogicException, RfcComplianceException};
use Throwable;

/**
 * SMTP-Versand eines Mailkontos: Transport je Konto über die
 * {@see SmtpMailerFactory} mit `smtp_*` und den Zugangsdaten des Kontos, nie
 * über die globale Mail-Konfiguration. Genau ein Versuch.
 *
 * Den Dialog führt {@see deliver()} selbst über die öffentlichen Bausteine von
 * symfony/mailer (`start()`, `executeCommand()`, Datenstrom), damit die Stufe
 * eines Fehlers feststeht; `SmtpTransport::doSend()` meldet sie nur im
 * Mitschnitt. Ergebnis (Fehlercode `smtp_<stufe>[:<SMTP-Code>]`, übersetzt
 * wird der Teil vor dem Doppelpunkt aus `mailclient_sync.error.*`):
 *
 * - `accepted`: 250 auf den abschließenden Punkt nach DATA.
 * - `rejected`: abgewiesen bei Verbindung/TLS (`smtp_connect`), Anmeldung
 *   (`smtp_auth`), MAIL FROM (`smtp_sender`), RCPT TO (`smtp_recipient`),
 *   DATA (`smtp_data`) oder mit 4xx/5xx auf den Punkt (`smtp_message`).
 * - `unknown`: nach der 354 auf DATA abgebrochen oder ohne Antwort
 *   (Zeitüberschreitung, Verbindungsende) — die Nachricht kann angekommen sein.
 */
final readonly class SmtpMailSender {
    /** Antworten der Anmeldung (RFC 4954): 454/530/534/535/538, 504 = kein passendes Verfahren. */
    private const array AUTH_CODES = [454, 504, 530, 534, 535, 538];
    private const int CHUNK = 65536;

    public function __construct(
        private SmtpMailerFactory $factory,
        private OutgoingMimeBuilder $builder,
    ) {}

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        $messageId = trim($mail->messageId, " \t<>");
        if (strcasecmp(trim($mail->from->address), trim((string) $account->email_address)) !== 0) {
            return self::rejected($messageId, 'smtp_sender_identity');
        }
        try {
            $mime = $this->builder->build($mail, CarbonImmutable::now());
            $sender = (new Address((string) $account->email_address))->getEncodedAddress();
            $recipients = [];
            foreach ([...$mail->to, ...$mail->cc, ...$mail->bcc] as $address) {
                $encoded = (new Address($address->address))->getEncodedAddress();
                $recipients[mb_strtolower($encoded)] = $encoded;
            }
        } catch (RfcComplianceException|LogicException) {
            return self::rejected($messageId, 'smtp_invalid_message');
        }
        if ($recipients === []) {
            return self::rejected($messageId, 'smtp_recipient');
        }
        try {
            $transport = $this->transport($account);
        } catch (MailHostRejectedException) {
            return self::rejected($messageId, 'smtp_host_rejected');
        }

        return $this->deliver($transport, $sender, array_values($recipients), $mime, $messageId);
    }

    /**
     * Ein SMTP-Durchlauf auf einem fertigen Transport.
     *
     * @param list<string> $recipients Umschlag: An, Cc und Bcc, kodiert
     */
    public function deliver(EsmtpTransport $transport, string $sender, array $recipients, string $mime, string $messageId): SendResult {
        $stage = 'connect';
        try {
            try {
                $transport->start();
            } catch (TransportExceptionInterface $e) {
                return self::rejected($messageId, self::startFailure($e));
            }
            $stage = 'sender';
            $transport->executeCommand('MAIL FROM:<' . $sender . ">\r\n", [250]);
            $stage = 'recipient';
            foreach ($recipients as $recipient) {
                $transport->executeCommand('RCPT TO:<' . $recipient . ">\r\n", [250, 251, 252]);
            }
            $stage = 'data';
            $transport->executeCommand("DATA\r\n", [354]);
            $stage = 'message';
            $stream = $transport->getStream();
            foreach (self::dataChunks($mime) as $chunk) {
                $stream->write($chunk, false);
            }
            $stream->flush();
            $transport->executeCommand("\r\n.\r\n", [250]);
        } catch (Throwable $e) {
            // stop() statt terminate(): sonst schriebe der Destruktor QUIT auf den geschlossenen Strom.
            $transport->stop();
            $code = $e instanceof TransportExceptionInterface ? (int) $e->getCode() : 0;
            if ($stage !== 'message') {
                return self::rejected($messageId, 'smtp_' . $stage . ($code > 0 ? ':' . $code : ''));
            }

            return $code >= 400 && $code < 600
                ? self::rejected($messageId, 'smtp_message:' . $code)
                : new SendResult(MailSendOutcome::Unknown, $messageId, errorCode: 'smtp_unknown', sentMime: $mime);
        }
        $transport->stop();

        return new SendResult(MailSendOutcome::Accepted, $messageId, sentMime: $mime);
    }

    /**
     * Verbindung, TLS und Anmeldung prüfen (EHLO, AUTH); null = in Ordnung,
     * sonst Fehlercode ohne SMTP-Code, weil der Prüfdialog nur reine Schlüssel übersetzt.
     */
    public function check(MailAccount $account): ?string {
        try {
            $transport = $this->transport($account);
        } catch (MailHostRejectedException) {
            return 'smtp_host_rejected';
        }
        try {
            $transport->start();
        } catch (TransportExceptionInterface $e) {
            return Str::before(self::startFailure($e), ':');
        }
        $transport->stop();

        return null;
    }

    /** @throws MailHostRejectedException */
    public function transport(MailAccount $account): EsmtpTransport {
        $encryption = (string) $account->smtp_encryption;
        if (! in_array($encryption, [MailServer::SSL, MailServer::TLS], true)) {
            throw MailHostRejectedException::encryption();
        }
        $username = (string) $account->username;

        return $this->factory->transport(new SmtpEndpoint(
            new MailServer((string) $account->smtp_host, (int) $account->smtp_port, $encryption, $account->allowsPrivateNetwork()),
            $username !== '' ? $username : (string) $account->email_address,
            (string) $account->password,
        ));
    }

    private static function startFailure(TransportExceptionInterface $e): string {
        $code = (int) $e->getCode();

        return match (true) {
            in_array($code, self::AUTH_CODES, true) => 'smtp_auth:' . $code,
            $code > 0 => 'smtp_connect:' . $code,
            default => 'smtp_connect',
        };
    }

    private static function rejected(string $messageId, string $errorCode): SendResult {
        return new SendResult(MailSendOutcome::Rejected, $messageId, errorCode: $errorCode);
    }

    /**
     * DATA-Inhalt mit CRLF und Punkt-Verdopplung (RFC 5321 4.5.2), wie `SmtpTransport::encodeData()`.
     *
     * @return Generator<int, string>
     */
    private static function dataChunks(string $mime): Generator {
        $data = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $mime);
        $data = str_replace("\r\n.", "\r\n..", str_starts_with($data, '.') ? '.' . $data : $data);
        for ($offset = 0; $offset < strlen($data); $offset += self::CHUNK) {
            yield substr($data, $offset, self::CHUNK);
        }
    }
}
