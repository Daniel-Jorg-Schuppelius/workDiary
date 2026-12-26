<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderDocumentController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Diary;

use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus, Status};
use App\Enums\Invoicing\TextBlockDocument;
use App\Exceptions\OrderFlowException;
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Document\Document;
use App\Services\Diary\Documents\{DocumentRequestMailer, OrderDocumentChecklist};
use App\Support\{ErrorText, Sqid};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Anforderungsliste am Auftrag (Feature 211, MVP-2049/2050): Positionen
 * pflegen, Eingang von Hand, „Aus Datenblatt“, „Vorjahr übernehmen“ und
 * „Unterlagen anfordern“. Wer am Auftrag arbeiten darf, pflegt auch die Liste.
 */
class OrderDocumentController extends Controller {
    public function __construct(private readonly OrderDocumentChecklist $checklist) {}

    public function store(Request $request, DiaryEntry $diary): RedirectResponse {
        Gate::authorize('pause', $diary);
        $this->checklist->add($diary, $this->positionData($request), $this->authUser());

        return back()->with('success', __('order_flow.flash.position_added'));
    }

    public function update(Request $request, DiaryEntry $diary, OrderDocumentRequest $position): RedirectResponse {
        $this->authorizePosition($diary, $position);
        $this->checklist->update($position, $this->positionData($request), $this->authUser());

        return back()->with('success', __('order_flow.flash.position_saved'));
    }

    public function destroy(DiaryEntry $diary, OrderDocumentRequest $position): RedirectResponse {
        $this->authorizePosition($diary, $position);
        $this->checklist->remove($position, $this->authUser());

        return back()->with('success', __('order_flow.flash.position_removed'));
    }

    public function receive(Request $request, DiaryEntry $diary, OrderDocumentRequest $position): RedirectResponse {
        $this->authorizePosition($diary, $position);
        $data = $request->validate(['document' => ['nullable', 'string', 'max:64']]);
        $document = null;
        if (($data['document'] ?? null) !== null) {
            $document = Document::query()->find(Sqid::decodeOrNumeric(Document::class, (string) $data['document'], 0));
            if ($document === null || ! Gate::allows('view', $document)) {
                return back()->withErrors(['document' => __('order_flow.error.foreign_order')]);
            }
        }

        return $this->run(fn () => $this->checklist->markReceived($position, DocumentReceiptSource::Manual, $this->authUser(), $document), 'order_flow.flash.received');
    }

    public function waive(Request $request, DiaryEntry $diary, OrderDocumentRequest $position): RedirectResponse {
        $this->authorizePosition($diary, $position);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        return $this->run(fn () => $this->checklist->waive($position, $this->authUser(), $data['note'] ?? null), 'order_flow.flash.waived');
    }

    public function reopen(DiaryEntry $diary, OrderDocumentRequest $position): RedirectResponse {
        $this->authorizePosition($diary, $position);

        return $this->run(fn () => $this->checklist->reopen($position, $this->authUser()), 'order_flow.flash.reopened');
    }

    public function seed(DiaryEntry $diary): RedirectResponse {
        Gate::authorize('pause', $diary);
        $added = $this->checklist->seedFromExpectations($diary, $this->authUser());

        return back()->with($added > 0 ? 'success' : 'info', trans_choice('order_flow.flash.seeded', $added, ['count' => $added]));
    }

    public function copy(DiaryEntry $diary): RedirectResponse {
        Gate::authorize('pause', $diary);
        $added = $this->checklist->copyFromPrevious($diary, $this->authUser());

        return back()->with($added > 0 ? 'success' : 'info', trans_choice('order_flow.flash.copied', $added, ['count' => $added]));
    }

    public function requestDialog(Request $request, DiaryEntry $diary, DocumentRequestMailer $mailer): View {
        Gate::authorize('pause', $diary);
        $customer = $diary->customer;
        abort_unless($customer instanceof Customer, 404);

        // Feature 217: Empfänger nach Bereich, ohne Wahl Buchhaltung.
        $areas = $mailer->areaChoices($customer, $request->has('area') ? $request->string('area')->toString() : null);

        return view('diary.flow._request_dialog', [
            'diary' => $diary,
            'positions' => $diary->documentRequests()->whereIn('status', DocumentRequestStatus::openValues())->get(),
            'draft' => $mailer->draft(TextBlockDocument::DocumentRequest, $customer, new Collection([$diary]), $areas['selected']),
            'areas' => $areas,
            'canPause' => $diary->status === Status::InProgress,
        ]);
    }

    public function request(Request $request, DiaryEntry $diary, DocumentRequestMailer $mailer): RedirectResponse {
        Gate::authorize('pause', $diary);
        $data = $request->validate([
            'positions' => ['required', 'array', 'min:1', 'max:200'],
            'positions.*' => ['string', 'max:64'],
            'to' => ['required', 'email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'pause' => ['sometimes', 'boolean'],
        ]);
        $ids = array_values(array_filter(array_map(static fn (string $value): int => (int) Sqid::decodeOrNumeric(OrderDocumentRequest::class, $value, 0), $data['positions'])));

        return $this->run(fn () => $mailer->request($diary, $this->authUser(), $ids, (string) $data['to'], (string) $data['subject'], (string) $data['body'], (bool) ($data['pause'] ?? false)), 'order_flow.flash.requested');
    }

    /** Warten von Hand beenden; der Status bleibt. */
    public function endWaiting(DiaryEntry $diary): RedirectResponse {
        Gate::authorize('pause', $diary);
        $this->checklist->onLocked($diary, static function (DiaryEntry $locked): void {
            $locked->forceFill(['waiting_since' => null])->save();
        });

        return back()->with('success', __('order_flow.flash.waiting_ended'));
    }

    private function authorizePosition(DiaryEntry $diary, OrderDocumentRequest $position): void {
        abort_unless((int) $position->diary_entry_id === (int) $diary->id, 404);
        Gate::authorize('pause', $diary);
    }

    /** @return array{title: string, note: string|null, is_important: bool} */
    private function positionData(Request $request): array {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'note' => ['nullable', 'string', 'max:2000'],
            'is_important' => ['sometimes', 'boolean'],
        ]);

        return ['title' => (string) $data['title'], 'note' => $data['note'] ?? null, 'is_important' => (bool) ($data['is_important'] ?? false)];
    }

    private function run(callable $work, string $flash): RedirectResponse {
        try {
            $work();
        } catch (OrderFlowException $e) {
            return back()->withErrors(['documents' => ErrorText::for($e)]);
        }

        return back()->with('success', __($flash));
    }
}
