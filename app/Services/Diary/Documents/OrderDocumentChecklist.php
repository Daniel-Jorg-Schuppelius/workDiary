<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderDocumentChecklist.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Documents;

use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus, OrderReadiness};
use App\Exceptions\OrderFlowException;
use App\Models\Diary\{CustomerDocumentExpectation, DiaryEntry, OrderDocumentRequest};
use App\Models\Document\Document;
use App\Models\Platform\User;
use App\Services\Diary\Parking\OrderParking;
use App\Support\Period\PeriodKey;
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Anforderungsliste am Auftrag (Feature 211, MVP-2049): erwartete Unterlagen
 * aus dem Datenblatt des Kunden, aus dem Vorjahr oder von Hand. Jede Änderung
 * einer Position führt die Startklar-Ampel (MVP-2047) und das Warten auf den
 * Kunden nach; der Auftrag wird dafür zuerst gesperrt, dann die Position.
 */
final class OrderDocumentChecklist {
    public const string EVENT_RECEIVED = 'order.documentReceived';

    public const string EVENT_WAIVED = 'order.documentWaived';

    public function __construct(private readonly OrderParking $parking) {}

    /**
     * Zeilen des Datenblatts für den Auftrag: die des Kunden für die Leistung,
     * ohne solche die Vorlagen der Organisation. Zeilen ohne Produktgruppe
     * gelten für jede Produktgruppe der Eintragsart.
     *
     * @return Collection<int, CustomerDocumentExpectation>
     */
    public function expectationsFor(DiaryEntry $entry): Collection {
        if ($entry->entry_type_id === null) {
            return new Collection;
        }
        $group = $entry->productGroupCode();
        $rows = CustomerDocumentExpectation::query()
            ->where('organization_id', $entry->organization_id)
            ->where('entry_type_id', $entry->entry_type_id)
            ->where('is_active', true)
            ->where(static fn ($q) => $q->whereNull('product_group_code')->when($group !== null, static fn ($q) => $q->orWhere('product_group_code', $group)))
            ->where(static fn ($q) => $q->whereNull('customer_id')->when($entry->customer_id !== null, static fn ($q) => $q->orWhere('customer_id', $entry->customer_id)))
            ->orderBy('sort_order')->orderBy('id')
            ->get();
        $own = $rows->filter(static fn (CustomerDocumentExpectation $row): bool => $row->customer_id !== null);

        return ($own->isNotEmpty() ? $own : $rows->filter(static fn (CustomerDocumentExpectation $row): bool => $row->customer_id === null))->values();
    }

    /**
     * Positionen aus dem Datenblatt übernehmen. Was schon am Auftrag steht,
     * entfällt; eine Zeile mit Periodenart nur einmal je Periode und Kunde.
     * Auch Andockstelle für Routinen, die Aufträge anlegen.
     */
    public function seedFromExpectations(DiaryEntry $entry, ?User $actor = null): int {
        $expectations = $this->expectationsFor($entry);
        if ($expectations->isEmpty()) {
            return 0;
        }

        return $this->onLocked($entry, function (DiaryEntry $locked) use ($expectations, $actor): int {
            $present = OrderDocumentRequest::query()->where('diary_entry_id', $locked->id)->pluck('customer_document_expectation_id')->filter()->map(static fn ($id): int => (int) $id)->all();
            $sort = $this->nextSort($locked);
            $added = 0;
            foreach ($expectations as $expectation) {
                if (in_array((int) $expectation->id, $present, true) || $this->coveredInPeriod($locked, $expectation)) {
                    continue;
                }
                $this->create($locked, [
                    'customer_document_expectation_id' => $expectation->id,
                    'title' => $expectation->title,
                    'note' => $expectation->note,
                    'is_important' => $expectation->is_important,
                ], $sort++, $actor);
                $added++;
            }

            return $added;
        });
    }

