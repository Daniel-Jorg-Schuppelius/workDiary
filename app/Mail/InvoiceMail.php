<?php
/*
 * Created on   : Mon May 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoiceMail.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Mail;

use App\Enums\Invoicing\{InvoiceDeliveryFormat, InvoiceStatus};
use App\Mail\Concerns\TracksDocumentDispatch;
use App\Models\Invoicing\Invoice;
use App\Services\Invoicing\InvoicePdfRenderer;
use App\Support\Tz;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Attachment, Content, Envelope};
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Versendet eine Rechnung (oder Gutschrift) als E-Mail mit PDF-Anhang.
 *
 * - Subject + HTML- und Text-Body werden vom Controller bereits aus dem
 *   {@see \App\Models\Invoicing\InvoiceMailTemplate} gerendert übergeben (XSS-sicher).
 * - Empfänger (To/CC/BCC) werden im Controller via ->to()/->cc()/->bcc()
 *   gesetzt, NICHT in der Envelope hardcoded — so bleibt die Mailable
 *   Multi-Empfänger-fähig.
 * - PDF wird in attachments() on-the-fly gerendert (kein großer Anhang in
 *   der Queue-Payload).
 */
class InvoiceMail extends Mailable implements ShouldQueue {
    use Queueable, SerializesModels;
    use TracksDocumentDispatch;

    public function __construct(
        public Invoice $invoice,
        public string $renderedSubject,
        public string $renderedHtml,
        public string $renderedText,
        public ?int $dispatchId = null,
        public InvoiceDeliveryFormat $deliveryFormat = InvoiceDeliveryFormat::Pdf,
    ) {
        // Belegsprache je Kunde (Feature 034, MVP-721), ausgestellt die eingefrorene (MVP-1680):
        // Mailable::send() rendert Inhalt UND Anhänge innerhalb dieser Locale.
        $this->locale($invoice->documentLocale());
    }

    public function envelope(): Envelope {
        return new Envelope(subject: $this->renderedSubject);
    }

    public function content(): Content {
        return new Content(
            view: 'mail.invoice',
            text: 'mail.invoice-text',
            with: [
                'invoice' => $this->invoice,
                'html' => $this->renderedHtml,
                'text' => $this->renderedText,
            ],
        );
    }

    /** @return array<int, Attachment> */
    public function attachments(): array {
        $this->invoice->loadMissing(['items', 'customer', 'project', 'parent']);

        $number = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $this->invoice->number);
        $attachments = [];
        $payloads = [];
        $electronicInvoice = $this->invoice;
        if ($this->deliveryFormat->isElectronic()
            && $this->invoice->status === InvoiceStatus::Draft
            && ! $this->invoice->isCreditNote()
            && ! $this->invoice->isProforma()) {
            // Bei synchroner Queue entsteht der Anhang, bevor markSent() den
            // Entwurf persistiert. Die E-Rechnung erhält denselben Zielstatus
            // und dieselben Datums-Fallbacks, ohne den Datensatz vorab zu ändern.
            $electronicInvoice = clone $this->invoice;
            $electronicInvoice->status = InvoiceStatus::Issued;
            $today = Carbon::instance(Tz::today($this->invoice->organization));
            $electronicInvoice->issued_on ??= $today;
            $electronicInvoice->due_on ??= $today->copy()->addDays($electronicInvoice->effectivePaymentTermsDays());
        }

        if (in_array($this->deliveryFormat, [InvoiceDeliveryFormat::Pdf, InvoiceDeliveryFormat::PdfAndXRechnung], true)) {
            // Geteilter Renderer: Mail-Anhang = exakt das Dokument des Downloads.
            $bytes = app(InvoicePdfRenderer::class)->output($this->invoice);
            $prefix = $this->invoice->isCreditNote() ? 'gutschrift' : 'rechnung';
            $filename = sprintf('%s-%s.pdf', $prefix, $number);
            $attachments[] = Attachment::fromData(static fn(): string => $bytes, $filename)
                ->withMime('application/pdf');
            $payloads[] = $bytes;
        }

        // Nur PDF (Feature 196): ohne XML gehen die eingefrorenen Unterlagen als eigene Dateien mit;
        // XRechnung und ZUGFeRD tragen sie eingebettet.
        if ($this->deliveryFormat === InvoiceDeliveryFormat::Pdf) {
            $service = app(\App\Services\Invoicing\EInvoice\SupportingDocumentService::class);
            foreach ($this->invoice->supportingDocuments()->with('attachment')->get() as $document) {
                $content = $document->is_embedded && $document->isFrozen() ? $service->content($document) : null;
                if ($content === null || $document->filename === null) {
                    continue;
                }
                $attachments[] = Attachment::fromData(static fn(): string => $content, $document->filename)
                    ->withMime((string) $document->mime);
                $payloads[] = $content;
            }
        }

        if ($this->deliveryFormat->needsXRechnung()) {
            $xml = app(\App\Services\Invoicing\EInvoice\XRechnungGenerator::class)->generate($electronicInvoice, $this->deliveryFormat->xrechnungSyntax());
            $attachments[] = Attachment::fromData(static fn(): string => $xml, 'XRechnung_' . $number . '.xml')
                ->withMime('application/xml');
            $payloads[] = $xml;
        }

        if ($this->deliveryFormat->needsZugferd()) {
            $generator = app(\App\Services\Invoicing\EInvoice\XRechnungGenerator::class);
            $visualHtml = app(InvoicePdfRenderer::class)->composedHtml($electronicInvoice);
            $pdf = $generator->generateZugferdPdf($electronicInvoice, $visualHtml);
            if ($pdf === null) {
                throw new \RuntimeException((string) __('invoicing.einvoice.zugferd.failed'));
            }
            $attachments[] = Attachment::fromData(static fn(): string => $pdf, 'ZUGFeRD_' . $number . '.pdf')
                ->withMime('application/pdf');
            $payloads[] = $pdf;
        }

        // Vollaudit 2026-07 (M26): Dateihash am Zustellnachweis — wie beim
        // Download-Kanal, berechnet über exakt die versendeten Payloads.
        if ($this->dispatchId !== null) {
            \App\Models\Document\DocumentDispatch::query()->withoutGlobalScopes()
                ->whereKey($this->dispatchId)
                ->whereNull('sha256')
                ->update(['sha256' => \CommonToolkit\Helper\Data\CryptoHelper::hash(implode('', $payloads))]);
        }

        return $attachments;
    }
}
