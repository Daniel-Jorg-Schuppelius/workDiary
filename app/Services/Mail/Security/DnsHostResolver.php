<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DnsHostResolver.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Security;

use App\Services\Mail\Security\Contracts\HostResolver;

/**
 * Auflösung wie `UrlSafety::resolveHost()` (A und AAAA). Eigene Klasse, weil
 * der Guard die Adressliste braucht, um die Verbindung an sie zu binden;
 * UrlSafety liefert nur ein Ja oder Nein.
 */
final class DnsHostResolver implements HostResolver {
    public function resolve(string $host): array {
        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = $v4;
        }
        $aaaa = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaa)) {
            foreach ($aaaa as $record) {
                if (! empty($record['ipv6'])) {
                    $ips[] = (string) $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
