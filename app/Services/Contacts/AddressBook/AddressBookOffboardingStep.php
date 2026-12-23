<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookOffboardingStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\AddressBook;

use App\Models\Contacts\AddressBookContact;
use App\Models\Platform\User;
use App\Services\Org\Contracts\OffboardingStep;

/**
 * Austritt (MVP-2086). Persönliche Kontakte dienen nur ihrem Eigentümer und
 * sind für niemanden sonst sichtbar; nach dem Austritt hätten sie keinen
 * Zweck mehr. Sie entfallen samt Anschrift. Was die Organisation braucht,
 * gibt die Person vorher in das gemeinsame Adressbuch — eine Übergabe durch
 * Admins gibt es nicht, sie würde die Kontakte ohne Zustimmung offenlegen.
 * Gemeinsame Kontakte bleiben. Blockiert nie, idempotent.
 */
final class AddressBookOffboardingStep implements OffboardingStep {
    public function blockers(User $member): array {
        return [];
    }

    public function onExit(User $member): void {
        AddressBookContact::query()->withoutGlobalScopes()
            ->where('owner_user_id', $member->id)
            ->lazyById()
            ->each(static fn (AddressBookContact $contact) => $contact->delete());
    }
}
