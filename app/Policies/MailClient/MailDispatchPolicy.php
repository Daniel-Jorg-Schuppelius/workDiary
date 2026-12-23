<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\MailClient;

use App\Enums\User\Permission as P;
use App\Models\MailClient\MailDispatch;
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;

/** Versandaufträge sieht und storniert nur, wer sie ausgelöst hat und noch senden darf. */
class MailDispatchPolicy {
    public function __construct(private readonly MailAccountAccess $access) {}

    public function view(User $user, MailDispatch $dispatch): bool {
        return $this->allows($user, $dispatch);
    }

    public function cancel(User $user, MailDispatch $dispatch): bool {
        return $this->allows($user, $dispatch);
    }

    private function allows(User $user, MailDispatch $dispatch): bool {
        return $user->can(P::MailClientUse->value) && $this->access->allowsDispatch($user, $dispatch);
    }
}
