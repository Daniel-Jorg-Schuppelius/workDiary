<?php
/*
 * Created on   : Wed Sep 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Enums\User\PermissionGroup;
use App\Modules\Manifest;

/** Modul „Termine und Kalender“ (MVP-861). Zuordnung von Tabellen, Ordnern und Routen — bei Änderungen `php artisan modules:check`. */
final class CalendarManifest extends Manifest {
    public function code(): string {
        return 'calendar';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Core;
    }

    public function label(): string {
        return 'Termine und Kalender';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'Calendar',
            'Event',
            'Appointments',
            'Participation',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            'appointment_requests',
            'availability_windows',
            'calendar_shares',
            'event_categories',
            'event_reminders',
            'event_room',
            'event_user',
            'events',
            'holidays',
        ];
    }

    /** @return list<PermissionGroup> */
    public function permissionGroups(): array {
        return [
            PermissionGroup::Calendar,
        ];
    }

    /** @return list<string> */
    public function plugins(): array {
        return [
            'caldav',
            'msgraph',
            'google_calendar',
            'calendly',
        ];
    }

    /** @return array<class-string, class-string> */
    public function contracts(): array {
        return [
            \App\Services\Calendar\Contracts\FreeSlotSource::class => \App\Services\Calendar\Contracts\NullFreeSlotSource::class,
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            \App\Services\Retention\Contracts\RetentionPolicyProvider::class => [
                \App\Services\Calendar\Retention\CalendarRetentionPolicies::class,
            ],
            \App\Services\Demo\Contracts\DemoBlock::class => [
                \App\Services\Calendar\Demo\AppointmentDemoBlock::class,
            ],
            // Termine am Lead und am Kunden (MVP-1617).
            \App\Services\Cockpit\Contracts\CockpitPanel::class => [
                \App\Services\Calendar\Cockpit\AppointmentRequestCockpitPanel::class,
            ],
            // Austritt (MVP-2084): eigene Freigaben und private Termine der Person.
            \App\Services\Org\Contracts\OffboardingStep::class => [
                \App\Services\Calendar\Lifecycle\CalendarOffboardingStep::class,
            ],
        ];
    }
}
