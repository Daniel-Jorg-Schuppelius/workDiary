<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ManagesSupportingDocuments.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\Invoicing\{StoreSupportingDocumentLinkRequest, StoreSupportingDocumentUploadRequest};
use App\Models\Contracts\SupportingDocumentCarrier;
use App\Models\Invoicing\InvoiceSupportingDocument;
use App\Services\Invoicing\EInvoice\SupportingDocumentService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Gate, Storage};
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rechnungsbegründende Unterlagen an einem Träger (Feature 196). Die Aktionen
 * bleiben im Controller, weil die Routenbindung den Trägertyp in der Signatur
 * braucht; Träger, Zugehörigkeit und Rücksprung liefert der Controller.
 */
trait ManagesSupportingDocuments {
    public function __construct(private readonly SupportingDocumentService $documents) {}

    /** Routenpräfix der Unterlagen-Aktionen des Trägers. */
    abstract protected function documentRoutes(): string;

    abstract protected function documentEyebrow(SupportingDocumentCarrier&Model $carrier): string;

    abstract protected function ownsDocument(SupportingDocumentCarrier&Model $carrier, InvoiceSupportingDocument $document): bool;

    abstract protected function backToCarrier(SupportingDocumentCarrier&Model $carrier, string $message): RedirectResponse;

    protected function documentDialog(SupportingDocumentCarrier&Model $carrier, string $mode): View {
        Gate::authorize('update', $carrier);

        return view('invoices._supporting_document_dialog', [
            'carrier' => $carrier,
            'routePrefix' => $this->documentRoutes(),
            'eyebrow' => $this->documentEyebrow($carrier),
            'mode' => $mode,
        ]);
    }

    protected function uploadDocument(StoreSupportingDocumentUploadRequest $request, SupportingDocumentCarrier&Model $carrier): RedirectResponse {
        Gate::authorize('update', $carrier);
        $file = $request->file('file');
        abort_unless($file instanceof \Illuminate\Http\UploadedFile, 422);

        $this->documents->addUpload($carrier, $file, $request->validated('description'), $this->authUser());

        return $this->backToCarrier($carrier, 'invoicing.supporting_documents.status.uploaded');
    }

    protected function linkDocument(StoreSupportingDocumentLinkRequest $request, SupportingDocumentCarrier&Model $carrier): RedirectResponse {
        Gate::authorize('update', $carrier);

        $this->documents->addLink($carrier, (string) $request->validated('url'), $request->validated('description'), $this->authUser());

        return $this->backToCarrier($carrier, 'invoicing.supporting_documents.status.linked');
    }

    protected function generateDocuments(SupportingDocumentCarrier&Model $carrier): RedirectResponse {
        Gate::authorize('update', $carrier);

        $created = $this->documents->generateActivityReport($carrier, $this->authUser());

        return $this->backToCarrier($carrier, $created->isEmpty() ? 'invoicing.supporting_documents.status.generated_none' : 'invoicing.supporting_documents.status.generated');
    }

    protected function moveDocument(Request $request, SupportingDocumentCarrier&Model $carrier, InvoiceSupportingDocument $document): RedirectResponse {
        Gate::authorize('update', $carrier);
        abort_unless($this->ownsDocument($carrier, $document), 404);
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $this->documents->move($document, $direction === 'up' ? -1 : 1);

        return $this->backToCarrier($carrier, 'invoicing.supporting_documents.status.moved');
    }

    protected function removeDocument(SupportingDocumentCarrier&Model $carrier, InvoiceSupportingDocument $document): RedirectResponse {
        Gate::authorize('update', $carrier);
        abort_unless($this->ownsDocument($carrier, $document), 404);

        $this->documents->remove($document);

        return $this->backToCarrier($carrier, 'invoicing.supporting_documents.status.removed');
    }

    protected function downloadDocument(SupportingDocumentCarrier&Model $carrier, InvoiceSupportingDocument $document): StreamedResponse {
        Gate::authorize('view', $carrier);
        abort_unless($this->ownsDocument($carrier, $document), 404);
        $attachment = $document->attachment;
        abort_if($attachment === null || ! Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, (string) $document->filename, ['Content-Type' => (string) $document->mime]);
    }
}
