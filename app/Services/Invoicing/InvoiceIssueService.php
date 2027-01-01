<?php
/*
 * Created on   : Sun Aug 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoiceIssueService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Invoicing;

use App\Enums\Invoicing\{InvoiceStatus, TaxCaseAlignment};
use App\Models\Invoicing\{Invoice, InvoiceItem, OnlinePayment};
use App\Models\Platform\Organization;
use App\Services\Integration\LifecycleWebhookPublisher;
use App\Services\Invoicing\EInvoice\EInvoiceValidationService;
use App\Services\Numbering\{DocumentIssuers, NumberAuthority, NumberSequenceService};
use App\Support\{ErrorText, Tz};
use CommonToolkit\ValueObjects\Percentage;
use ERechnungToolkit\Enums\TaxCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Einzige Schreibstelle für den Übergang draft → issued (Vollscan 2026-08-23,
 * B1): Vorher existierte die Ausstellung dreifach — Controller (mit
 * Pro-forma-Guard, Freigabepflicht, Partei-Snapshot, Fälligkeit und
 * tax_context-Freeze), Invoice::markSent() (ohne tax_context und ohne
 * Freigabepflicht) und der Lexoffice-Push (setzte nur den Status). Eine per
 * Mail oder Lexoffice ausgestellte Rechnung hatte damit keinen eingefrorenen
 * Steuerkontext (MVP-243) und umging invoicing.require_approval.
 */
final class InvoiceIssueService {
    public function __construct(
        private readonly TaxResolver $taxResolver,
        private readonly EInvoiceValidationService $eInvoiceValidation,
        private readonly LifecycleWebhookPublisher $lifecycleWebhooks,
    ) {}

    /** Würde dieser Beleg beim Ausstellen den Rechnungsstatus bekommen? Auch die Korrekturrechnung: Versendet ist sie ausgestellt. */
    public function wouldIssue(Invoice $invoice): bool {
        return $invoice->status === InvoiceStatus::Draft && ! $invoice->isProforma();
    }

    /**
     * Prüfling der E-Rechnungs-Validierung vor dem Ausstellen: der Beleg, wie er
     * ausgestellt aussähe, nur im Speicher. Der Preflight verlangt den Status
     * „gestellt“; am Entwurf selbst scheiterte jede Prüfung (MVP-1730).
     */
    public function issuedProbe(Invoice $invoice): Invoice {
        $probe = clone $invoice;
        if ($this->wouldIssue($invoice)) {
            $probe->status = InvoiceStatus::Issued;
            $today = Carbon::instance(Tz::today($invoice->organization));
            $probe->issued_on ??= $today;
            $probe->due_on ??= $today->copy()->addDays($probe->effectivePaymentTermsDays());
        }

        return $probe;
    }

