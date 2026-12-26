<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentDownloadController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Http\Controllers\Attachments\MailAttachmentController;
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailAttachment, MailMessage};
use App\Services\MailClient\Exceptions\MailProviderException;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Reading\{MailReader, MailReading};
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\{Gate, URL};
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Anhang einer Nachricht auf Abruf (Feature 209, MVP-2039): kurzlebiger
 * signierter Link, bei jedem Abruf erneut die Mitgliedschaft — ein geteilter
 * oder alter Link öffnet nichts ohne Postfachrecht. Der Inhalt kommt mit
 * Größengrenze vom Anbieter und wird nicht abgelegt.
 *
 * Wie bei abgelegten Mail-Dateien: PDF und Bilder (am Inhalt erkannt) mit
 * `inline=1` in der Vorschau, alles andere als Download mit
 * `Content-Disposition: attachment` und
 * {@see MailAttachmentController::DOWNLOAD_CSP}; Typen außerhalb der
 * Positivliste nur als `.bin`. Der Name stammt aus dem Zwischenspeicher, nie aus der Adresse.
 */
class MailAttachmentDownloadController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailReader $reader,
    ) {}

    public function show(Request $request, MailAttachment $attachment): Response|RedirectResponse {
        abort_unless($request->hasValidSignature(), 403);
        Gate::authorize('viewAny', MailAccount::class);
        abort_unless($this->access->allowsAttachment($this->authUser(), $attachment), 404);
        $message = MailMessage::query()->withoutGlobalScopes()->whereKey($attachment->mail_message_id)->first();
        $account = $message === null ? null : MailAccount::query()->withoutGlobalScopes()->whereKey($message->mail_account_id)->first();
        abort_if($message === null || $account === null || $message->remote_deleted_at !== null, 404);

        $inline = $request->boolean('inline');
        try {
            $failure = $this->reader->unavailableReason($account);
            $part = $failure === null ? $this->reader->attachment($message, $attachment) : null;
        } catch (MailProviderException $e) {
            $failure = $e->errorCode();
            $part = null;
        }
        if ($part === null) {
            return $this->failed($inline, $message, $failure ?? 'unknown');
        }
        // Eine Vorschau nur, wenn der Inhalt wirklich PDF oder Bild ist; sonst gar nichts im Rahmen.
        abort_if($inline && ! $part->isPreviewable(), 415);

        $name = $inline ? $part->name : $part->downloadName();
        $headers = [
            'Content-Type' => $inline ? $part->mime : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $name, File::sanitizeFilename(StringHelper::toAscii($name), true) ?: 'attachment'),
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ];
        if (! $inline) {
            // PDF und Bilder bekommen die Dokument-CSP der SecurityHeaders (eingebauter PDF-Viewer).
            $headers['Content-Security-Policy'] = MailAttachmentController::DOWNLOAD_CSP;
        }

        return response($part->content, 200, $headers);
    }

    public static function url(MailAttachment $attachment, bool $inline = false): string {
        return URL::temporarySignedRoute(
            'mailclient.attachments.download',
            now()->addMinutes(MailReader::LINK_MINUTES),
            array_filter(['attachment' => $attachment, 'inline' => $inline ? 1 : null], static fn (mixed $v): bool => $v !== null),
        );
    }

    /** Vorschau im Rahmen: nur ein Status; Download: zurück zur Nachricht, die nach `not_found` neu geladen wird. */
    private function failed(bool $inline, MailMessage $message, string $failure): RedirectResponse {
        if ($inline) {
            abort(match ($failure) {
                'not_found' => 404,
                'too_large' => 413,
                default => 503,
            });
        }

        $text = match ($failure) {
            'too_large' => (string) __('mailclient_reading.attachments.too_large', ['max' => NumberHelper::formatBytes(MailReader::MAX_ATTACHMENT_BYTES, 0)]),
            'not_found' => (string) __('mailclient_reading.flash.attachment_gone'),
            default => (string) __('mailclient_reading.flash.download_failed', ['reason' => MailReading::textFor($failure)]),
        };

        return redirect()->route('mailclient.messages.show', $message)->with('error', $text);
    }
}
