<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderParking.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Parking;

use App\Enums\Diary\ParkReason;
use App\Enums\Notification\NotificationEvent;
use App\Exceptions\OrderFlowException;
use App\Models\Diary\{DiaryEntry, DiaryEntryEvent, OrderDocumentRequest};
use App\Models\Platform\{Organization, User};
use App\Services\Notification\NotificationDispatcher;
use App\Support\{CarbonFmt, Tz};
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Facades\DB;

/**
 * Parken mit Wiedervorlage (Feature 210, MVP-2046): eine Überlagerung am
 * offenen Auftrag, der Status bleibt. Geparkt bis zu einem Tag oder bis eine
 * Position der Anforderungsliste eingeht; dann ist die Wiedervorlage fällig,
 * der Auftrag erscheint wieder und die zuständige Person wird benachrichtigt.
 * „Parken beenden“ nimmt die Überlagerung weg.
 */
final class OrderParking {
    public const string EVENT_PARKED = 'order.parked';

    public const string EVENT_RESUMED = 'order.resumed';

    public const string EVENT_DUE = 'order.parkDue';

    /** Phase 209 (MVP-2107): eine durch den Eingang verkürzte Wiedervorlage wieder hergestellt. */
    public const string EVENT_RESTORED = 'order.parkRestored';

    /** Ereignisse, die den Stand des Parkens setzen; das jüngste gilt. */
    private const array PARK_EVENTS = [self::EVENT_PARKED, self::EVENT_RESUMED, self::EVENT_DUE, self::EVENT_RESTORED];

    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    /**
     * @param CarbonInterface|null $until Tag der Wiedervorlage (nach heute)
     * @param OrderDocumentRequest|null $trigger offene Position, deren Eingang den Auftrag zurückholt
     */
    public function park(DiaryEntry $entry, User $actor, ParkReason $reason, ?string $note, ?CarbonInterface $until, ?OrderDocumentRequest $trigger = null): DiaryEntry {
        if (($until === null) === ($trigger === null)) {
            throw OrderFlowException::parkEndMissing();
        }

        return DB::transaction(function () use ($entry, $actor, $reason, $note, $until, $trigger): DiaryEntry {
            $locked = $this->lock($entry);
            if (! in_array($locked->status->value, DiaryEntry::openStatusValues(), true)) {
                throw OrderFlowException::orderClosed();
            }
            if ($trigger !== null) {
                $trigger = OrderDocumentRequest::query()->lockForUpdate()->find($trigger->id);
                if ($trigger === null || (int) $trigger->diary_entry_id !== (int) $locked->id || ! $trigger->isOpen()) {
                    throw OrderFlowException::triggerNotOpen();
                }
            }

            OrderDocumentRequest::query()->where('diary_entry_id', $locked->id)->where('is_park_trigger', true)->update(['is_park_trigger' => false]);
            $trigger?->forceFill(['is_park_trigger' => true])->save();
            $note = StringHelper::trimToNull($note);
            $locked->forceFill([
                'parked_until' => $until?->toDateString(),
                'park_reason' => $reason,
                'park_note' => $note,
            ])->save();
            $this->journal($locked, self::EVENT_PARKED, array_filter([
                'reason' => $reason->value,
                'until' => $until?->toDateString(),
                'position_id' => $trigger?->id,
                'position' => $trigger?->title,
            ], static fn (mixed $value): bool => $value !== null), $actor, $note);

            return $locked->refresh();
        });
    }

    /** Parken beenden: von Hand jederzeit; der Grund steht im Verlauf. */
    public function resume(DiaryEntry $entry, ?User $actor, string $cause = 'manual'): DiaryEntry {
        return DB::transaction(function () use ($entry, $actor, $cause): DiaryEntry {
            $locked = $this->lock($entry);
            if (! $locked->isParked()) {
                throw OrderFlowException::notParked();
            }
            $this->clear($locked);
            $this->journal($locked, self::EVENT_RESUMED, ['cause' => $cause], $actor);

            return $locked->refresh();
        });
    }

    /**
     * Die Position, auf die der Auftrag wartet, ist eingegangen, entfallen oder
     * gelöscht: die Wiedervorlage wird heute fällig. Läuft in der Transaktion
     * des Aufrufers, der den Auftrag gesperrt hat.
     */
    public function releaseByPosition(DiaryEntry $locked, OrderDocumentRequest $position): void {
        if (! $position->is_park_trigger || ! $locked->isParkedAway($this->today($locked))) {
            return;
        }
        // Phase 209 (MVP-2107): das alte Datum (leer = bis zum Eingang), damit ein Zurücknehmen es wieder setzen kann.
        $previous = $locked->parked_until?->toDateString();
        $locked->forceFill(['parked_until' => $this->today($locked)->toDateString()])->save();
        $event = $this->journal($locked, self::EVENT_DUE, ['position_id' => $position->id, 'position' => $position->title, 'previous_until' => $previous], null);
        DB::afterCommit(fn () => $this->notifyDue($locked->refresh(), $event));
    }