    /**
     * Fachliche Voraussetzungen der Ausstellung: keine Pro-forma, Freigabe
     * (MVP-163, Opt-in), E-Rechnungs-Validierung (MVP-164, Opt-in). Eine
     * Entwurfsnummer stellt nur die Übertragung an das vergebende Programm aus
     * (`$numberFromProgram`, MVP-1153).
     *
     * @throws InvoiceIssueException
     */
    public function assertIssuable(Invoice $invoice, bool $numberFromProgram = false): void {
        if ($invoice->isProforma()) {
            throw new InvoiceIssueException(InvoiceIssueException::REASON_PROFORMA, (string) __('Eine Pro-forma-Rechnung wird nicht gestellt — wandeln Sie sie in eine echte Rechnung um.'));
        }
        // Eine Entwurfsnummer ersetzt das vergebende Programm beim Ausstellen (MVP-1166) — kann es den Beleg nicht übernehmen, bleibt er Entwurf.
        $program = $this->issuingProgram($invoice);
        if (! $numberFromProgram && $program !== null && NumberSequenceService::isDraft($invoice->number)
            && ! app(DocumentIssuers::class)->canIssue((int) $invoice->organization_id, $invoice->numberScope())) {
            throw new InvoiceIssueException(InvoiceIssueException::REASON_DRAFT_NUMBER, (string) __('numbering.issue.draft_number', ['program' => $program]));
        }
        // Der Stornobeleg spiegelt eine ausgestellte, schon stornierte Rechnung: Inhalt, Freigabe und E-Rechnungs-Prüfung halten ihn nicht auf.
        if ($invoice->type === Invoice::TYPE_CANCELLATION) {
            return;
        }
        // Feature 160 (MVP-856): ein leerer Entwurf verlässt das Haus auf keinem Weg.
        // Titel und Text allein machen keinen Beleg (MVP-1054).
        if ($invoice->items()->where('line_kind', \App\Enums\Billing\DocumentLineKind::Item->value)->doesntExist()) {
            throw new InvoiceIssueException(InvoiceIssueException::REASON_EMPTY, (string) __('invoicing.free.error.empty'));
        }

        $invoicingSettings = (array) data_get($invoice->organization?->settings, 'invoicing', []);
        if ((string) ($invoicingSettings['require_approval'] ?? '0') === '1' && $invoice->approved_at === null) {
            throw new InvoiceIssueException(InvoiceIssueException::REASON_APPROVAL_MISSING, (string) __('Die Rechnung braucht vor der Ausstellung eine Freigabe.'));
        }

        $einvoiceSettings = (array) data_get($invoice->organization?->settings, 'einvoice', []);
        if ((string) ($einvoiceSettings['enforce_validation'] ?? '0') === '1') {
            $report = $this->eInvoiceValidation->validate($this->issuedProbe($invoice));
            if (! $report['valid'] || $report['preflight_errors'] !== []) {
                throw new InvoiceIssueException(InvoiceIssueException::REASON_EINVOICE_INVALID, (string) __('Die Rechnung besteht die E-Rechnungs-Validierung nicht — Ausstellung abgebrochen.'));
            }
        }
    }

    /**
     * Übergang draft → issued: Partei-/Layout-Snapshot (MVP-162), Fälligkeit,
     * eingefrorener Steuerkontext (MVP-243). Idempotent — ein bereits
     * ausgestellter Beleg bleibt unangetastet. Zusätzliche Spalten (z. B. die
     * von Lexoffice vergebene Nummer) werden mit demselben Save geschrieben,
     * bevor der Unveränderlichkeits-Guard greift.
     *
     * @param  array<string, mixed>  $extra
     */
    public function issue(Invoice $invoice, array $extra = []): Invoice {
        // Sperre nehmen, unter der Sperre neu prüfen (Sicherheitsaudit 2026-10-21, li-1): ein zweiter Aufruf
        // wartet und sieht den geschriebenen Stand. Bewusst keine DB-Transaktion — vergibt ein Programm die
        // Nummer, muss die Verknüpfung zum dort angelegten Beleg einen Fehlschlag überleben.
        return Cache::lock('document-issue:' . $invoice->getMorphClass() . ':' . $invoice->getKey(), 120)
            ->block(30, function () use ($invoice, $extra): Invoice {
                $invoice->refresh();

                return $this->issueLocked($invoice, $extra);
            });
    }

