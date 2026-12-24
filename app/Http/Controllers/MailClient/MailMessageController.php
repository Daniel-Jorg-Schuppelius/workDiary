<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\MailMessageAction;
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailAttachment, MailMessage};
use App\Services\MailClient\Actions\MailMessageActions;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Reading\{MailReader, MailTrustLookup};
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Einzelne Nachricht (Feature 209): Kopf aus dem Zwischenspeicher (MVP-2038),
 * Text, Anhänge und zusammengehörige Nachrichten (MVP-2039). Ohne
 * Mitgliedschaft antwortet die Seite wie bei einer unbekannten Nachricht.
 *
 * `fetchBody()` liest ohne „gelesen“; erst ein erfolgreich geöffneter Text
 * markiert die Nachricht beim Anbieter als gelesen, wie Outlook (MVP-2042).
 * Gelesen ist der Serverzustand, im gemeinsamen Postfach also für alle.
 */
class MailMessageController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailReader $reader,
        private readonly MailMessageActions $actions,
    ) {}

    public function show(Request $request, MailMessage $message, MailTrustLookup $trust): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($user, $message), 404);

        $message->load(['account', 'folder']);
        $reading = $this->reader->open($user, $message);
        if (! $message->is_read && $reading->failure === null) {
            // Scheitert der Anbieter, bleibt die Nachricht ungelesen; der Abgleich bleibt maßgeblich.
            $this->actions->apply($user, [(int) $message->getKey()], MailMessageAction::Read, (int) $message->mail_folder_id);
            $message->refresh()->load(['account', 'folder']);
        }

        // `ansicht=text` zeigt den Text statt der Darstellung, `vorschau=<Anhang>` öffnet PDF/Bild in der Seite.
        $preview = $request->query('vorschau');
        $previewAttachment = is_string($preview) && $preview !== ''
            ? $reading->attachments->first(static fn (MailAttachment $a): bool => $a->sqid === $preview && MailReader::describe($a)['previewable'])
            : null;

        return view('mailclient.mailbox.message', [
            'message' => $message,
            'reading' => $reading,
            'textOnly' => $request->query('ansicht') === 'text' || ! $reading->hasHtml(),
            'previewAttachment' => $previewAttachment,
            // Phase 209: A — Urteil des Mail-Eingangs zur selben Mail (MVP-2102), nur hier, nie in Listen.
            'trust' => $trust->for($message, $user),
        ]);
    }
}
