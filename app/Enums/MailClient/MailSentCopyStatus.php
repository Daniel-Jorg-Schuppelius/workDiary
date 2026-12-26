<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSentCopyStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/** Ablage der Gesendet-Kopie, getrennt vom Versand: nur sie darf wiederholt werden. */
enum MailSentCopyStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    /** Der Anbieter legt die Kopie selbst ab (Graph, manche SMTP-Server). */
    case NotNeeded = 'not_needed';
    case Pending = 'pending';
    case Filed = 'filed';
    case Failed = 'failed';

    public function label(): string {
        return (string) __('mailclient.enum.sent_copy_status.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::NotNeeded, self::Filed => 'success',
            self::Pending => 'info',
            self::Failed => 'warning',
        };
    }

    public function allowedTransitions(): array {
        return match ($this) {
            self::NotNeeded, self::Filed => [],
            self::Pending => [self::Filed, self::Failed],
            self::Failed => [self::Pending, self::Filed],
        };
    }
}
