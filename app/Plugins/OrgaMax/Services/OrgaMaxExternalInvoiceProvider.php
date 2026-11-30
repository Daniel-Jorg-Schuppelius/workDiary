<?php
/*
 * Created on   : Sat Nov 07 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxExternalInvoiceProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\OrgaMax\Services;

use APIToolkit\Entities\ID;
use App\Enums\Billing\{DocumentDirection, DocumentKind};
use App\Enums\Finance\{ExternalInvoiceFormat, ExternalInvoiceStatus, ProviderSendState};
use App\Models\Finance\{AccountingVoucher, BillingTransfer, ExternalInvoice};
use App\Models\Integration\ExternalReference;
use App\Plugins\OrgaMax\Api\OrgaMaxClientFactory;
use App\Plugins\OrgaMax\Models\OrgaMaxConnection;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Services\Finance\Contracts\ExternalInvoiceProvider;
use App\Services\Finance\Dto\{ExternalInvoiceFile, ExternalInvoiceSnapshot};
use App\Services\Finance\ExternalInvoices\MirroredInvoices;
use Carbon\CarbonImmutable;
use CommonToolkit\ValueObjects\Decimal;
use Orgamax\API\Client;
use Orgamax\API\Endpoints\InvoicesEndpoint;
use RuntimeException;

/**
 * orgaMAX als Fakturasystem mit Rechnungshoheit (Feature 196), belegt an der
 * OpenAPI des SDK: Stand `GET /invoice/{id}`, Original nur als PDF über
 * `GET /invoice/document/{id}`; eine XML-Route gibt es nicht, ein Versandvermerk
 * fehlt. Die Rechnung entsteht aus dem übergebenen Auftrag
 * (Referenz `orgamax_converted_invoice`) oder wird direkt zugeordnet.
 *
 * Den Empfänger nennt nur die Liste (`GET /invoice`, `customerId`), der
 * Einzelabruf führt bloß die Anschrift (`customerData`). Auswahl und
 * Empfängerprüfung lesen deshalb den Belegspiegel, den der
 * {@see OrgaMaxVoucherPullService} aus der Liste füllt.
 */
final class OrgaMaxExternalInvoiceProvider implements ExternalInvoiceProvider {
    /** Seiten der Liste „jüngste zuerst“, die die Empfängerprüfung höchstens liest. */
    private const int RECENT_PAGES = 5;

    /** Referenzarten, unter denen orgaMAX-Kunden verknüpft sind. */
    private const array CONTACT_TYPES = [ExternalReference::TYPE_CONTACT, 'customer'];

    public function __construct(private readonly OrgaMaxClientFactory $clients) {}

    public function key(): string {
        return OrgaMaxPlugin::ID;
    }

    public function label(): string {
        return 'orgaMAX';
    }

    public function isConfigured(?int $organizationId): bool {
        return $organizationId !== null && $this->connection($organizationId) !== null;
    }

    public function invoiceIdFor(BillingTransfer $transfer): ?string {
        $orderId = ExternalReference::query()
            ->forPlugin((int) $transfer->organization_id, OrgaMaxPlugin::ID, OrgaMaxTarget::EXT_TYPE_ORDER)
            ->forReferenceable($transfer)
            ->latest('id')
            ->value('external_id');
        if ($orderId === null || $orderId === '') {
            return null;
        }
        $converted = ExternalReference::query()
            ->forPlugin((int) $transfer->organization_id, OrgaMaxPlugin::ID, 'orgamax_converted_invoice')
            ->forExternalId('order:' . $orderId)
            ->first();
        $invoiceId = (string) data_get($converted?->payload, 'invoice_id', '');

        return $invoiceId !== '' ? $invoiceId : null;
    }

