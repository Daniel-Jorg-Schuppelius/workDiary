<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Ai;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/**
 * Stand einer Fassung in der Anweisungsbibliothek (Feature 025, MVP-2076).
 * Jede Fassung beginnt als Entwurf; je Anweisung ist höchstens eine Fassung
 * freigegeben. Gibt jemand eine neuere frei, ist die vorige abgelöst.
 */
enum AiInstructionStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Draft = 'draft';
    case Approved = 'approved';
    case Superseded = 'superseded';
    case Withdrawn = 'withdrawn';

    public function label(): string {
        return (string) __('enums.ai.instruction_status.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Draft => 'warning',
            self::Approved => 'success',
            self::Superseded => 'ghost',
            self::Withdrawn => 'error',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Draft => [self::Approved, self::Withdrawn],
            self::Approved => [self::Superseded, self::Withdrawn],
            self::Superseded, self::Withdrawn => [],
        };
    }
}
