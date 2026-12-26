<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationItemState.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/**
 * Eintrag eines Umstiegslaufs (Feature 209, MVP-2091). `duplicate` steht
 * schon in der Vorschau fest oder ergibt sich beim Übernehmen; `skipped` hat
 * die Person abgewählt oder der Eintrag ist nicht übernehmbar.
 */
enum MailMigrationItemState: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Pending = 'pending';
    case Done = 'done';
    case Duplicate = 'duplicate';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string {
        return (string) __('mailclient_migration.enum.item_state.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Pending => 'neutral',
            self::Done => 'success',
            self::Duplicate, self::Skipped => 'ghost',
            self::Failed => 'error',
        };
    }

    public function allowedTransitions(): array {
        return match ($this) {
            self::Pending => [self::Done, self::Duplicate, self::Failed, self::Skipped],
            // Erneut versuchen bzw. wieder auswählen; eine Dublette bleibt, sonst entstünde sie doppelt.
            self::Failed, self::Skipped => [self::Pending],
            self::Done, self::Duplicate => [],
        };
    }
}
