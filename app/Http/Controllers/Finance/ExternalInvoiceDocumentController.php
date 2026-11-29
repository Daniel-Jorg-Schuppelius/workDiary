<?php
/*
 * Created on   : Sat Nov 07 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExternalInvoiceDocumentController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Concerns\ManagesSupportingDocuments;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invoicing\{StoreSupportingDocumentLinkRequest, StoreSupportingDocumentUploadRequest};
use App\Models\Contracts\SupportingDocumentCarrier;
use App\Models\Finance\ExternalInvoice;
use App\Models\Invoicing\InvoiceSupportingDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\{RedirectResponse, Request};
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Nachweise einer extern ausgestellten Rechnung (Feature 196): derselbe Dienst
 * wie an der lokalen Rechnung; eingefroren wird mit der ersten Versandfassung.
 */
class ExternalInvoiceDocumentController extends Controller {
    use ManagesSupportingDocuments;

    public function uploadForm(ExternalInvoice $externalInvoice): View {
        return $this->documentDialog($externalInvoice, 'upload');
    }

    public function linkForm(ExternalInvoice $externalInvoice): View {
        return $this->documentDialog($externalInvoice, 'link');
    }

    public function upload(StoreSupportingDocumentUploadRequest $request, ExternalInvoice $externalInvoice): RedirectResponse {
        return $this->uploadDocument($request, $externalInvoice);
    }

    public function link(StoreSupportingDocumentLinkRequest $request, ExternalInvoice $externalInvoice): RedirectResponse {
        return $this->linkDocument($request, $externalInvoice);
    }

    public function generate(ExternalInvoice $externalInvoice): RedirectResponse {
        return $this->generateDocuments($externalInvoice);
    }

    public function move(Request $request, ExternalInvoice $externalInvoice, InvoiceSupportingDocument $document): RedirectResponse {
        return $this->moveDocument($request, $externalInvoice, $document);
    }

    public function destroy(ExternalInvoice $externalInvoice, InvoiceSupportingDocument $document): RedirectResponse {
        return $this->removeDocument($externalInvoice, $document);
    }

    public function download(ExternalInvoice $externalInvoice, InvoiceSupportingDocument $document): StreamedResponse {
        return $this->downloadDocument($externalInvoice, $document);
    }

    protected function documentRoutes(): string {
        return 'finance.external-invoices.documents';
    }

    protected function documentEyebrow(SupportingDocumentCarrier&Model $carrier): string {
        return __('finance.external_invoice.eyebrow', ['number' => $carrier instanceof ExternalInvoice ? $carrier->displayNumber() : '']);
    }

    protected function ownsDocument(SupportingDocumentCarrier&Model $carrier, InvoiceSupportingDocument $document): bool {
        return (int) $document->external_invoice_id === (int) $carrier->getKey();
    }

    protected function backToCarrier(SupportingDocumentCarrier&Model $carrier, string $message): RedirectResponse {
        return redirect()->route('finance.external-invoices.show', $carrier)->with('status', __($message));
    }
}
