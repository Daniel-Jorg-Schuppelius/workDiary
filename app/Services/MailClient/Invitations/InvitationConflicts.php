<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvitationConflicts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations;

use App\Models\Calendar\Event;
use App\Models\Facility\Room;
use App\Models\Platform\User;
use App\Services\Event\RoomBookingService;
use App\Services\MailClient\Invitations\Dto\MailInvitation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Was gegen eine Einladung spricht (MVP-2085): eigene Termine im selben
 * Zeitraum und Räume der Organisation, die die Einladung nennt (als
 * Raum-Teilnehmer oder Ort) und die schon belegt sind. Fremde Belegungen
 * erscheinen nur als Anzahl, nie mit Titel. Bei einer Serie zählt das
 * erste Vorkommen.
 */
final class InvitationConflicts {
    private const int MAX_OWN = 5;

    public function __construct(private readonly RoomBookingService $rooms) {}

    /** @return Collection<int, Event> */
    public function own(User $user, MailInvitation $invitation, ?int $ignoreEventId = null): Collection {
        [$from, $to] = $this->window($invitation);
        if ($from === null || $to === null) {
            return new Collection;
        }

        return Event::query()
            ->forUser($user)
            ->inRange($from, $to)
            ->whereNull('cancelled_at')
            ->when($ignoreEventId !== null, static fn ($q) => $q->where('id', '!=', $ignoreEventId)->where(static fn ($s) => $s->whereNull('series_id')->orWhere('series_id', '!=', $ignoreEventId)))
            ->orderBy('started_at')
            ->limit(self::MAX_OWN)
            ->get();
    }

    /** @return list<array{room: Room, busy: int}> */
    public function rooms(MailInvitation $invitation, ?int $ignoreEventId = null): array {
        [$from, $to] = $this->window($invitation);
        $names = $this->roomNames($invitation);
        if ($from === null || $to === null || $names === []) {
            return [];
        }
        $out = [];
        foreach (Room::query()->where('is_active', true)->orderBy('name')->get(['id', 'organization_id', 'name', 'code']) as $room) {
            $keys = array_filter([mb_strtolower(trim((string) $room->name)), mb_strtolower(trim((string) $room->code))]);
            if (array_intersect($keys, $names) === []) {
                continue;
            }
            $out[] = ['room' => $room, 'busy' => $this->rooms->findConflicts($room, $from, $to, 0, 0, $ignoreEventId)->count()];
        }

        return $out;
    }

    /** @return list<string> Namen aus Raum-Teilnehmern und den Teilen des Orts */
    private function roomNames(MailInvitation $invitation): array {
        $names = [];
        foreach ($invitation->rooms() as $room) {
            $names[] = mb_strtolower($room->label());
        }
        foreach (preg_split('/[;,]/', (string) $invitation->location) ?: [] as $part) {
            $names[] = mb_strtolower(trim($part));
        }

        return array_values(array_unique(array_filter($names, static fn (string $name): bool => $name !== '')));
    }

    /** @return array{0: Carbon|null, 1: Carbon|null} UTC */
    private function window(MailInvitation $invitation): array {
        $start = $invitation->start;
        $end = $invitation->lastMoment();
        if ($start === null || $end === null) {
            return [null, null];
        }
        if ($invitation->allDay) {
            $start = $start->startOfDay();
            $end = $end->endOfDay();
        }

        return [Carbon::instance($start)->utc(), Carbon::instance($end)->utc()];
    }
}
