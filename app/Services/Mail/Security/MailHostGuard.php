<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHostGuard.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Security;

use App\Services\Mail\Security\Contracts\HostResolver;
use App\Support\UrlSafety;

/**
 * Netzschutz für IMAP- und SMTP-Server (Mail-Eingang und Mailclient).
 *
 * - Speichern ({@see assertStorable()}): ohne DNS, damit der Dialog nicht an
 *   einem langsamen Resolver hängt. Abgewiesen werden Loopback-Namen, interne
 *   IP-Literale und Zahlenschreibweisen wie `0x7f000001`.
 * - Verbinden ({@see assertConnectable()}): vor jedem Verbindungsaufbau mit
 *   DNS; jede Adresse muss öffentlich sein. Die Verbindung wird an die geprüfte
 *   Adresse gebunden.
 *
 * Interne Ziele nur mit Freigabe am Datensatz und nur, wenn der Betreiber sie
 * zulässt (`plugins.allow_private_network_opt_in`). Klartext (`none`) nur zu
 * Adressen im eigenen Netz: über das Internet ginge das Passwort offen.
 * Die Zertifikatsprüfung ist nicht abschaltbar ({@see MailHostAddress::sslOptions()}).
 */
final class MailHostGuard {
    public function __construct(private readonly HostResolver $resolver) {}

    /** @throws MailHostRejectedException */
    public function assertStorable(MailServer $server): void {
        $host = $this->checkedHost($server);
        $private = $this->privateNetworkAllowed($server);

        if (! $private && ! UrlSafety::isAcceptableExternalHost($host)) {
            throw MailHostRejectedException::internal($host);
        }
        // Ohne DNS ist nur ein öffentliches IP-Literal sicher „im Internet“; Namen prüft der Verbindungsaufbau.
        if ($server->encryption === MailServer::NONE && (! $private || (self::isIp($host) && UrlSafety::isAcceptableExternalHost($host)))) {
            throw MailHostRejectedException::plaintext();
        }
    }

    /** @throws MailHostRejectedException */
    public function assertConnectable(MailServer $server): MailHostAddress {
        $host = $this->checkedHost($server);
        $private = $this->privateNetworkAllowed($server);

        if (! $private && ! UrlSafety::isAcceptableExternalHost($host)) {
            throw MailHostRejectedException::internal($host);
        }
        if ($server->encryption === MailServer::NONE && ! $private) {
            throw MailHostRejectedException::plaintext();
        }

        // Ohne Adresse keine Bindung: sonst löste der Verbindungsaufbau selbst auf (fail-closed).
        $addresses = self::isIp($host) ? [$host] : $this->resolver->resolve($host);
        if ($addresses === []) {
            throw MailHostRejectedException::unresolved($host);
        }
        foreach ($addresses as $ip) {
            $public = self::isIp($ip) && UrlSafety::isAcceptableExternalHost($ip);
            if (! $public && (! $private || ! self::isIp($ip))) {
                throw MailHostRejectedException::internal($host);
            }
            if ($public && $server->encryption === MailServer::NONE) {
                throw MailHostRejectedException::plaintext();
            }
        }

        return new MailHostAddress($host, $addresses[0], $server->port);
    }

    /** Port, Verschlüsselung und Schreibweise; liefert den Namen in ASCII bzw. das IP-Literal ohne Klammern. */
    private function checkedHost(MailServer $server): string {
        if ($server->port < 1 || $server->port > 65535) {
            throw MailHostRejectedException::port();
        }
        if (! in_array($server->encryption, MailServer::ENCRYPTIONS, true)) {
            throw MailHostRejectedException::encryption();
        }

        $host = mb_strtolower(trim($server->host));
        $literal = trim($host, '[]');
        if (self::isIp($literal)) {
            return $literal;
        }

        $ascii = preg_match('/[^\x20-\x7e]/', $host) === 1 ? idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : $host;
        if (! is_string($ascii) || filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw MailHostRejectedException::invalidHost(trim($server->host));
        }

        return $ascii;
    }

    private function privateNetworkAllowed(MailServer $server): bool {
        return $server->allowPrivateNetwork && (bool) config('plugins.allow_private_network_opt_in', true);
    }

    private static function isIp(string $value): bool {
        return filter_var($value, FILTER_VALIDATE_IP) !== false;
    }
}
