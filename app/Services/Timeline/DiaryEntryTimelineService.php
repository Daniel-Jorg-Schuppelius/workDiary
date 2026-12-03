<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DiaryEntryTimelineService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Timeline;

use App\Enums\Diary\Status;
use App\Enums\Invoicing\InvoiceStatus;
use App\Enums\Procedure\ProcedureRunStatus;
use App\Enums\Protocol\ProtocolEventType;
use App\Models\Audit\AuditLog;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OpenIssueEvent};
use App\Models\Document\Document;
use App\Models\Invoicing\Invoice;
use App\Models\Material\MaterialUsage;
use App\Models\Platform\User;
use App\Models\Procedure\ProcedureRun;
use App\Models\Protocol\ProtocolEvent;
use App\Models\Sales\Quote;
use App\Models\Shipping\Shipment;
use App\Models\Time\TimeEntry;
use App\Services\Licensing\FeatureFlagResolver;
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Support\Facades\{Gate, URL};
use Illuminate\Support\Str;

/**
 * Auftrags-Timeline (MVP-010, ../WorkDiary-Architecture/konzepte/auftrags-timeline.md): aggregiert read-only
 * und on demand alle relevanten Ereignisse eines Auftrags (DiaryEntry) aus den
 * Originaltabellen — pro Quelle genau EINE Query, danach mergen + sortieren.
 * Gleiche Bauart wie {@see \App\Services\Asset\AssetTimelineService}.
 *
 * Rechte: vertrauliche Kommunikationsnotizen werden über den
 * `visibleTo`-Scope (Logik der CommunicationNotePolicy) ganz weggelassen;
 * Quellen ohne viewAny-Recht des Betrachters entfallen komplett.
 */
class DiaryEntryTimelineService {
    /** Kanonische Filtergruppen (Ereignistypen) der Timeline. */
    public const array TYPES = [
        'status',
        'time',
        'comment',
        'attachment',
        'protocol',
        'material',
        'openIssue',
        'communication',
        'document',
        'procedure',
        // Dienstmittel/Assets (Feature 009 Akzeptanz 1; Vollaudit 2026-07, M5).
        'asset',
    ];

    /**
     * Kanonische Filtergruppen der vollwertigen Kunden-Timeline (MVP-340):
     * alle kundenbezogenen Quellen über die Aufträge des Kunden hinweg plus
     * kundendirekte Objekte (Rechnungen, Angebote, Versand).
     */
    public const array CUSTOMER_TYPES = [
        'order',
        'protocol',
        'communication',
        'document',
        'invoice',
        'quote',
        'shipment',
    ];

    /**
     * Lebenszyklus-Ereignisse der Protokolle; Item-/Foto-Events bleiben
     * bewusst draußen (Rauschen, vgl. Spec §7 Gruppierung).
     */
    private const array PROTOCOL_EVENTS = [
        ProtocolEventType::Created,
        ProtocolEventType::RequestedReview,
        ProtocolEventType::ReturnedToDraft,
        ProtocolEventType::Signed,
        ProtocolEventType::Archived,
        ProtocolEventType::SupersededBy,
    ];

    /** Leseobergrenze je Quelle, sobald ein Filter nach dem Laden aussortiert. */
    private const int FILTER_SCAN_CAP = 1000;

    public function __construct(private readonly FeatureFlagResolver $featureFlags) {}

