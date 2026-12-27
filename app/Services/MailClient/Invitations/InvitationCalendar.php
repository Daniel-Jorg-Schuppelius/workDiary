<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvitationCalendar.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations;

use App\Enums\Event\{EventType, EventVisibility, ParticipantRole};
use App\Enums\MailClient\MailInvitationResponse;
use App\Models\Calendar\Event;
use App\Models\Platform\User;
use App\Services\Event\{EventService, RecurrenceService};
use App\Services\MailClient\Invitations\Dto\MailInvitation;
use Carbon\CarbonImmutable;

/**
 * Schreibt eine beantwortete Einladung in den eigenen Kalender (MVP-2085):
 * privater Termin der Person, Serie mit ihren Ausnahmen, Teilnahme mit Rolle
 * und Antwort. Nur über {@see EventService}, damit Serien, Erinnerungen und
 * Audit wie bei eigenen Terminen laufen. Rechte und Organisator prüft der Aufrufer.
 */
final class InvitationCalendar {
    public function __construct(
        private readonly EventService $events,
        private readonly RecurrenceService $recurrence,
    ) {}

    public function create(User $user, MailInvitation $invitation, MailInvitationResponse $response, ParticipantRole $role): Event {
        $series = $invitation->isSeries();
        $exceptions = [];
        if ($series) {
            foreach ([...$invitation->exceptionDates, ...array_map(static fn (MailInvitation $o): ?CarbonImmutable => $o->cancelled ? $o->recurrenceId : null, $invitation->overrides)] as $slot) {
                if ($slot instanceof CarbonImmutable) {
                    $exceptions[] = $slot->utc()->format('Y-m-d H:i:s');
                }
            }
        }
        $event = $this->events->create([
            ...$this->attributes($invitation, $response),
            'event_type' => EventType::Meeting->value,
            'visibility' => EventVisibility::Private->value,
            'responsible_user_id' => (int) $user->id,
            'recurrence_rule' => $series ? $invitation->rrule : null,
            'recurrence_exceptions' => $exceptions !== [] ? array_values(array_unique($exceptions)) : null,
        ], [], [$this->participant($user, $role, $response)]);

        if ($series) {
            $this->applyOverrides($event, $user, $invitation, $response, $role);
        }

        return $event;
    }

    /** Neuer Stand desselben Organisators: Zeiten, Titel, Regel und Ausnahmen folgen der Mail. */
    public function update(Event $event, User $user, MailInvitation $invitation, MailInvitationResponse $response, ParticipantRole $role): Event {
        $data = $this->attributes($invitation, $response);
        if ($event->series_id === null) {
            $data['recurrence_rule'] = $invitation->isSeries() ? $invitation->rrule : null;
        }
        $event = $this->events->update($event, $data);
        $this->setParticipant($event, $user, $role, $response);
        if ($event->series_id === null && $invitation->isSeries()) {
            foreach ($invitation->exceptionDates as $slot) {
                $this->drop($event, $slot);
            }
            $this->applyOverrides($event, $user, $invitation, $response, $role);
        }

        return $event;
    }

    /** Gleicher Stand, andere Antwort: nur Teilnahme und Terminstatus. */
    public function answer(Event $event, User $user, MailInvitationResponse $response, ParticipantRole $role): Event {
        $this->events->update($event, ['status' => $response->eventStatus()->value]);
        $this->setParticipant($event, $user, $role, $response);

        return $event;
    }

