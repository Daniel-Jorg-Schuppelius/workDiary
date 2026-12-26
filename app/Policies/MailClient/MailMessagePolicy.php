<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessagePolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\MailClient;

use App\Enums\MailClient\MailRight;
use App\Enums\User\Permission as P;
use App\Models\MailClient\MailMessage;
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;

/** Nachrichten folgen der Mitgliedschaft am Konto; kein Admin-Durchgriff. */
class MailMessagePolicy {
    public function __construct(private readonly MailAccountAccess $access) {}

    public function view(User $user, MailMessage $message): bool {
        return $user->can(P::MailClientUse->value) && $this->access->allowsMessage($user, $message, MailRight::Read);
    }

    /** Merker setzen, verschieben, Zuständigkeit. */
    public function update(User $user, MailMessage $message): bool {
        return $user->can(P::MailClientUse->value) && $this->access->allowsMessage($user, $message, MailRight::Edit);
    }
}
