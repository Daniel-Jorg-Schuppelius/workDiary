<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxOrderConversion.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\OrgaMax\Services;

use APIToolkit\Entities\ID;
use APIToolkit\Exceptions\ApiException;
use Orgamax\API\Endpoints\OrdersEndpoint;
use Orgamax\Entities\Orders\OrderInvoiceData;
use RuntimeException;

/**
 * Welche Rechnung aus einem Auftrag geworden ist — für die Umwandlung über die
 * Outbox ({@see OrgaMaxOutboxDispatcher}) und für das Festschreiben
 * ({@see OrgaMaxDocumentIssuer}). Nennt die Antwort der Umwandlung keine
 * Rechnung, ist sie trotzdem ausgeführt: Die ID wird nachgelesen, ein zweiter
 * Aufruf legte eine zweite Rechnung an.
 */
final class OrgaMaxOrderConversion {
    /** Rechnung aus der Antwort der Umwandlung; leer, wenn orgaMAX sie dort nicht nennt. */
    public static function invoiceIdFrom(?OrderInvoiceData $answer): string {
        return trim((string) ($answer?->getInvoice()?->getId() ?? $answer?->getOrder()?->getInvoiceId()));
    }

    /**
     * Rechnung, die orgaMAX zum Auftrag führt. Laut OpenAPI nennt sie nur die
     * Auftragsliste (`invoiceId`); der Einzelabruf wird trotzdem zuerst
     * gelesen, weil er die Nummer für die Suche liefert.
     *
     * @return string|null null: Der Auftrag trägt keine Rechnung
     *
     * @throws RuntimeException wenn der Auftrag in der Liste fehlt
     * @throws ApiException wenn orgaMAX die Abfrage ablehnt
     */
    public static function invoiceIdOf(OrdersEndpoint $orders, string $orderId): ?string {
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
}
