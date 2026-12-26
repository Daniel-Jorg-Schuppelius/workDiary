<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderApprovalController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Diary;

use App\Enums\CustomerPortal\PortalCapability;
use App\Enums\Diary\DocumentApprovalChannel;
use App\Exceptions\{DocumentApprovalException, OrderFlowException};
use App\Http\Controllers\Controller;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, DocumentApprovalRequest};
use App\Models\Document\Document;
use App\Services\CustomerPortal\PortalVisibility;
use App\Services\Diary\Documents\DocumentApprovals;
use App\Services\Stammdaten\ContactPersons;
use App\Support\{DocumentLocale, ErrorText, Sqid};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * „Zur Freigabe vorlegen“ am Auftrag (Feature 218, MVP-2073): Dialog,
 * Vorlage im Portal oder per Mail, Zurückziehen und eine Mailantwort als
 * Freigabe erfassen.
 */
class OrderApprovalController extends Controller {
    public function __construct(
        private readonly DocumentApprovals $approvals,
        private readonly PortalVisibility $visibility,
    ) {}

    public function create(DiaryEntry $diary): View {
        Gate::authorize('pause', $diary);
        $customer = $diary->customer;
        abort_unless($customer instanceof Customer, 404);
        $documents = $this->approvals->presentable($diary)
            ->filter(fn (Document $document): bool => Gate::allows('releaseToCustomer', $document))
            ->values();
        $locale = DocumentLocale::for($customer, $customer->organization);
        $title = $diary->title !== null && $diary->title !== '' ? $diary->title : '#' . $diary->id;

        return view('diary.approvals._present_dialog', [
            'diary' => $diary,
            'documents' => $documents,
            'portal' => $this->visibility->allows($customer, PortalCapability::Approvals),
            'draft' => DocumentLocale::run($locale, static fn (): array => [
                'to' => ContactPersons::recipientFor($customer)['email'] ?? null,
                'subject' => (string) __('portal_flow.approvals.mail.subject', ['title' => $title]),
                'body' => (string) __('portal_flow.approvals.mail.body', ['title' => $title]),
            ]),
        ]);
    }

    public function store(Request $request, DiaryEntry $diary): RedirectResponse {
        Gate::authorize('pause', $diary);
        $data = $request->validate([
            'document' => ['required', 'string', 'max:64'],
            'channel' => ['required', Rule::enum(DocumentApprovalChannel::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'to' => ['exclude_unless:channel,mail', 'required', 'email:rfc', 'max:255'],
            'subject' => ['exclude_unless:channel,mail', 'required', 'string', 'max:255'],
            'body' => ['exclude_unless:channel,mail', 'required', 'string', 'max:20000'],
        ]);
        $document = Document::query()->where('organization_id', $diary->organization_id)
            ->whereKey(Sqid::decodeOrNumeric(Document::class, (string) $data['document'], 0))
            ->first();
        abort_unless($document instanceof Document, 404);
        Gate::authorize('releaseToCustomer', $document);
        $channel = DocumentApprovalChannel::from((string) $data['channel']);
        $customer = $diary->customer;
        abort_unless($customer instanceof Customer, 404);
        if ($channel === DocumentApprovalChannel::Portal && ! $this->visibility->allows($customer, PortalCapability::Approvals)) {
            return back()->withErrors(['approval' => __('portal_flow.approvals.error.portal_off')]);
        }
        $mail = $channel === DocumentApprovalChannel::Mail
            ? ['to' => (string) $data['to'], 'subject' => (string) $data['subject'], 'body' => (string) $data['body']]
            : null;

        return $this->run(fn () => $this->approvals->present($diary, $document, $this->authUser(), $channel, $data['note'] ?? null, $mail), 'portal_flow.approvals.flash.presented');
    }

    public function withdraw(DiaryEntry $diary, DocumentApprovalRequest $approval): RedirectResponse {
        $this->authorizeApproval($diary, $approval);

        return $this->run(fn () => $this->approvals->withdraw($approval, $this->authUser()), 'portal_flow.approvals.flash.withdrawn');
    }

    /** Eine Mailantwort als Freigabe erfassen — nur auf ausdrückliche Bestätigung. */
    public function recordMailApproval(Request $request, DiaryEntry $diary, DocumentApprovalRequest $approval): RedirectResponse {
        $this->authorizeApproval($diary, $approval);
        $data = $request->validate(['reply' => ['required', 'string', 'max:64']]);
        $reply = CommunicationNote::query()->where('organization_id', $diary->organization_id)
            ->whereKey(Sqid::decodeOrNumeric(CommunicationNote::class, (string) $data['reply'], 0))
            ->first();
        abort_unless($reply instanceof CommunicationNote, 404);

        return $this->run(fn () => $this->approvals->recordMailApproval($approval, $this->authUser(), $reply), 'portal_flow.approvals.flash.recorded');
    }

    private function authorizeApproval(DiaryEntry $diary, DocumentApprovalRequest $approval): void {
        abort_unless((int) $approval->diary_entry_id === (int) $diary->id && (int) $approval->organization_id === (int) $diary->organization_id, 404);
        Gate::authorize('pause', $diary);
    }

    private function run(callable $work, string $flash): RedirectResponse {
        try {
            $work();
        } catch (DocumentApprovalException|OrderFlowException $e) {
            return back()->withErrors(['approval' => ErrorText::for($e)]);
        }

        return back()->with('success', __($flash));
    }
}
