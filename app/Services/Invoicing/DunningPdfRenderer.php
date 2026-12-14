<?php
/*
 * Created on   : Tue Aug 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DunningPdfRenderer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Enums\DocumentDesign\RenderDocumentKind;
use App\Models\Invoicing\Invoice;
use App\Services\DocumentDesign\{DocumentDesignRenderer, IssuerIdentity};
use App\Services\UI\BrandingService;
use Carbon\CarbonInterface;

/**
 * Mahnschreiben zu einer überfälligen Rechnung als eigenes PDF (MVP-650,
 * Issue #83): Stufe 1 = Zahlungserinnerung, Stufen 2–3 = Mahnung. Das
 * Schreiben listet die offene Forderung (Beleg, Belegdatum, Fälligkeit,
 * offener Betrag), optional Mahngebühr und Zahlungsziel — es bleibt ein
 * Anschreiben, KEIN neuer Beleg (kein Nummernkreis, „Mahnstatus ist
 * Lifecycle"). Kein Render-Snapshot: gerendert wird beim Versand, das
 * versandte PDF liegt als Mail-Anhang vor. Deshalb adressiert es den Kunden
 * mit seiner heutigen Anschrift, nicht mit dem Empfänger der Rechnung.
 */
class DunningPdfRenderer {
    public function __construct(private readonly DocumentDesignRenderer $design) {}

    /**
     * PDF-Bytes des Mahnschreibens (A4).
     *
     * @param array{rate: float, days: int, amount: float}|null $interest Verzugszins-Ausweis (MVP-691)
     * @param array<string, string> $texts Einleitung und Schluss aus Textbausteinen statt der festen Sätze (MVP-2010)
     */
    public function output(Invoice $invoice, int $level, ?string $note = null, ?float $fee = null, ?CarbonInterface $payUntil = null, ?array $interest = null, array $texts = []): string {
        $invoice->loadMissing(['customer', 'organization']);

        // Belegsprache je Kunde (Feature 034, MVP-721): nur Darstellung.
        return \App\Support\DocumentLocale::within($invoice->customer, $invoice->organization, fn (): string => $this->design->renderPdf(
            RenderDocumentKind::Dunning,
            'invoices.dunning-pdf',
            $this->viewData($invoice, $level, $note, $fee, $payUntil, $interest, $texts),
            $invoice->organization,
            payload: $this->designPayload($invoice),
        ));
    }

    /**
     * @param array{rate: float, days: int, amount: float}|null $interest
     * @param array<string, string> $texts
     * @return array<string, mixed>
     */
    public function viewData(Invoice $invoice, int $level, ?string $note = null, ?float $fee = null, ?CarbonInterface $payUntil = null, ?array $interest = null, array $texts = []): array {
        $invoice->loadMissing(['customer', 'organization']);
        $organization = $invoice->organization;
        $fee = $fee !== null && $fee > 0 ? round($fee, 2) : null;
        $dunning = app(DunningService::class);
        $claimTotal = $dunning->claimTotal($invoice, $fee, $interest)->toFloat();
        $legal = app(BrandingService::class)->legalFor($organization);

        return [
            'invoice' => $invoice,
            'level' => $level,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'fee' => $fee,
            'payUntil' => $payUntil,
            'interest' => $interest,
            'introText' => $texts['intro'] ?? null,
            'closingText' => $texts['closing'] ?? null,
            'paid' => $dunning->paidAmount($invoice)->toFloat(),
            'outstanding' => $dunning->openAmount($invoice)->toFloat(),
            'claimTotal' => $claimTotal,
            'girocode' => app(GirocodeService::class)->dataUri($invoice, $legal, $claimTotal),
            'orgLegal' => $legal,
            'design' => $this->design->context($this->designPayload($invoice)),
            'issuer' => IssuerIdentity::for($organization),
        ];
    }

    /** @return array<string, mixed>|null */
    private function designPayload(Invoice $invoice): ?array {
        return $invoice->organization === null
            ? null
            : $this->design->payloadFor($invoice->organization, RenderDocumentKind::Dunning, (int) $invoice->customer_id);
    }
}