    /**
     * Phase 209 (MVP-2107): Der Eingang der Position wird zurückgenommen — die
     * Wiedervorlage, die er fällig gemacht hat, gilt wieder wie zuvor. Nur
     * solange danach nichts anderes das Parken geändert hat; Einträge ohne
     * gemerktes Datum (vor Phase 209) bleiben, wie sie sind.
     *
     * @param array<string, mixed> $context weitere Angaben für den Verlauf
     */
    public function restoreReleased(DiaryEntry $entry, OrderDocumentRequest $position, ?User $actor, array $context = []): bool {
        return DB::transaction(function () use ($entry, $position, $actor, $context): bool {
            $locked = $this->lock($entry);
            if (! $locked->isParked()) {
                return false;
            }
            $latest = DiaryEntryEvent::query()->withoutGlobalScopes()
                ->where('diary_entry_id', $locked->id)
                ->whereIn('event', self::PARK_EVENTS)
                ->orderByDesc('id')
                ->first();
            $payload = (array) ($latest->payload ?? []);
            if ($latest === null || $latest->event !== self::EVENT_DUE || (int) ($payload['position_id'] ?? 0) !== (int) $position->id
                || ! array_key_exists('previous_until', $payload)) {
                return false;
            }
            $until = is_string($payload['previous_until']) && $payload['previous_until'] !== '' ? $payload['previous_until'] : null;
            $locked->forceFill(['parked_until' => $until])->save();
            $this->journal($locked, self::EVENT_RESTORED, ['position_id' => $position->id, 'position' => $position->title, 'until' => $until] + $context, $actor);

            return true;
        });
    }

    /**
     * Benachrichtigung „Wiedervorlage fällig“ an die zuständige Person, sonst
     * an die anlegende. Gegenstand ist der jüngste Park-Eintrag im Verlauf:
     * so meldet jede Wiedervorlage genau einmal, auch wenn der Fristen-Scan
     * denselben Auftrag später noch einmal findet.
     */
    public function notifyDue(DiaryEntry $entry, ?DiaryEntryEvent $subject = null): int {
        $subject ??= $this->latestPark($entry);
        if ($subject === null) {
            return 0;
        }
        $affected = User::query()->find($entry->assigned_user_id ?? $entry->user_id);

        return $this->dispatcher->notify(NotificationEvent::DiaryParkDue, $subject, $affected, self::payload($entry), dedup: true);
    }

    /** Jüngster Eintrag „geparkt“, „fällig“ oder „wieder hergestellt“ des Auftrags. */
    public function latestPark(DiaryEntry $entry): ?DiaryEntryEvent {
        return DiaryEntryEvent::query()->withoutGlobalScopes()
            ->where('diary_entry_id', $entry->id)
            ->whereIn('event', [self::EVENT_PARKED, self::EVENT_DUE, self::EVENT_RESTORED])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array{title: string, title_key: string, title_params: array<string, string>, message: string, url: string, due_at: CarbonInterface|null}
     */
    public static function payload(DiaryEntry $entry): array {
        $title = $entry->title !== null && $entry->title !== '' ? $entry->title : '#' . $entry->id;

        return [
            'title' => (string) __('order_flow.notification.park_due', ['title' => $title]),
            'title_key' => 'order_flow.notification.park_due',
            'title_params' => ['title' => $title],
            'message' => trim(implode(' · ', array_filter([$entry->park_reason?->label(), $entry->park_note]))),
            'url' => route('diary.show', $entry),
            'due_at' => $entry->parked_until,
        ];
    }

    /** Text für Anzeige und Liste: „geparkt bis …“ bzw. „bis Eingang …“. */
    public static function describe(DiaryEntry $entry, ?string $triggerTitle = null): string {
        if ($entry->parked_until !== null) {
            return (string) __('order_flow.park.until', ['date' => CarbonFmt::fdate($entry->parked_until)]);
        }

        return (string) __('order_flow.park.until_received', ['position' => $triggerTitle ?? '—']);
    }

    private function clear(DiaryEntry $locked): void {
        OrderDocumentRequest::query()->where('diary_entry_id', $locked->id)->where('is_park_trigger', true)->update(['is_park_trigger' => false]);
        $locked->forceFill(['parked_until' => null, 'park_reason' => null, 'park_note' => null])->save();
    }

    /** @param array<string, mixed> $payload */
    private function journal(DiaryEntry $locked, string $event, array $payload, ?User $actor, ?string $note = null): DiaryEntryEvent {
        /** @var DiaryEntryEvent $row */
        $row = $locked->record($event, $payload, $actor, extra: [
            'from_status' => $locked->status->slug(),
            'to_status' => $locked->status->slug(),
            'actor_kind' => $actor !== null ? 'user' : 'system',
            'note' => $note,
        ]);

        return $row;
    }

    private function lock(DiaryEntry $entry): DiaryEntry {
        /** @var DiaryEntry $locked */
        $locked = DiaryEntry::query()->lockForUpdate()->findOrFail($entry->id);

        return $locked;
    }

    private function today(DiaryEntry $entry): \Carbon\CarbonImmutable {
        $organization = Organization::query()->find($entry->organization_id);

        return Tz::today($organization instanceof Organization ? $organization : null);
    }
}
