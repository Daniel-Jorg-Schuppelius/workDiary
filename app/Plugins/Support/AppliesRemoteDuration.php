<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AppliesRemoteDuration.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Support;

use App\Models\Platform\Organization;
use App\Models\Time\TimeEntry;
use App\Support\Tz;
use Carbon\CarbonImmutable;

/**
 * Nachzug für Quellen, die nur Buchungstag und Dauer kennen (Redmine,
 * OpenProject). Hat der Eintrag hier nachträglich Uhrzeiten bekommen, ziehen
 * sie auf den neuen Tag mit: sonst stünde `date` neben einem Beginn am alten
 * Tag, und der saving-Hook rechnete die Dauer aus den alten Uhrzeiten zurück.
 */
trait AppliesRemoteDuration {
    protected function applyRemoteDuration(Organization $organization, TimeEntry $timeEntry, CarbonImmutable $spentOn, int $minutes): void {
        $attributes = ['date' => $spentOn->toDateString(), 'minutes' => $minutes];

        if ($timeEntry->started_at !== null) {
            $timezone = Tz::ofOrganization($organization);
            $clock = CarbonImmutable::instance($timeEntry->started_at)->setTimezone($timezone)->format('H:i:s');
            $start = CarbonImmutable::parse($spentOn->toDateString() . ' ' . $clock, $timezone)->utc();
            $attributes['started_at'] = $start;
            if ($timeEntry->ended_at !== null) {
                $attributes['ended_at'] = $start->addMinutes($minutes + (int) $timeEntry->break_minutes);
            }
        }

        $timeEntry->forceFill($attributes)->save();
    }
}
