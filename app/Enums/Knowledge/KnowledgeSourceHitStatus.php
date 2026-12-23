<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSourceHitStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Knowledge;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\HasStatusTransitions;

/**
 * Stand eines Radar-Treffers (Feature 191, MVP-2078): offen, bis die
 * verantwortliche Person ihn geprüft (erledigt) oder als unerheblich
 * verworfen hat. Nur offene Treffer zählen für „Prüfung fällig“ und die
 * Drei-Quellen-Regel.
 */
enum KnowledgeSourceHitStatus: string implements HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Open = 'open';
    case Done = 'done';
    case Discarded = 'discarded';

    public function label(): string {
        return (string) __('enums.knowledge.source_hit_status.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Open => 'warning',
            self::Done => 'success',
            self::Discarded => 'ghost',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Open => [self::Done, self::Discarded],
            // Versehentlich verworfen: wieder öffnen.
            self::Discarded => [self::Open],
            self::Done => [],
        };
    }
}
