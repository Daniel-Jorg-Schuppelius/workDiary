<?php
/*
 * Created on   : Tue Oct 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxDocumentIssuer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\OrgaMax\Services;

use APIToolkit\Entities\ID;
use App\Enums\Invoicing\TextBlockSlot;
use App\Enums\Numbering\NumberScope;
use App\Exceptions\UnmappableTaxCaseException;
use App\Models\Contracts\DocumentLine;
use App\Models\Integration\ExternalReference;
use App\Models\Invoicing\Invoice;
use App\Models\Sales\{OrderConfirmation, Quote};
use App\Plugins\OrgaMax\Api\OrgaMaxClientFactory;
use App\Plugins\OrgaMax\Models\OrgaMaxConnection;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Services\Integration\OutboxFailureCases;
use App\Services\Invoicing\OutgoingTaxCaseResolver;
use App\Services\Invoicing\TextBlocks\DocumentTexts;
use App\Services\Numbering\Contracts\DocumentIssuer;
use App\Services\Numbering\Dto\IssuedDocument;
use App\Support\Tz;
use CommonToolkit\ValueObjects\Percentage;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Orgamax\API\Client;
use Orgamax\API\Endpoints\{InvoicesEndpoint, OffersEndpoint, OrdersEndpoint};
use Orgamax\Entities\Offers\Offer;
use Orgamax\Entities\Orders\Order;
use Orgamax\Enums\InvoiceState;
use RuntimeException;
use Throwable;

/**
 * orgaMAX nummeriert Angebot, Auftragsbestätigung und Rechnung (Phase 145,
 * MVP-1161/1164/1166). Das Angebot bekommt seine Nummer beim Anlegen, die AB
 * entsteht als Auftrag (`POST /order/`, ohne Angebotsbezug). Eine Rechnung
 * legt orgaMAX nur aus einem Auftrag an: Auftrag aus den Positionen der
 * Rechnung, Umwandlung, Sperren — die Nummer vergibt orgaMAX beim Sperren.
 * Keiner dieser Schritte geht ein zweites Mal hinaus, wenn die Antwort keine
 * ID nannte: Der nächste Versuch liest nach.
 * Gutschrift, Storno und Lieferschein kann orgaMAX per API nicht anlegen.
 * Eine Rechnung mit einem Steuerfall außer dem Standardfall und § 19 bleibt
 * hier, weil die API keine Steuerart führt ({@see OrgaMaxTaxCase}, MVP-1712).
 */
final class OrgaMaxDocumentIssuer implements DocumentIssuer {
    public const string EXT_TYPE_OFFER = 'orgamax_offer';

    public const string EXT_TYPE_ORDER_CONFIRMATION = 'orgamax_order_confirmation';

    /** Eigener Typ: `orgamax_invoice` gehört dem Rechnungsspiegel (OrgaMaxInvoiceProjector). */
    public const string EXT_TYPE_INVOICE = 'orgamax_issued_invoice';

    /** Umwandlung hinausgegangen, Antwort steht aus. */
    private const string CONVERSION_SENDING = 'sending';

    /** Umwandlung angenommen, die Antwort nannte keine Rechnung. */
    private const string CONVERSION_EXECUTED = 'executed';

    private const int CONVERSION_GRACE_SECONDS = 120;

    public function __construct(private readonly DocumentTexts $texts) {}

    public function pluginId(): string {
        return OrgaMaxPlugin::ID;
    }

    public function scopes(): array {
        return [NumberScope::Quote, NumberScope::OrderConfirmation, NumberScope::Invoice];
    }