    /**
     * @param  list<string>|null  $types  Filtergruppen aus {@see self::TYPES} (null/leer = alle)
     * @param  TimelineFilter|null  $filter  Zeitraum, Person, „nur kundenrelevant“ (MVP-1596); mit Filter kommt `actors` dazu
     * @return array{items: list<TimelineItem>, hasMore: bool, actors?: array<int, string>}
     */
    public function forDiaryEntry(DiaryEntry $entry, User $viewer, ?array $types = null, int $limit = 50, int $offset = 0, ?TimelineFilter $filter = null): array {
        $types = array_values(array_intersect($types ?? [], self::TYPES)) ?: self::TYPES;
        $limit = max(1, min(500, $limit));
        // Pro Quelle reicht offset+limit+1: mehr Einträge einer Quelle können
        // nach dem Merge nie auf der Seite landen; +1 für den hasMore-Blick.
        // Mit Filter fällt nach dem Laden noch weg, deshalb liest jede Quelle bis zur Obergrenze.
        $cap = $filter !== null ? max(self::FILTER_SCAN_CAP, $offset + $limit + 1) : $offset + $limit + 1;

        $items = [];
        $sources = [
            'status' => fn(): array => $this->statusItems($entry, $cap),
            'time' => fn(): array => $this->timeItems($entry, $viewer, $cap),
            'comment' => fn(): array => $this->commentItems($entry, $cap),
            'attachment' => fn(): array => $this->attachmentItems($entry, $cap),
            'protocol' => fn(): array => $this->protocolItems($entry, $cap),
            'material' => fn(): array => $this->materialItems($entry, $cap),
            'openIssue' => fn(): array => $this->openIssueItems($entry, $viewer, $cap),
            'communication' => fn(): array => $this->communicationItems($entry, $viewer, $cap),
            'document' => fn(): array => $this->documentItems($entry, $viewer, $cap),
            'procedure' => fn(): array => $this->procedureItems($entry, $cap),
            'asset' => fn(): array => $this->assetItems($entry, $cap),
        ];

        foreach ($sources as $type => $loader) {
            if (in_array($type, $types, true)) {
                $items = array_merge($items, $loader());
            }
        }

        if ($filter === null) {
            return self::sortAndSlice($items, $limit, $offset);
        }

        // Die Personenauswahl zeigt alle, die im gewählten Ausschnitt vorkommen — vor dem Personenfilter.
        $items = array_values(array_filter($items, fn (TimelineItem $item): bool => $filter->matches($item, withActor: false)));
        $actors = [];
        foreach ($items as $item) {
            if ($item->actorId !== null && $item->actor !== null) {
                $actors[$item->actorId] = $item->actor;
            }
        }
        asort($actors, SORT_NATURAL | SORT_FLAG_CASE);
        $items = array_values(array_filter($items, fn (TimelineItem $item): bool => $filter->matches($item)));

        return self::sortAndSlice($items, $limit, $offset) + ['actors' => $actors];
    }

    /**
     * Vollwertige Kunden-Timeline (MVP-340): aggregiert alle kundenbezogenen
     * Quellen nach dem TYPES-/Loader-Muster der Auftrags-Timeline — Aufträge
     * (angelegt/abgeschlossen), Protokoll-Lebenszyklen über die Aufträge des
     * Kunden, Kommunikationsnotizen (visibleTo), Dokumente, Rechnungen und
     * Angebote (je viewAny-Gate) sowie Versandaufträge.
     *
     * @param  list<string>|null  $types  Filtergruppen aus {@see self::CUSTOMER_TYPES} (null/leer = alle)
     * @return array{items: list<TimelineItem>, hasMore: bool}
     */
    public function forCustomer(Customer $customer, User $viewer, ?array $types = null, int $limit = 50, int $offset = 0): array {
        $types = array_values(array_intersect($types ?? [], self::CUSTOMER_TYPES)) ?: self::CUSTOMER_TYPES;
        $limit = max(1, min(500, $limit));
        $cap = $offset + $limit + 1;

        $items = [];
        $sources = [
            'order' => fn(): array => $this->customerOrderItems($customer, $viewer, $cap),
            'protocol' => fn(): array => $this->customerProtocolItems($customer, $cap),
            'communication' => fn(): array => $this->customerCommunicationItems($customer, $viewer, $cap),
            'document' => fn(): array => $this->customerDocumentItems($customer, $viewer, $cap),
            'invoice' => fn(): array => $this->customerInvoiceItems($customer, $viewer, $cap),
            'quote' => fn(): array => $this->customerQuoteItems($customer, $viewer, $cap),
            'shipment' => fn(): array => $this->customerShipmentItems($customer, $cap),
        ];

        foreach ($sources as $type => $loader) {
            if (in_array($type, $types, true)) {
                $items = array_merge($items, $loader());
            }
        }

        return self::sortAndSlice($items, $limit, $offset);
    }

