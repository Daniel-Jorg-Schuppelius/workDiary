<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BirthdayCalendarSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\Calendar;

use App\Models\Platform\{Organization, User};
use App\Services\Calendar\Contracts\CalendarEventSource;
use App\Services\Contacts\ContactBirthdays;
use App\Support\OrganizationContext;
use Carbon\CarbonInterface;

/**
 * Geburtstage im Kalender (Feature 217, MVP-2067): ganztägig, ohne Jahr, mit
 * Link auf die Partei. Nicht in der Ansicht einer anderen Person und nicht im
 * Abo-Feed — Geburtsdaten verlassen das System nicht in fremde Kalender.
 */
final class BirthdayCalendarSource implements CalendarEventSource {
    private const string TONE = 'success';

    public function __construct(private readonly ContactBirthdays $birthdays) {}

    public function events(CarbonInterface $start, CarbonInterface $end, User $user, bool $teamScope, ?int $filterUserId): array {
        if ($filterUserId !== null) {
            return [];
        }
        $organization = OrganizationContext::current() ?? Organization::query()->find($user->organization_id);
        if (! $organization instanceof Organization) {
            return [];
        }

        $events = [];
        foreach ($this->birthdays->between($organization, $user, $start, $end) as $row) {
            $events[] = [
                'id' => 'birthday-' . $row['key'],
                'title' => $row['name'] === $row['party']
                    ? (string) __('contact_areas.birthdays.event_self', ['name' => $row['name']])
                    : (string) __('contact_areas.birthdays.event', ['name' => $row['name'], 'party' => $row['party']]),
                'start' => $row['date'],
                'end' => null,
                'tone' => self::TONE,
                'url' => $row['url'],
                'feed' => false,
            ];
        }

        return $events;
    }
}
