<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IcalSeries.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Support;

use CommonToolkit\Entities\ICalendar\{Document, Event, RecurrenceRule};
use InvalidArgumentException;

/**
 * Serien, deren Regel das Toolkit abweist ({@see RecurrenceRule}: mehrmals am
 * Tag, BYWEEKNO, BYYEARDAY …). {@see Document::expand()} liefert dann nur die
 * Termine, die im Kalender selbst stehen — wer die Serie übernimmt, muss das sagen.
 */
final class IcalSeries {
    /** @param list<Event> $group Serie samt abweichender Einzeltermine (eine UID) */
    public static function isUnresolved(array $group): bool {
        foreach ($group as $event) {
            if ($event->has('RECURRENCE-ID')) {
                continue;
            }
            try {
                $event->getRecurrenceRule();
            } catch (InvalidArgumentException) {
                return true;
            }
        }

        return false;
    }
}
