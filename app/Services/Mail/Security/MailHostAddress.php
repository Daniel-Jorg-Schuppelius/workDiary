<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHostAddress.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Security;

/**
 * Geprüftes Verbindungsziel aus {@see MailHostGuard::assertConnectable()}.
 * Die Verbindung geht an `$ip`, nicht an den Namen: ein zweiter DNS-Lookup beim
 * Verbinden könnte sonst auf ein internes Ziel umlenken (DNS-Rebinding). Das
 * Zertifikat wird trotzdem gegen den eingetragenen Namen geprüft.
 */
final readonly class MailHostAddress {
    /**
     * @param  string  $host  eingetragener Name (ASCII) bzw. IP-Literal ohne Klammern
     * @param  string  $ip  geprüfte Adresse, an die verbunden wird
     */
    public function __construct(
        public string $host,
        public string $ip,
        public int $port,
    ) {}

    /** Host für `stream_socket_client`: IPv6 in eckigen Klammern. */
    public function socketHost(): string {
        return str_contains($this->ip, ':') ? '[' . $this->ip . ']' : $this->ip;
    }

    /**
     * TLS-Kontext: Zertifikat und Name werden immer geprüft (nicht abschaltbar),
     * SNI und Namensprüfung laufen über `peer_name`.
     *
     * @return array{peer_name: string, verify_peer: true, verify_peer_name: true, allow_self_signed: false, SNI_enabled: true}
     */
    public function sslOptions(): array {
        return [
            'peer_name' => $this->host,
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'SNI_enabled' => true,
        ];
    }
}