    /**
     * „Vorjahr übernehmen“: die Positionen des letzten anderen Auftrags des
     * Kunden für dieselbe Leistung (bei Serien derselben Regel) als neue,
     * erwartete Positionen; gleichnamige entfallen.
     */
    public function copyFromPrevious(DiaryEntry $entry, ?User $actor = null): int {
        $previous = $this->previousOrder($entry);
        if ($previous === null) {
            return 0;
        }
        $source = OrderDocumentRequest::query()->where('diary_entry_id', $previous->id)->orderBy('sort_order')->orderBy('id')->get();

        return $this->onLocked($entry, function (DiaryEntry $locked) use ($source, $actor): int {
            $titles = OrderDocumentRequest::query()->where('diary_entry_id', $locked->id)->pluck('title')->map(static fn ($t): string => mb_strtolower(trim((string) $t)))->all();
            $sort = $this->nextSort($locked);
            $added = 0;
            foreach ($source as $row) {
                $key = mb_strtolower(trim($row->title));
                if (in_array($key, $titles, true)) {
                    continue;
                }
                $titles[] = $key;
                $this->create($locked, [
                    'customer_document_expectation_id' => $row->customer_document_expectation_id,
                    'title' => $row->title,
                    'note' => $row->note,
                    'is_important' => $row->is_important,
                ], $sort++, $actor);
                $added++;
            }

            return $added;
        });
    }

    /** Letzter anderer Auftrag des Kunden für dieselbe Leistung mit Anforderungsliste. */
    public function previousOrder(DiaryEntry $entry): ?DiaryEntry {
        if ($entry->customer_id === null || $entry->entry_type_id === null) {
            return null;
        }
        $group = $entry->productGroupCode();
        $candidates = DiaryEntry::query()
            ->where('organization_id', $entry->organization_id)
            ->where('customer_id', $entry->customer_id)
            ->where('entry_type_id', $entry->entry_type_id)
            ->whereKeyNot($entry->id)
            ->when($entry->recurrence_rule_id !== null, static fn ($q) => $q->where('recurrence_rule_id', $entry->recurrence_rule_id))
            ->whereExists(static fn ($q) => $q->selectRaw('1')->from('order_document_requests')->whereColumn('order_document_requests.diary_entry_id', 'diary_entries.id'))
            ->with('classifications')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return $candidates->first(static fn (DiaryEntry $candidate): bool => $candidate->productGroupCode() === $group);
    }

    /** @param array{title: string, note?: string|null, is_important?: bool} $data */
    public function add(DiaryEntry $entry, array $data, ?User $actor = null): OrderDocumentRequest {
        return $this->onLocked($entry, fn (DiaryEntry $locked): OrderDocumentRequest => $this->create($locked, $data, $this->nextSort($locked), $actor));
    }

    /** @param array{title: string, note?: string|null, is_important?: bool} $data */
    public function update(OrderDocumentRequest $position, array $data, ?User $actor = null): OrderDocumentRequest {
        return $this->onPosition($position, function (DiaryEntry $locked, OrderDocumentRequest $row) use ($data, $actor): OrderDocumentRequest {
            $row->forceFill([
                'title' => trim($data['title']),
                'note' => StringHelper::trimToNull($data['note'] ?? null),
                'is_important' => (bool) ($data['is_important'] ?? false),
                'updated_by' => $actor?->id,
            ])->save();

            return $row;
        });
    }

    public function remove(OrderDocumentRequest $position, ?User $actor = null): void {
        $this->onPosition($position, function (DiaryEntry $locked, OrderDocumentRequest $row): void {
            $this->parking->releaseByPosition($locked, $row);
            $row->delete();
        });
    }

