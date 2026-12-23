<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LeadIntakeLinkPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\Sales;

use App\Enums\User\Permission;
use App\Models\Platform\User;
use App\Models\Sales\LeadIntakeLink;
use App\Policies\Concerns\ChecksOwnership;

/**
 * Link zum Aufnahmebogen (Feature 219, MVP-2075): anlegen und widerrufen,
 * wer den Lead bearbeiten darf. Bewusst ohne Admin-Durchgriff und ohne
 * `autosave` — über den Link schreibt nur der Interessent auf der
 * öffentlichen Seite, nie jemand über den internen Endpunkt.
 */
class LeadIntakeLinkPolicy {
    use ChecksOwnership;

    public function revoke(User $user, LeadIntakeLink $link): bool {
        return $this->sharesOrganization($user, $link) && $user->can(Permission::CustomerUpdate->value);
    }

    public function autosave(User $user, LeadIntakeLink $link): bool {
        return false;
    }
}
