<?php
/*
 * Created on   : Fri Jul 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxTarget.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\OrgaMax\Services;

use APIToolkit\Entities\ID;
use App\Enums\Finance\{TransferChannel, TransferTarget};
use App\Models\Finance\BillingTransfer;
use App\Models\Integration\ExternalReference;
use App\Plugins\OrgaMax\Api\OrgaMaxClientFactory;
use App\Plugins\OrgaMax\Models\OrgaMaxConnection;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Services\Finance\BillingPositionBuilder;
use App\Services\Finance\Targets\Concerns\{LoadsBillingSources, ReconcilesByMarker};
use App\Services\Finance\Targets\{FacturationTarget, MapsTaxCases, TargetResult, TransferTaxCases};
use App\Services\Invoicing\Dto\OutgoingTaxCase;
use CommonToolkit\Helper\Data\JsonHelper;
use GuzzleHttp\Exception\ConnectException;
use Orgamax\API\Client;
use Orgamax\API\Endpoints\OrdersEndpoint;
use Orgamax\Entities\Orders\Order;
use RuntimeException;

/**
 * Übergibt einen bestätigten BillingTransfer als orgaMAX-AUFTRAG
 * (Feature 077, MVP-309): Der veröffentlichte API-Vertrag bietet keinen
 * direkten Rechnungs-Create — POST /order/ erzeugt den Auftrag; die
 * Umwandlung in eine Rechnung (POST /order/{id}/invoice) bleibt eine eigene,
 * ausdrücklich bestätigte Aktion (MVP-310) oder geschieht in orgaMAX.
 *
 * Idempotenz: Vor jedem Anlegen wird (1) die bestehende ExternalReference
 * des Transfers geprüft und (2) ein Reconciliation-Scan der jüngsten
 * Aufträge nach dem Quellmarker `workdiary:<payload_hash>` gefahren. Ein
 * Timeout nach dem Schreiben löst KEINE blinde Wiederholung aus — der
 * Transfer scheitert als „Ergebnis unklar" und der nächste Lauf adoptiert
 * den gefundenen Auftrag statt doppelt anzulegen. Der Marker steht in `notes`;
 * das Anlegeschema nennt das Feld nicht, ob orgaMAX es speichert, ist nicht
 * live geprüft.
 *
 * Steuerfall (MVP-1712): Die API führt keine Steuerart; außer dem Standardfall
 * und § 19 geht nichts hinüber ({@see OrgaMaxTaxCase}).
 */
class OrgaMaxTarget implements FacturationTarget, MapsTaxCases {
    use LoadsBillingSources;
    use ReconcilesByMarker;

    public const string EXT_TYPE_ORDER = 'orgamax_order';

    public const string MARKER_PREFIX = 'workdiary:';

    public function __construct(
        private readonly BillingPositionBuilder $positionBuilder,
        private readonly OrgaMaxClientFactory $clients,
    ) {}

    public function supports(TransferTarget $target): bool {
        return $target === TransferTarget::OrgaMax;
    }

    public function taxCaseBlocker(int $organizationId, OutgoingTaxCase $case): ?string {
        return OrgaMaxTaxCase::blocker($case);
    }

    public function transfer(BillingTransfer $transfer): TargetResult {
        $connection = OrgaMaxConnection::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $transfer->organization_id)
            ->first();
        if (! $connection instanceof OrgaMaxConnection || ! $connection->isActive()) {
            throw new RuntimeException((string) __('orgamax::orgamax.error.not_connected'));
        }
        if (! $connection->capabilityEnabled('billing') || $connection->capabilityLeader('billing') !== 'orgamax') {
            throw new RuntimeException((string) __('orgamax::orgamax.error.billing_capability_disabled'));
        }

        // (1) Bereits übergeben? (harte Idempotenz je Transfer)
        $existing = $this->existingReference($transfer, OrgaMaxPlugin::ID, self::EXT_TYPE_ORDER);
        if ($existing !== null) {
            return new TargetResult(externalReference: $existing);
        }