    public function fetch(int $organizationId, string $externalId): ExternalInvoiceSnapshot {
        $invoice = (new InvoicesEndpoint($this->client($organizationId)))->get(new ID($externalId))
            ?? throw new RuntimeException('orgaMAX invoice ' . $externalId . ' not found.');
        $state = $invoice->getState()?->value;
        $lines = [];
        foreach ($invoice->getPositions()?->getValues() ?? [] as $position) {
            $data = $position->toArray();
            $lines[] = [
                'name' => trim((string) ($data['title'] ?? '')),
                'quantity' => Decimal::ofFloat((float) ($data['amount'] ?? 1), 3)->getValue(),
                'unit_price' => isset($data['priceNet']) ? Decimal::ofFloat((float) $data['priceNet'], 4)->getValue() : null,
                'net' => Decimal::ofFloat((float) ($data['totalNet'] ?? 0), 2)->getValue(),
            ];
        }

        return new ExternalInvoiceSnapshot(
            externalId: $externalId,
            status: match ($state) {
                'draft' => ExternalInvoiceStatus::Draft,
                'locked', 'partiallyPaid' => ExternalInvoiceStatus::Open,
                'paid' => ExternalInvoiceStatus::Paid,
                'cancelled' => ExternalInvoiceStatus::Voided,
                default => ExternalInvoiceStatus::Unknown,
            },
            rawStatus: $state,
            number: $invoice->getNumber() ?: null,
            issuedOn: $invoice->getDate() ? CarbonImmutable::parse($invoice->getDate()) : null,
            kind: ExternalInvoice::KIND_INVOICE,
            currency: 'EUR',
            netAmount: $invoice->getTotalNet() !== null ? Decimal::ofFloat($invoice->getTotalNet(), 2)->getValue() : null,
            grossAmount: $invoice->getTotalGross() !== null ? Decimal::ofFloat($invoice->getTotalGross(), 2)->getValue() : null,
            lines: $lines,
            sent: ProviderSendState::Unknown,
            formatHint: ExternalInvoiceFormat::Pdf,
        );
    }

    public function original(int $organizationId, ExternalInvoiceSnapshot $snapshot, bool $preferXml = false): ?ExternalInvoiceFile {
        $pdf = (new InvoicesEndpoint($this->client($organizationId)))->document(new ID($snapshot->externalId), 'attachment');

        return $pdf === '' ? null : new ExternalInvoiceFile($pdf, 'application/pdf', '');
    }

    public function candidates(int $organizationId, int $customerId): array {
        return MirroredInvoices::candidates($organizationId, OrgaMaxPlugin::ID, $customerId, DocumentKind::Invoice);
    }

    public function mirroredCustomerId(int $organizationId, string $externalId): ?int {
        $voucher = AccountingVoucher::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('plugin_id', OrgaMaxPlugin::ID)
            ->where('external_id', $externalId)
            ->where('direction', DocumentDirection::Outgoing->value)
            ->first(['customer_id', 'contact_external_id']);
        if ($voucher === null) {
            return null;
        }
        if ($voucher->customer_id !== null) {
            return (int) $voucher->customer_id;
        }

        // Der Spiegel löst den Kunden beim Abruf auf; eine erst danach bestätigte Kontaktzuordnung zählt hier trotzdem.
        return MirroredInvoices::customerForContact($organizationId, OrgaMaxPlugin::ID, (string) $voucher->contact_external_id, self::CONTACT_TYPES);
    }

    public function requiresKnownRecipient(): bool {
        return true;
    }

    public function remoteCustomerId(int $organizationId, string $externalId): ?int {
        $contactId = $this->listedCustomerId($organizationId, $externalId);

        return $contactId === null ? null : MirroredInvoices::customerForContact($organizationId, OrgaMaxPlugin::ID, $contactId, self::CONTACT_TYPES);
    }

    /**
     * `customerId` steht nur in der Liste: erst die Suche nach der Rechnungsnummer, dann die jüngsten Rechnungen.
     * Der Abruf des Spiegels läuft in Etappen und nur mit freigegebener Faktura; eine frisch angelegte Rechnung
     * fände er erst Runden später.
     */
    private function listedCustomerId(int $organizationId, string $externalId): ?string {
        $invoices = new InvoicesEndpoint($this->client($organizationId));
        $invoice = $invoices->get(new ID($externalId))
            ?? throw new RuntimeException('orgaMAX invoice ' . $externalId . ' not found.');
        $pageSize = max(1, (int) config('plugins.orgamax.page_size', 100));
        $number = trim((string) $invoice->getNumber());

        $pages = $number !== '' ? [['search' => $number, 'limit' => $pageSize]] : [];
        for ($page = 0; $page < self::RECENT_PAGES; $page++) {
            $pages[] = ['orderBy' => 'date', 'desc' => 'true', 'offset' => $page * $pageSize, 'limit' => $pageSize];
        }
        foreach ($pages as $query) {
            $rows = $invoices->search($query)?->getValues() ?? [];
            foreach ($rows as $row) {
                if ((string) $row->getId() === $externalId) {
                    return $row->getCustomerId() !== null ? (string) $row->getCustomerId() : null;
                }
            }
            if (isset($query['offset']) && count($rows) < $pageSize) {
                break;
            }
        }

        return null;
    }

    private function connection(int $organizationId): ?OrgaMaxConnection {
        return OrgaMaxConnection::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->first();
    }

    private function client(int $organizationId): Client {
        $connection = $this->connection($organizationId) ?? throw new RuntimeException('orgaMAX connection is not configured.');

        return $this->clients->for($connection);
    }
}
