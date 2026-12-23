<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SinceLastVisit.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Timeline\SinceVisit;

use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Services\Licensing\ModuleExtensions;
use App\Services\Timeline\Contracts\SinceVisitSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * „Neu seit letztem Öffnen“ (Feature 213, MVP-2055), ohne KI: sammelt die
 * Bereiche der aktiven Module für Kunde oder Auftrag. Bezugspunkt ist der
 * letzte eigene Besuch vor heute, sonst der Abschluss des letzten Auftrags
 * derselben Art beim Kunden, sonst 90 Tage; wählbar sind 7, 30 und 90 Tage.
 */
final class SinceLastVisit {
    public const string CHOICE_VISIT = 'visit';

    /** @var list<int> */
    public const array CHOICE_DAYS = [7, 30, 90];

    /** @var list<class-string<Model>> Gegenstände mit „Neu seit“ */
    public const array SUBJECTS = [Customer::class, DiaryEntry::class];

    private const int DEFAULT_DAYS = 90;

    private const int LIMIT = 10;

    public function __construct(
        private readonly ModuleExtensions $extensions,
        private readonly SubjectVisits $visits,
    ) {}

    public function supports(Model $subject): bool {
        return in_array($subject::class, self::SUBJECTS, true);
    }

    /** Gültige Wahl aus der Anfrage; Unbekanntes fällt auf den letzten Besuch. */
    public function choice(mixed $value): string {
        $value = is_scalar($value) ? (string) $value : '';

        return in_array((int) $value, self::CHOICE_DAYS, true) && (string) (int) $value === $value ? $value : self::CHOICE_VISIT;
    }

    public function report(Model $subject, User $viewer, mixed $choice = null): SinceVisitReport {
        $choice = $this->choice($choice);
        [$since, $basis] = $this->reference($subject, $viewer, $choice);
        if (! $this->supports($subject)) {
            return new SinceVisitReport($since, $basis, $choice, []);
        }

        return new SinceVisitReport($since, $basis, $choice, $this->groupsSince($subject, $viewer, $since));
    }

    // Phase 206: Übergabe — „Während Sie weg waren“ (MVP-2056) fragt dieselben Bereiche mit festem Bezugspunkt.

    /**
     * Bereiche der aktiven Module seit $since, ohne Bezugspunktwahl und ohne Besuch zu vermerken.
     *
     * @return list<SinceVisitGroup>
     */
    public function groupsSince(Model $subject, User $viewer, CarbonImmutable $since, int $limit = self::LIMIT): array {
        if (! $this->supports($subject)) {
            return [];
        }
        $groups = [];
        $organizationId = $subject->getAttribute('organization_id');
        foreach ($this->extensions->activeFor(SinceVisitSource::class, $organizationId !== null ? (int) $organizationId : null) as $class) {
            /** @var SinceVisitSource $source */
            $source = app($class);
            if (! $source->supports($subject)) {
                continue;
            }
            try {
                foreach ($source->groups($subject, $viewer, $since, $limit) as $group) {
                    if ($group->total > 0) {
                        $groups[] = $group;
                    }
                }
            } catch (Throwable $e) {
                // Eine Quelle darf den Überblick nicht kippen; ihr Fehler wird gemeldet.
                report($e);
            }
        }
        usort($groups, static fn (SinceVisitGroup $a, SinceVisitGroup $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $groups;
    }

    /** @return array{0: CarbonImmutable, 1: string} Bezugspunkt und Herkunft */
    private function reference(Model $subject, User $viewer, string $choice): array {
        $now = CarbonImmutable::now();
        if ($choice !== self::CHOICE_VISIT) {
            return [$now->subDays((int) $choice), 'days'];
        }
        $visit = $this->visits->lastVisitBeforeToday($subject, $viewer);
        if ($visit !== null) {
            return [$visit, 'visit'];
        }
        $completed = $this->lastCompletedOrder($subject);
        if ($completed !== null) {
            return [$completed, 'order'];
        }

        return [$now->subDays(self::DEFAULT_DAYS), 'default'];
    }

    /** Abschluss des letzten Auftrags beim Kunden — beim Auftrag nur derselben Art. */
    private function lastCompletedOrder(Model $subject): ?CarbonImmutable {
        $query = DiaryEntry::query()->where('organization_id', $subject->getAttribute('organization_id'))->whereNotNull('completed_at');
        if ($subject instanceof Customer) {
            $query->where('customer_id', $subject->id);
        } elseif ($subject instanceof DiaryEntry && $subject->customer_id !== null) {
            $query->where('customer_id', $subject->customer_id)->whereKeyNot($subject->id)->where('entry_type_id', $subject->entry_type_id);
        } else {
            return null;
        }
        $latest = $query->max('completed_at');

        return is_string($latest) && $latest !== '' ? CarbonImmutable::parse($latest, 'UTC') : null;
    }
}
