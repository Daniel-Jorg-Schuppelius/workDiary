<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\Communication;

use App\Enums\Communication\MailFilingStatus;
use App\Enums\User\Permission as P;
use App\Models\Communication\MailFiling;
use App\Models\Platform\User;

/**
 * Automatische Mail-Ablage (Feature 215, MVP-2061): die zuständige Person
 * sieht ihre Ablagen und markiert sie als gesehen; alle Ablagen sehen und
 * zurücknehmen nur mit `mail.auto_filing.undo`.
 */
class MailFilingPolicy {
    public function viewAny(User $user): bool {
        return $user->can(P::CommunicationViewAny->value) || $user->can(P::MailAutoFilingUndo->value);
    }

    public function view(User $user, MailFiling $filing): bool {
        return $this->sameOrganization($user, $filing)
            && ((int) $filing->recipient_user_id === (int) $user->id || $user->can(P::MailAutoFilingUndo->value));
    }

    public function acknowledge(User $user, MailFiling $filing): bool {
        return $filing->status === MailFilingStatus::Filed && $this->view($user, $filing);
    }

    public function undo(User $user, MailFiling $filing): bool {
        // Zurücknehmen löscht Notiz und Dokumente am Auftrag: nur wer ihn sehen darf.
        return $filing->canBeUndone() && $this->sameOrganization($user, $filing) && $user->can(P::MailAutoFilingUndo->value)
            && ($filing->order === null || $user->can('view', $filing->order));
    }

    private function sameOrganization(User $user, MailFiling $filing): bool {
        return (int) $filing->organization_id === (int) $user->organization_id;
    }
}