    /** @param  array<string, mixed>  $extra */
    private function issueLocked(Invoice $invoice, array $extra = []): Invoice {
        if ($invoice->status !== InvoiceStatus::Draft) {
            return $invoice;
        }

        $invoice->loadMissing(['items', 'customer', 'organization']);
        // Ein Stornobeleg geht an den Empfänger und mit dem Inhalt der Rechnung, die er aufhebt.
        $mirrorsIssued = $invoice->type === Invoice::TYPE_CANCELLATION;
        if (! $mirrorsIssued && $invoice->customer->is_collective) {
            throw new InvoiceIssueException(InvoiceIssueException::REASON_COLLECTIVE_CUSTOMER, (string) __('An den Sammelkunden lässt sich keine Rechnung stellen. Bitte einen Kunden mit Anschrift wählen.'));
        }
        // Hat sich der Steuerfall seit der letzten Bearbeitung geändert, geht der angepasste Entwurf erst nach Prüfung hinaus.
        $alignment = $this->alignTaxCase($invoice);
        if ($alignment === TaxCaseAlignment::Mixed) {
            throw new InvoiceIssueException(InvoiceIssueException::REASON_PLACE_OF_SUPPLY_MIXED, (string) __('invoicing.tax_case.place_of_supply_mixed'));
        }
        if ($alignment->changed()) {
            $invoice->recalculate();
            $invoice->save();

            throw new InvoiceIssueException(InvoiceIssueException::REASON_TAX_CASE_CHANGED, $alignment === TaxCaseAlignment::LineRates
                ? (string) __('invoicing.tax_case.line_rates_on_issue')
                : (string) __('invoicing.tax_case.changed_on_issue') . ($alignment === TaxCaseAlignment::NoteKept ? ' ' . __('invoicing.tax_case.note_kept') : ''));
        }
        if (! $mirrorsIssued && $invoice->pricedItems()->isEmpty()) {
            throw new InvoiceIssueException(InvoiceIssueException::REASON_EMPTY, (string) __('invoicing.free.error.empty'));
        }
        // Prozent-Einbehalte folgen bis zur Ausstellung der Summe, danach stehen sie fest.
        $retentions = app(RetentionService::class);
        $retentions->rebase($invoice);
        $retained = $retentions->openAmountOf($invoice);
        if ($retained > 0.0 && $retained > round($invoice->total?->toFloat() ?? 0.0, 2)) {
            throw new InvoiceIssueException(InvoiceIssueException::REASON_RETENTION_EXCEEDS, (string) __('invoicing.retention.exceeds_on_issue'));
        }
        $organization = $invoice->organization;
        $today = Carbon::instance(Tz::today($organization));
        $resolvedOn = $invoice->serviceDateTo() ?? $today;
        $taxResolution = $organization !== null ? $this->taxResolver->casesToFreeze($invoice, $resolvedOn)[0] : null;

        $fromFile = $invoice->number_source === 'file_import';

        // Entwurfsnummer: Das vergebende Programm übernimmt den Beleg und liefert seine Nummer, sonst zieht workDiary sie (MVP-1166).
        if (! array_key_exists('number', $extra) && NumberSequenceService::isDraft($invoice->number)) {
            try {
                $extra['number'] = app(DocumentIssuers::class)->numberOnIssue($invoice, $invoice->numberScope());
            } catch (\RuntimeException $e) {
                throw new InvoiceIssueException(InvoiceIssueException::REASON_PROGRAM, (string) __('numbering.issue.transfer_failed', ['program' => (string) $this->issuingProgram($invoice), 'error' => ErrorText::for($e)]), previous: $e);
            }
        }

        $invoice->freezeParties();
        // Festgeschrieben, damit Fälligkeit und E-Rechnung dasselbe Ziel nennen (MVP-996).
        $paymentTermsDays = $invoice->effectivePaymentTermsDays();
        $invoice->fill($extra + [
            'status' => InvoiceStatus::Issued,
            'payment_terms_days' => $paymentTermsDays,
            // § 35a-Ausweis festschreiben: Organisationsregel und Kundenart dürfen den Nachdruck nicht ändern (MVP-1624).
            'is_labour_cost_disclosed' => $invoice->is_labour_cost_disclosed ?? $invoice->disclosesLabourCosts(),
            'issued_on' => $fromFile && $invoice->issued_on !== null ? $invoice->issued_on : ($invoice->issued_on ?? $today),
            'due_on' => $fromFile && $invoice->due_on !== null
                ? $invoice->due_on
                : ($invoice->due_on ?? $today->copy()->addDays($paymentTermsDays)),
            'tax_context' => [
                'resolved_on' => $resolvedOn->toDateString(),
                'rate' => $invoice->tax_rate?->getNumericValue() ?? '',
                'is_reverse_charge' => (bool) $invoice->is_reverse_charge,
                'breakdown' => $invoice->tax_breakdown,
                'category' => $taxResolution['category'] ?? null,
                'rule' => $taxResolution['rule'] ?? null,
                'item_categories' => $invoice->items->pluck('tax_category', 'id')->all(),
            ],
        ]);
        // Nach Nummer, Datum und Fälligkeit: Der eingefrorene Wortlaut nennt die Werte der Ausstellung (MVP-2009).
        $invoice->text_snapshot = $invoice->textSnapshot();
        $invoice->save();

        // Rechnungsbegründende Unterlagen (Feature 196): mit der endgültigen Nummer erzeugen und einfrieren.
        app(\App\Services\Invoicing\EInvoice\SupportingDocumentService::class)->prepareForIssue($invoice, auth()->user() instanceof \App\Models\Platform\User ? auth()->user() : null);

        // Feature 160 (MVP-858): reservierte Fertigungsauslieferungen gelten als abgerechnet.
        app(DeliveryInvoicingService::class)->markInvoiced($invoice);

        // Eine dem Entwurf zugeordnete Vorauszahlung (MVP-1515) deckt die Rechnung ab der Ausstellung.
        if (OnlinePayment::settledSumFor($invoice) > 0) {
            app(InvoiceSettlement::class)->sync($invoice, $today);
        }

        // Lifecycle-Webhook (MVP-718): invoice.issued an der Service-Schreibstelle.
        $this->lifecycleWebhooks->invoiceIssued($invoice);

        \App\Events\Invoicing\InvoiceIssued::dispatch((int) $invoice->organization_id, (int) $invoice->id);

        return $invoice;
    }

