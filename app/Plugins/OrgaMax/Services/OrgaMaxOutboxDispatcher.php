<?php
/*
 * Created on   : Fri Jul 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxOutboxDispatcher.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\OrgaMax\Services;

use APIToolkit\Entities\ID;
use APIToolkit\Exceptions\{ApiException, ConflictException};
use App\Contracts\Integration\IntegrationOutboxDispatcher;
use App\Models\Integration\{ExternalReference, IntegrationOutboxEntry};
use App\Plugins\OrgaMax\Api\OrgaMaxClientFactory;
use App\Plugins\OrgaMax\Models\OrgaMaxConnection;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use CommonToolkit\ValueObjects\Decimal;
use InvalidArgumentException;
use Orgamax\API\Client;
use Orgamax\API\Endpoints\{InvoicesEndpoint, OrdersEndpoint};
use Orgamax\Entities\Invoices\InvoicePayment;
use Orgamax\Enums\PaymentType;
use RuntimeException;
use Throwable;

/**
 * Zustellung der orgaMAX-Schreibbefehle über die Integrations-Outbox
 * (Feature 077, MVP-313): idempotent gegenüber dem `idempotency_key`.
 *
 * Operationen:
 * - `invoice.convert`  POST /order/{id}/invoice — nur nach ausdrücklicher
 *   Bestätigung enqueued; idempotent über die Invoice-Referenz des Auftrags.
 *   Der Merker entsteht vor dem Aufruf; nach unklarem Ausgang fragt die
 *   Wiederholung bei orgaMAX nach, statt erneut zu senden (ebenso `payment.push`).
 * - `invoice.send`     POST /invoice/{id}/send — Empfängervorschau bestätigt.
 * - `payment.push`     POST /invoice/{id}/payment — nur bei konfiguriertem
 *   WorkDiary-geführtem Zahlungseingang, mit Dublettenprüfung.
 * - `expense.push`     bleibt bis zum bestätigten Receipt-Pilot BLOCKIERT
 *   (MVP-312) — sichtbarer Fehler statt undokumentiertem Call.
 *
 * `PUT /invoice/{id}/lock` läuft bewusst NIE über die Outbox: irreversibel,
 * nur als direkte, bestätigte Nutzeraktion (MVP-310).
 */
class OrgaMaxOutboxDispatcher implements IntegrationOutboxDispatcher {
    private const string EXT_TYPE_CONVERTED = 'orgamax_converted_invoice';

    private const string EXT_TYPE_PAYMENT = 'orgamax_payment';

    /** Merker vor dem Aufruf angelegt, Antwort steht aus (MVP-1862). */
    private const string STATE_SENDING = 'sending';

    private const int OUTCOME_GRACE_SECONDS = 120;

    public function __construct(private readonly OrgaMaxClientFactory $clients) {}

    public function pluginId(): string {
        return OrgaMaxPlugin::ID;
    }

    public function dispatch(IntegrationOutboxEntry $entry): bool {
        $connection = OrgaMaxConnection::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $entry->organization_id)
            ->first();
        if (! $connection instanceof OrgaMaxConnection || ! $connection->isActive()) {
            throw new RuntimeException('orgaMAX-Verbindung nicht aktiv.');
        }

        $client = $this->clients->for($connection);
        $payload = (array) $entry->payload;

