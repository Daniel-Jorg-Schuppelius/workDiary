<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DunningMail.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Mail;

use App\Enums\DocumentDesign\RenderDocumentKind;
use App\Mail\Concerns\TracksDocumentDispatch;
use App\Models\Invoicing\{Invoice, InvoiceMailTemplate};
use App\Services\Invoicing\{DunningPdfRenderer, DunningService, InvoicePdfRenderer};
use App\Services\Invoicing\TextBlocks\TextPlaceholders;
use App\Support\DocumentNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Attachment, Content, Envelope};
use Illuminate\Queue\SerializesModels;

/**
 * Zahlungserinnerung/Mahnung zu einer überfälligen Rechnung (Feature 066,
 * MVP-163; Ausbau MVP-650): Stufe 1 = Zahlungserinnerung, Stufen 2–3 =
 * Mahnung. Angehängt sind das eigentliche Mahnschreiben als PDF
 * ({@see DunningPdfRenderer}, inkl. optionaler Mahngebühr und Zahlungsziel)
 * sowie die Original-Rechnung — es entsteht weiterhin KEIN neuer Beleg.
 */
class DunningMail extends Mailable implements ShouldQueue {
    use Queueable, SerializesModels;
    use TracksDocumentDispatch;

    /**
     * @param array{rate: float, days: int, amount: float}|null $interest Verzugszins-Ausweis (MVP-691)
     * @param array<string, string> $texts Wortlaut aus Textbausteinen je Position (MVP-2010): `intro`, `closing` im Schreiben, `mail` in der Mail
     */
    public function __construct(
        public Invoice $invoice,
        public int $level,
        public ?string $note = null,
        public ?int $dispatchId = null,
        public ?float $fee = null,
        public ?\Carbon\CarbonImmutable $payUntil = null,
        public ?array $interest = null,
        public array $texts = [],
    ) {
        // Belegsprache je Kunde (Feature 034, MVP-721): Betreff, Text und
        // Mahnschreiben entstehen in Mailable::send() innerhalb dieser Locale.
        $this->locale(\App\Support\DocumentLocale::for($invoice->customer, $invoice->organization));
    }

    public function envelope(): Envelope {
        return new Envelope(subject: $this->subjectLine());
    }

    public function subjectLine(): string {
        $template = $this->template();
        if ($template !== null) {
            return $template->render($this->templateVariables(), $this->invoice->organization_id)['subject'];
        }

        return $this->level <= 1
            ? (string) __('Zahlungserinnerung zur Rechnung :number', ['number' => $this->invoice->number])
            : (string) __(':level. Mahnung zur Rechnung :number', ['level' => $this->level, 'number' => $this->invoice->number]);
    }

    public function content(): Content {
        $this->invoice->loadMissing('customer');
        $template = $this->template();
        if ($template !== null) {
            $rendered = $template->render($this->templateVariables(), $this->invoice->organization_id);

            return new Content(
                view: 'mail.invoice',
                text: 'mail.invoice-text',
                with: ['invoice' => $this->invoice, 'html' => $rendered['html'], 'text' => $rendered['text']],
            );
        }

        $mailText = $this->mailText();
        $lines = $mailText !== '' ? [(string) __('Sehr geehrte Damen und Herren,'), '', $mailText] : [
            (string) __('Sehr geehrte Damen und Herren,'),
            '',
            $this->level <= 1
                ? (string) __('zur Rechnung :number vom :date über :total :currency konnten wir bislang keinen Zahlungseingang feststellen. Sicher handelt es sich um ein Versehen — bitte gleichen Sie den offenen Betrag aus.', [
                    'number' => $this->invoice->number,
                    'date' => optional($this->invoice->issued_on)->isoFormat('L') ?? '—',
                    'total' => DocumentNumber::decimal(($this->invoice->total?->toFloat() ?? 0.0), 2),
                    'currency' => $this->invoice->currency->value,
                ])
                : (string) __('trotz vorheriger Erinnerung ist die Rechnung :number vom :date über :total :currency weiterhin offen (Mahnstufe :level). Bitte begleichen Sie den Betrag umgehend.', [
                    'number' => $this->invoice->number,
                    'date' => optional($this->invoice->issued_on)->isoFormat('L') ?? '—',
                    'total' => DocumentNumber::decimal(($this->invoice->total?->toFloat() ?? 0.0), 2),
                    'currency' => $this->invoice->currency->value,
                    'level' => $this->level,
                ]),
            '',
            (string) __('Fällig war die Rechnung am :date.', ['date' => optional($this->invoice->due_on)->isoFormat('L') ?? '—']),
        ];
        // Verzugszins-Ausweis (MVP-691): nur Text — gebucht wird nichts.
        if ($this->interest !== null) {
            $lines[] = '';
            $lines[] = $this->interestLine();
        }
        if ($this->note !== null && trim($this->note) !== '') {
            $lines[] = '';
            $lines[] = trim($this->note);
        }
        $lines[] = '';
        $lines[] = (string) __('Sollte sich diese Nachricht mit Ihrer Zahlung überschnitten haben, betrachten Sie sie bitte als gegenstandslos.');
        $text = implode("\n", $lines);

        return new Content(
            view: 'mail.invoice',
            text: 'mail.invoice-text',
            with: [
                'invoice' => $this->invoice,
                'html' => nl2br(e($text)),
                'text' => $text,
            ],
        );
    }

