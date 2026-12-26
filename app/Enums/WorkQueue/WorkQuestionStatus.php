<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\WorkQueue;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/**
 * Stand einer Frage an eine Person (Feature 179, MVP-2057). Weitergeben und
 * „später“ lassen sie offen; beantwortet und zurückgezogen sind endgültig.
 */
enum WorkQuestionStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Open = 'open';
    case Answered = 'answered';
    case Withdrawn = 'withdrawn';

    public function label(): string {
        return (string) __('enums.work_queue.question_status.' . $this->value);
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Open => [self::Answered, self::Withdrawn],
            self::Answered, self::Withdrawn => [],
        };
    }

    public function tone(): string {
        return match ($this) {
            self::Open => 'warning',
            self::Answered => 'success',
            self::Withdrawn => 'neutral',
        };
    }
}