    public function issue(Model $document, NumberScope $scope): IssuedDocument {
        $extType = match (true) {
            $document instanceof Quote && $scope === NumberScope::Quote => self::EXT_TYPE_OFFER,
            $document instanceof OrderConfirmation && $scope === NumberScope::OrderConfirmation => self::EXT_TYPE_ORDER_CONFIRMATION,
            $document instanceof Invoice && $scope === NumberScope::Invoice => self::EXT_TYPE_INVOICE,
            default => throw new InvalidArgumentException('orgaMAX issues no ' . $scope->value . ' for ' . $document::class),
        };
        $organizationId = (int) $document->getAttribute('organization_id');
        $reference = ExternalReference::query()->forPlugin($organizationId, OrgaMaxPlugin::ID, $extType)->forReferenceable($document)->first();
        if ($reference instanceof ExternalReference && (string) $reference->external_number !== '') {
            return new IssuedDocument((string) $reference->external_id, (string) $reference->external_number);
        }
        if ($document instanceof Invoice && ! $reference instanceof ExternalReference) {
            $cases = app(OutgoingTaxCaseResolver::class)->forInvoice($document);
            if (count($cases) !== 1) {
                throw new UnmappableTaxCaseException((string) __('invoicing.tax_case.place_of_supply_mixed'));
            }
            OrgaMaxTaxCase::assertMappable($cases[0]);
        }

        $connection = OrgaMaxConnection::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->first();
        if (! $connection instanceof OrgaMaxConnection || ! $connection->isActive()) {
            throw new RuntimeException((string) __('orgamax::orgamax.error.not_connected'));
        }
        $client = app(OrgaMaxClientFactory::class)->for($connection);

        // Erst die Verknüpfung, dann die Nummer: ein Abbruch dazwischen legt beim nächsten Versuch keinen zweiten Beleg an.
        $reference ??= ExternalReference::create([
            'organization_id' => $organizationId,
            'plugin_id' => OrgaMaxPlugin::ID,
            'external_type' => $extType,
            'referenceable_type' => $document->getMorphClass(),
            'referenceable_id' => $document->getKey(),
            'external_id' => match (true) {
                $document instanceof Quote => $this->createOffer($document, $client),
                default => $this->createOrder($document, $client),
            },
            'payload' => [],
            'synced_at' => now(),
        ]);

        $number = match (true) {
            $document instanceof Quote => (string) ((new OffersEndpoint($client))->get(new ID((string) $reference->external_id))?->getNumber() ?? ''),
            $document instanceof OrderConfirmation => (string) ((new OrdersEndpoint($client))->get(new ID((string) $reference->external_id))?->getNumber() ?? ''),
            default => $this->lockInvoice($reference, $client),
        };
        if (trim($number) === '') {
            throw new RuntimeException((string) __('numbering.error.no_number', ['program' => 'orgaMAX']));
        }
        $reference->forceFill(['external_number' => trim($number), 'synced_at' => now()])->save();

        return new IssuedDocument((string) $reference->external_id, trim($number));
    }

    /**
     * Texte über und unter den Positionen. `notes` ist in orgaMAX eine interne
     * Notiz, die nicht gedruckt wird, und fehlt beim Auftrag ganz. Ohne eigenen
     * Text bleibt das Feld weg, dann nimmt orgaMAX seinen Standardtext.
     *
     * @return array{introductionText?: string, conclusionText?: string}
     */
    private function documentTexts(Quote|OrderConfirmation|Invoice $document, ?string $note): array {
        return array_filter([
            'introductionText' => $this->texts->forTransfer($document, TextBlockSlot::Intro),
            'conclusionText' => $this->texts->transferFooter($document, $note),
        ], static fn (?string $text): bool => $text !== null);
    }

    private function createOffer(Quote $quote, Client $client): string {
        $quote->loadMissing(['items', 'customer']);
        $offer = new Offer([
            'customerId' => (int) app(OrgaMaxPlugin::class)->pushContact($quote->customer ?? throw new RuntimeException((string) __('orgamax::orgamax.error.no_customer'))),
            'date' => Tz::today($quote->organization)->toDateString(),
            'positions' => self::positions($quote->items->sortBy('position')->values(), null),
        ] + $this->documentTexts($quote, null));
        $created = (new OffersEndpoint($client))->create($offer);
        $id = (string) ($created?->getId() ?? '');
        if ($id === '') {
            throw new RuntimeException((string) __('orgamax::orgamax.error.created_without_id'));
        }

        return $id;
    }

    /** Auftrag für AB und Rechnung — orgaMAX kennt keinen Angebotsbezug beim Anlegen. */
    private function createOrder(OrderConfirmation|Invoice $document, Client $client): string {
        $document->loadMissing(['items', 'customer']);
        $order = new Order([
            'customerId' => (int) app(OrgaMaxPlugin::class)->pushContact($document->customer ?? throw new RuntimeException((string) __('orgamax::orgamax.error.no_customer'))),
            'date' => Tz::today($document->organization)->toDateString(),
            'positions' => self::positions($document->items->sortBy('position')->values(), $document instanceof Invoice ? $document->tax_rate : null),
        ] + $this->documentTexts($document, $document instanceof Invoice ? $document->notes : $document->note));
        $id = (string) ((new OrdersEndpoint($client))->create($order)->getData()?->getId() ?? '');
        if ($id === '') {
            throw new RuntimeException((string) __('orgamax::orgamax.error.created_without_id'));
        }

        return $id;
    }

    /**
     * Auftrag → Rechnung → Sperren; die Zwischenstände stehen in der Referenz,
     * damit ein erneuter Versuch weitermacht. Umwandlung und Sperre gehen
     * höchstens einmal hinaus: Fehlt danach ID oder Nummer, wird nachgelesen.
     */
    private function lockInvoice(ExternalReference $reference, Client $client): string {
        $invoices = new InvoicesEndpoint($client);
        $invoiceId = (string) ($reference->payload['invoice_id'] ?? '');
        if ($invoiceId === '') {
            $invoiceId = $this->convertOrder($reference, new OrdersEndpoint($client));
        } else {
            // Ein früherer Versuch kann die Rechnung schon gesperrt haben, ohne dass die Antwort ankam.
            $number = self::lockedNumber($invoices, $invoiceId);
            if ($number !== '') {
                return $number;
            }
        }

        $number = trim((string) $invoices->lock(new ID($invoiceId))?->getNumber());

        return $number !== '' ? $number : self::lockedNumber($invoices, $invoiceId);
    }

