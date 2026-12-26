<?php
/*
 * Created on   : Wed Sep 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactsManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Modules\Manifest;

/** Modul „Kontaktdaten-Satelliten“ (MVP-861). Zuordnung von Tabellen, Ordnern und Routen — bei Änderungen `php artisan modules:check`. */
final class ContactsManifest extends Manifest {
    public function code(): string {
        return 'contacts';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Core;
    }

    public function label(): string {
        return 'Kontaktdaten-Satelliten';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'Contacts',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            'address_book_contacts',
            'contact_addresses',
            // Phase 206: Ansprechpartner je Bereich (Feature 217, MVP-2066).
            'contact_areas',
            'contact_bank_accounts',
            'external_contacts',
        ];
    }

    /** @return list<string> */
    public function plugins(): array {
        return [
            'carddav',
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            // Adressbuch (MVP-2086): eigene und gemeinsame Kontakte in der Suche, persönliche gehen mit der Person.
            \App\Services\Search\Contracts\SearchDomain::class => [
                \App\Services\Contacts\AddressBook\AddressBookSearchDomain::class,
            ],
            \App\Services\Org\Contracts\OffboardingStep::class => [
                \App\Services\Contacts\AddressBook\AddressBookOffboardingStep::class,
            ],
            // Phase 206: Ansprechpartner je Bereich und Geburtstage (Feature 217, MVP-2066/2067).
            \App\Services\Cockpit\Contracts\CockpitPanel::class => [
                \App\Services\Contacts\Cockpit\ContactAreaCockpitPanel::class,
            ],
            \App\Services\Calendar\Contracts\CalendarEventSource::class => [
                \App\Services\Contacts\Calendar\BirthdayCalendarSource::class,
            ],
            \App\Services\Classification\Contracts\ProfileInstallStep::class => [
                \App\Services\Contacts\Install\ContactAreaInstallStep::class,
            ],
        ];
    }
}
