<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ProtocolImapConnector.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Protocol;

use App\Models\MailClient\MailAccount;
use App\Services\Mail\Security\{MailHostAddress, MailHostGuard, MailHostRejectedException, MailServer};
use App\Services\MailClient\Imap\Contracts\{ImapConnector, ImapSession};
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use Throwable;
use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;

/**
 * Verbindet wie {@see \App\Services\Mail\ImapMailboxGateway}: Ziel über den
 * {@see MailHostGuard} prüfen, an die geprüfte IP binden, Zertifikat und Namen
 * über `peer_name`/SNI prüfen. Nur `ssl` (TLS sofort) oder `tls` (STARTTLS);
 * die Prüfung des Zertifikats hängt an keinem Feld des Kontos. Der Datenstrom
 * wird erst unverschlüsselt geöffnet und dann umgeschaltet, damit ein
 * gescheiterter TLS-Aufbau als eigener Fehler erkennbar ist.
 */
final readonly class ProtocolImapConnector implements ImapConnector {
    private const int CONNECT_TIMEOUT = 15;
    private const int COMMAND_TIMEOUT = 60;

    public function __construct(private MailHostGuard $guard) {}

    public function open(MailAccount $account): ImapSession {
        $encryption = (string) $account->imap_encryption;
        if (! in_array($encryption, [MailServer::SSL, MailServer::TLS], true)) {
            throw MailHostRejectedException::encryption();
        }
        $address = $this->guard->assertConnectable(new MailServer((string) $account->imap_host, (int) $account->imap_port, $encryption, $account->allowsPrivateNetwork()));
        $protocol = $this->protocol($address, $encryption);
        try {
            $stream = $protocol->createStream('tcp', $address->socketHost(), $address->port, self::CONNECT_TIMEOUT);
        } catch (Throwable) {
            throw new ImapFailure(ImapFailure::CONNECT);
        }
        $protocol->stream = $stream;
        $session = new ProtocolImapSession($protocol, $stream);
        try {
            $session->start($encryption === MailServer::SSL);
            stream_set_timeout($stream, self::COMMAND_TIMEOUT);
            $username = (string) $account->username;
            $session->login($username !== '' ? $username : (string) $account->email_address, (string) $account->password);
        } catch (Throwable $e) {
            $session->close();

            throw $e;
        }

        return $session;
    }

    /** Protokoll mit TLS-Kontext des geprüften Ziels; die Zertifikatsprüfung ist fest eingeschaltet. */
    public function protocol(MailHostAddress $address, string $encryption): ImapProtocol {
        $protocol = new ImapProtocol(new Config, true, $encryption === MailServer::SSL ? 'ssl' : 'starttls');
        $protocol->setSslOptions($address->sslOptions());
        $protocol->setConnectionTimeout(self::CONNECT_TIMEOUT);

        return $protocol;
    }
}
