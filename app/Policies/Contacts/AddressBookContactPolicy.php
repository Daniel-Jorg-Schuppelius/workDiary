<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookContactPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\Contacts;

use App\Models\Contacts\AddressBookContact;
use App\Models\Platform\User;
use App\Policies\Concerns\ChecksOwnership;
use Illuminate\Auth\Access\Response;

/**
 * Adressbuch (MVP-2086). Persönliche Kontakte öffnet nur ihr Eigentümer —
 * bewusst ohne {@see \App\Policies\Concerns\HasAdminBypass}; wer nicht
 * Eigentümer ist, bekommt 404, damit der Eintrag unsichtbar bleibt.
 * Gemeinsame Kontakte sieht die Organisation; ändern dürfen sie, wer sie
 * freigegeben hat, und wer die Stammdaten der Organisation pflegt.
 */
class AddressBookContactPolicy {
    use ChecksOwnership;

    public function viewAny(User $user): bool {
        return $this->member($user);
    }

    public function create(User $user): bool {
        return $this->member($user);
    }

    public function view(User $user, AddressBookContact $contact): Response {
        return $this->visible($user, $contact) ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, AddressBookContact $contact): Response {
        if (! $this->visible($user, $contact)) {
            return Response::denyAsNotFound();
        }

        return $contact->isPersonal() || $this->maintainsShared($user, $contact) ? Response::allow() : Response::deny();
    }

    public function delete(User $user, AddressBookContact $contact): Response {
        return $this->update($user, $contact);
    }

    /** Freigeben kann nur der Eigentümer seinen persönlichen Kontakt. */
    public function share(User $user, AddressBookContact $contact): Response {
        if (! $this->visible($user, $contact)) {
            return Response::denyAsNotFound();
        }

        return $contact->isPersonal() ? Response::allow() : Response::deny();
    }

    private function member(User $user): bool {
        return $user->organization_id !== null && ! $user->isCustomer() && ! $user->isDeactivated();
    }

    private function visible(User $user, AddressBookContact $contact): bool {
        if (! $this->member($user) || ! $this->sharesOrganization($user, $contact)) {
            return false;
        }

        return $contact->isPersonal() ? $contact->isOwnedBy($user) : true;
    }

    private function maintainsShared(User $user, AddressBookContact $contact): bool {
        return $this->owns($user, $contact, 'shared_by') || $user->canManageBilling();
    }
}
