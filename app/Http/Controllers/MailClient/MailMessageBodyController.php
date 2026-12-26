<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageBodyController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Http\Controllers\Attachments\MailAttachmentController;
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailMessage};
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Reading\MailReader;
use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\{Gate, URL};

/**
 * Darstellung einer Nachricht für den abgeschotteten Rahmen (Feature 209,
 * MVP-2039): nie in die Seite eingesetzt, nur über einen kurzlebigen
 * signierten Link, im `<iframe sandbox="">` und mit der CSP der abgelegten
 * Mail-Dateien. Die Signatur ersetzt keine Rechteprüfung: ohne
 * Mitgliedschaft antwortet der Link wie eine unbekannte Nachricht.
 */
class MailMessageBodyController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailReader $reader,
    ) {}

    public function show(Request $request, MailMessage $message): Response {
        abort_unless($request->hasValidSignature(), 403);
        Gate::authorize('viewAny', MailAccount::class);
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($this->authUser(), $message), 404);

        $frame = $this->reader->frame($message);
        abort_if($frame === null, 404);

        return response($frame, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => MailAttachmentController::FRAME_CSP,
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-DNS-Prefetch-Control' => 'off',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function url(MailMessage $message): string {
        return URL::temporarySignedRoute('mailclient.messages.html', now()->addMinutes(MailReader::LINK_MINUTES), ['message' => $message]);
    }
}
