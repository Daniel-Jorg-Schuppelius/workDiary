<?php
/*
 * Created on   : Sat Jul 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EasybillTarget.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Easybill\Services;

use App\Enums\Finance\{TransferChannel, TransferTarget};
use App\Models\Customer\Customer;
use App\Models\Finance\BillingTransfer;
use App\Models\Integration\ExternalReference;
use App\Plugins\Easybill\Api\{EasybillClient, EasybillClientFactory};
use App\Plugins\Easybill\{EasybillConfig, EasybillPlugin};
use App\Services\Finance\BillingPositionBuilder;
use App\Services\Finance\Targets\Concerns\{LoadsBillingSources, ProjectsContactReference, ReconcilesByMarker};
use App\Services\Finance\Targets\{FacturationTarget, MapsTaxCases, TargetResult, TransferTaxCases};
use App\Services\Invoicing\Dto\OutgoingTaxCase;
use App\Support\Tz;
use GuzzleHttp\Exception\ConnectException;
use RuntimeException;

/**
 * Übergibt einen bestätigten BillingTransfer als easybill-RECHNUNGSENTWURF
 * (MVP-431): POST /documents mit type INVOICE — easybill behält die
 * Rechnungshoheit (Nummer, Fertigstellung); `/documents/{id}/done` wird nie
 * aufgerufen.
 *
 * - Preise der easybill-Positionen sind CENTS (150 = 1,50 €) — Umrechnung
 *   hier, Steuersatz je Position über `vat_percent`.
 * - Kunden-Projektion in drei Stufen (Muster Lexoffice/sevDesk): bestehende
 *   ExternalReference → easybill-Filter über die Kundennummer → Kunde anlegen.
 * - Idempotenz nach orgaMAX-/sevDesk-Muster: (1) ExternalReference je
 *   Transfer, (2) Reconciliation-Scan über das easybill-Feld `external_id`
 *   (= Quellmarker `workdiary:<payload_hash>`) im document_date-Fenster der
 *   letzten Tage — GET /documents kennt keinen external_id-Filter. Ein
 *   Timeout nach dem Senden löst KEINE blinde Wiederholung aus.
 * - `vat_option` aus dem Steuerfall der Übergabe ({@see EasybillVatOption},
 *   MVP-1712), steuerfreie Fälle mit 0 % je Position.
 */
class EasybillTarget implements FacturationTarget, MapsTaxCases {
    use LoadsBillingSources;
    use ProjectsContactReference;
    use ReconcilesByMarker;

    public const string EXT_TYPE_INVOICE = 'easybill_invoice';

    public const string EXT_TYPE_CUSTOMER = 'contact';

    public const string MARKER_PREFIX = 'workdiary:';

    public function __construct(
        private readonly BillingPositionBuilder $positionBuilder,
        private readonly EasybillClientFactory $clients,
    ) {}

    public function supports(TransferTarget $target): bool {
        return $target === TransferTarget::Easybill;
    }

    public function taxCaseBlocker(int $organizationId, OutgoingTaxCase $case): ?string {
        return EasybillVatOption::blocker($case);
    }

    public function transfer(BillingTransfer $transfer): TargetResult {
        $config = EasybillConfig::resolve((int) $transfer->organization_id);
        if (! $this->clients->isConfigured((int) $transfer->organization_id)) {
            throw new RuntimeException((string) __('easybill::finance.error.easybill_not_configured'));
        }

        // (1) Bereits übergeben? (harte Idempotenz je Transfer)
        $existing = $this->existingReference($transfer, EasybillPlugin::ID, self::EXT_TYPE_INVOICE);
        if ($existing !== null) {
            return new TargetResult(externalReference: $existing);
        }

        $client = $this->clients->for((int) $transfer->organization_id);
        $marker = self::MARKER_PREFIX . $transfer->payload_hash;

        // (2) Reconciliation: hat ein früherer, unklarer Lauf den Beleg
        // bereits erzeugt? external_id-Scan statt blinder Wiederholung.
        $adopted = $this->findByMarker($client, $marker);
        if ($adopted !== null) {
            return new TargetResult(externalReference: $this->storeReference($transfer, $adopted, $marker, adopted: true));
        }

        $transfer->loadMissing(['items', 'customer']);
        // Vor dem Kunden-Push: ein Fall ohne easybill-Steueroption bricht hier ab.
        $taxCase = app(TransferTaxCases::class)->single($transfer);
        $vatOption = EasybillVatOption::for($taxCase);
        $customerReference = $this->resolveCustomerReference($transfer);

        $vatRate = (float) $config['default_vat_rate'];
        $positions = $this->positions($transfer, $vatRate, $taxCase->zeroRated() ? 0.0 : null);
        if ($positions === []) {
            throw new RuntimeException((string) __('finance.error.no_sources'));
        }

        // Rechnungstexte des Nachweises (MVP-491), sonst der Standardtext.
        $intro = filled($transfer->intro_text)
            ? (string) $transfer->intro_text
            : (string) __('easybill::finance.easybill.introduction', [
                'channel' => $transfer->channel->label(),
                'from' => $transfer->period_from?->format('d.m.Y') ?? '—',
                'to' => $transfer->period_to?->format('d.m.Y') ?? '—',
            ]);

        $document = [
            'type' => 'INVOICE',
            'customer_id' => (int) $customerReference->external_id,
            'currency' => $transfer->customer->currency->value,
            'document_date' => Tz::today($transfer->organization)->toDateString(),
            'text_prefix' => $intro,
            'text' => filled($transfer->closing_text) ? (string) $transfer->closing_text : '',
            // Quellmarker: easybill-Feld external_id trägt die Idempotenz-
            // Kennung — Grundlage der Reconciliation (erscheint nicht auf dem Beleg).
            'external_id' => $marker,
            'items' => $positions,
        ];
        if ($vatOption !== null) {
            $document['vat_option'] = $vatOption;
        }

        // E-Rechnungs-Format des Belegs (bestimmt auch den Rückabruf über
        // /documents/{id}/download): xrechnung3_0_xml bzw. zugferd2_5_en16931.
        $format = (string) ($config['einvoice_format'] ?? '');
        if ($format !== '') {
            $document['file_format_config'] = [['type' => $format]];
        }

        try {
            $created = $client->createDocument($document);
        } catch (ConnectException) {
            // Timeout/Netzabriss NACH dem Senden: Ausgang unklar — kein
            // blindes Retry; der nächste Lauf reconciled über external_id.
            throw new RuntimeException((string) __('easybill::finance.error.easybill_outcome_unclear'));
        }

        $externalId = (string) ($created['id'] ?? '');
        if ($externalId === '') {
            throw new RuntimeException('easybill POST /documents returned no id.');
        }

        return new TargetResult(externalReference: $this->storeReference($transfer, $created, $marker, adopted: false));
    }

