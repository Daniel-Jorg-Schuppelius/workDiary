<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WaitingForCustomer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Documents;

use App\Enums\Communication\CommunicationDirection;
use App\Enums\Diary\{DocumentRequestStatus, Status};
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\{Customer, CustomerQuery};
use App\Models\Diary\{DiaryEntry, DiaryEntryEvent, OrderDocumentRequest};
use App\Models\Platform\Organization;
use App\Support\{MorphMap, Tz};
use App\Support\Query\DateRange;
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Database\Eloquent\{Builder, Collection as EloquentCollection};
use Illuminate\Support\Collection;

/**
 * Liste „Wartet auf Kunde“ (Feature 211, MVP-2050): offene Aufträge mit
 * Anforderung oder im Status „Wartet auf Kunde“. Auch Quelle des
 * Übergabezettels (Feature 214) und des Arbeitsvorrats.
 *
 * „Antwort da“ ergibt sich beim Lesen: seit dem letzten Kontakt (Anforderung
 * oder Erinnerung) ist eine Position eingegangen, eine eingehende Notiz am
 * Auftrag oder Kunden oder eine Rückfrage am Auftrag. Die Zeile bleibt, bis
 * die angeforderten Positionen erledigt sind.
 */
final class WaitingForCustomer {
    /**
     * Wartende Aufträge, die ältesten zuerst. Zusatzspalten: `waiting_from`
     * (seit wann), `last_contact_at`, `last_reminder_at`.
     *
     * @return Builder<DiaryEntry>
     */
    public function query(int $organizationId, ?int $assigneeId = null): Builder {
        return DiaryEntry::query()
            ->where('diary_entries.organization_id', $organizationId)
            ->where('diary_entries.is_archived', false)
            ->whereIn('diary_entries.status', DiaryEntry::openStatusValues())
            ->where(static fn (Builder $q) => $q->whereNotNull('diary_entries.waiting_since')->orWhere('diary_entries.status', Status::WaitingCustomer->value))
            ->when($assigneeId !== null, static fn (Builder $q) => $q->where(static fn (Builder $mine) => $mine->where('diary_entries.assigned_user_id', $assigneeId)
                ->orWhere(static fn (Builder $own) => $own->whereNull('diary_entries.assigned_user_id')->where('diary_entries.user_id', $assigneeId))))
            ->select('diary_entries.*')
            ->selectRaw('COALESCE(diary_entries.waiting_since, diary_entries.paused_at, diary_entries.updated_at) as waiting_from')
            ->addSelect([
                'last_contact_at' => self::lastEvent([DocumentRequestMailer::EVENT_REQUESTED, DocumentRequestMailer::EVENT_REMINDED]),
                'last_reminder_at' => self::lastEvent([DocumentRequestMailer::EVENT_REMINDED]),
            ])
            ->orderByRaw('COALESCE(diary_entries.waiting_since, diary_entries.paused_at, diary_entries.updated_at) asc')
            ->orderBy('diary_entries.id');
    }

    /**
     * Erledigtes im Zeitraum: nicht mehr wartende Aufträge, bei denen eine
     * angeforderte Position im Zeitraum eingegangen ist.
     *
     * @return Builder<DiaryEntry>
     */
    public function settledIn(int $organizationId, CarbonInterface|string $from, CarbonInterface|string $to, ?Organization $organization = null): Builder {
        return DiaryEntry::query()
            ->where('organization_id', $organizationId)
            ->whereNull('waiting_since')
            ->where('status', '!=', Status::WaitingCustomer->value)
            ->whereHas('documentRequests', static function (Builder $q) use ($from, $to, $organization): void {
                $q->whereNotNull('requested_at')->where('status', DocumentRequestStatus::Received->value);
                DateRange::whereTimestampBetween($q, 'received_at', $from, $to, $organization);
            })
            ->orderByDesc('updated_at');
    }

