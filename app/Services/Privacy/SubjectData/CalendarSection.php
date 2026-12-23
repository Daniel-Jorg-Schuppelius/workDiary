<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Enums\Event\EventVisibility;
use App\Models\Calendar\{AppointmentRequest, AvailabilityWindow, CalendarShare, Event, EventParticipant, EventReminder};
use App\Models\MailClient\MailInvitationLink;
use App\Models\Platform\User;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Database\Eloquent\{Builder, Collection, Model};

/**
 * Kalender (MVP-2093, Phase 208). Beschäftigte: eigene Termine und Teilnahmen
 * mit Beschreibung, Antworten auf Einladungen, Freigaben, Verfügbarkeiten,
 * eigene Erinnerungen und zugewiesene Terminanfragen. Private Termine anderer,
 * an denen sie teilnehmen, stehen mit Inhalt darin; die Verantwortlichen
 * erfahren es ohne Inhalt ({@see DisclosesPrivateRecords}).
 *
 * Die Beschreibung eines Termins aus einer Einladungsmail ist kopierter
 * Mailtext und bleibt draußen, ebenso Zugangs- und Absagelinks. Externe
 * Betroffene erhalten ihre Terminanfragen (Adresse als Eingeladene, Portal).
 */
class CalendarSection extends AbstractSubjectSection implements DisclosesPrivateRecords {
    use NamesMailboxes;

    /** Textfelder eines Termins; leer, wenn er aus einer Einladungsmail stammt. */
    private const array DESCRIPTION_FIELDS = ['description', 'topic', 'external_contact_note', 'cancel_reason'];

    private const int ID_CHUNK = 1000;

    public function key(): string {
        return 'calendar';
    }

