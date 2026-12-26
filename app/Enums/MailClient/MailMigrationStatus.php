<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/**
 * Umstiegslauf (Feature 209, MVP-2091). `incomplete` heißt: durchgelaufen,
 * aber mindestens ein gewählter Eintrag ist gescheitert — der Lauf zeigt ihn
 * und kann ihn erneut versuchen. Angehalten wird von Hand oder bei einem
 * Fehler des Anbieters; fortgesetzt wird ab dem ersten offenen Eintrag.
 */
enum MailMigrationStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Prepared = 'prepared';
    case Running = 'running';
    case Paused = 'paused';
    case Completed = 'completed';
    case Incomplete = 'incomplete';

    public function label(): string {
        return (string) __('mailclient_migration.enum.status.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Prepared => 'neutral',
            self::Running => 'info',
            self::Paused => 'warning',
            self::Completed => 'success',
            self::Incomplete => 'error',
        };
    }

    public function isOpen(): bool {
        return $this !== self::Completed;
    }

    public function allowedTransitions(): array {
        return match ($this) {
            self::Prepared, self::Paused, self::Incomplete => [self::Running],
            self::Running => [self::Paused, self::Completed, self::Incomplete],
            self::Completed => [],
        };
    }
}