    /**
     * Steuerfall des Entwurfs nach den aktuellen Kunden- und Organisationsdaten
     * (MVP-1623): Weicht er ab, kommen Reverse Charge und Kopfsatz wie bei
     * generierten Rechnungen aus dem {@see TaxResolver} — etwa wenn der Kunde
     * nach der Anlage zum Leistungsempfänger nach § 13b wurde, eine USt-IdNr.
     * bekam oder ins Drittland zog. Positionen ohne eigene Steuerkategorie
     * folgen dem Fall ({@see linesAgainstCase()}, MVP-1718) und werden
     * gespeichert.
     * Bleiben Reverse Charge und 0 % gleich, kann trotzdem ein anderer Fall
     * gelten (§ 13b im Inland statt EU, anderer Leistungsort): Dann folgt der
     * unverändert stehende automatische Hinweis dem Fall (MVP-1852).
     * Setzt am Kopf nur die Felder; Summen rechnet und speichert der Aufrufer.
     * Gutschriften, Stornos und importierte Belege tragen den Fall ihres
     * Originals bzw. ihrer Datei.
     */
    public function alignTaxCase(Invoice $invoice): TaxCaseAlignment {
        if ($invoice->status !== InvoiceStatus::Draft || ! $invoice->derivesTaxCase()) {
            return TaxCaseAlignment::Unchanged;
        }
        $organization = $invoice->organization;
        if ($organization === null) {
            return TaxCaseAlignment::Unchanged;
        }

        // Leistungsort je Position (MVP-1688): Ergeben die Positionen verschiedene Fälle, bleibt der Entwurf, wie er ist.
        $cases = $this->taxResolver->casesForInvoice($invoice);
        if (count($cases) > 1) {
            return TaxCaseAlignment::Mixed;
        }
        $tax = $cases[0];
        $rate = Percentage::of((string) $tax['rate'], 2);
        // Der Fall zählt, nicht der Satz: Reverse Charge oder steuerfrei gegen steuerpflichtig. Ein anderer Regelsatz bleibt Sache des Entwurfs.
        $caseChanged = (bool) $invoice->is_reverse_charge !== $tax['reverse_charge'] || $rate->isZero() !== ($invoice->tax_rate?->isZero() ?? true);
        $lines = $this->linesAgainstCase($invoice, $tax['category'], $rate, $caseChanged);
        if (! $caseChanged) {
            // Zwei Fälle ohne Steuer mit gleichem Merkmal unterscheiden sich nur im Pflichthinweis (MVP-1852).
            $note = trim((string) $tax['note']);
            $foreignNote = ($tax['reverse_charge'] || $rate->isZero())
                && app(TaxExemptionNotes::class)->foreign($organization, (string) $invoice->notes, $note) !== [];
            if ($foreignNote) {
                $this->alignTaxNote($invoice, $organization, $note, true);
            }
            $lineRates = $lines === [] ? TaxCaseAlignment::Unchanged : $this->alignLineRates($invoice, $lines, $rate);

            return $foreignNote && $lineRates === TaxCaseAlignment::Unchanged ? TaxCaseAlignment::Aligned : $lineRates;
        }
        // Reverse Charge und 0 % tragen einen Pflichthinweis (§ 14a UStG, Steuerbefreiung, § 19); der Regelsatz keinen.
        $hadTaxNote = (bool) $invoice->is_reverse_charge || ($invoice->tax_rate?->isZero() ?? true);
        $invoice->is_reverse_charge = $tax['reverse_charge'];
        $invoice->tax_rate = $rate;
        foreach ($lines as $item) {
            $item->tax_rate = $rate;
            $item->save();
        }

        return $this->alignTaxNote($invoice, $organization, trim((string) $tax['note']), $hadTaxNote);
    }