    // ── Reconciliation ──────────────────────────────────────────────────

    /**
     * Rechnungen der letzten Tage nach dem Quellmarker im external_id-Feld
     * durchsuchen (begrenztes document_date-Fenster).
     *
     * @return array<string, mixed>|null
     */
    private function findByMarker(EasybillClient $client, string $marker): ?array {
        $pageSize = max(1, (int) config('plugins.easybill.page_size', 100));
        $days = max(1, (int) config('plugins.easybill.reconcile_scan_days', 7));
        $from = Tz::today()->subDays($days)->toDateString();
        $to = Tz::today()->toDateString();

        for ($page = 1; $page <= 10; $page++) {
            $rows = $client->invoicesByDateRange($from, $to, $page, $pageSize);
            foreach ($rows as $row) {
                if (is_array($row) && (string) ($row['external_id'] ?? '') === $marker && ! empty($row['id'] ?? null)) {
                    return ['id' => (string) $row['id']] + $row;
                }
            }
            if (count($rows) < $pageSize) {
                break;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $document */
    private function storeReference(BillingTransfer $transfer, array $document, string $marker, bool $adopted): ExternalReference {
        // Nachweis über den gemeinsamen Baustein (Vollaudit 2026-07, M41).
        return $this->storeMarkerReference($transfer, EasybillPlugin::ID, self::EXT_TYPE_INVOICE, 'easybill', 'document', $document, $marker, $adopted);
    }

    // ── Kunden-Projektion ───────────────────────────────────────────────

    /**
     * Kontaktauflösung: bestehende ExternalReference, sonst Kontakt-Push des
     * Plugins — der sucht über die Kundennummer, verknüpft nur denselben
     * Kontakt und übernimmt eine von easybill vergebene Nummer (MVP-1133).
     * Die Referenz wird gespeichert, damit Folge-Übergaben idempotent auflösen.
     */
    private function resolveCustomerReference(BillingTransfer $transfer): ExternalReference {
        /** @var Customer $customer */
        $customer = $transfer->customer;

        return $this->projectContact(
            $customer,
            (int) $transfer->organization_id,
            EasybillPlugin::ID,
            self::EXT_TYPE_CUSTOMER,
            fn(): string => app(EasybillPlugin::class)->pushContact($customer),
            (string) __('easybill::finance.error.easybill_outcome_unclear'),
        );
    }

    // ── Positionen ──────────────────────────────────────────────────────

    /**
     * Eine Position je eingefrorener {@see \App\Models\Finance\BillingTransferPosition}
     * (MVP-487). easybill kennt keinen Artikelkatalog in workDiary — Bezeichnung,
     * Einheit, Text und Preis kommen daher aus der Position.
     *
     * @param  float|null  $fixedRate  Satz aller Positionen (0 % bei steuerfreien Fällen), sonst der der Position
     * @return list<array<string, mixed>>
     */
    private function positions(BillingTransfer $transfer, float $vatRate, ?float $fixedRate = null): array {
        // Vollständigkeits-Guard der Quellen bleibt (M41).
        $transfer->channel === TransferChannel::Time
            ? $this->loadTimeEntries($transfer)
            : $this->loadMaterialUsages($transfer);

        $positions = [];

        foreach ($this->positionBuilder->positionsFor($transfer) as $position) {
            if ($position->quantityFloat() <= 0) {
                continue;
            }

            $description = trim($position->name . "\n" . (string) $position->description);

            $positions[] = [
                'type' => 'POSITION',
                'description' => $description,
                'quantity' => round($position->quantityFloat(), 2),
                // easybill-Vertrag: Preise in Cents (150 = 1,50 €).
                'single_price_net' => round($position->unitPriceFloat() * 100, 2),
                'vat_percent' => $fixedRate ?? ($position->vat_rate !== null ? (float) $position->vat_rate : $vatRate),
                'unit' => (string) ($position->unit_name ?: __('easybill::finance.easybill.unit_hour')),
            ];
        }

        return $positions;
    }
}
