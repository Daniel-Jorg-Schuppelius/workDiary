<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNoticeLevel.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Customer;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Stufe eines Hinweises an Kunde oder Lieferant (Feature 213, MVP-2054).
 * „Stopp“ verlangt eine Bestätigung je Person und Tag, sperrt aber nichts.
 */
enum PartyNoticeLevel: string implements HasLabel {
    use HasOptions;

    case Stop = 'stop';
    case Warning = 'warning';
    case Info = 'info';

    public function label(): string {
        return (string) __('enums.customer.party_notice_level.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Stop => 'error',
            self::Warning => 'warning',
            self::Info => 'info',
        };
    }

    public function icon(): string {
        return match ($this) {
            self::Stop => 'block',
            self::Warning => 'warning',
            self::Info => 'info',
        };
    }

    public function requiresAcknowledgement(): bool {
        return $this === self::Stop;
    }

    /** Reihenfolge der Anzeige: Stopp zuerst. */
    public function rank(): int {
        return match ($this) {
            self::Stop => 0,
            self::Warning => 1,
            self::Info => 2,
        };
    }
}
