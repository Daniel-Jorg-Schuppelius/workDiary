<?php
/*
 * Created on   : Sat Jul 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SevDeskTarget.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SevDesk\Services;

use App\Enums\Finance\{TransferChannel, TransferTarget};
use App\Models\Customer\Customer;
use App\Models\Finance\BillingTransfer;
use App\Models\Integration\ExternalReference;
use App\Plugins\SevDesk\Api\{SevDeskClient, SevDeskClientFactory};
use App\Plugins\SevDesk\{SevDeskConfig, SevDeskPlugin};
use App\Services\Finance\BillingPositionBuilder;
use App\Services\Finance\Targets\Concerns\{LoadsBillingSources, ProjectsContactReference, ReconcilesByMarker};
use App\Services\Finance\Targets\{FacturationTarget, MapsTaxCases, TargetResult, TransferTaxCases};
use App\Services\Invoicing\Dto\OutgoingTaxCase;
use App\Support\Tz;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Übergibt einen bestätigten BillingTransfer als sevDesk-RECHNUNGSENTWURF
 * (MVP-125, Bauturbo A4): POST /Invoice/Factory/saveInvoice mit Status 100
 * (Entwurf) — sevDesk behält die Rechnungshoheit (Nummer, Festschreibung);
 * `enshrine` wird nie aufgerufen.
 *
 * - Buchhaltungs-Version je Mandant ({@see SevDeskClient::bookkeepingVersion()},
 *   gecacht): 2.0 verlangt `taxRule` am Beleg, 1.0 `taxType`/`taxRate`.
 * - Kontakt-Projektion in drei Stufen: bestehende ExternalReference →
 *   sevDesk-Suche über die Kundennummer → Kontakt anlegen (Projektion,
 *   Referenz wird gespeichert).
 * - Idempotenz nach orgaMAX-Muster: (1) ExternalReference je Transfer,
 *   (2) Reconciliation-Scan der jüngsten Rechnungen nach dem Quellmarker
 *   `workdiary:<payload_hash>` (customerInternalNote). Ein Timeout nach dem
 *   Schreiben löst KEINE blinde Wiederholung aus — der nächste Lauf adoptiert
 *   die gefundene Rechnung statt doppelt anzulegen.
 * - Steuerregel bzw. Steuertyp aus dem Steuerfall der Übergabe
 *   ({@see SevDeskTaxRule}, MVP-1712).
 */
class SevDeskTarget implements FacturationTarget, MapsTaxCases {
    use LoadsBillingSources;
    use ProjectsContactReference;
    use ReconcilesByMarker;

    public const string EXT_TYPE_INVOICE = 'sevdesk_invoice';

    public const string EXT_TYPE_CONTACT = 'contact';

    public const string MARKER_PREFIX = 'workdiary:';

    public function __construct(
        private readonly BillingPositionBuilder $positionBuilder,
        private readonly SevDeskClientFactory $clients,
    ) {}

    public function supports(TransferTarget $target): bool {
        return $target === TransferTarget::SevDesk;
    }

    /** Ohne Anfrage: Die zuletzt gelesene Buchhaltungs-Version, unbekannt Update 2.0 (seit Ende 2024 für alle Konten). */
    public function taxCaseBlocker(int $organizationId, OutgoingTaxCase $case): ?string {
        $version = Cache::get(SevDeskClient::versionCacheKey($organizationId));

        return SevDeskTaxRule::blocker($case, is_string($version) && $version !== '' ? $version : '2.0');
    }

