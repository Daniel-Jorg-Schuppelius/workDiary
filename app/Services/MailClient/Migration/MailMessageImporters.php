<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageImporters.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration;

use App\Models\MailClient\MailAccount;
use App\Services\Licensing\ModuleExtensions;
use App\Services\MailClient\Contracts\MailMessageImporter;
use Illuminate\Contracts\Container\Container;

/**
 * Wer Mails beim Anbieter ablegen kann ({@see MailMessageImporter}), je
 * Organisation nur aus aktiven Modulen und Plugins. Fehlt ein Beitrag für den
 * Anbieter des Kontos, ist der Mail-Import dort nicht verfügbar.
 */
final class MailMessageImporters {
    /** @var array<int, array<string, class-string<MailMessageImporter>>> */
    private array $classes = [];

    /** @var array<class-string<MailMessageImporter>, MailMessageImporter> */
    private array $instances = [];

    public function __construct(
        private readonly ModuleExtensions $extensions,
        private readonly Container $container,
    ) {}

    public function for(MailAccount $account): ?MailMessageImporter {
        $class = $this->classes((int) $account->organization_id)[(string) $account->provider] ?? null;

        return $class !== null ? $this->instances[$class] ??= $this->container->make($class) : null;
    }

    public function supports(MailAccount $account): bool {
        return isset($this->classes((int) $account->organization_id)[(string) $account->provider]);
    }

    /** @return array<string, class-string<MailMessageImporter>> Anbieter → Klasse; bei doppeltem Schlüssel gewinnt der erste Beitrag */
    private function classes(int $organizationId): array {
        if (! isset($this->classes[$organizationId])) {
            $map = [];
            foreach ($this->extensions->activeFor(MailMessageImporter::class, $organizationId) as $class) {
                /** @var class-string<MailMessageImporter> $class */
                $importer = $this->instances[$class] ??= $this->container->make($class);
                $map[$importer->key()] ??= $class;
            }
            $this->classes[$organizationId] = $map;
        }

        return $this->classes[$organizationId];
    }
}
