<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentApprovalStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Diary;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/**
 * Stand einer Vorlage zur Kundenfreigabe (Feature 218, MVP-2073). Nach einer
 * Frage des Kunden kann er dieselbe Fassung noch freigeben; eine neue Fassung
 * ersetzt die Vorlage und braucht eine eigene Freigabe.
 */
enum DocumentApprovalStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Open = 'open';
    case Questioned = 'questioned';
    case Approved = 'approved';
    case Superseded = 'superseded';
    case Withdrawn = 'withdrawn';

    public function label(): string {
        return (string) __('portal_flow.approval_status.' . $this->value);
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Open => [self::Questioned, self::Approved, self::Superseded, self::Withdrawn],
            self::Questioned => [self::Approved, self::Superseded, self::Withdrawn],
            self::Approved, self::Superseded, self::Withdrawn => [],
        };
    }

    /** Wartet die Vorlage noch auf die Entscheidung des Kunden? */
    public function isPending(): bool {
        return $this === self::Open || $this === self::Questioned;
    }

    public function tone(): string {
        return match ($this) {
            self::Open => 'warning',
            self::Questioned => 'info',
            self::Approved => 'success',
            self::Superseded, self::Withdrawn => 'neutral',
        };
    }

    /** @return list<string> */
    public static function pendingValues(): array {
        return [self::Open->value, self::Questioned->value];
    }
}
