<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentRequestStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Diary;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/**
 * Stand einer Unterlage am Auftrag (Feature 211, MVP-2049): erwartet →
 * angefordert → eingegangen, oder sie entfällt. Ein Eingang oder ein Wegfall
 * lässt sich zurücknehmen; die Position ist dann wieder offen.
 */
enum DocumentRequestStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Expected = 'expected';
    case Requested = 'requested';
    case Received = 'received';
    case Waived = 'waived';

    public function label(): string {
        return (string) __('enums.diary.document_request_status.' . $this->value);
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Expected => [self::Requested, self::Received, self::Waived],
            self::Requested => [self::Received, self::Waived],
            self::Received, self::Waived => [self::Expected, self::Requested],
        };
    }

    /** Fehlt die Unterlage noch? */
    public function isOpen(): bool {
        return $this === self::Expected || $this === self::Requested;
    }

    public function tone(): string {
        return match ($this) {
            self::Expected => 'ghost',
            self::Requested => 'warning',
            self::Received => 'success',
            self::Waived => 'neutral',
        };
    }

    /** @return list<string> Werte der offenen Stände für Abfragen */
    public static function openValues(): array {
        return [self::Expected->value, self::Requested->value];
    }
}