    /**
     * Position eingegangen — einzige Stelle für jeden Weg: von Hand, aus der
     * Mail-Ablage (Feature 215) oder aus der Portal-Checkliste (Feature 218).
     * Ein schon erledigter Eingang bleibt unverändert.
     */
    public function markReceived(OrderDocumentRequest $position, DocumentReceiptSource $via, ?User $actor = null, ?Document $document = null, ?CarbonInterface $at = null): OrderDocumentRequest {
        if ($document !== null && (int) $document->organization_id !== (int) $position->organization_id) {
            throw OrderFlowException::foreignOrder();
        }

        return $this->onPosition($position, function (DiaryEntry $locked, OrderDocumentRequest $row) use ($via, $actor, $document, $at): OrderDocumentRequest {
            if ($row->status === DocumentRequestStatus::Received) {
                return $row;
            }
            $this->guardStatusChange($row, DocumentRequestStatus::Received);
            $row->forceFill([
                'status' => DocumentRequestStatus::Received,
                'received_at' => CarbonImmutable::instance($at ?? now()),
                'received_via' => $via,
                'document_id' => $document->id ?? $row->document_id,
                'updated_by' => $actor?->id,
            ])->save();
            $this->journal($locked, self::EVENT_RECEIVED, ['position_id' => $row->id, 'position' => $row->title, 'via' => $via->value], $actor);
            $this->parking->releaseByPosition($locked, $row);

            return $row;
        });
    }

    public function waive(OrderDocumentRequest $position, ?User $actor = null, ?string $note = null): OrderDocumentRequest {
        return $this->onPosition($position, function (DiaryEntry $locked, OrderDocumentRequest $row) use ($actor, $note): OrderDocumentRequest {
            $this->guardStatusChange($row, DocumentRequestStatus::Waived);
            $note = StringHelper::trimToNull($note);
            $row->forceFill(['status' => DocumentRequestStatus::Waived, 'note' => $note ?? $row->note, 'updated_by' => $actor?->id])->save();
            $this->journal($locked, self::EVENT_WAIVED, ['position_id' => $row->id, 'position' => $row->title], $actor, $note);
            $this->parking->releaseByPosition($locked, $row);

            return $row;
        });
    }

    /** Eingang oder Verzicht zurücknehmen: wieder offen, angefordert bleibt angefordert. */
    public function reopen(OrderDocumentRequest $position, ?User $actor = null): OrderDocumentRequest {
        return $this->onPosition($position, function (DiaryEntry $locked, OrderDocumentRequest $row) use ($actor): OrderDocumentRequest {
            $target = $row->requested_at !== null ? DocumentRequestStatus::Requested : DocumentRequestStatus::Expected;
            $this->guardStatusChange($row, $target);
            $row->forceFill(['status' => $target, 'received_at' => null, 'received_via' => null, 'document_id' => null, 'updated_by' => $actor?->id])->save();

            return $row;
        });
    }

    /**
     * Ampel und Warten aus den Positionen neu setzen; der Aufrufer hält die
     * Sperre des Auftrags. Ohne Zeitstempel und Ereignisse: beides sind
     * abgeleitete Felder für Listen.
     */
    public function refresh(DiaryEntry $locked): void {
        $rows = OrderDocumentRequest::query()->where('diary_entry_id', $locked->id)->toBase()->get(['status', 'is_important']);
        $open = $rows->filter(static fn (object $row): bool => in_array($row->status, DocumentRequestStatus::openValues(), true));
        $readiness = OrderReadiness::assess($rows->count(), $open->count(), $open->filter(static fn (object $row): bool => (bool) $row->is_important)->count());
        $changes = ['readiness' => $readiness?->value];
        if ($locked->waiting_since !== null && ! $open->contains(static fn (object $row): bool => $row->status === DocumentRequestStatus::Requested->value)) {
            $changes['waiting_since'] = null;
        }
        DiaryEntry::query()->whereKey($locked->id)->toBase()->update($changes);
        $locked->forceFill($changes)->syncOriginalAttributes(array_keys($changes));
    }

