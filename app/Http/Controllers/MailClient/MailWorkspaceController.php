<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailWorkspaceController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailMessage};
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Workspace\MailWorkspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Kontextaktionen an einer Nachricht (Feature 209, MVP-2083): ein Dialog, der
 * die vorhandenen Anlegen-Dialoge für Termin, Aufgabe, Notiz und Kontakt als
 * Folgedialog öffnet. Gespeichert wird im Zielmodul; danach kehrt der Dialog
 * zurück, die Person bleibt auf der Mail. Ohne Mitgliedschaft wie unbekannt.
 */
class MailWorkspaceController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailWorkspace $workspace,
    ) {}

    public function show(MailMessage $message): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($user, $message), 404);

        return view('mailclient.workspace._dialog', [
            'message' => $message,
            'sections' => $this->workspace->sections($user, $message),
        ]);
    }
}