    /** @return list<TimelineItem> */
    private function customerOrderItems(Customer $customer, User $viewer, int $cap): array {
        $items = [];

        // Wie DiaryEntryPolicy::view: ohne `diary.viewAny` nur eigene Aufträge —
        // sonst zeigte die Kundenseite Links, die im 403 enden.
        foreach (DiaryEntry::query()->where('customer_id', $customer->id)->visibleInBulkTo($viewer)->with('user:id,name')->latest('created_at')->limit($cap)->get() as $entry) {
            $items[] = new TimelineItem(
                id: 'order:' . $entry->id,
                type: 'order',
                icon: 'add_circle',
                occurredAt: $entry->created_at,
                actor: $entry->user?->name,
                actorId: $entry->user?->id,
                title: (string) __('timeline.event.order_created'),
                summary: $entry->title ?: Str::limit((string) $entry->content, 80),
                url: route('diary.show', $entry),
                visibility: TimelineItem::VISIBILITY_CUSTOMER,
            );
        }

        foreach (DiaryEntry::query()->where('customer_id', $customer->id)->visibleInBulkTo($viewer)->whereIn('status', [
            Status::Completed->value,
            Status::AcceptedFinal->value,
            Status::Invoiced->value,
        ])->with('user:id,name')->latest('updated_at')->limit($cap)->get() as $entry) {
            $items[] = new TimelineItem(
                id: 'order-done:' . $entry->id,
                type: 'order',
                icon: 'task_alt',
                occurredAt: $entry->end_at ?? $entry->updated_at,
                actor: $entry->user?->name,
                actorId: $entry->user?->id,
                title: (string) __('timeline.event.order_completed'),
                summary: $entry->title ?: Str::limit((string) $entry->content, 80),
                url: route('diary.show', $entry),
                visibility: TimelineItem::VISIBILITY_CUSTOMER,
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function customerProtocolItems(Customer $customer, int $cap): array {
        $entryIds = DiaryEntry::query()->where('customer_id', $customer->id)->select('id');

        $items = [];
        $events = ProtocolEvent::query()
            ->whereHas('protocol', function ($q) use ($entryIds): void {
                $q->where('subject_type', (new DiaryEntry())->getMorphClass())->whereIn('subject_id', $entryIds);
            })
            ->whereIn('event', self::PROTOCOL_EVENTS)
            ->with(['actor:id,name', 'protocol:id,title,visibility'])
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($events as $event) {
            $items[] = new TimelineItem(
                id: 'protocol-event:' . $event->id,
                type: 'protocol',
                icon: match ($event->event) {
                    ProtocolEventType::Signed => 'verified',
                    ProtocolEventType::Archived, ProtocolEventType::SupersededBy => 'inventory_2',
                    default => 'description',
                },
                occurredAt: $event->created_at,
                actor: $event->actor?->name,
                actorId: $event->actor?->id,
                title: $this->eventLabel($event->event),
                summary: $event->protocol?->title,
                visibility: $event->protocol?->visibility->value ?? TimelineItem::VISIBILITY_INTERNAL,
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function customerCommunicationItems(Customer $customer, User $viewer, int $cap): array {
        if (! Gate::forUser($viewer)->allows('viewAny', CommunicationNote::class)) {
            return [];
        }

        $entryIds = DiaryEntry::query()->where('customer_id', $customer->id)->select('id');
        $items = [];
        $notes = CommunicationNote::query()
            ->where(function ($q) use ($customer, $entryIds): void {
                $q->where(fn($sub) => $sub->where('notable_type', MorphMap::alias(Customer::class))->where('notable_id', $customer->id))
                    ->orWhere(fn($sub) => $sub->where('notable_type', MorphMap::alias(DiaryEntry::class))->whereIn('notable_id', $entryIds));
            })
            ->visibleTo($viewer)
            ->with('creator:id,name')
            ->latest('occurred_at')
            ->limit($cap)
            ->get();

        foreach ($notes as $note) {
            $items[] = $this->communicationItem($note, route('customers.show', $customer) . '#communication-notes');
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function customerDocumentItems(Customer $customer, User $viewer, int $cap): array {
        if (! $this->canSeeDocuments($viewer)) {
            return [];
        }

        $entryIds = DiaryEntry::query()->where('customer_id', $customer->id)->select('id');
        $items = [];
        $documents = Document::query()
            ->visibleTo($viewer)
            ->where(function ($q) use ($customer, $entryIds): void {
                $q->where(fn($sub) => $sub->where('documentable_type', MorphMap::alias(Customer::class))->where('documentable_id', $customer->id))
                    ->orWhere(fn($sub) => $sub->where('documentable_type', MorphMap::alias(DiaryEntry::class))->whereIn('documentable_id', $entryIds));
            })
            ->with('creator:id,name')
            ->latest('created_at')
            ->limit($cap)
            ->get();

        foreach ($documents as $document) {
            $items[] = $this->documentItem($document, route('customers.show', $customer) . '#documents');
        }

        return $items;
    }

    /**
     * Rechnungsereignisse des Kunden (lokale {@see Invoice}; externe Faktura
     * bleibt beim führenden Programm — Rechnungshoheit).
     *
     * @return list<TimelineItem>
     */
    private function customerInvoiceItems(Customer $customer, User $viewer, int $cap): array {
        if (! Gate::forUser($viewer)->allows('viewAny', Invoice::class)) {
            return [];
        }

        $items = [];
        $invoices = Invoice::query()
            ->where('customer_id', $customer->id)
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($invoices as $invoice) {
            $issued = $invoice->status !== InvoiceStatus::Draft;
            $items[] = new TimelineItem(
                id: 'invoice:' . $invoice->id,
                type: 'invoice',
                icon: 'receipt_long',
                occurredAt: $invoice->issued_on ?? $invoice->created_at,
                actor: null,
                title: (string) __($issued ? 'timeline.event.invoice_issued' : 'timeline.event.invoice_draft'),
                summary: (string) $invoice->number,
                url: route('invoices.show', $invoice),
                dateOnly: $invoice->issued_on !== null,
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function customerQuoteItems(Customer $customer, User $viewer, int $cap): array {
        if (! Gate::forUser($viewer)->allows('viewAny', Quote::class)) {
            return [];
        }

        $items = [];
        $quotes = Quote::query()
            ->where('customer_id', $customer->id)
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($quotes as $quote) {
            $items[] = new TimelineItem(
                id: 'quote:' . $quote->id,
                type: 'quote',
                icon: 'request_quote',
                occurredAt: $quote->created_at,
                actor: null,
                title: (string) __('timeline.event.quote_created'),
                summary: (string) $quote->number,
                url: route('quotes.show', $quote),
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function customerShipmentItems(Customer $customer, int $cap): array {
        // Versandaufträge zu Auslieferungen an diesen Kunden (Feature 059, Rang 20).
        $items = [];
        $shipments = Shipment::query()
            ->whereHas('delivery', fn ($q) => $q->where('customer_id', $customer->id))
            ->latest('created_at')
            ->limit($cap)
            ->get();

        foreach ($shipments as $shipment) {
            $items[] = new TimelineItem(
                id: 'shipment:' . $shipment->id,
                type: 'shipment',
                icon: 'local_shipping',
                occurredAt: $shipment->created_at,
                actor: strtoupper((string) $shipment->carrier),
                title: (string) __('timeline.event.shipment', ['status' => $shipment->status->label()]),
                summary: $shipment->tracking_number !== null && $shipment->tracking_number !== ''
                    ? (string) __('timeline.event.shipment_tracking', ['number' => $shipment->tracking_number])
                    : null,
                visibility: TimelineItem::VISIBILITY_CUSTOMER,
            );
        }

        return $items;
    }

    /**
     * Mergen + chronologisch absteigend sortieren + paginieren.
     * Öffentlich (statisch, pure) für den Unit-Test des Merge-/Sortier-Kerns.
     *
     * @param  list<TimelineItem>  $items
     * @return array{items: list<TimelineItem>, hasMore: bool}
     */
    public static function sortAndSlice(array $items, int $limit, int $offset = 0): array {
        usort($items, static function (TimelineItem $a, TimelineItem $b): int {
            // null-Zeitpunkte ans Ende, danach stabile Sekundärsortierung über die Kennung.
            $left = $b->occurredAt?->getTimestamp() ?? PHP_INT_MIN;
            $right = $a->occurredAt?->getTimestamp() ?? PHP_INT_MIN;

            return $left <=> $right ?: strcmp($a->id, $b->id);
        });

        return [
            'items' => array_slice($items, $offset, $limit),
            'hasMore' => count($items) > $offset + $limit,
        ];
    }

    /** @return list<TimelineItem> */
    private function statusItems(DiaryEntry $entry, int $cap): array {
        // Statuswechsel stecken in den generischen Auditable-Events
        // (`updated` mit before/after.status); `created` liefert die Anlage.
        $logs = AuditLog::query()
            ->where('auditable_type', MorphMap::stableKey($entry::class))
            ->where('auditable_id', $entry->getKey())
            ->whereIn('event', ['created', 'updated'])
            ->with('user:id,name')
            ->latest('created_at')
            ->latest('id')
            // großzügiger Puffer: updated-Logs ohne Statuswechsel werden unten verworfen
            ->limit(max(200, $cap * 4))
            ->get();

        $items = [];
        foreach ($logs as $log) {
            $changes = (array) $log->getAttribute('changes');

            if ($log->event === 'created') {
                $items[] = new TimelineItem(
                    id: 'audit:' . $log->id,
                    type: 'status',
                    icon: 'add_circle',
                    occurredAt: $log->created_at,
                    actor: $log->user?->name,
                    actorId: $log->user?->id,
                    title: (string) __('timeline.event.order_created'),
                    summary: null,
                    url: route('diary.show', $entry),
                    visibility: TimelineItem::VISIBILITY_CUSTOMER,
                );

                continue;
            }

            $before = data_get($changes, 'before.status');
            $after = data_get($changes, 'after.status');
            if ($after === null || $before === $after) {
                continue;
            }

            $items[] = new TimelineItem(
                id: 'audit:' . $log->id,
                type: 'status',
                icon: 'flag',
                occurredAt: $log->created_at,
                actor: $log->user?->name,
                actorId: $log->user?->id,
                title: (string) __('timeline.event.status_changed'),
                summary: $this->statusLabel($before) . ' → ' . $this->statusLabel($after),
                url: route('diary.show', $entry),
                visibility: TimelineItem::VISIBILITY_CUSTOMER,
            );

            if (count($items) >= $cap) {
                break;
            }
        }

        return $items;
    }

    private function statusLabel(mixed $value): string {
        if ($value === null) {
            return '—';
        }

        return Status::tryFrom((int) $value)?->label() ?? (string) $value;
    }

    /** @return list<TimelineItem> */
    private function timeItems(DiaryEntry $entry, User $viewer, int $cap): array {
        $items = [];
        $timeEntries = TimeEntry::query()
            ->where('diary_entry_id', $entry->id)
            ->visibleTo($viewer)
            ->with('user:id,name')
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($timeEntries as $timeEntry) {
            $duration = \App\Support\Formats::duration((int) $timeEntry->minutes, 'clock');
            $items[] = new TimelineItem(
                id: 'time:' . $timeEntry->id,
                type: 'time',
                icon: 'schedule',
                occurredAt: $timeEntry->created_at,
                actor: $timeEntry->user?->name,
                actorId: $timeEntry->user?->id,
                title: (string) __('timeline.event.time_entry_added'),
                summary: trim($duration . ($timeEntry->description ? ' — ' . $timeEntry->description : '')),
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function commentItems(DiaryEntry $entry, int $cap): array {
        $items = [];
        $comments = $entry->comments()
            ->reorder()
            ->with('user:id,name')
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($comments as $comment) {
            $items[] = new TimelineItem(
                id: 'comment:' . $comment->id,
                type: 'comment',
                icon: 'chat_bubble',
                occurredAt: $comment->created_at,
                actor: $comment->user?->name,
                actorId: $comment->user?->id,
                title: (string) __('timeline.event.comment_added'),
                summary: Str::limit((string) $comment->body, 120),
                url: route('diary.show', $entry) . '#comments',
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function attachmentItems(DiaryEntry $entry, int $cap): array {
        $items = [];
        $attachments = $entry->attachments()
            ->with('uploader:id,name')
            ->latest('created_at')
            ->limit($cap)
            ->get();

        foreach ($attachments as $attachment) {
            $items[] = new TimelineItem(
                id: 'attachment:' . $attachment->id,
                type: 'attachment',
                icon: 'attach_file',
                occurredAt: $attachment->created_at,
                actor: $attachment->uploader?->name,
                actorId: $attachment->uploader?->id,
                title: (string) __('timeline.event.attachment_added'),
                summary: $attachment->original_name,
                // Der Download prüft die Signatur — ein nackter Link endet im 403.
                url: URL::signedRoute('attachments.download', $attachment),
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function protocolItems(DiaryEntry $entry, int $cap): array {
        $items = [];
        $events = ProtocolEvent::query()
            ->whereHas('protocol', function ($q) use ($entry): void {
                $q->where('subject_type', $entry->getMorphClass())->where('subject_id', $entry->getKey());
            })
            ->whereIn('event', self::PROTOCOL_EVENTS)
            ->with(['actor:id,name', 'protocol:id,title,visibility'])
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($events as $event) {
            $items[] = new TimelineItem(
                id: 'protocol-event:' . $event->id,
                type: 'protocol',
                icon: match ($event->event) {
                    ProtocolEventType::Signed => 'verified',
                    ProtocolEventType::Archived, ProtocolEventType::SupersededBy => 'inventory_2',
                    default => 'description',
                },
                occurredAt: $event->created_at,
                actor: $event->actor?->name,
                actorId: $event->actor?->id,
                title: $this->eventLabel($event->event),
                summary: $event->protocol?->title,
                visibility: $event->protocol?->visibility->value ?? TimelineItem::VISIBILITY_INTERNAL,
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function materialItems(DiaryEntry $entry, int $cap): array {
        $items = [];
        $usages = MaterialUsage::query()
            ->whereIn('timesheet_id', TimeEntry::query()
                ->where('diary_entry_id', $entry->id)
                ->whereNotNull('timesheet_id')
                ->select('timesheet_id'))
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($usages as $usage) {
            $items[] = new TimelineItem(
                id: 'material:' . $usage->id,
                type: 'material',
                icon: 'package_2',
                occurredAt: $usage->created_at,
                actor: null,
                title: (string) __('timeline.event.material_added'),
                // Die Menge aus dem Wertobjekt: (string) Quantity trägt die Einheit schon —
                // daraus wurde „2.500 Stk Stk".
                summary: NumberHelper::trimTrailingZeros($usage->quantity?->getValue()->format() ?? '0', ',') . ' ' . $usage->unit . ' — ' . $usage->description,
            );
        }

        return $items;
    }

    /**
     * Dienstmittel-Ausgaben auf den Auftrag (asset_assignments.diary_entry_id;
     * Feature 009 Akzeptanz 1 — Vollaudit 2026-07, M5).
     *
     * @return list<TimelineItem>
     */
    private function assetItems(DiaryEntry $entry, int $cap): array {
        $items = [];
        $assignments = \App\Models\Asset\AssetAssignment::query()
            ->where('diary_entry_id', $entry->id)
            ->with(['asset:id,name', 'assignedToUser:id,name'])
            ->latest('checked_out_at')
            ->limit($cap)
            ->get();

        foreach ($assignments as $assignment) {
            $items[] = new TimelineItem(
                id: 'asset-assignment:' . $assignment->id,
                type: 'asset',
                icon: 'construction',
                occurredAt: $assignment->checked_out_at,
                actor: $assignment->assignedToUser?->name,
                actorId: $assignment->assignedToUser?->id,
                title: (string) __('timeline.event.asset_issued'),
                summary: (string) ($assignment->asset->name ?? '—'),
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function openIssueItems(DiaryEntry $entry, User $viewer, int $cap): array {
        $items = [];
        $events = OpenIssueEvent::query()
            ->whereHas('openIssue', function ($q) use ($entry, $viewer): void {
                $q->where('subject_type', $entry->getMorphClass())->where('subject_id', $entry->getKey())->visibleTo($viewer);
            })
            ->with(['actor:id,name', 'openIssue:id,title,visibility'])
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($events as $event) {
            $items[] = new TimelineItem(
                id: 'issue-event:' . $event->id,
                type: 'openIssue',
                icon: match ($event->event->value) {
                    'issue.completed' => 'check_circle',
                    'issue.created' => 'error_outline',
                    default => 'adjust',
                },
                occurredAt: $event->created_at,
                actor: $event->actor?->name,
                actorId: $event->actor?->id,
                title: $this->eventLabel($event->event->value),
                summary: $event->openIssue?->title,
                url: route('diary.show', $entry) . '#open-issues',
                visibility: $event->openIssue?->visibility->value ?? TimelineItem::VISIBILITY_INTERNAL,
            );
        }

        return $items;
    }

    /** @return list<TimelineItem> */
    private function communicationItems(DiaryEntry $entry, User $viewer, int $cap): array {
        if (! Gate::forUser($viewer)->allows('viewAny', CommunicationNote::class)) {
            return [];
        }

        $items = [];
        $notes = $entry->communicationNotes()
            ->reorder()
            ->visibleTo($viewer)
            ->with('creator:id,name')
            ->latest('occurred_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($notes as $note) {
            $items[] = $this->communicationItem($note, route('diary.show', $entry) . '#communication-notes');
        }

        return $items;
    }

    private function communicationItem(CommunicationNote $note, string $url): TimelineItem {
        return new TimelineItem(
            id: 'communication:' . $note->id,
            type: 'communication',
            icon: 'forum',
            occurredAt: $note->occurred_at,
            actor: $note->creator?->name,
            actorId: $note->creator?->id,
            title: (string) __('timeline.event.communication_added'),
            summary: trim($note->type->label() . ' — ' . $note->subject),
            url: $url,
            visibility: $note->visibility->value,
        );
    }

    /** @return list<TimelineItem> */
    private function documentItems(DiaryEntry $entry, User $viewer, int $cap): array {
        if (! $this->canSeeDocuments($viewer)) {
            return [];
        }

        $items = [];
        $documents = Document::query()
            ->visibleTo($viewer)
            ->where('documentable_type', $entry->getMorphClass())
            ->where('documentable_id', $entry->getKey())
            ->with('creator:id,name')
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($documents as $document) {
            $items[] = $this->documentItem($document, route('diary.show', $entry) . '#documents');
        }

        return $items;
    }

    private function documentItem(Document $document, string $url): TimelineItem {
        return new TimelineItem(
            id: 'document:' . $document->id,
            type: 'document',
            icon: 'folder_open',
            occurredAt: $document->created_at,
            actor: $document->creator?->name,
            actorId: $document->creator?->id,
            title: (string) __('timeline.event.document_linked'),
            summary: $document->title . ' (' . $document->document_type->label() . ')',
            url: $url,
        );
    }

    /**
     * Prozedurläufe am Auftrag (MVP-340): ein Item je Lauf mit dem jeweils
     * jüngsten Lebenszyklus-Zeitpunkt (abgeschlossen/abgebrochen/gestartet).
     *
     * @return list<TimelineItem>
     */
    private function procedureItems(DiaryEntry $entry, int $cap): array {
        $items = [];
        $runs = ProcedureRun::query()
            ->where('subject_type', $entry->getMorphClass())
            ->where('subject_id', $entry->getKey())
            ->with(['templateVersion.template:id,name', 'assignee:id,name'])
            ->latest('created_at')
            ->latest('id')
            ->limit($cap)
            ->get();

        foreach ($runs as $run) {
            $titleKey = match ($run->status) {
                ProcedureRunStatus::Completed => 'timeline.event.procedure_run_completed',
                ProcedureRunStatus::Aborted => 'timeline.event.procedure_run_aborted',
                default => 'timeline.event.procedure_run_started',
            };

            $templateName = (string) ($run->templateVersion?->template->name ?? '');

            $items[] = new TimelineItem(
                id: 'procedure-run:' . $run->id,
                type: 'procedure',
                icon: match ($run->status) {
                    ProcedureRunStatus::Completed => 'verified',
                    ProcedureRunStatus::Aborted => 'cancel',
                    default => 'play_circle',
                },
                occurredAt: $run->completed_at ?? $run->aborted_at ?? $run->started_at ?? $run->created_at,
                actor: $run->assignee?->name,
                actorId: $run->assignee?->id,
                title: (string) __($titleKey),
                summary: $templateName !== ''
                    ? $templateName . ' — ' . $run->status->label()
                    : $run->status->label(),
                url: route('procedure-runs.show', $run),
            );
        }

        return $items;
    }

    private function canSeeDocuments(User $viewer): bool {
        return Gate::forUser($viewer)->allows('viewAny', Document::class)
            && $this->featureFlags->isEnabled('module.documents');
    }

    /**
     * Label für fachliche Event-Schlüssel (protocol.*, issue.*) mit Fallback
     * auf den rohen Schlüssel, falls (noch) keine Übersetzung existiert.
     */
    private function eventLabel(string $event): string {
        $key = 'timeline.event.' . $event;
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : $event;
    }
}
