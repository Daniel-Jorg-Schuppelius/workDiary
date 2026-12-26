<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHandlingStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/** Bearbeitungsstand einer Nachricht im gemeinsamen Postfach; gehört workDiary, nicht dem Mailserver. */
enum MailHandlingStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Open = 'open';
    case Done = 'done';

    public function label(): string {
        return (string) __('mailclient.enum.handling_status.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Open => 'info',
            self::Done => 'success',
        };
    }

    public function allowedTransitions(): array {
        return match ($this) {
            self::Open => [self::Done],
            self::Done => [self::Open],
        };
    }
}