    public function title(): string {
        return (string) __('calendar.privacy.title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        $organizationId = (int) $subject->getAttribute('organization_id');
        if (! $subject instanceof User || $subject->isCustomer()) {
            return ['families' => [$this->requestsOfInvitee($organizationId, $subject)]];
        }
        $userId = (int) $subject->id;

        return ['families' => [
            $this->events($organizationId, $userId),
            $this->participations($organizationId, $userId),
            $this->invitations($organizationId, $userId),
            $this->shares('calendar_shares_granted', (string) __('calendar.privacy.family.shares_granted'), $organizationId, 'owner_user_id', $userId, 'grantee_user_id'),
            $this->shares('calendar_shares_received', (string) __('calendar.privacy.family.shares_received'), $organizationId, 'grantee_user_id', $userId, 'owner_user_id'),
            $this->availability($organizationId, $userId),
            $this->reminders($organizationId, $userId),
            $this->assignedRequests($organizationId, $userId),
        ]];
    }

    public function privateRecordOwners(Model $subject): array {
        if (! $subject instanceof User || $subject->isCustomer()) {
            return [];
        }
        /** @var array<int, int> $owners */
        $owners = $this->participationQuery((int) $subject->organization_id, (int) $subject->id)
            ->where('events.visibility', EventVisibility::Private->value)
            ->whereNotNull('events.responsible_user_id')
            ->where('events.responsible_user_id', '!=', (int) $subject->id)
            ->toBase()->reorder()->groupBy('events.responsible_user_id')
            ->selectRaw('events.responsible_user_id as owner_id, COUNT(*) as cnt')
            ->pluck('cnt', 'owner_id')->map(static fn (mixed $count): int => (int) $count)->all();

        return $owners;
    }

    /** @return array<string, string> */
    private static function descriptionColumns(): array {
        return [
            'description' => (string) __('calendar.privacy.column.description'),
            'topic' => (string) __('calendar.privacy.column.topic'),
            'external_contact_note' => (string) __('calendar.privacy.column.external_contact_note'),
            'cancel_reason' => (string) __('calendar.privacy.column.cancel_reason'),
        ];
    }

    /**
     * @param  array<int, true>  $fromInvitation
     * @return list<string|null>
     */
    private function descriptionOf(?Event $event, array $fromInvitation): array {
        if ($event === null || isset($fromInvitation[(int) $event->id])) {
            return array_fill(0, count(self::DESCRIPTION_FIELDS), null);
        }

        return array_map(fn (string $field): ?string => $this->str($event->getAttribute($field)), self::DESCRIPTION_FIELDS);
    }

    /**
     * Termine, die aus einer Einladungsmail entstanden sind (irgendeine Person).
     *
     * @param  array<int>  $eventIds
     * @return array<int, true>
     */
    private function fromInvitation(array $eventIds): array {
        $linked = [];
        foreach (array_chunk(array_values(array_unique($eventIds)), self::ID_CHUNK) as $chunk) {
            foreach (MailInvitationLink::query()->withoutGlobalScopes()->whereIn('event_id', $chunk)->distinct()->pluck('event_id') as $id) {
                $linked[(int) $id] = true;
            }
        }

        return $linked;
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function events(int $organizationId, int $userId): array {
        $events = Event::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('responsible_user_id', $userId)
            ->orderBy('started_at')->orderBy('id')
            ->get();
        $fromInvitation = $this->fromInvitation(array_map('intval', $events->modelKeys()));

        return $this->rowFamily(
            'events',
            (string) __('calendar.privacy.family.events'),
            [
                'started_at' => (string) __('calendar.privacy.column.started_at'),
                'ended_at' => (string) __('calendar.privacy.column.ended_at'),
                'title' => (string) __('calendar.privacy.column.title'),
                'event_type' => (string) __('calendar.privacy.column.type'),
                'visibility' => (string) __('calendar.privacy.column.visibility'),
                'status' => (string) __('calendar.privacy.column.status'),
                'cancelled_at' => (string) __('calendar.privacy.column.cancelled_at'),
                ...self::descriptionColumns(),
            ],
            $events,
            fn (Event $event): array => [
                $this->str($event->started_at),
                $this->str($event->ended_at),
                $this->str($event->title),
                $this->str($event->event_type),
                $this->str($event->visibility),
                $this->str($event->status),
                $this->str($event->cancelled_at),
                ...$this->descriptionOf($event, $fromInvitation),
            ],
            static fn (Event $event): mixed => $event->started_at,
        );
    }

    /** @return Builder<EventParticipant> */
    private function participationQuery(int $organizationId, int $userId): Builder {
        return EventParticipant::query()->withoutGlobalScopes()
            ->join('events', 'events.id', '=', 'event_user.event_id')
            ->where('events.organization_id', $organizationId)
            ->where('event_user.user_id', $userId);
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function participations(int $organizationId, int $userId): array {
        $participations = $this->participationQuery($organizationId, $userId)
            ->select('event_user.*')
            ->with(['event' => static fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('events.started_at')->orderBy('event_user.id')
            ->get();
        $fromInvitation = $this->fromInvitation(array_map('intval', $participations->pluck('event_id')->all()));

        return $this->rowFamily(
            'event_participations',
            (string) __('calendar.privacy.family.participations'),
            [
                'started_at' => (string) __('calendar.privacy.column.started_at'),
                'title' => (string) __('calendar.privacy.column.title'),
                'role' => (string) __('calendar.privacy.column.role'),
                'status' => (string) __('calendar.privacy.column.status'),
                'responded_at' => (string) __('calendar.privacy.column.responded_at'),
                'attended_at' => (string) __('calendar.privacy.column.attended_at'),
                'note' => (string) __('calendar.privacy.column.note'),
                ...self::descriptionColumns(),
            ],
            $participations,
            fn (EventParticipant $participation): array => [
                $this->str($participation->event?->started_at),
                $this->str($participation->event?->title),
                $this->str($participation->role),
                $this->str($participation->status),
                $this->str($participation->responded_at),
                $this->str($participation->attended_at),
                $this->str($participation->notes),
                ...$this->descriptionOf($participation->event, $fromInvitation),
            ],
            static fn (EventParticipant $participation): mixed => $participation->event?->started_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function invitations(int $organizationId, int $userId): array {
        $links = MailInvitationLink::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('attendee_user_id', $userId)
            ->with(['event' => static fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('responded_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'mail_invitation_links',
            (string) __('calendar.privacy.family.invitations'),
            [
                'responded_at' => (string) __('calendar.privacy.column.responded_at'),
                'organizer' => (string) __('calendar.privacy.column.organizer'),
                'response' => (string) __('calendar.privacy.column.response'),
                'event' => (string) __('calendar.privacy.column.event'),
                'location' => (string) __('calendar.privacy.column.location'),
                'mailbox' => (string) __('calendar.privacy.column.mailbox'),
                'cancelled_at' => (string) __('calendar.privacy.column.cancelled_at'),
            ],
            $links,
            function (MailInvitationLink $link) use ($organizationId): array {
                $details = $link->details ?? [];
                $name = trim((string) ($details['organizer_name'] ?? ''));

                return [
                    $this->str($link->responded_at),
                    $this->str($name !== '' ? $name . ' (' . $link->organizer_address . ')' : $link->organizer_address),
                    $this->str($link->response),
                    $this->str($link->event?->title),
                    $this->str($details['location'] ?? null),
                    $this->mailboxLabel($organizationId, $link->mail_account_id),
                    $this->str($link->cancelled_at),
                ];
            },
            static fn (MailInvitationLink $link): mixed => $link->responded_at,
        );
    }

    /**
     * @param  'owner_user_id'|'grantee_user_id'  $column
     * @param  'owner_user_id'|'grantee_user_id'  $otherColumn
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function shares(string $table, string $label, int $organizationId, string $column, int $userId, string $otherColumn): array {
        $shares = CalendarShare::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where($column, $userId)
            ->orderBy('created_at')->orderBy('id')
            ->get();
        $names = User::query()->withoutGlobalScopes()
            ->whereKey($shares->pluck($otherColumn)->unique()->all())
            ->pluck('name', 'id');

        return $this->rowFamily(
            $table,
            $label,
            [
                'person' => (string) __('calendar.privacy.column.person'),
                'level' => (string) __('calendar.privacy.column.level'),
                'valid_until' => (string) __('calendar.privacy.column.valid_until'),
                'created_at' => (string) __('calendar.privacy.column.created_at'),
            ],
            $shares,
            fn (CalendarShare $share): array => [
                $this->str($names[(int) $share->getAttribute($otherColumn)] ?? null),
                $this->str($share->level),
                $this->str($share->valid_until),
                $this->str($share->created_at),
            ],
            static fn (CalendarShare $share): mixed => $share->created_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function availability(int $organizationId, int $userId): array {
        $windows = AvailabilityWindow::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->orderBy('specific_date')->orderBy('weekday')->orderBy('start_time')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'availability_windows',
            (string) __('calendar.privacy.family.availability'),
            [
                'weekday' => (string) __('calendar.privacy.column.weekday'),
                'specific_date' => (string) __('calendar.privacy.column.date'),
                'start_time' => (string) __('calendar.privacy.column.start_time'),
                'end_time' => (string) __('calendar.privacy.column.end_time'),
                'kind' => (string) __('calendar.privacy.column.type'),
                'priority' => (string) __('calendar.privacy.column.priority'),
                'valid_from' => (string) __('calendar.privacy.column.valid_from'),
                'valid_until' => (string) __('calendar.privacy.column.valid_until'),
                'note' => (string) __('calendar.privacy.column.note'),
            ],
            $windows,
            fn (AvailabilityWindow $window): array => [
                // 0 = Sonntag; der 1.1.2023 war ein Sonntag.
                $window->weekday !== null ? CarbonImmutable::parse('2023-01-01')->addDays((int) $window->weekday)->translatedFormat('l') : null,
                $this->date($window->specific_date),
                $this->str($window->start_time),
                $this->str($window->end_time),
                $this->str($window->kind),
                $this->str($window->priority),
                $this->date($window->valid_from),
                $this->date($window->valid_until),
                $this->str($window->note),
            ],
            static fn (AvailabilityWindow $window): mixed => $window->specific_date ?? $window->valid_from,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function reminders(int $organizationId, int $userId): array {
        $reminders = EventReminder::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->with(['event' => static fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('remind_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'event_reminders',
            (string) __('calendar.privacy.family.reminders'),
            [
                'remind_at' => (string) __('calendar.privacy.column.remind_at'),
                'event' => (string) __('calendar.privacy.column.event'),
                'channel' => (string) __('calendar.privacy.column.channel'),
                'sent_at' => (string) __('calendar.privacy.column.sent_at'),
            ],
            $reminders,
            fn (EventReminder $reminder): array => [
                $this->str($reminder->remind_at),
                $this->str($reminder->event?->title),
                $this->str($reminder->channel),
                $this->str($reminder->sent_at),
            ],
            static fn (EventReminder $reminder): mixed => $reminder->remind_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function assignedRequests(int $organizationId, int $userId): array {
        $requests = AppointmentRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('assigned_user_id', $userId)
            ->orderBy('start_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'appointment_requests_assigned',
            (string) __('calendar.privacy.family.appointments_assigned'),
            [
                'start_at' => (string) __('calendar.privacy.column.started_at'),
                'end_at' => (string) __('calendar.privacy.column.ended_at'),
                'service' => (string) __('calendar.privacy.column.service'),
                'status' => (string) __('calendar.privacy.column.status'),
                'invitee' => (string) __('calendar.privacy.column.invitee'),
                'location' => (string) __('calendar.privacy.column.location'),
                'decided_at' => (string) __('calendar.privacy.column.decided_at'),
                'decline_reason' => (string) __('calendar.privacy.column.decline_reason'),
            ],
            $requests,
            fn (AppointmentRequest $request): array => [
                $this->str($request->start_at),
                $this->str($request->end_at),
                $this->str($request->service_label),
                $request->status->label(),
                $this->str($request->invitee_name),
                $this->str($request->location),
                $this->str($request->decided_at),
                $this->str($request->decline_reason),
            ],
            static fn (AppointmentRequest $request): mixed => $request->start_at ?? $request->created_at,
        );
    }

    /**
     * Terminanfragen mit der Adresse der Person als Eingeladene, bei
     * Portalnutzern auch die über das Portal gestellten. Zugangs-, Absage- und
     * Umbuchungslinks bleiben draußen.
     *
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function requestsOfInvitee(int $organizationId, Model $subject): array {
        $address = EmailHelper::normalize((string) $subject->getAttribute('email'));
        $portalUserId = $subject instanceof User ? (int) $subject->id : null;
        $requests = $address === '' && $portalUserId === null ? new Collection : AppointmentRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(static function (Builder $query) use ($address, $portalUserId): void {
                if ($address !== '') {
                    $query->whereRaw('LOWER(TRIM(invitee_email)) = ?', [$address]);
                }
                if ($portalUserId !== null) {
                    $query->orWhere('portal_user_id', $portalUserId);
                }
            })
            ->orderBy('start_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'appointment_requests',
            (string) __('calendar.privacy.family.appointment_requests'),
            [
                'created_at' => (string) __('calendar.privacy.column.requested_at'),
                'start_at' => (string) __('calendar.privacy.column.started_at'),
                'end_at' => (string) __('calendar.privacy.column.ended_at'),
                'service' => (string) __('calendar.privacy.column.service'),
                'status' => (string) __('calendar.privacy.column.status'),
                'invitee' => (string) __('calendar.privacy.column.invitee'),
                'email' => (string) __('calendar.privacy.column.email'),
                'location' => (string) __('calendar.privacy.column.location'),
                'answers' => (string) __('calendar.privacy.column.answers'),
                'tracking' => (string) __('calendar.privacy.column.tracking'),
                'proposed_start_at' => (string) __('calendar.privacy.column.proposed_start_at'),
                'proposal_note' => (string) __('calendar.privacy.column.proposal_note'),
                'decided_at' => (string) __('calendar.privacy.column.decided_at'),
                'decline_reason' => (string) __('calendar.privacy.column.decline_reason'),
                'cancel_reason' => (string) __('calendar.privacy.column.cancel_reason'),
            ],
            $requests,
            fn (AppointmentRequest $request): array => [
                $this->str($request->created_at),
                $this->str($request->start_at),
                $this->str($request->end_at),
                $this->str($request->service_label),
                $request->status->label(),
                $this->str($request->invitee_name),
                $this->str($request->invitee_email),
                $this->str($request->location),
                $this->str(self::answers($request->questions_and_answers)),
                $this->str(self::pairs($request->tracking)),
                $this->str($request->proposed_start_at),
                $this->str($request->proposal_note),
                $this->str($request->decided_at),
                $this->str($request->decline_reason),
                $this->str(is_array($request->cancellation) ? ($request->cancellation['reason'] ?? null) : null),
            ],
            static fn (AppointmentRequest $request): mixed => $request->start_at ?? $request->created_at,
        );
    }

    /** @param  array<int, array<string, mixed>>|null  $entries */
    private static function answers(?array $entries): string {
        $parts = [];
        foreach ($entries ?? [] as $entry) {
            $answer = is_scalar($entry['answer'] ?? null) ? trim((string) $entry['answer']) : '';
            if ($answer !== '') {
                $question = is_scalar($entry['question'] ?? null) ? trim((string) $entry['question']) : '';
                $parts[] = $question !== '' ? $question . ': ' . $answer : $answer;
            }
        }

        return implode('; ', $parts);
    }

    /** @param  array<string, mixed>|null  $values */
    private static function pairs(?array $values): string {
        $parts = [];
        foreach ($values ?? [] as $key => $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                $parts[] = $key . '=' . trim((string) $value);
            }
        }

        return implode('; ', $parts);
    }
}