    /**
     * Positionen ohne eigene Steuerkategorie, deren Satz dem Steuerfall
     * widerspricht (MVP-1718) — etwa aus Abrechnungsplan oder Pro-forma
     * übernommen: über 0 % bei einem Fall ohne Steuer (AE, O, G, E …), nach
     * einem Wechsel in die Steuerpflicht 0 %. Ein anderer positiver Satz
     * (ermäßigt) bleibt Sache des Entwurfs; Positionen mit Kategorie und
     * Abschlagsanrechnungen behalten ihren Satz.
     *
     * @return list<InvoiceItem>
     */
    private function linesAgainstCase(Invoice $invoice, string $category, Percentage $rate, bool $caseChanged): array {
        $taxable = TaxCategory::tryFrom($category)?->isTaxable() ?? $rate->isPositive();
        if ($taxable && ! $caseChanged) {
            return [];
        }

        return array_values($invoice->pricedItems()->filter(static fn (InvoiceItem $item): bool => trim((string) $item->tax_category) === ''
            && $item->settled_invoice_id === null && $item->tax_rate !== null
            && ($taxable ? $item->tax_rate->isZero() : $item->tax_rate->isPositive()))->all());
    }

    /**
     * Fall unverändert, nur Positionssätze folgen ihm. Ändert das die Summen
     * nicht (Reverse Charge rechnet ohne Positionssteuer), hebt es keine
     * Freigabe auf und hält das Ausstellen nicht an; der Aufriss ist neu
     * gerechnet.
     *
     * @param  list<InvoiceItem>  $lines
     */
    private function alignLineRates(Invoice $invoice, array $lines, Percentage $rate): TaxCaseAlignment {
        $before = $invoice->documentTotals()['total'];
        foreach ($lines as $item) {
            $item->tax_rate = $rate;
        }
        $invoice->recalculate();
        $quiet = $invoice->total !== null && $invoice->total->equals($before);
        foreach ($lines as $item) {
            if ($quiet) {
                $item->saveQuietly();
            } else {
                $item->save();
            }
        }

        return $quiet ? TaxCaseAlignment::Unchanged : TaxCaseAlignment::LineRates;
    }

    /**
     * Hinweistext des neuen Steuerfalls: Ein unverändert stehender automatischer
     * Text des alten Falls wird ersetzt bzw. entfällt. Fehlt er, obwohl der alte
     * Fall einen trug, hat ihn jemand geändert — dann bleibt der Text stehen.
     */
    private function alignTaxNote(Invoice $invoice, Organization $organization, string $note, bool $hadTaxNote): TaxCaseAlignment {
        $notes = (string) $invoice->notes;
        $stale = app(TaxExemptionNotes::class)->foreign($organization, $notes, $note);
        // Steht der Hinweis nur als Teil eines fremden Textes da, fehlt er.
        $hasNote = $note !== '' && str_contains(str_replace($stale, '', $notes), $note);

        if ($stale === []) {
            if ($hasNote) {
                return TaxCaseAlignment::Aligned;
            }
            if ($hadTaxNote && trim($notes) !== '') {
                return TaxCaseAlignment::NoteKept;
            }
            $notes = trim($notes . "\n" . $note);
        } else {
            foreach ($stale as $i => $automatic) {
                $notes = $i === 0 && ! $hasNote && $note !== ''
                    ? str_replace($automatic, $note, $notes)
                    : str_replace([$automatic . "\n", "\n" . $automatic, $automatic], '', $notes);
            }
        }
        $notes = trim((string) preg_replace("/\n{3,}/", "\n\n", $notes));
        $invoice->notes = $notes !== '' ? $notes : null;

        return TaxCaseAlignment::Aligned;
    }

    /** Programm, das die Nummer dieses Belegs vergibt; null = workDiary. */
    private function issuingProgram(Invoice $invoice): ?string {
        $authority = app(NumberAuthority::class);
        $source = $authority->sourceFor((int) $invoice->organization_id, $invoice->numberScope());

        return $source === NumberAuthority::SOURCE_LOCAL ? null : $authority->sourceLabel($source);
    }
}
