<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChecklistController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\CustomerPortal;

use App\Enums\Attachments\UploadPurpose;
use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus};
use App\Enums\Document\DocumentType;
use App\Exceptions\OrderFlowException;
use App\Http\Controllers\Concerns\{ResolvesPortalUser, ValidatesUploadedFiles};
use App\Http\Controllers\Controller;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Document\Document;
use App\Services\Attachments\FileAttacher;
use App\Services\CustomerPortal\PortalAgenda;
use App\Services\Diary\Documents\OrderDocumentChecklist;
use App\Services\Document\DocumentService;
use App\Support\ErrorText;
use Illuminate\Http\{RedirectResponse, Request, UploadedFile};
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Angeforderte Unterlagen als Checkliste im Kundenportal (Feature 218,
 * MVP-2073): „liegt vor“ und „fehlt noch“ je Auftrag; ein Upload je Position
 * legt DMS-Dokumente am Auftrag an und setzt die Position über die
 * Checkliste auf eingegangen — damit endet auch ein Parken bis zum Eingang.
 */
class PortalChecklistController extends Controller {
    use ResolvesPortalUser;
    use ValidatesUploadedFiles;

    public const int MAX_FILES = 5;

    public function index(PortalAgenda $agenda): View {
        $positions = $agenda->documentRequests($this->portalCustomer(), true);

        return view('customer.flow.checklist', [
            'groups' => $positions->groupBy('diary_entry_id'),
        ]);
    }

    public function upload(Request $request, OrderDocumentRequest $position, DocumentService $documents, OrderDocumentChecklist $checklist, PortalAgenda $agenda): RedirectResponse {
        $user = $this->portalUser();
        $customer = $this->portalCustomer();
        // Wie die Liste: nur offene Aufträge (nicht storniert, nicht abgerechnet).
        $order = DiaryEntry::query()->withoutGlobalScopes()
            ->whereIn('id', $agenda->openOrders($customer))
            ->find($position->diary_entry_id);
        // Fremde, nicht angeforderte oder schon erledigte Positionen gibt es für dieses Konto nicht.
        abort_unless(
            $order instanceof DiaryEntry
            && (int) $position->organization_id === (int) $customer->organization_id
            && $position->requested_at !== null
            && $position->status === DocumentRequestStatus::Requested,
            404,
        );

        $files = $this->validatedUploads($request, self::MAX_FILES, UploadPurpose::General, 'files');
        if ($files === []) {
            return back()->withErrors(['files' => __('portal_flow.checklist.no_file')]);
        }
        FileAttacher::ensureQuota((int) array_sum(array_map(static fn (UploadedFile $file): int => (int) $file->getSize(), $files)), 'files', (int) $customer->organization_id);

        // Parallele Uploads auf dieselbe Position legten sonst je bis zu fünf Dokumente an.
        $lock = Cache::lock('portal-checklist-upload:' . $position->id, 120);
        if (! $lock->get()) {
            return back()->withErrors(['files' => __('portal_flow.checklist.busy')]);
        }
        try {
            abort_unless($position->refresh()->status === DocumentRequestStatus::Requested, 404);
            $first = null;
            foreach ($files as $file) {
                $document = $documents->create($order, $user, [
                    'title' => mb_substr($position->title, 0, 180),
                    'document_type' => DocumentType::Other->value,
                    'version_note' => (string) __('portal_flow.checklist.version_note'),
                ], $file);
                $first ??= $document;
            }

            /** @var Document $first */
            $checklist->markReceived($position, DocumentReceiptSource::Portal, $user, $first);
        } catch (OrderFlowException $e) {
            return back()->withErrors(['files' => ErrorText::for($e)]);
        } finally {
            $lock->release();
        }

        return redirect()->route('customer.checklist.index')->with('status', __('portal_flow.checklist.flash', ['title' => $position->title]));
    }
}
