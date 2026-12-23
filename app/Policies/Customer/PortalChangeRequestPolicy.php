<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeRequestPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\Customer;

use App\Enums\User\Permission;
use App\Models\Customer\PortalChangeRequest;
use App\Models\Platform\User;

/**
 * Änderungsmeldungen aus dem Portal (Feature 218, MVP-2071): sehen und
 * entscheiden nur Personen mit `portal.changes.decide` — die Meldung trägt
 * Bankdaten. Portalnutzer sehen ihre Meldungen nur im Portal.
 */
class PortalChangeRequestPolicy {
    public function viewAny(User $user): bool {
        return ! $user->isCustomer() && $user->can(Permission::PortalChangesDecide->value);
    }

    public function view(User $user, PortalChangeRequest $request): bool {
        return $this->viewAny($user) && (int) $request->organization_id === (int) $user->organization_id;
    }
}
