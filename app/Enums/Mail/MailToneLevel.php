<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToneLevel.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Mail;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Ton-Ampel einer eingehenden Mail (Feature 216, MVP-2065): je Mail, nie je
 * Kunde. Rot benachrichtigt sofort, Gelb sammelt die Tageskurzfassung.
 */
enum MailToneLevel: string implements HasLabel {
    use HasOptions;

    case Green = 'green';
    case Yellow = 'yellow';
    case Red = 'red';

    public function label(): string {
        return (string) __('enums.mail.tone_level.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Green => 'success',
            self::Yellow => 'warning',
            self::Red => 'error',
        };
    }

    public function icon(): string {
        return match ($this) {
            self::Green => 'sentiment_satisfied',
            self::Yellow => 'sentiment_neutral',
            self::Red => 'sentiment_dissatisfied',
        };
    }
}
