<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftAttachmentController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Http\Controllers\Attachments\MailAttachmentController;
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailDraft, MailDraftAttachment};
use App\Services\MailClient\Compose\{MailDraftFiles, MailDraftService};
use App\Services\MailClient\MailAccountAccess;
use CommonToolkit\Helper\Data\StringHelper;
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\{Gate, Storage};
use Symfony\Component\HttpFoundation\{HeaderUtils, StreamedResponse};

/**
 * Hochgeladene Anhänge eines Entwurfs (Feature 209, MVP-2040): nur für die
 * verfassende Person, immer als Download ohne Vorschau. Anhänge der
 * Ausgangsnachricht liegen nicht hier, sondern kommen beim Versand vom Anbieter.
 */
class MailDraftAttachmentController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailDraftFiles $files,
        private readonly MailDraftService $drafts,
    ) {}

    public function download(MailDraft $draft, MailDraftAttachment $attachment): StreamedResponse {
        $this->authorizeAttachment($draft, $attachment);
        abort_unless($attachment->storage_path !== null && $this->files->exists($attachment), 404);

        $name = $attachment->filename;

        return Storage::disk(MailDraftFiles::DISK)->download((string) $attachment->storage_path, $name, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, File::sanitizeFilename(StringHelper::toAscii($name), true) ?: 'attachment'),
            'Content-Security-Policy' => MailAttachmentController::DOWNLOAD_CSP,
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(Request $request, MailDraft $draft, MailDraftAttachment $attachment): JsonResponse|RedirectResponse {
        $this->authorizeAttachment($draft, $attachment);
        $this->drafts->removeAttachment($attachment);

        if ($request->expectsJson()) {
            return response()->json(['removed' => true]);
        }

        return redirect()->back(302, [], route('mailclient.drafts.index'))->with('success', (string) __('mailclient_compose.flash.attachment_removed'));
    }

    private function authorizeAttachment(MailDraft $draft, MailDraftAttachment $attachment): void {
        Gate::authorize('viewAny', MailAccount::class);
        abort_unless($this->access->allowsDraft($this->authUser(), $draft) && (int) $attachment->mail_draft_id === (int) $draft->id, 404);
    }
}