    /**
     * @template T
     *
     * @param callable(DiaryEntry): T $work
     *
     * @return T
     */
    public function onLocked(DiaryEntry $entry, callable $work): mixed {
        return DB::transaction(function () use ($entry, $work): mixed {
            /** @var DiaryEntry $locked */
            $locked = DiaryEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $result = $work($locked);
            $this->refresh($locked);

            return $result;
        });
    }

    /**
     * @template T
     *
     * @param callable(DiaryEntry, OrderDocumentRequest): T $work
     *
     * @return T
     */
    private function onPosition(OrderDocumentRequest $position, callable $work): mixed {
        return DB::transaction(function () use ($position, $work): mixed {
            /** @var DiaryEntry $locked */
            $locked = DiaryEntry::query()->lockForUpdate()->findOrFail($position->diary_entry_id);
            /** @var OrderDocumentRequest $row */
            $row = OrderDocumentRequest::query()->lockForUpdate()->findOrFail($position->id);
            $result = $work($locked, $row);
            $this->refresh($locked);
            if ($result instanceof OrderDocumentRequest) {
                $position->setRawAttributes($result->getAttributes())->syncOriginal();
            }

            return $result;
        });
    }

    /** @param array{customer_document_expectation_id?: int|null, title: string, note?: string|null, is_important?: bool} $data */
    private function create(DiaryEntry $locked, array $data, int $sort, ?User $actor): OrderDocumentRequest {
        return OrderDocumentRequest::query()->create([
            'organization_id' => $locked->organization_id,
            'diary_entry_id' => $locked->id,
            'customer_document_expectation_id' => $data['customer_document_expectation_id'] ?? null,
            'title' => trim($data['title']),
            'note' => StringHelper::trimToNull($data['note'] ?? null),
            'is_important' => (bool) ($data['is_important'] ?? false),
            'status' => DocumentRequestStatus::Expected,
            'sort_order' => $sort,
            'created_by' => $actor?->id,
            'updated_by' => $actor?->id,
        ]);
    }

    private function nextSort(DiaryEntry $locked): int {
        return (int) OrderDocumentRequest::query()->where('diary_entry_id', $locked->id)->max('sort_order') + 1;
    }

    /** Hat ein anderer Auftrag des Kunden in derselben Periode diese Zeile schon? */
    private function coveredInPeriod(DiaryEntry $entry, CustomerDocumentExpectation $expectation): bool {
        if ($expectation->period_kind === null || $entry->customer_id === null) {
            return false;
        }
        $period = PeriodKey::containing($expectation->period_kind, $this->referenceDay($entry));
        $others = DiaryEntry::query()
            ->where('organization_id', $entry->organization_id)
            ->where('customer_id', $entry->customer_id)
            ->whereKeyNot($entry->id)
            ->whereIn('id', OrderDocumentRequest::query()->select('diary_entry_id')->where('customer_document_expectation_id', $expectation->id))
            ->get(['id', 'period_key', 'due_date', 'start_at', 'created_at']);

        return $others->contains(fn (DiaryEntry $other): bool => $period->contains($this->referenceDay($other)));
    }

    private function referenceDay(DiaryEntry $entry): CarbonInterface {
        return $entry->period_key?->start() ?? $entry->due_date ?? $entry->start_at ?? $entry->created_at ?? now();
    }

    private function guardStatusChange(OrderDocumentRequest $row, DocumentRequestStatus $to): void {
        if (! $row->status->canTransitionTo($to)) {
            throw OrderFlowException::statusChange($row->status, $to);
        }
    }

    /** @param array<string, mixed> $payload */
    private function journal(DiaryEntry $locked, string $event, array $payload, ?User $actor, ?string $note = null): void {
        $locked->record($event, $payload, $actor, extra: [
            'from_status' => $locked->status->slug(),
            'to_status' => $locked->status->slug(),
            'actor_kind' => $actor !== null ? 'user' : 'system',
            'note' => $note,
        ]);
    }
}
