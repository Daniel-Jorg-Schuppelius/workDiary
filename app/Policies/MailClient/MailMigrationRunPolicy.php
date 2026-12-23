<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationRunPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\MailClient;

use App\Enums\User\Permission as P;
use App\Models\MailClient\MailMigrationRun;
use App\Models\Platform\User;

/**
 * Umstiegsläufe sieht und steuert nur, wer sie angelegt hat — bewusst ohne
 * Admin-Umgehung. Das Recht am Postfach prüft der Dienst bei jedem Schritt neu.
 */
class MailMigrationRunPolicy {
    public function view(User $user, MailMigrationRun $run): bool {
        return $user->can(P::MailClientUse->value)
            && (int) $run->owner_user_id === (int) $user->getKey()
            && (int) $run->organization_id === (int) $user->organization_id;
    }

    public function update(User $user, MailMigrationRun $run): bool {
        return $this->view($user, $run);
    }

    public function delete(User $user, MailMigrationRun $run): bool {
        return $this->view($user, $run);
    }
}
