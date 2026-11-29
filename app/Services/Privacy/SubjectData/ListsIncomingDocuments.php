<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ListsIncomingDocuments.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Invoicing\IncomingEInvoice;

/**
 * Belege des Rechnungseingangs, die einer Partei zugeordnet sind. Der Mailtext
 * steht nicht in den Zeilen — er kann Angaben Dritter tragen; die Auskunft
 * nennt, wie viele Belege einen tragen.
 *
 * @mixin AbstractSubjectSection
 */
trait ListsIncomingDocuments {
    /**
     * @param  'supplier_id'|'customer_id'  $partyColumn
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, details?: array<string, int|string>, columns?: array<string, string>, rows?: list<list<string|null>>}
     */
    protected function incomingDocumentsFamily(int $organizationId, string $partyColumn, int $partyId): array {
        $query = IncomingEInvoice::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where($partyColumn, $partyId);
        $withMailText = (clone $query)->whereNotNull('mail_body')->count();

        return $this->family(
            'incoming_einvoices',
            (string) __('Rechnungseingang'),
            $query,
            'received_at',
            details: $withMailText > 0 ? [(string) __('dsar.export.incoming_mail_texts') => $withMailText] : [],
            columns: [
                'received_at' => (string) __('Eingegangen am'),
                'kind' => (string) __('Art'),
                'invoice_number' => (string) __('Nummer'),
                'issue_date' => (string) __('Belegdatum'),
                'status' => (string) __('Status'),
                'amount_gross' => (string) __('Betrag'),
                'sender_email' => (string) __('Absender'),
            ],
        );
    }
}
