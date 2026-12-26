<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SmtpMailerFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Smtp;

use App\Services\Mail\Security\{MailHostGuard, MailHostRejectedException, MailServer};
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/**
 * Eigener SMTP-Transport je Konto (Feature 209), ohne `config('mail')` zur
 * Laufzeit zu ändern. Der Host wird vor dem Aufbau über den
 * {@see MailHostGuard} geprüft, der Transport verbindet an die geprüfte
 * Adresse. `send()` des Transports liefert die `SentMessage` mit Message-ID;
 * ein `Symfony\Component\Mailer\Mailer` ohne Bus täte nichts anderes.
 *
 * Der Transport verbindet erst beim ersten Senden. Zwischen Prüfung und Senden
 * soll deshalb kein langer Abstand liegen: je Versand einen neuen holen.
 */
final class SmtpMailerFactory {
    /** Verbindungsaufbau und jede einzelne Antwort des Servers. */
    public const float TIMEOUT_SECONDS = 30.0;

    public function __construct(private readonly MailHostGuard $guard) {}

    /** @throws MailHostRejectedException */
    public function transport(SmtpEndpoint $endpoint, float $timeout = self::TIMEOUT_SECONDS): EsmtpTransport {
        $address = $this->guard->assertConnectable($endpoint->server);
        $encryption = $endpoint->server->encryption;

        $transport = new EsmtpTransport($address->socketHost(), $address->port, $encryption === MailServer::SSL);
        // `none` heißt ohne TLS: ein STARTTLS mit Pflichtprüfung scheiterte am Zertifikat eines internen Servers.
        $transport->setAutoTls($encryption === MailServer::TLS);
        $transport->setRequireTls($encryption !== MailServer::NONE);

        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout($timeout);
            $stream->setStreamOptions(['ssl' => $address->sslOptions()]);
        }

        if (($endpoint->username ?? '') !== '') {
            $transport->setUsername((string) $endpoint->username);
            $transport->setPassword((string) $endpoint->password);
        }

        $localDomain = (string) config('mail.mailers.smtp.local_domain', '');
        if ($localDomain !== '') {
            $transport->setLocalDomain($localDomain);
        }

        return $transport;
    }
}
