<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarShareLevel.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Calendar;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Stufe einer Kalenderfreigabe (Feature 209, MVP-2084). Jede Stufe schließt
 * die kleinere ein. Private Termine zeigt keine Stufe mit Details.
 */
enum CalendarShareLevel: string implements HasLabel {
    use HasOptions;

    /** Nur belegte Zeiten, ohne Titel, Teilnehmende und Ort. */
    case Availability = 'availability';
    case Read = 'read';
    /** Lesen und eigene, nicht private Termine der Person anlegen und ändern. */
    case Edit = 'edit';

    public function label(): string {
        return (string) __('calendar_sharing.level.' . $this->value);
    }

    public function covers(self $needed): bool {
        return $this->rank() >= $needed->rank();
    }

    private function rank(): int {
        return match ($this) {
            self::Availability => 1,
            self::Read => 2,
            self::Edit => 3,
        };
    }
}
