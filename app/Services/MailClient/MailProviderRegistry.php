<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailProviderRegistry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient;

use App\Models\MailClient\MailAccount;
use App\Models\Platform\Organization;
use App\Services\Licensing\ModuleExtensions;
use App\Services\MailClient\Contracts\MailProviderAdapter;
use Illuminate\Contracts\Container\Container;

/**
 * Mailanbieter je Organisation. Kernadapter trägt das Mailclient-Manifest unter
 * {@see MailProviderAdapter} ein (IMAP ab MVP-2036), Plugins melden sich über
 * `ModuleRegistry::contribute()`; gelesen wird nur, was für die Organisation
 * aktiv ist. Bei doppeltem Schlüssel gewinnt der erste Beitrag.
 *
 * Nicht als Singleton binden: {@see ModuleExtensions} ist je Request bzw. Job.
 */
final class MailProviderRegistry {
    public function __construct(
        private readonly ModuleExtensions $extensions,
        private readonly Container $container,
    ) {}

    /** @return array<string, MailProviderAdapter> Schlüssel → Adapter */
    public function available(Organization|int|null $organization): array {
        $out = [];
        foreach ($this->extensions->activeFor(MailProviderAdapter::class, $organization) as $class) {
            $adapter = $this->container->make($class);
            $out[$adapter->key()] ??= $adapter;
        }

        return $out;
    }

    /** null = Anbieter fehlt oder ist für die Organisation abgeschaltet. */
    public function forAccount(MailAccount $account): ?MailProviderAdapter {
        return $this->available((int) $account->organization_id)[(string) $account->provider] ?? null;
    }
}
