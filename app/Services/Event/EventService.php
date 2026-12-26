<?php
/*
 * Created on   : Thu May 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EventService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Event;

use App\Enums\Event\{EventStatus, ParticipantRole, ParticipantStatus};
use App\Models\Calendar\Event;
use App\Models\Facility\Room;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Schreibender API-Pfad rund um Event. Bündelt Transaktion + Raumbuchung
 * + Teilnehmer-Sync + Reminder-Scheduling + optionale Serien-Materialisierung,
 * damit Controller schlank bleiben.
 */
class EventService {
    public function __construct(
        private readonly RoomBookingService $rooms,
        private readonly ReminderService $reminders,
        private readonly RecurrenceService $recurrence,
    ) {}

    /**
     * @param array<string, mixed>                                              $data         Event-Felder (fillable).
     * @param array<int, array{room_id:int, started_at?:string|Carbon, ended_at?:string|Carbon, setup_minutes_before?:int, teardown_minutes_after?:int}> $rooms
     * @param array<int, array{user_id:int, role?:string, status?:string}>     $participants
     */
    public function create(array $data, array $rooms = [], array $participants = []): Event {
        return DB::transaction(function () use ($data, $rooms, $participants): Event {
            $event = Event::create($data);

            foreach ($rooms as $row) {
                /** @var Room $room */
                $room = Room::findOrFail($row['room_id']);
                $start = isset($row['started_at']) ? Carbon::parse($row['started_at']) : $event->started_at;
                $end = isset($row['ended_at']) ? Carbon::parse($row['ended_at']) : $event->ended_at;
                $this->rooms->attach(
                    $event,
                    $room,
                    $start,
                    $end,
                    (int) ($row['setup_minutes_before'] ?? 0),
                    (int) ($row['teardown_minutes_after'] ?? 0),
                );
            }

            $this->syncParticipants($event, $participants);

            if (! empty($event->recurrence_rule)) {
                // Frisch gelesen: Spalten mit Vorgabe der Datenbank fehlen sonst im Modell und gingen leer an die Instanzen.
                $this->recurrence->materialize($event->refresh());
            }

            $this->reminders->scheduleFor($event);

            return $event->fresh(['rooms', 'participants', 'reminders']) ?? $event;
        });
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>>|null $rooms        null = Räume nicht antasten
     * @param array<int, array<string, mixed>>|null $participants null = Teilnehmer nicht antasten
     * @param string|null $version Stand, den das Formular gezeigt hat ({@see Event::version()}); weicht er ab, hat jemand anderes inzwischen geändert
     *
     * @throws ValidationException bei einer Änderung durch jemand anderen
     */
    public function update(Event $event, array $data, ?array $rooms = null, ?array $participants = null, ?string $version = null): Event {
        return DB::transaction(function () use ($event, $data, $rooms, $participants, $version): Event {
            $current = Event::query()->whereKey($event->getKey())->lockForUpdate()->firstOrFail();
            if ($version !== null && ! hash_equals($current->version(), $version)) {
                throw ValidationException::withMessages(['version' => __('calendar_sharing.conflict')]);
            }
            $event->setRawAttributes($current->getAttributes())->syncOriginal();
            $before = $event->getRawOriginal();
            $event->update($data);
            $this->recurrence->followMaster($event, $before);

            if ($rooms !== null) {
                $event->rooms()->detach();
                foreach ($rooms as $row) {
                    /** @var Room $room */
                    $room = Room::findOrFail($row['room_id']);
                    $start = isset($row['started_at']) ? Carbon::parse($row['started_at']) : $event->started_at;
                    $end = isset($row['ended_at']) ? Carbon::parse($row['ended_at']) : $event->ended_at;
                    $this->rooms->attach(
                        $event,
                        $room,
                        $start,
                        $end,
                        (int) ($row['setup_minutes_before'] ?? 0),
                        (int) ($row['teardown_minutes_after'] ?? 0),
                    );
                }
            }

            if ($participants !== null) {
                /** @var array<int, array{user_id:int, role?:string, status?:string}> $participants */
                $this->syncParticipants($event, $participants);
            }

            $this->reminders->scheduleFor($event);

            return $event->fresh(['rooms', 'participants', 'reminders']) ?? $event;
        });
    }

    public function cancel(Event $event, ?string $reason = null): Event {
        return DB::transaction(function () use ($event, $reason): Event {
            $event->update([
                'status' => EventStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);
            $this->recurrence->cancelFutureOccurrences($event, $reason);

            return $event;
        });
    }

    /** Instanz löschen hinterlässt eine Ausnahme am Master; Master löschen nimmt die künftigen Instanzen mit. */
    public function delete(Event $event): void {
        DB::transaction(function () use ($event): void {
            if ($event->series_id !== null) {
                $this->recurrence->excludeOccurrence($event);
            } else {
                $this->recurrence->deleteFutureOccurrences($event);
            }
            $event->delete();
        });
    }

    /**
     * Eingaben sind Wandzeit in der Zeitzone des Termins, gespeichert wird UTC (MVP-823).
     * Ganztägig deckt die Ortstage von 00:00 bis 23:59:59 ab — so trifft der
     * Termin jeden Tagesfilter ({@see Event::scopeOnDays()}) und bleibt über
     * einen Zeitwechsel ganztägig.
     *
     * @param array<string, mixed> $data mit `started_at`, `ended_at`, optional `is_all_day`
     * @return array<string, mixed>
     */
    public function withUtcTimes(array $data, string $timezone): array {
        $start = CarbonImmutable::parse((string) $data['started_at'], $timezone);
        $end = CarbonImmutable::parse((string) $data['ended_at'], $timezone);
        if (! empty($data['is_all_day'])) {
            $start = $start->startOfDay();
            $end = $end->endOfDay();
        }
        $data['timezone'] = $timezone;
        $data['started_at'] = $start->utc()->format('Y-m-d H:i:s');
        $data['ended_at'] = $end->utc()->format('Y-m-d H:i:s');

        return $data;
    }

    /**
     * @param array<int, array{user_id:int, role?:string, status?:string}> $participants
     */
    public function syncParticipants(Event $event, array $participants): void {
        $sync = [];
        foreach ($participants as $row) {
            $sync[(int) $row['user_id']] = [
                'role' => $row['role'] ?? ParticipantRole::Attendee->value,
                'status' => $row['status'] ?? ParticipantStatus::Invited->value,
            ];
        }
        $event->participants()->sync($sync);
    }
}