    /**
     * Anzeigezeilen: fehlende Positionen, Wartetage nach Ortstag, letzte
     * Erinnerung, Antwortmarker.
     *
     * @param iterable<DiaryEntry> $orders aus {@see query()}
     *
     * @return Collection<int, array{entry: DiaryEntry, missing: list<string>, since: CarbonImmutable|null, days: int|null, last_contact_at: CarbonImmutable|null, last_reminder_at: CarbonImmutable|null, reminder_count: int, answered: bool}>
     */
    public function rows(iterable $orders, ?Organization $organization): Collection {
        $orders = Collection::make($orders)->values();
        if ($orders->isEmpty()) {
            return new Collection;
        }
        $ids = $orders->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $positions = OrderDocumentRequest::query()->whereIn('diary_entry_id', $ids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('diary_entry_id');
        $answered = $this->answered($orders, $positions);
        $today = Tz::today($organization);

        return $orders->map(function (DiaryEntry $entry) use ($positions, $answered, $today, $organization): array {
            $own = $positions->get($entry->id) ?? new EloquentCollection;
            $since = self::time($entry->getAttribute('waiting_from'));

            return [
                'entry' => $entry,
                'missing' => array_values($own->filter(static fn (OrderDocumentRequest $row): bool => $row->isOpen())->map(static fn (OrderDocumentRequest $row): string => $row->title)->all()),
                'since' => $since,
                'days' => $since !== null ? (int) Tz::day($since, $organization)->diffInDays($today) : null,
                'last_contact_at' => self::time($entry->getAttribute('last_contact_at')),
                'last_reminder_at' => self::time($entry->getAttribute('last_reminder_at')),
                'reminder_count' => (int) $own->max('reminder_count'),
                'answered' => isset($answered[(int) $entry->id]),
            ];
        });
    }

    /**
     * Aufträge mit Antwort seit dem letzten Kontakt.
     *
     * @param Collection<int, DiaryEntry> $orders
     * @param Collection<int|string, EloquentCollection<int, OrderDocumentRequest>> $positions
     *
     * @return array<int, true>
     */
    private function answered(Collection $orders, Collection $positions): array {
        $since = [];
        foreach ($orders as $entry) {
            $since[(int) $entry->id] = self::time($entry->getAttribute('last_contact_at')) ?? self::time($entry->getAttribute('waiting_from'));
        }
        $answered = [];
        foreach ($positions as $entryId => $rows) {
            $from = $since[(int) $entryId] ?? null;
            if ($from !== null && $rows->contains(static fn (OrderDocumentRequest $row): bool => $row->received_at !== null && $row->received_at->greaterThan($from))) {
                $answered[(int) $entryId] = true;
            }
        }

        $earliest = Collection::make($since)->filter()->min();
        if ($earliest === null) {
            return $answered;
        }
        $orderAlias = MorphMap::alias(DiaryEntry::class);
        $customerAlias = MorphMap::alias(Customer::class);
        $customerIds = $orders->pluck('customer_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $notes = CommunicationNote::query()
            ->where('direction', CommunicationDirection::Inbound->value)
            ->where('occurred_at', '>', $earliest)
            ->where(static fn (Builder $q) => $q->where(static fn (Builder $o) => $o->where('notable_type', $orderAlias)->whereIn('notable_id', array_keys($since)))
                ->when($customerIds !== [], static fn (Builder $c) => $c->orWhere(static fn (Builder $p) => $p->where('notable_type', $customerAlias)->whereIn('notable_id', $customerIds))))
            ->get(['notable_type', 'notable_id', 'occurred_at']);
        $queries = CustomerQuery::query()
            ->where('subject_type', $orderAlias)
            ->whereIn('subject_id', array_keys($since))
            ->where('created_at', '>', $earliest)
            ->get(['subject_id', 'created_at']);

        foreach ($orders as $entry) {
            $id = (int) $entry->id;
            $from = $since[$id];
            if ($from === null || isset($answered[$id])) {
                continue;
            }
            $byNote = $notes->contains(static fn (CommunicationNote $note): bool => $note->occurred_at->greaterThan($from)
                && ((MorphMap::is($note->notable_type, DiaryEntry::class) && (int) $note->notable_id === $id)
                    || (MorphMap::is($note->notable_type, Customer::class) && (int) $note->notable_id === (int) $entry->customer_id)));
            $byQuery = $queries->contains(static fn (CustomerQuery $query): bool => (int) $query->subject_id === $id && $query->created_at !== null && $query->created_at->greaterThan($from));
            if ($byNote || $byQuery) {
                $answered[$id] = true;
            }
        }

        return $answered;
    }

    /**
     * @param list<string> $events
     *
     * @return Builder<DiaryEntryEvent>
     */
    private static function lastEvent(array $events): Builder {
        return DiaryEntryEvent::query()->withoutGlobalScopes()
            ->selectRaw('MAX(occurred_at)')
            ->whereColumn('diary_entry_events.diary_entry_id', 'diary_entries.id')
            ->whereIn('event', $events);
    }

    private static function time(mixed $value): ?CarbonImmutable {
        return match (true) {
            $value instanceof CarbonInterface => CarbonImmutable::instance($value),
            is_string($value) && $value !== '' => CarbonImmutable::parse($value, 'UTC'),
            default => null,
        };
    }
}
