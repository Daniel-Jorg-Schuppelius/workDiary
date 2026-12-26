<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\MailClient;

use App\Enums\User\Permission as P;
use App\Models\MailClient\MailDraft;
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;

/** Entwürfe gehören der verfassenden Person, solange sie das Postfach bearbeiten darf. */
class MailDraftPolicy {
    public function __construct(private readonly MailAccountAccess $access) {}

    public function view(User $user, MailDraft $draft): bool {
        return $this->allows($user, $draft);
    }

    public function update(User $user, MailDraft $draft): bool {
        return $this->allows($user, $draft);
    }

    public function delete(User $user, MailDraft $draft): bool {
        return $this->allows($user, $draft);
    }

    private function allows(User $user, MailDraft $draft): bool {
        return $user->can(P::MailClientUse->value) && $this->access->allowsDraft($user, $draft);
    }
}