    /** Nummer einer gesperrten Rechnung; leer, solange sie Entwurf ist oder orgaMAX keine nennt. */
    private static function lockedNumber(InvoicesEndpoint $invoices, string $invoiceId): string {
        $invoice = $invoices->get(new ID($invoiceId));

        return $invoice?->getState() === null || $invoice->getState() === InvoiceState::DRAFT ? '' : trim((string) $invoice->getNumber());
    }

    /** Wandelt den Auftrag um, sofern orgaMAX nicht schon eine Rechnung dazu führt, und merkt sich deren ID. */
    private function convertOrder(ExternalReference $reference, OrdersEndpoint $orders): string {
        $orderId = (string) $reference->external_id;
        $state = $reference->payload['conversion'] ?? null;
        if (! $reference->wasRecentlyCreated) {
            if ($state === self::CONVERSION_SENDING && $reference->synced_at?->gt(now()->subSeconds(self::CONVERSION_GRACE_SECONDS))) {
                throw new RuntimeException((string) __('orgamax::orgamax.error.conversion_pending', ['order' => $orderId]));
            }
            $invoiceId = (string) OrgaMaxOrderConversion::invoiceIdOf($orders, $orderId);
            if ($invoiceId !== '') {
                return $this->rememberInvoice($reference, $invoiceId);
            }
            if ($state === self::CONVERSION_EXECUTED) {
                throw new RuntimeException((string) __('orgamax::orgamax.error.converted_without_invoice', ['order' => $orderId]));
            }
        }

        $this->markConversion($reference, self::CONVERSION_SENDING);
        try {
            $answer = $orders->createInvoice(new ID($orderId))->getData();
        } catch (Throwable $e) {
            if (OutboxFailureCases::notExecuted($e)) {
                $this->markConversion($reference, null);

                throw $e;
            }

            throw new RuntimeException((string) __('orgamax::orgamax.error.conversion_pending', ['order' => $orderId]), 0, $e);
        }

        $invoiceId = OrgaMaxOrderConversion::invoiceIdFrom($answer);
        if ($invoiceId === '') {
            $this->markConversion($reference, self::CONVERSION_EXECUTED);
            $invoiceId = OrgaMaxOrderConversion::invoiceIdOf($orders, $orderId)
                ?? throw new RuntimeException((string) __('orgamax::orgamax.error.converted_without_invoice', ['order' => $orderId]));
        }

        return $this->rememberInvoice($reference, $invoiceId);
    }

    private function rememberInvoice(ExternalReference $reference, string $invoiceId): string {
        $reference->forceFill(['payload' => ['order_id' => (string) $reference->external_id, 'invoice_id' => $invoiceId], 'synced_at' => now()])->save();

        return $invoiceId;
    }

    /** `synced_at` ist im Zustand „unterwegs“ der Zeitpunkt der Sendung. */
    private function markConversion(ExternalReference $reference, ?string $state): void {
        $reference->forceFill([
            'payload' => $state === null ? [] : ['order_id' => (string) $reference->external_id, 'conversion' => $state],
            'synced_at' => now(),
        ])->save();
    }

    /**
     * Preisbehaftete Positionen; Rabatte stecken im Einzelpreis, optionale
     * Angebotspositionen und Gliederungszeilen kennt orgaMAX nicht. Das Angebot
     * verlangt alle Felder der Position, auch leere; ein Text, der nicht in den
     * Titel passt, steht vollständig in der Beschreibung.
     *
     * @param  iterable<DocumentLine&Model>  $lines
     * @return list<array<string, mixed>>
     */
    private static function positions(iterable $lines, ?Percentage $fallbackRate): array {
        $positions = [];
        foreach ($lines as $line) {
            $quantity = (float) $line->lineQuantity();
            if (! $line->lineKind()->isPriced() || (bool) $line->getAttribute('optional') || $quantity === 0.0) {
                continue;
            }
            $text = trim((string) $line->getAttribute('description')) ?: (string) __('Position');
            $title = mb_substr($text, 0, 255);
            $priceNet = $line->netAmount()->toFloat() / $quantity;
            $vatPercent = (float) (($line->taxRate() ?? $fallbackRate)?->getNumericValue() ?? 0);
            $positions[] = [
                'title' => $title,
                'description' => $title === $text ? '' : $text,
                'showDescription' => $title !== $text,
                'amount' => round($quantity, 4),
                'unit' => $line->lineUnit() ?: (string) __('invoicing.unit_piece'),
                'priceNet' => round($priceNet, 4),
                'priceGross' => round($priceNet * (1 + $vatPercent / 100), 4),
                'vatPercent' => $vatPercent,
                'discountPercent' => 0.0,
                'metaData' => ['type' => 'custom'],
            ];
        }
        if ($positions === []) {
            throw new RuntimeException((string) __('invoicing.free.error.empty'));
        }

        return $positions;
    }
}