        $taxCase = app(TransferTaxCases::class)->single($transfer);
        OrgaMaxTaxCase::assertMappable($taxCase);

        $client = $this->clients->for($connection);
        $marker = self::MARKER_PREFIX . $transfer->payload_hash;

        // (2) Reconciliation: hat ein früherer, unklarer Lauf den Auftrag
        // bereits erzeugt? Marker-Scan statt blinder Wiederholung (MVP-309).
        $adopted = $this->findByMarker($transfer, $client, $marker, $transfer->journal()->where('event', 'failed')->exists());
        if ($adopted !== null) {
            return new TargetResult(externalReference: $this->storeReference($transfer, $adopted, $marker, adopted: true));
        }

        $transfer->loadMissing(['items', 'customer']);
        $customerRef = $this->resolveCustomerReference($transfer);

        $positions = $this->positions($transfer, $taxCase);
        if ($positions === []) {
            throw new RuntimeException((string) __('finance.error.no_sources'));
        }

        $order = new Order([
            'customerId' => (int) $customerRef->external_id,
            // Quellmarker in der Auftragsnotiz — Grundlage der Reconciliation
            // und des Übergabenachweises.
            'notes' => (string) __('orgamax::orgamax.order.internal_note', [
                'channel' => $transfer->channel->label(),
                'from' => $transfer->period_from?->format('d.m.Y') ?? '—',
                'to' => $transfer->period_to?->format('d.m.Y') ?? '—',
            ]) . ' [' . $marker . ']',
            'positions' => $positions,
        ]);

        try {
            $created = (new OrdersEndpoint($client))->create($order)->getData();
        } catch (ConnectException) {
            // Timeout/Netzabriss NACH dem Senden: Ausgang unklar — kein
            // blindes Retry; der nächste Lauf reconciled über den Marker.
            throw new RuntimeException((string) __('orgamax::orgamax.error.outcome_unclear'));
        }

        $externalId = (string) ($created?->getId() ?? '');
        if ($externalId === '') {
            // Angenommen, aber ohne lesbare ID: nachlesen — ein zweites Anlegen ergäbe einen zweiten Auftrag.
            $adopted = $this->findByMarker($transfer, $client, $marker, true)
                ?? throw new RuntimeException((string) __('orgamax::orgamax.error.outcome_unclear'));

            return new TargetResult(externalReference: $this->storeReference($transfer, $adopted, $marker, adopted: true));
        }

