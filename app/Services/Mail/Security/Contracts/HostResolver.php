<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HostResolver.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Security\Contracts;

use App\Services\Mail\Security\DnsHostResolver;
use Illuminate\Container\Attributes\Bind;

/** Namensauflösung für {@see \App\Services\Mail\Security\MailHostGuard}; Tests setzen eine feste Antwort ein. */
#[Bind(DnsHostResolver::class)]
interface HostResolver {
    /** @return list<string> IP-Adressen, IPv4 vor IPv6; leer, wenn der Name nicht auflöst */
    public function resolve(string $host): array;
}
