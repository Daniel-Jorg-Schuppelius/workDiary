<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationDirection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Richtung eines Umstiegslaufs (Feature 209, MVP-2091). */
enum MailMigrationDirection: string implements HasLabel {
    use HasOptions;

    case Import = 'import';
    case Export = 'export';

    public function label(): string {
        return (string) __('mailclient_migration.enum.direction.' . $this->value);
    }
}
