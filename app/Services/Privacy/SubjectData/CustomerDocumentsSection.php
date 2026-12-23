<?php
/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerDocumentsSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Customer\{Customer, ForeignCustomer};
use App\Models\Diary\{CustomerDocumentExpectation, DiaryEntry, OrderDocumentRequest};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\User;
use App\Models\Reselling\{ResaleLicenseAssignment, ResaleSubscription};
use App\Models\Sales\Quote;
use Illuminate\Database\Eloquent\Model;

/** Beleg- und Kontoverknüpfungen des Kunden — Zähler + Zeitraum je Familie, dazu angeforderte Unterlagen. */
class CustomerDocumentsSection extends AbstractSubjectSection {
    use ListsIncomingDocuments;

    public function key(): string {
        return 'documents';
    }

    public function title(): string {
        return __('Belege & Konten (Übersicht)');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        $this->expect($subject, Customer::class);
        /** @var Customer $c */
        $c = $subject;
        $orgId = (int) $c->organization_id;

        return ['families' => [
            $this->family(
                'invoices',
                __('Rechnungen'),
                Invoice::query()->withoutGlobalScopes()->where('organization_id', $orgId)->where('customer_id', $c->id),
                'created_at',
                columns: ['issued_on' => __('Belegdatum'), 'number' => __('Nummer'), 'status' => __('Status'), 'total' => __('Betrag'), 'currency' => __('Währung')],
            ),
            $this->family(
                'quotes',
                __('Angebote'),
                Quote::query()->withoutGlobalScopes()->where('organization_id', $orgId)->where('customer_id', $c->id),
                'created_at',
                columns: ['created_at' => __('Datum'), 'number' => __('Nummer'), 'status' => __('Status'), 'total' => __('Betrag')],
            ),
            // Lizenzverkäufe (MVP-1024): nur Zuordnung und Datum, nie Schlüssel.
            $this->family(
                'resale_license_assignments',
                __('resale.license.dsar.family'),
                ResaleLicenseAssignment::query()->withoutGlobalScopes()->where('organization_id', $orgId)->where('customer_id', $c->id),
                'sold_on',
                columns: ['sold_on' => __('resale.license.field.sold_on'), 'invoice_reference' => __('resale.license.field.invoice_reference'), 'ended_at' => __('resale.license.field.ended')],
            ),
            // Abos des Kunden und der Endkunden, die er als Partner hält: Produkt, Menge, Laufzeit.
            $this->family(
                'resale_subscriptions',
                __('resale.dsar.subscriptions'),
                ResaleSubscription::query()->withoutGlobalScopes()->where('organization_id', $orgId)
                    ->where(static fn($q) => $q->where('customer_id', $c->id)
                        ->orWhereIn('foreign_customer_id', ForeignCustomer::query()->withoutGlobalScopes()->where('customer_id', $c->id)->select('id'))),
                'starts_on',
                columns: ['starts_on' => __('resale.field.starts_on'), 'label' => __('resale.field.label'), 'quantity' => __('resale.field.quantity'), 'status' => __('Status'), 'ends_on' => __('resale.field.ends_on')],
            ),
            // Kundeneingänge aus dem Portal (Feature 162): Nummer, Betreff, Stand.
            $this->family(
                'customer_intakes',
                __('customer_intake.title'),
                \App\Models\Customer\CustomerIntake::query()->withoutGlobalScopes()->where('organization_id', $orgId)->where('customer_id', $c->id),
                'created_at',
                columns: ['created_at' => __('Datum'), 'number' => __('Nummer'), 'subject' => __('customer_intake.field.subject'), 'status' => __('Status')],
            ),
            // Eingangsbelege, die dem Kunden zugeordnet sind (Gutschriften, Belege mit dem Kunden als Gegenpartei).
            $this->incomingDocumentsFamily($orgId, 'customer_id', (int) $c->id),
            // Unterlagen anfordern (Feature 211): Datenblatt je Leistung und Positionen an Aufträgen.
            $this->documentExpectations($orgId, (int) $c->id),
            $this->documentRequests($orgId, (int) $c->id),
            $this->family(
                'portal_users',
                __('Portal-Konten'),
                User::query()->where('organization_id', $orgId)->where('customer_id', $c->id),
                'created_at',
            ),
        ]];
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function documentExpectations(int $orgId, int $customerId): array {
        $expectations = CustomerDocumentExpectation::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->where('customer_id', $customerId)
            ->with(['entryType' => static fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('created_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'customer_document_expectations',
            (string) __('order_flow.privacy.expectations'),
            [
                'created_at' => (string) __('order_flow.privacy.column.created_at'),
                'service' => (string) __('order_flow.privacy.column.service'),
                'product_group' => (string) __('order_flow.privacy.column.product_group'),
                'title' => (string) __('order_flow.privacy.column.title'),
                'note' => (string) __('order_flow.privacy.column.note'),
                'important' => (string) __('order_flow.privacy.column.important'),
                'period' => (string) __('order_flow.privacy.column.period'),
                'active' => (string) __('order_flow.privacy.column.active'),
            ],
            $expectations,
            fn (CustomerDocumentExpectation $expectation): array => [
                $this->str($expectation->created_at),
                $this->str($expectation->entryType?->label),
                $this->str($expectation->product_group_code),
                $this->str($expectation->title),
                $this->str($expectation->note),
                $this->str($expectation->is_important),
                $this->str($expectation->period_kind) ?? (string) __('order_flow.checklist.every_order'),
                $this->str($expectation->is_active),
            ],
            static fn (CustomerDocumentExpectation $expectation): mixed => $expectation->created_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function documentRequests(int $orgId, int $customerId): array {
        $requests = OrderDocumentRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereIn('diary_entry_id', DiaryEntry::query()->withoutGlobalScopes()->where('organization_id', $orgId)->where('customer_id', $customerId)->select('id'))
            ->with(['diaryEntry' => static fn ($query) => $query->withoutGlobalScopes()->select(['id', 'title'])])
            ->orderBy('created_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'order_document_requests',
            (string) __('order_flow.privacy.requests'),
            [
                'order' => (string) __('order_flow.privacy.column.order'),
                'title' => (string) __('order_flow.privacy.column.title'),
                'note' => (string) __('order_flow.privacy.column.note'),
                'important' => (string) __('order_flow.privacy.column.important'),
                'status' => (string) __('order_flow.privacy.column.status'),
                'requested_at' => (string) __('order_flow.privacy.column.requested_at'),
                'reminded_at' => (string) __('order_flow.privacy.column.reminded_at'),
                'reminder_count' => (string) __('order_flow.privacy.column.reminder_count'),
                'received_at' => (string) __('order_flow.privacy.column.received_at'),
                'received_via' => (string) __('order_flow.privacy.column.received_via'),
            ],
            $requests,
            fn (OrderDocumentRequest $request): array => [
                $this->str($request->diaryEntry?->title),
                $this->str($request->title),
                $this->str($request->note),
                $this->str($request->is_important),
                $this->str($request->status),
                $this->str($request->requested_at),
                $this->str($request->reminded_at),
                $this->str($request->reminder_count),
                $this->str($request->received_at),
                $this->str($request->received_via),
            ],
            static fn (OrderDocumentRequest $request): mixed => $request->requested_at ?? $request->created_at,
        );
    }
}
