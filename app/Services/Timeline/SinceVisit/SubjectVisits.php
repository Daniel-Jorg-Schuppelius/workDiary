<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SubjectVisits.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Timeline\SinceVisit;

use App\Models\Platform\User;
use App\Models\Timeline\SubjectVisit;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Letzter Besuch je Person an Kunde, Lieferant oder Auftrag (Feature 213,
 * MVP-2055). Über den Tag bleibt der Bezugspunkt stehen: das letzte Öffnen
 * vor dem heutigen Ortstag der Person.
 */
final class SubjectVisits {
    /**
     * Öffnen vermerken.
     *
     * @return bool erstes Öffnen am heutigen Ortstag
     */
    public function record(Model $subject, User $user): bool {
        $now = CarbonImmutable::now();
        $visit = $this->find($subject, $user);
        if ($visit === null) {
            try {
                SubjectVisit::query()->create([
                    'organization_id' => $subject->getAttribute('organization_id'),
                    'user_id' => $user->id,
                    'subject_type' => $subject->getMorphClass(),
                    'subject_id' => $subject->getKey(),
                    'visited_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Paralleles Öffnen hat die Zeile eben angelegt.
                return false;
            }

            return true;
        }

        $first = $this->beforeToday($visit->visited_at);
        $visit->forceFill($first
            ? ['previous_visited_at' => $visit->visited_at, 'visited_at' => $now]
            : ['visited_at' => $now])->save();

        return $first;
    }

    /**
     * Letztes Öffnen vor heute — gleich, ob das heutige schon vermerkt ist.
     */
    public function lastVisitBeforeToday(Model $subject, User $user): ?CarbonImmutable {
        $visit = $this->find($subject, $user);
        if ($visit === null) {
            return null;
        }
        $at = $this->beforeToday($visit->visited_at) ? $visit->visited_at : $visit->previous_visited_at;

        return $at !== null ? CarbonImmutable::instance($at) : null;
    }

    private function find(Model $subject, User $user): ?SubjectVisit {
        return SubjectVisit::query()
            ->where('user_id', $user->id)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->first();
    }

    private function beforeToday(\DateTimeInterface $at): bool {
        return Tz::day(CarbonImmutable::instance($at))->lessThan(Tz::today());
    }
}
