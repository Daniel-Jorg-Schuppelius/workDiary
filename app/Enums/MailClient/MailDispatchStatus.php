<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/**
 * Versandauftrag (Feature 209). `accepted` heißt: Graph oder SMTP hat die Mail
 * angenommen, nicht zugestellt. Die Zustellung wird nie wiederholt; `unknown`
 * ist ein Klärfall und wird nur von Hand entschieden.
 */
enum MailDispatchStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Queued = 'queued';
    case Sending = 'sending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Unknown = 'unknown';
    case Cancelled = 'cancelled';

    public function label(): string {
        return (string) __('mailclient.enum.dispatch_status.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Queued, self::Sending => 'info',
            self::Accepted => 'success',
            self::Rejected => 'error',
            self::Unknown => 'warning',
            self::Cancelled => 'ghost',
        };
    }

    public function allowedTransitions(): array {
        return match ($this) {
            // `rejected` ohne Übergabe: Recht, Konto oder Anhang fehlen bei der Prüfung unmittelbar davor.
            self::Queued => [self::Sending, self::Rejected, self::Cancelled],
            // Zurück nach `queued` nur, wenn der Anbieter nachweislich nichts angenommen hat (Drossel vor der Übergabe).
            self::Sending => [self::Accepted, self::Rejected, self::Unknown, self::Queued],
            self::Unknown => [self::Accepted, self::Rejected],
            self::Accepted, self::Rejected, self::Cancelled => [],
        };
    }
}
