<?php
/*
 * Created on   : Sat Nov 07 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoiceSupportingDocumentController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Invoicing;

use App\Http\Controllers\Concerns\ManagesSupportingDocuments;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invoicing\{StoreSupportingDocumentLinkRequest, StoreSupportingDocumentUploadRequest};
use App\Models\Contracts\SupportingDocumentCarrier;
use App\Models\Invoicing\{Invoice, InvoiceSupportingDocument};
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\{RedirectResponse, Request};
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Rechnungsbegründende Unterlagen einer Rechnung (Feature 196, MVP-1485). */
class InvoiceSupportingDocumentController extends Controller {
    use ManagesSupportingDocuments;

    public function uploadForm(Invoice $invoice): View {
        return $this->documentDialog($invoice, 'upload');
    }

    public function linkForm(Invoice $invoice): View {
        return $this->documentDialog($invoice, 'link');
    }

    public function upload(StoreSupportingDocumentUploadRequest $request, Invoice $invoice): RedirectResponse {
        return $this->uploadDocument($request, $invoice);
    }

    public function link(StoreSupportingDocumentLinkRequest $request, Invoice $invoice): RedirectResponse {
        return $this->linkDocument($request, $invoice);
    }

    public function generate(Invoice $invoice): RedirectResponse {
        return $this->generateDocuments($invoice);
    }

    public function move(Request $request, Invoice $invoice, InvoiceSupportingDocument $document): RedirectResponse {
        return $this->moveDocument($request, $invoice, $document);
    }

    public function destroy(Invoice $invoice, InvoiceSupportingDocument $document): RedirectResponse {
        return $this->removeDocument($invoice, $document);
    }

    public function download(Invoice $invoice, InvoiceSupportingDocument $document): StreamedResponse {
        return $this->downloadDocument($invoice, $document);
    }

    protected function documentRoutes(): string {
        return 'invoices.supporting-documents';
    }

    protected function documentEyebrow(SupportingDocumentCarrier&Model $carrier): string {
        return $carrier instanceof Invoice ? $carrier->documentLabel() . ' ' . $carrier->number : '';
    }

    protected function ownsDocument(SupportingDocumentCarrier&Model $carrier, InvoiceSupportingDocument $document): bool {
        return (int) $document->invoice_id === (int) $carrier->getKey();
    }

    protected function backToCarrier(SupportingDocumentCarrier&Model $carrier, string $message): RedirectResponse {
        return redirect()->route('invoices.show', $carrier)->with('status', __($message));
    }
}