    public function transfer(BillingTransfer $transfer): TargetResult {
        $config = SevDeskConfig::resolve($transfer->organization_id);
        if (! $this->clients->isConfigured((int) $transfer->organization_id)) {
            throw new RuntimeException((string) __('sevdesk::finance.error.sevdesk_not_configured'));
        }

        // (1) Bereits übergeben? (harte Idempotenz je Transfer)
        $existing = $this->existingReference($transfer, SevDeskPlugin::ID, self::EXT_TYPE_INVOICE);
        if ($existing !== null) {
            return new TargetResult(externalReference: $existing);
        }

        $client = $this->clients->for((int) $transfer->organization_id);
        $marker = self::MARKER_PREFIX . $transfer->payload_hash;

        // (2) Reconciliation: hat ein früherer, unklarer Lauf die Rechnung
        // bereits erzeugt? Marker-Scan statt blinder Wiederholung.
        $adopted = $this->findByMarker($client, $marker);
        if ($adopted !== null) {
            return new TargetResult(externalReference: $this->storeReference($transfer, $adopted, $marker, adopted: true));
        }

        $transfer->loadMissing(['items', 'customer']);
        // Vor dem Kontakt-Push: ein Fall ohne Steuerregel dieser Buchhaltungs-Version bricht hier ab.
        $vatRate = (float) $config['default_vat_rate'];
        $taxCase = app(TransferTaxCases::class)->single($transfer);
        $taxHeader = SevDeskTaxRule::header($taxCase, $client->bookkeepingVersion(), (int) $config['tax_rule_id'], $vatRate);
        $contactReference = $this->resolveContactReference($transfer);

        $positionRate = $taxCase->zeroRated() ? 0.0 : null;
        $positions = $transfer->channel === TransferChannel::Time
            ? $this->positions($transfer, $vatRate, (int) $config['unity_hour_id'], $positionRate)
            : $this->positions($transfer, $vatRate, (int) $config['unity_piece_id'], $positionRate);
        if ($positions === []) {
            throw new RuntimeException((string) __('finance.error.no_sources'));
        }

        // contactPerson ist Pflichtfeld der sevDesk-Rechnung (SevUser).
        $sevUser = $client->firstSevUser();
        $sevUserId = (string) ($sevUser['id'] ?? '');
        if ($sevUserId === '') {
            throw new RuntimeException('sevDesk /SevUser returned no user for contactPerson.');
        }

        // Rechnungstexte des Nachweises (MVP-491), sonst der Standardtext.
        $intro = filled($transfer->intro_text)
            ? (string) $transfer->intro_text
            : (string) __('sevdesk::finance.sevdesk.introduction', [
                'channel' => $transfer->channel->label(),
                'from' => $transfer->period_from?->format('d.m.Y') ?? '—',
                'to' => $transfer->period_to?->format('d.m.Y') ?? '—',
            ]);

        $invoice = [
            'objectName' => 'Invoice',
            'mapAll' => true,
            'invoiceType' => 'RE',
            // Entwurf ist bei Rechnungen 100 (50 = deaktivierte Serienrechnung, nur bei Belegen Entwurf);
            // Update 2.0 legt Rechnungen nur als Entwurf an. sevDesk führt, nie `enshrine`.
            'status' => 100,
            'invoiceDate' => Tz::today($transfer->organization)->toDateString(),
            'currency' => $transfer->customer->currency->value,
            'discount' => 0,
            'contact' => ['id' => (int) $contactReference->external_id, 'objectName' => 'Contact'],
            'contactPerson' => ['id' => (int) $sevUserId, 'objectName' => 'SevUser'],
            'header' => $intro,
            'footText' => filled($transfer->closing_text) ? (string) $transfer->closing_text : '',
            // Quellmarker in der internen Notiz — Grundlage der Reconciliation
            // und des Übergabenachweises (erscheint nicht auf dem Beleg).
            'customerInternalNote' => $intro . ' [' . $marker . ']',
        ];

        // Buchhaltungs-Version je Mandant (gecacht): 2.0 ⇒ taxRule, 1.0 ⇒ taxType.
        $invoice += $taxHeader;

        try {
            $body = $client->saveInvoice([
                'invoice' => $invoice,
                'invoicePosSave' => $positions,
                'invoicePosDelete' => null,
            ]);
        } catch (ConnectException) {
            // Timeout/Netzabriss NACH dem Senden: Ausgang unklar — kein
            // blindes Retry; der nächste Lauf reconciled über den Marker.
            throw new RuntimeException((string) __('sevdesk::finance.error.sevdesk_outcome_unclear'));
        }

        $created = is_array($body['invoice'] ?? null) ? $body['invoice'] : $body;
        $externalId = (string) ($created['id'] ?? '');
        if ($externalId === '') {
            throw new RuntimeException('sevDesk saveInvoice returned no id.');
        }

        return new TargetResult(externalReference: $this->storeReference($transfer, ['id' => $externalId] + $created, $marker, adopted: false));
    }

