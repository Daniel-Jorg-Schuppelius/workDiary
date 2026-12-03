<?php
/*
 * Created on   : Wed Nov 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkItemDueFilter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\WorkQueue;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;
use Carbon\CarbonImmutable;

/** Filter „Fälligkeit“ des Arbeitsvorrats (MVP-1617); „diese Woche“ reicht von heute bis Sonntag. */
enum WorkItemDueFilter: string implements HasLabel {
    use HasOptions;

    case Overdue = 'overdue';
    case Today = 'today';
    case Week = 'week';
    case None = 'none';

    /** Kalendertage wie {@see WorkItemUrgency::for()}. */
    public function matches(?CarbonImmutable $dueAt, CarbonImmutable $now): bool {
        if ($dueAt === null) {
            return $this === self::None;
        }

        $due = $dueAt->toDateString();
        $today = $now->toDateString();

        return match ($this) {
            self::Overdue => $due < $today,
            self::Today => $due === $today,
            self::Week => $due >= $today && $due <= $now->endOfWeek(CarbonImmutable::SUNDAY)->toDateString(),
            self::None => false,
        };
    }

    public function label(): string {
        return (string) __('enums.work_queue.due.' . $this->value);
    }
}