    /**
     * Geänderte oder einzeln beantwortete Instanz einer angenommenen Serie.
     * Eine noch nicht angelegte Instanz entsteht sofort als Teil der Serie:
     * So findet der nächste Stand sie wieder, und eine Absage der Serie nimmt
     * sie mit. Die erste Instanz ist der Serienkopf selbst und bleibt (null),
     * sonst verschöbe sie die ganze Serie.
     */
    public function instance(Event $master, User $user, MailInvitation $invitation, MailInvitationResponse $response, ParticipantRole $role): ?Event {
        $slot = $invitation->recurrenceId;
        if ($slot === null) {
            return null;
        }
        if (! $response->keepsEvent() || $invitation->cancelled) {
            $this->drop($master, $slot);

            return null;
        }
        $occurrence = $this->occurrence($master, $slot);
        if ($occurrence !== null) {
            return $this->events->update($occurrence, $this->attributes($invitation, $response));
        }
        if ($this->isHead($master, $slot)) {
            return null;
        }

        return $this->events->create([
            ...$this->attributes($invitation, $response),
            'event_type' => $master->event_type->value,
            'visibility' => $master->visibility->value,
            'responsible_user_id' => (int) $user->id,
            'series_id' => (int) $master->id,
            'original_started_at' => $slot->utc()->format('Y-m-d H:i:s'),
        ], [], [$this->participant($user, $role, $response)]);
    }

    public function decline(Event $event): void {
        $this->events->delete($event);
    }

    public function cancel(Event $event): Event {
        return $event->isCancelled() ? $event : $this->events->cancel($event);
    }

    /** Abgesagte Instanz; null, wenn es der Serienkopf ist (bleibt stehen, Hinweis an die Person). */
    public function cancelInstance(Event $master, CarbonImmutable $slot): ?Event {
        $occurrence = $this->occurrence($master, $slot);
        if ($occurrence !== null) {
            return $this->cancel($occurrence);
        }
        if ($this->isHead($master, $slot)) {
            return null;
        }
        $this->recurrence->excludeSlot($master, $slot);

        return $master;
    }

    public function isHead(Event $master, CarbonImmutable $slot): bool {
        return $master->started_at->equalTo($slot);
    }

    /** @return array<string, mixed> */
    private function attributes(MailInvitation $invitation, MailInvitationResponse $response): array {
        $start = $invitation->start ?? CarbonImmutable::now($invitation->timezone);
        $end = $invitation->lastMoment() ?? $start;

        return $this->events->withUtcTimes([
            'title' => $invitation->summary !== '' ? $invitation->summary : (string) __('mailclient_invitations.untitled'),
            'description' => $invitation->description !== '' ? $invitation->description : null,
            'started_at' => $start->format('Y-m-d H:i:s'),
            'ended_at' => $end->format('Y-m-d H:i:s'),
            'is_all_day' => $invitation->allDay,
            'status' => $response->eventStatus()->value,
            'cancelled_at' => null,
            'cancel_reason' => null,
        ], $invitation->timezone);
    }

    /** @return array{user_id: int, role: string, status: string} */
    private function participant(User $user, ParticipantRole $role, MailInvitationResponse $response): array {
        return ['user_id' => (int) $user->id, 'role' => $role->value, 'status' => $response->participantStatus()->value];
    }

    private function setParticipant(Event $event, User $user, ParticipantRole $role, MailInvitationResponse $response): void {
        $row = $this->participant($user, $role, $response);
        $event->participants()->syncWithoutDetaching([$row['user_id'] => ['role' => $row['role'], 'status' => $row['status']]]);
    }

    private function applyOverrides(Event $master, User $user, MailInvitation $invitation, MailInvitationResponse $response, ParticipantRole $role): void {
        foreach ($invitation->overrides as $override) {
            $this->instance($master, $user, $override, $response, $role);
        }
    }

    /** Instanz fällt weg: angelegt wird sie gelöscht (mit Ausnahme am Kopf), sonst nur ausgenommen. */
    private function drop(Event $master, CarbonImmutable $slot): void {
        $occurrence = $this->occurrence($master, $slot);
        if ($occurrence !== null) {
            $this->events->delete($occurrence);
        } elseif (! $this->isHead($master, $slot)) {
            $this->recurrence->excludeSlot($master, $slot);
        }
    }

    private function occurrence(Event $master, CarbonImmutable $slot): ?Event {
        return Event::query()
            ->where('series_id', $master->getKey())
            ->where('original_started_at', $slot->utc()->format('Y-m-d H:i:s'))
            ->first();
    }
}
