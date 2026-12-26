<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountAccess.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient;

use App\Enums\MailClient\MailRight;
use App\Models\MailClient\{MailAccount, MailAttachment, MailDispatch, MailDraft, MailMessage};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Zugriff auf Postfachinhalt nur über Mitgliedschaften (Feature 209,
 * Entscheidung 2): weder Organisationszugehörigkeit noch eine Rolle — auch
 * nicht Org-Admin — öffnet ein Konto. Jede Prüfung fragt die Datenbank frisch,
 * damit ein Widerruf sofort wirkt, auch in Jobs. Das Modulrecht
 * `mailclient.use` prüfen die Policies zusätzlich.
 */
final class MailAccountAccess {
    /** @return Collection<int, MailAccount> */
    public function accounts(User $user, MailRight $right = MailRight::Read): Collection {
        return MailAccount::query()->withoutGlobalScopes()
            ->accessibleTo($user, $right)
            ->orderBy('kind')
            ->orderBy('name')
            ->get();
    }

    public function allows(User $user, MailAccount $account, MailRight $right): bool {
        return MailAccount::query()->withoutGlobalScopes()
            ->whereKey($account->getKey())
            ->accessibleTo($user, $right)
            ->exists();
    }

    public function allowsMessage(User $user, MailMessage $message, MailRight $right = MailRight::Read): bool {
        return MailMessage::query()->withoutGlobalScopes()
            ->whereKey($message->getKey())
            ->accessibleTo($user, $right)
            ->exists();
    }

    public function allowsAttachment(User $user, MailAttachment $attachment): bool {
        return MailAttachment::query()->withoutGlobalScopes()
            ->whereKey($attachment->getKey())
            ->accessibleTo($user, MailRight::Read)
            ->exists();
    }

    /** Entwürfe sieht nur die verfassende Person, solange sie das Konto bearbeiten darf. */
    public function allowsDraft(User $user, MailDraft $draft): bool {
        return MailDraft::query()->withoutGlobalScopes()
            ->whereKey($draft->getKey())
            ->accessibleTo($user, MailRight::Edit)
            ->exists();
    }

    /** Versandaufträge sieht nur die auslösende Person, solange sie senden darf. */
    public function allowsDispatch(User $user, MailDispatch $dispatch): bool {
        return MailDispatch::query()->withoutGlobalScopes()
            ->whereKey($dispatch->getKey())
            ->accessibleTo($user, MailRight::Send)
            ->exists();
    }
}