        return new TargetResult(externalReference: $this->storeReference($transfer, ['id' => $externalId], $marker, adopted: false));
    }

    // ── Reconciliation ──────────────────────────────────────────────────

    /**
     * Jüngste Aufträge nach dem Quellmarker durchsuchen (begrenztes Fenster).
     * Gesucht wird im serialisierten Auftrag: welches Feld den Marker trägt,
     * hängt davon ab, was die Liste zurückliefert (Notiz, Positionstext). Laut
     * OpenAPI (`OrderListData`) nennt sie keine Notiz; kann schon ein Auftrag
     * hinausgegangen sein (`$inspect`), zählt deshalb der Einzelabruf jedes
     * Auftrags dieses Kunden, der noch zu keiner Übergabe gehört.
     *
     * @return array<string, mixed>|null
     */
    private function findByMarker(BillingTransfer $transfer, Client $client, string $marker, bool $inspect): ?array {
        $customerId = $inspect ? (int) $this->resolveCustomerReference($transfer)->external_id : null;
        $known = $inspect
            ? ExternalReference::query()->forPlugin($transfer->organization_id, OrgaMaxPlugin::ID, self::EXT_TYPE_ORDER)->pluck('external_id')->flip()->all()
            : [];
        $pageSize = max(1, (int) config('plugins.orgamax.page_size', 100));
        $limit = max($pageSize, (int) config('plugins.orgamax.reconcile_scan_limit', 200));
        $orders = new OrdersEndpoint($client);

        for ($offset = 0; $offset < $limit; $offset += $pageSize) {
            $rows = $orders->search(['offset' => $offset, 'limit' => $pageSize])?->getValues() ?? [];
            foreach ($rows as $row) {
                $externalId = $row->getId() !== null ? (string) $row->getId() : '';
                if ($externalId === '') {
                    continue;
                }
                $carries = str_contains(JsonHelper::encode($row->toArray()), $marker);
                if (! $carries && $customerId !== null && $row->getCustomerId() === $customerId && ! isset($known[$externalId])) {
                    $order = $orders->get(new ID($externalId));
                    $carries = $order !== null && str_contains(JsonHelper::encode($order->toArray()), $marker);
                }
                if ($carries) {
                    return ['id' => $externalId, 'number' => (string) ($row->getNumber() ?? '')];
                }
            }
            if (count($rows) < $pageSize) {
                break;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $order */
    private function storeReference(BillingTransfer $transfer, array $order, string $marker, bool $adopted): ExternalReference {
        // Nachweis über den gemeinsamen Baustein (Vollaudit 2026-07, M41).
        return $this->storeMarkerReference($transfer, OrgaMaxPlugin::ID, self::EXT_TYPE_ORDER, 'orgamax', 'order', $order, $marker, $adopted);
    }

    /** Kundenzuordnung NUR über die bestehende ExternalReference — fehlende Zuordnung ⇒ Inbox statt Schattenstammdaten. */
    private function resolveCustomerReference(BillingTransfer $transfer): ExternalReference {
        $customer = $transfer->customer;
        $reference = ExternalReference::query()
            ->forPlugin($transfer->organization_id, OrgaMaxPlugin::ID, 'customer')
            ->forReferenceable($customer)
            ->first();
        if (! $reference instanceof ExternalReference) {
            throw new RuntimeException((string) __('orgamax::orgamax.error.customer_unmapped', ['customer' => $customer->name]));
        }

        return $reference;
    }

    // ── Positionen ──────────────────────────────────────────────────────

    /**
     * Eine Auftragsposition je eingefrorener
     * {@see \App\Models\Finance\BillingTransferPosition} (MVP-487). orgaMAX
     * bekommt weiterhin frei erfasste Positionen (kein Artikelverweis), aber
     * mit Bezeichnung, Einheit und Preis aus der geprüften Position.
     *
     * § 19 trägt 0 %; der Standardfall bleibt ohne Satz wie bisher.
     *
     * @return list<array<string, mixed>>
     */
    private function positions(BillingTransfer $transfer, OutgoingTaxCase $taxCase): array {
        // Vollständigkeits-Guard der Quellen bleibt (M41).
        $transfer->channel === TransferChannel::Time
            ? $this->loadTimeEntries($transfer)
            : $this->loadMaterialUsages($transfer);

        $positions = [];

        foreach ($this->positionBuilder->positionsFor($transfer) as $position) {
            if ($position->quantityFloat() <= 0) {
                continue;
            }

            $row = self::position(
                trim($position->name . (filled($position->description) ? "\n" . $position->description : '')),
                round($position->quantityFloat(), 2),
                (string) ($position->unit_name ?: __('invoicing.unit_piece')),
                $position->unitPriceFloat(),
            );
            $positions[] = $taxCase->zeroRated() ? $row + ['vatPercent' => 0.0] : $row;
        }

        return $positions;
    }

    /**
     * Freie Auftragsposition im Vertrag der API: Menge in `amount`,
     * Netto-Einzelpreis in `priceNet`, Kennzeichnung als frei erfasst
     * (`metaData.type = custom`) statt als Verweis auf einen orgaMAX-Artikel.
     *
     * @return array<string, mixed>
     */
    private static function position(string $title, float $amount, string $unit, float $unitPrice): array {
        return [
            'title' => $title,
            'amount' => $amount,
            'unit' => $unit,
            'priceNet' => round($unitPrice, 2),
            'metaData' => ['type' => 'custom'],
        ];
    }
}
