<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalApprovalController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\CustomerPortal;

use App\Enums\Diary\DocumentApprovalStatus;
use App\Exceptions\DocumentApprovalException;
use App\Http\Controllers\Concerns\ResolvesPortalUser;
use App\Http\Controllers\Controller;
use App\Models\Diary\DocumentApprovalRequest;
use App\Services\Diary\Documents\DocumentApprovals;
use App\Support\ErrorText;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Freigaben im Kundenportal (Feature 218, MVP-2073): der Kunde sieht genau
 * die vorgelegte Fassung, gibt sie frei oder stellt eine Frage.
 */
class PortalApprovalController extends Controller {
    use ResolvesPortalUser;

    public function __construct(private readonly DocumentApprovals $approvals) {}

    public function index(): View {
        $customer = $this->portalCustomer();
        $rows = DocumentApprovalRequest::query()
            ->forPortalCustomer((int) $customer->organization_id, (int) $customer->id)
            ->whereIn('status', [...DocumentApprovalStatus::pendingValues(), DocumentApprovalStatus::Approved->value])
            ->with(['diaryEntry:id,title', 'decider:id,name'])
            ->orderByRaw('CASE WHEN status IN (?, ?) THEN 0 ELSE 1 END', DocumentApprovalStatus::pendingValues())
            ->orderByDesc('id')
            ->paginate(25);

        return view('customer.flow.approvals', ['approvals' => $rows]);
    }

    public function file(DocumentApprovalRequest $approval): BinaryFileResponse {
        $this->assertOwned($approval);
        abort_unless($approval->isPending() || $approval->status === DocumentApprovalStatus::Approved, 404);
        $version = $this->approvals->fileOf($approval);
        abort_unless($version !== null, 404);

        return response()->download(Storage::disk($version->disk)->path($version->path), $approval->file_name);
    }

    public function approve(Request $request, DocumentApprovalRequest $approval): RedirectResponse {
        $this->assertOwned($approval);
        $request->validate(['confirm' => ['accepted']]);

        try {
            $this->approvals->approve($approval, $this->portalUser());
        } catch (DocumentApprovalException $e) {
            return back()->withErrors(['approval' => ErrorText::for($e)]);
        }

        return redirect()->route('customer.approvals.index')->with('status', __('portal_flow.approvals.flash.approved'));
    }

    public function ask(Request $request, DocumentApprovalRequest $approval): RedirectResponse {
        $this->assertOwned($approval);
        $data = $request->validate(['question' => ['required', 'string', 'max:2000']]);

        try {
            $this->approvals->ask($approval, $this->portalUser(), (string) $data['question']);
        } catch (DocumentApprovalException $e) {
            return back()->withErrors(['approval' => ErrorText::for($e)]);
        }

        return redirect()->route('customer.approvals.index')->with('status', __('portal_flow.approvals.flash.asked'));
    }

    /** Fremde Vorlagen und Mail-Vorlagen gibt es für dieses Konto nicht. */
    private function assertOwned(DocumentApprovalRequest $approval): void {
        $customer = $this->portalCustomer();
        abort_unless(DocumentApprovalRequest::query()
            ->forPortalCustomer((int) $customer->organization_id, (int) $customer->id)
            ->whereKey($approval->id)
            ->exists(), 404);
    }
}