    /** Eigene Mahn-Vorlage der Organisation (MVP-997); ohne sie bleibt der übersetzte Standardtext. */
    private function template(): ?InvoiceMailTemplate {
        $template = InvoiceMailTemplate::defaultFor($this->invoice->organization_id, RenderDocumentKind::Dunning);

        return $template->exists ? $template : null;
    }

    /** @return array<string, string> */
    private function templateVariables(): array {
        $dunning = app(DunningService::class);

        return [
            ...InvoiceMailTemplate::variablesFor($this->invoice, trim($this->mailText() . "\n\n" . $this->note)),
            'dunning_label' => $this->level <= 1 ? (string) __('Zahlungserinnerung') : (string) __(':level. Mahnung', ['level' => $this->level]),
            'level' => (string) $this->level,
            'open_amount' => $dunning->openAmount($this->invoice)->format(withSymbol: false),
            'claim_total' => $dunning->claimTotal($this->invoice, $this->fee, $this->interest)->format(withSymbol: false),
            'pay_until' => $this->payUntil?->format('d.m.Y') ?? '',
            'interest_text' => $this->interest === null ? '' : $this->interestLine(),
        ];
    }

    /** Mailbaustein mit den Werten, die erst der Versand kennt (Zahlungslink). */
    private function mailText(): string {
        $text = $this->texts['mail'] ?? '';

        return TextPlaceholders::isIn($text) ? trim(TextPlaceholders::fill($text, InvoiceMailTemplate::variablesFor($this->invoice))) : $text;
    }

    private function interestLine(): string {
        return (string) __('finance.dunning.mail_interest', [
            'amount' => DocumentNumber::decimal((float) ($this->interest['amount'] ?? 0.0), 2),
            'currency' => $this->invoice->currency->value,
            'rate' => DocumentNumber::decimal((float) ($this->interest['rate'] ?? 0.0), 2),
            'days' => $this->interest['days'] ?? 0,
        ]);
    }

    /** @return array<int, Attachment> */
    public function attachments(): array {
        $this->invoice->loadMissing(['items', 'customer', 'project', 'parent']);
        // MVP-650: das Mahnschreiben ist der Hauptanhang, die Original-Rechnung
        // liegt als Nachweis bei.
        $letter = app(DunningPdfRenderer::class)->output($this->invoice, $this->level, $this->note, $this->fee, $this->payUntil, $this->interest, $this->texts);
        $invoicePdf = app(InvoicePdfRenderer::class)->output($this->invoice);
        $letterName = $this->level <= 1
            ? sprintf('zahlungserinnerung-%s.pdf', $this->invoice->number)
            : sprintf('mahnung-%s-stufe%d.pdf', $this->invoice->number, $this->level);

        return [
            Attachment::fromData(static fn(): string => $letter, $letterName)->withMime('application/pdf'),
            Attachment::fromData(static fn(): string => $invoicePdf, sprintf('rechnung-%s.pdf', $this->invoice->number))
                ->withMime('application/pdf'),
        ];
    }
}
