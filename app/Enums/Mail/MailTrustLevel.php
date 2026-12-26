<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustLevel.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Mail;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Echtheit einer eingehenden Mail (Feature 214, MVP-2059). Rot warnt und
 * sperrt Anhänge, verschiebt aber nichts; nur Grün erlaubt die automatische
 * Ablage (MVP-2061).
 */
enum MailTrustLevel: string implements HasLabel {
    use HasOptions;

    case Green = 'green';
    case Yellow = 'yellow';
    case Red = 'red';

    public function label(): string {
        return (string) __('enums.mail.trust_level.' . $this->value);
    }

    /** Das schlechteste Urteil; ohne Urteil grün. */
    public static function worst(self ...$levels): self {
        $worst = self::Green;
        foreach ($levels as $level) {
            if ($level->severity() > $worst->severity()) {
                $worst = $level;
            }
        }

        return $worst;
    }

    public function severity(): int {
        return match ($this) {
            self::Green => 0,
            self::Yellow => 1,
            self::Red => 2,
        };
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
            self::Green => 'verified_user',
            self::Yellow => 'gpp_maybe',
            self::Red => 'gpp_bad',
        };
    }
}
