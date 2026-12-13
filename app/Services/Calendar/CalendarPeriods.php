<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarPeriods.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Calendar;

use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\Weekday;

/**
 * Teilt den Zeitraum der Kopfzeile in die Abschnitte einer Kalenderansicht: Monate, Wochen oder Tage als Reiter. Die
 * Liste hat Monatsabschnitte, die am Zeitraum enden.
 */
final class CalendarPeriods {
    public const string VIEW_MONTH = 'month';

    public const string VIEW_WEEK = 'week';

    public const string VIEW_DAY = 'day';

    public const string VIEW_LIST = 'list';

    /** @var list<string> */
    public const array VIEWS = [self::VIEW_MONTH, self::VIEW_WEEK, self::VIEW_DAY, self::VIEW_LIST];

    /** Obergrenze der Reiter; bei längeren Zeiträumen stehen die Abschnitte rund um den aktiven. */
    public const int MAX_TABS = 62;

    /** Ansicht ohne ausdrückliche Wahl: wie im Schichtplan nach der Länge des Zeitraums. */
    public static function defaultView(CarbonImmutable $from, CarbonImmutable $to): string {
        return match (true) {
            $from->isSameDay($to) => self::VIEW_DAY,
            $from->startOfDay()->diffInDays($to->startOfDay()) <= 6 => self::VIEW_WEEK,
            default => self::VIEW_MONTH,
        };
    }

    /**
     * Aktiv ist der gewünschte Abschnitt, sonst der mit dem heutigen Tag, sonst der erste. `end` ist ausschließend.
     *
     * @return array{tabs: list<array{key: string, label: string, hint: string|null, start: string, end: string}>, active: array{key: string, label: string, hint: string|null, start: string, end: string}, total: int}
     */
    public static function split(string $view, CarbonImmutable $from, CarbonImmutable $to, string $requested = ''): array {
        $from = CarbonImmutable::parse($from->toDateString(), 'UTC');
        $to = CarbonImmutable::parse($to->toDateString(), 'UTC')->max($from);

        $periods = [];
        $cursor = match ($view) {
            self::VIEW_WEEK => $from->startOfWeek(Weekday::MONDAY->value),
            self::VIEW_DAY => $from,
            default => $from->startOfMonth(),
        };
        while ($cursor->lte($to)) {
            $next = match ($view) {
                self::VIEW_WEEK => $cursor->addWeek(),
                self::VIEW_DAY => $cursor->addDay(),
                default => $cursor->addMonth(),
            };
            $clipped = $view === self::VIEW_LIST;
            $periods[] = [
                'key' => $view === self::VIEW_MONTH || $clipped ? $cursor->format('Y-m') : $cursor->toDateString(),
                'label' => match ($view) {
                    self::VIEW_WEEK => __('KW') . ' ' . $cursor->isoWeek,
                    self::VIEW_DAY => $cursor->isoFormat('dd DD.MM.'),
                    default => $cursor->translatedFormat('M Y'),
                },
                'hint' => $view === self::VIEW_WEEK ? $cursor->isoFormat('DD.MM.') . '–' . $next->subDay()->isoFormat('DD.MM.') : null,
                'start' => ($clipped ? $cursor->max($from) : $cursor)->toDateString(),
                'end' => ($clipped ? $next->min($to->addDay()) : $next)->toDateString(),
            ];
            $cursor = $next;
        }

        $today = Tz::today()->toDateString();
        $activeIndex = 0;
        foreach ($periods as $index => $period) {
            if ($period['key'] === $requested) {
                $activeIndex = $index;
                break;
            }
            if ($period['start'] <= $today && $today < $period['end']) {
                $activeIndex = $index;
            }
        }

        $offset = max(0, min($activeIndex - intdiv(self::MAX_TABS, 2), count($periods) - self::MAX_TABS));

        return [
            'tabs' => array_slice($periods, $offset, self::MAX_TABS),
            'active' => $periods[$activeIndex],
            'total' => count($periods),
        ];
    }
}
