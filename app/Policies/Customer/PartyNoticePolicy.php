<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNoticePolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\Customer;

use App\Enums\User\Permission;
use App\Models\Customer\PartyNotice;
use App\Models\Platform\User;
use App\Policies\Concerns\HasAdminBypass;
use Illuminate\Database\Eloquent\Model;

/**
 * Hinweise an Kunde und Lieferant (Feature 213). Lesen und bestätigen darf,
 * wer die Partei sehen darf; pflegen verlangt zusätzlich
 * `customer.notices.manage`. Portalnutzer sehen Hinweise nie.
 */
class PartyNoticePolicy {
    use HasAdminBypass;

    public function manage(User $user): bool {
        return ! $user->isCustomer() && $user->can(Permission::CustomerNoticesManage->value);
    }

    /** Hinweis an der Partei anlegen. */
    public function create(User $user, Model $party): bool {
        return $this->manage($user) && $this->viewParty($user, $party);
    }

    public function view(User $user, PartyNotice $notice): bool {
        $party = $notice->party;

        return $party instanceof Model && $this->viewParty($user, $party);
    }

    public function update(User $user, PartyNotice $notice): bool {
        return $this->manage($user) && $this->view($user, $notice);
    }

    public function delete(User $user, PartyNotice $notice): bool {
        return $this->update($user, $notice);
    }

    public function viewParty(User $user, Model $party): bool {
        return ! $user->isCustomer()
            && (int) $party->getAttribute('organization_id') === (int) $user->organization_id
            && $user->can('view', $party);
    }
}