    // ── Reconciliation ──────────────────────────────────────────────────

    /**
     * Jüngste Rechnungen nach dem Quellmarker durchsuchen (begrenztes Fenster).
     *
     * @return array<string, mixed>|null
     */
    private function findByMarker(SevDeskClient $client, string $marker): ?array {
        $pageSize = max(1, (int) config('plugins.sevdesk.page_size', 100));
        $limit = max($pageSize, (int) config('plugins.sevdesk.reconcile_scan_limit', 200));

        for ($offset = 0; $offset < $limit; $offset += $pageSize) {
            $rows = $client->invoices($offset, $pageSize);
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $haystack = implode(' ', array_filter([
                    (string) ($row['customerInternalNote'] ?? ''),
                    (string) ($row['header'] ?? ''),
                    (string) ($row['headText'] ?? ''),
                ]));
                if (str_contains($haystack, $marker) && ! empty($row['id'] ?? null)) {
                    return ['id' => (string) $row['id']] + $row;
                }
            }
            if (count($rows) < $pageSize) {
                break;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $invoice */
    private function storeReference(BillingTransfer $transfer, array $invoice, string $marker, bool $adopted): ExternalReference {
        // Nachweis über den gemeinsamen Baustein (Vollaudit 2026-07, M41).
        return $this->storeMarkerReference($transfer, SevDeskPlugin::ID, self::EXT_TYPE_INVOICE, 'sevdesk', 'invoice', $invoice, $marker, $adopted);
    }

    // ── Kontakt-Projektion ──────────────────────────────────────────────

    /**
     * Kontaktauflösung: bestehende ExternalReference, sonst Kontakt-Push des
     * Plugins — der sucht über die Kundennummer, verknüpft nur denselben
     * Kontakt und übernimmt eine von sevDesk vergebene Nummer (MVP-1133).
     * Die Referenz wird gespeichert, damit Folge-Übergaben idempotent auflösen.
     */
    private function resolveContactReference(BillingTransfer $transfer): ExternalReference {
        /** @var Customer $customer */
        $customer = $transfer->customer;

        return $this->projectContact(
            $customer,
            (int) $transfer->organization_id,
            SevDeskPlugin::ID,
            self::EXT_TYPE_CONTACT,
            fn(): string => app(SevDeskPlugin::class)->pushContact($customer),
            (string) __('sevdesk::finance.error.sevdesk_outcome_unclear'),
        );
    }

    // ── Positionen ──────────────────────────────────────────────────────

    /**
     * Eine InvoicePos je eingefrorener
     * {@see \App\Models\Finance\BillingTransferPosition} (MVP-487).
     * sevDesk kennt in workDiary keinen Artikelkatalog — Bezeichnung, Einheit,
     * Text und Preis kommen aus der Position; die Einheit wird auf die
     * konfigurierte sevDesk-Unity abgebildet.
     *
     * @param  float|null  $fixedRate  Satz aller Positionen (0 % bei steuerfreien Fällen), sonst der der Position
     * @return list<array<string, mixed>>
     */
    private function positions(BillingTransfer $transfer, float $vatRate, int $unityId, ?float $fixedRate = null): array {
        // Vollständigkeits-Guard der Quellen bleibt (M41).
        $transfer->channel === TransferChannel::Time
            ? $this->loadTimeEntries($transfer)
            : $this->loadMaterialUsages($transfer);

        $positions = [];

        foreach ($this->positionBuilder->positionsFor($transfer) as $position) {
            if ($position->quantityFloat() <= 0) {
                continue;
            }

            $row = [
                'objectName' => 'InvoicePos',
                'mapAll' => true,
                'name' => $position->name,
                'quantity' => round($position->quantityFloat(), 2),
                'price' => round($position->unitPriceFloat(), 2),
                'taxRate' => $fixedRate ?? ($position->vat_rate !== null ? (float) $position->vat_rate : $vatRate),
                'unity' => ['id' => $unityId, 'objectName' => 'Unity'],
            ];

            if (filled($position->description)) {
                $row['text'] = (string) $position->description;
            }

            $positions[] = $row;
        }

        return $positions;
    }
}
