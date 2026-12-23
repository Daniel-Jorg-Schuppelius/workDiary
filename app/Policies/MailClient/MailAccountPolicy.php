<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\MailClient;

use App\Enums\MailClient\MailRight;
use App\Enums\User\Permission as P;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;
use Illuminate\Auth\Access\Response;

/**
 * Postfächer (Feature 209). Das Modulrecht `mailclient.use` entscheidet nur,
 * wer den Mailclient nutzt; jedes Konto öffnet allein die Mitgliedschaft.
 * Bewusst ohne {@see \App\Policies\Concerns\HasAdminBypass}: Org-Admins sehen
 * fremde Postfächer nicht, sondern nur den Betriebsstand (`viewDiagnostics`).
 */
class MailAccountPolicy {
    public function __construct(private readonly MailAccountAccess $access) {}

    public function viewAny(User $user): bool {
        return $user->can(P::MailClientUse->value);
    }

    public function view(User $user, MailAccount $account): bool {
        return $this->allows($user, $account, MailRight::Read);
    }

    /** Persönliches Postfach verbinden. */
    public function create(User $user): bool {
        return $user->can(P::MailClientUse->value);
    }

    public function createShared(User $user): bool {
        return $user->can(P::MailClientUse->value) && $user->can(P::MailClientSharedCreate->value);
    }

    /**
     * Einstellungen, Verbindung, Mitglieder, Trennen. Wer am Konto gar nicht
     * Mitglied ist, bekommt 404 statt 403: das Konto bleibt unsichtbar.
     */
    public function update(User $user, MailAccount $account): Response {
        if ($this->allows($user, $account, MailRight::Manage)) {
            return Response::allow();
        }

        $member = $this->access->allows($user, $account, MailRight::Read) || $this->access->allows($user, $account, MailRight::Manage);

        return $member ? Response::deny() : Response::denyAsNotFound();
    }

    public function delete(User $user, MailAccount $account): bool {
        return $this->allows($user, $account, MailRight::Manage);
    }

    /** Entwürfe anlegen, Merker setzen, verschieben. */
    public function edit(User $user, MailAccount $account): bool {
        return $this->allows($user, $account, MailRight::Edit);
    }

    public function send(User $user, MailAccount $account): bool {
        return $this->allows($user, $account, MailRight::Send);
    }

    /** Betriebsstand ohne Inhalt: Status, letzter Abruf, Fehlercode. */
    public function viewDiagnostics(User $user): bool {
        return $user->can(P::MailClientDiagnosticsView->value);
    }

    private function allows(User $user, MailAccount $account, MailRight $right): bool {
        return $user->can(P::MailClientUse->value) && $this->access->allows($user, $account, $right);
    }
}