        return match ((string) $entry->operation) {
            'invoice.convert' => $this->convert($client, $entry, $payload),
            'invoice.send' => $this->send($client, $payload),
            'payment.push' => $this->pushPayment($connection, $client, $entry, $payload),
            'expense.push' => throw new RuntimeException('Expense-Receipt-Vertrag unbestätigt — Übergabe blockiert (MVP-312).'),
            default => throw new RuntimeException('Unbekannte orgaMAX-Operation: ' . (string) $entry->operation),
        };
    }

    /** @param array<string, mixed> $payload */
    private function convert(Client $client, IntegrationOutboxEntry $entry, array $payload): bool {
        $orderId = (string) ($payload['order_id'] ?? '');
        if ($orderId === '') {
            throw new RuntimeException('invoice.convert ohne order_id.');
        }

        $orders = new OrdersEndpoint($client);
        $marker = ExternalReference::query()
            ->forPlugin($entry->organization_id, OrgaMaxPlugin::ID, self::EXT_TYPE_CONVERTED)
            ->forExternalId('order:' . $orderId)
            ->first();
        if ($marker instanceof ExternalReference) {
            if (! self::isSending($marker)) {
                return true;
            }
            $invoiceId = $this->convertedInvoiceId($orders, $marker, $orderId);
            if ($invoiceId !== null) {
                $this->confirm($marker, ['invoice_id' => $invoiceId]);

                return true;
            }
        }

        // Vor dem Aufruf (MVP-1862): Bleibt die Antwort aus, fragt die Wiederholung nach, statt erneut umzuwandeln.
        $marker = $this->claim($marker, $entry, self::EXT_TYPE_CONVERTED, 'order:' . $orderId, [
            'source' => 'orgamax',
            'invoice_id' => '',
            'invoice_number' => '',
            'order_id' => $orderId,
        ]);

        try {
            $invoice = $orders->createInvoice(new ID($orderId))->getData()?->getInvoice();
        } catch (Throwable $e) {
            if (self::notExecuted($e)) {
                $marker->delete();

                throw $e;
            }

            throw new RuntimeException('Ausgang der Umwandlung von Auftrag ' . $orderId . ' unklar: Die Wiederholung fragt zuerst bei orgaMAX nach.', 0, $e);
        }

        $this->confirm($marker, [
            'invoice_id' => $invoice?->getId() !== null ? (string) $invoice->getId() : '',
            'invoice_number' => (string) ($invoice?->getNumber() ?? ''),
        ]);

        return true;
    }

    /**
     * Rechnung eines Auftrags, dessen Umwandlung ohne Antwort blieb. Die
     * Rechnung nennt orgaMAX laut OpenAPI nur in der Auftragsliste
     * (`invoiceId`); der Einzelabruf wird trotzdem zuerst gelesen, weil er
     * die Nummer für die Suche liefert.
     *
     * @return string|null null: nicht umgewandelt, die Umwandlung darf erneut hinaus
     *
     * @throws RuntimeException solange die Antwort noch kommen kann oder der Auftrag in der Liste fehlt
     */
    private function convertedInvoiceId(OrdersEndpoint $orders, ExternalReference $marker, string $orderId): ?string {
        $this->awaitOutcome($marker, 'Umwandlung von Auftrag ' . $orderId);

        $order = $orders->get(new ID($orderId));
        $invoiceId = trim((string) $order?->getInvoiceId());
        if ($invoiceId !== '') {
            return $invoiceId;
        }

        $number = trim((string) $order?->getNumber());
        $rows = $number !== ''
            ? $orders->search(['search' => $number, 'limit' => max(1, (int) config('plugins.orgamax.page_size', 100))])?->getValues() ?? []
            : [];
        foreach ($rows as $row) {
            if ((string) $row->getId() === $orderId) {
                $invoiceId = trim((string) $row->getInvoiceId());

                return $invoiceId !== '' ? $invoiceId : null;
            }
        }

        throw new RuntimeException('Umwandlung von Auftrag ' . $orderId . ' unklar: orgaMAX nennt den Auftrag nicht. Bitte dort prüfen.');
    }

    /** @param array<string, mixed> $payload */
    private function send(Client $client, array $payload): bool {
        $invoiceId = (string) ($payload['invoice_id'] ?? '');
        if ($invoiceId === '') {
            throw new RuntimeException('invoice.send ohne invoice_id.');
        }

        $message = (array) ($payload['message'] ?? []);
        $recipients = array_values(array_filter(array_map(
            fn($recipient) => trim((string) $recipient),
            (array) ($message['recipients'] ?? $message['recipient'] ?? []),
        ), fn(string $recipient) => $recipient !== ''));
        if ($recipients === []) {
            throw new RuntimeException('invoice.send ohne Empfänger.');
        }

        try {
            (new InvoicesEndpoint($client))->send(
                new ID($invoiceId),
                $recipients,
                (string) ($message['subject'] ?? ''),
                isset($message['attachment_name']) ? (string) $message['attachment_name'] : null,
            );
        } catch (ConflictException) {
            // Bereits versendete Rechnungen gelten als bestätigt (idempotent).
            return true;
        }

        return true;
    }

    /** @param array<string, mixed> $payload */
    private function pushPayment(OrgaMaxConnection $connection, Client $client, IntegrationOutboxEntry $entry, array $payload): bool {
        if ($connection->capabilityLeader('payments') !== 'workdiary') {
            throw new RuntimeException('Zahlungen führt orgaMAX — payment.push ist nur bei WorkDiary-geführtem Zahlungseingang zulässig.');
        }
        $invoiceId = (string) ($payload['invoice_id'] ?? '');
        if ($invoiceId === '') {
            throw new RuntimeException('payment.push ohne invoice_id.');
        }

        // Dublettenprüfung: gleicher Betrag + Datum bereits gemeldet?
        $key = 'payment:' . $invoiceId . ':' . (string) ($payload['amount'] ?? '') . ':' . (string) ($payload['date'] ?? '');
        $amount = Decimal::ofFloat((float) ($payload['amount'] ?? 0), 2);
        $invoices = new InvoicesEndpoint($client);
        $marker = ExternalReference::query()
            ->forPlugin($entry->organization_id, OrgaMaxPlugin::ID, self::EXT_TYPE_PAYMENT)
            ->forExternalId($key)
            ->first();
        if ($marker instanceof ExternalReference) {
            if (! self::isSending($marker)) {
                return true;
            }
            if ($this->paymentArrived($invoices, $marker, $invoiceId, $amount)) {
                $this->confirm($marker, []);

                return true;
            }
        }

        // orgaMAX listet die Zahlungen einer Rechnung nicht: Der offene Betrag vor dem Aufruf ist der Vergleichswert.
        $outstanding = $invoices->get(new ID($invoiceId))?->getOutstandingAmount();
        $marker = $this->claim($marker, $entry, self::EXT_TYPE_PAYMENT, $key, ['source' => 'workdiary'] + $payload + [
            'outstanding_before' => $outstanding !== null ? Decimal::ofFloat($outstanding, 2)->getValue() : null,
        ]);

        try {
            $invoices->addPayment(new ID($invoiceId), new InvoicePayment([
                'amount' => $amount->toFloat(),
                // Teilzahlungen kennzeichnet der Aufrufer über `type` (Enum der API).
                'type' => (PaymentType::tryFrom((string) ($payload['type'] ?? '')) ?? PaymentType::PAYMENT)->value,
                'date' => (string) ($payload['date'] ?? ''),
            ]));
        } catch (Throwable $e) {
            if (self::notExecuted($e)) {
                $marker->delete();

                throw $e;
            }

            throw new RuntimeException('Ausgang der Zahlungsmeldung zu Rechnung ' . $invoiceId . ' unklar: Die Wiederholung fragt zuerst bei orgaMAX nach.', 0, $e);
        }

        $this->confirm($marker, []);

        return true;
    }

    /**
     * Ob eine Zahlungsmeldung ohne Antwort angekommen ist, zeigt nur der
     * offene Betrag der Rechnung: unverändert heißt nicht gebucht, um genau
     * den Betrag gesunken heißt gebucht. Alles andere bleibt unklar.
     *
     * @throws RuntimeException solange die Antwort noch kommen kann oder der Vergleich nichts entscheidet
     */
    private function paymentArrived(InvoicesEndpoint $invoices, ExternalReference $marker, string $invoiceId, Decimal $amount): bool {
        $this->awaitOutcome($marker, 'Zahlungsmeldung zu Rechnung ' . $invoiceId);

        $before = $marker->payload['outstanding_before'] ?? null;
        $outstanding = $invoices->get(new ID($invoiceId))?->getOutstandingAmount();
        if (is_string($before) && $before !== '' && $outstanding !== null) {
            $before = Decimal::of($before, 2);
            $now = Decimal::ofFloat($outstanding, 2);
            if ($now->equals($before)) {
                return false;
            }
            if ($now->equals($before->minus($amount))) {
                return true;
            }
        }

        throw new RuntimeException('Zahlungsmeldung zu Rechnung ' . $invoiceId . ' unklar: Der offene Betrag entscheidet es nicht. Bitte in orgaMAX prüfen.');
    }

    /**
     * Merker vor dem Aufruf anlegen bzw. für die erneute Sendung übernehmen;
     * `synced_at` ist im Zustand „unterwegs“ der Zeitpunkt der Sendung.
     *
     * @param array<string, mixed> $payload
     */
    private function claim(?ExternalReference $marker, IntegrationOutboxEntry $entry, string $type, string $externalId, array $payload): ExternalReference {
        $payload['state'] = self::STATE_SENDING;
        if ($marker instanceof ExternalReference) {
            $marker->update(['payload' => $payload, 'synced_at' => now()]);

            return $marker;
        }

        return ExternalReference::create([
            'organization_id' => $entry->organization_id,
            'plugin_id' => OrgaMaxPlugin::ID,
            'external_type' => $type,
            // Am Outbox-Eintrag, nicht an der Verbindung: `extref_unique` lässt je Ziel und Art nur eine Referenz zu,
            // an der einen Verbindung der Organisation scheiterte der zweite Vorgang nach dem Aufruf (MVP-1857).
            'referenceable_type' => $entry->getMorphClass(),
            'referenceable_id' => $entry->getKey(),
            'external_id' => $externalId,
            'payload' => $payload,
            'synced_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $result */
    private function confirm(ExternalReference $marker, array $result): void {
        $payload = $result + (array) $marker->payload;
        unset($payload['state']);
        $marker->update(['payload' => $payload, 'synced_at' => now()]);
    }

    /** Merker ohne Zustand stammen aus der Zeit vor MVP-1862 und gelten als bestätigt. */
    private static function isSending(ExternalReference $marker): bool {
        return ($marker->payload['state'] ?? null) === self::STATE_SENDING;
    }

    /** Eine Anfrage ohne Antwort kann drüben noch laufen: erst nach der Frist nachsehen. */
    private function awaitOutcome(ExternalReference $marker, string $subject): void {
        if ($marker->synced_at === null || $marker->synced_at->gt(now()->subSeconds(self::OUTCOME_GRACE_SECONDS))) {
            throw new RuntimeException($subject . ': Antwort von orgaMAX steht aus, Nachfrage folgt mit der Wiederholung.');
        }
    }

    /** orgaMAX hat den Aufruf sicher nicht ausgeführt: nichts gesendet oder mit 4xx abgelehnt. */
    private static function notExecuted(Throwable $e): bool {
        return $e instanceof InvalidArgumentException
            || ($e instanceof ApiException && $e->getCode() >= 400 && $e->getCode() < 500 && $e->getCode() !== 408);
    }
}
