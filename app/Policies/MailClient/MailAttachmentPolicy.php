<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\MailClient;

use App\Enums\User\Permission as P;
use App\Models\MailClient\MailAttachment;
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;

/** Anhänge wie ihre Nachricht; kein Admin-Durchgriff. */
class MailAttachmentPolicy {
    public function __construct(private readonly MailAccountAccess $access) {}

    public function view(User $user, MailAttachment $attachment): bool {
        return $user->can(P::MailClientUse->value) && $this->access->allowsAttachment($user, $attachment);
    }
}
