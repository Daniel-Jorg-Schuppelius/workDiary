<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitations.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations;

use App\Enums\Event\ParticipantRole;
use App\Enums\Integration\DataDomain;
use App\Enums\MailClient\{MailAccountStatus, MailInvitationResponse, MailRight};
use App\Models\Calendar\Event;
use App\Models\Facility\Room;
use App\Models\MailClient\{MailAccount, MailInvitationLink, MailMessage};
use App\Models\Platform\{Organization, User};
use App\Services\Integration\DataOwnershipResolver;
use App\Services\MailClient\Invitations\Dto\{InvitationAssessment, InvitationAttendee, InvitationOutcome, MailInvitation};
use App\Services\MailClient\Invitations\Exceptions\MailInvitationNotApplicableException;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Send\Exceptions\MailSendRefusedException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Gate};

/**
 * Einladungspost (Feature 209, MVP-2085): ordnet eine Einladungsmail für die
 * lesende Person ein und übernimmt Antwort oder Absage in ihren Kalender.
 *
 * Sicherheitsregel: Eine Mail ändert nur einen Termin, den die Person selbst
 * über eine Einladung beantwortet hat (`mail_invitation_links`), und nur, wenn
 * der Absender dessen gespeicherter Organisator ist. Die UID allein findet
 * nie einen Termin; ein ORGANIZER im Kalenderteil ist ungeprüft. Je UID,
 * Instanz und SEQUENCE wirkt eine Mail höchstens einmal: gleicher Stand ändert
 * nur die eigene Antwort, ein älterer nichts.
 *
 * Führt ein Plugin den Kalender ({@see DataDomain::Calendar}) oder darf die
 * Person keine eigenen Termine anlegen, geht nur die Antwort hinaus.
 */
final class MailInvitations {
    public const string BLOCK_LED_ELSEWHERE = 'led_elsewhere';

    public const string BLOCK_NO_PERMISSION = 'no_permission';

    public const string NOTICE_SERIES_HEAD = 'series_head';

    /** Obergrenze der Frei/Gebucht-Abfrage von Graph (`MsgraphAvailabilityController`). */
    private const int MAX_COLLEAGUES = 50;

    public function __construct(
        private readonly MailInvitationReader $reader,
        private readonly InvitationCalendar $calendar,
        private readonly InvitationReplySender $replies,
        private readonly InvitationConflicts $conflicts,
        private readonly MailAccountAccess $access,
        private readonly DataOwnershipResolver $ownership,
    ) {}

    public function assess(User $user, MailMessage $message, MailInvitation $invitation, bool $lock = false): InvitationAssessment {
        $sender = mb_strtolower(trim((string) $message->from_address));
        if ($invitation->method === MailInvitation::METHOD_REPLY) {
            return new InvitationAssessment(InvitationState::Reply, $invitation, $sender);
        }
        if (! in_array($invitation->method, [MailInvitation::METHOD_REQUEST, MailInvitation::METHOD_CANCEL], true)
            || ($invitation->method === MailInvitation::METHOD_REQUEST && $invitation->start === null)) {
            return new InvitationAssessment(InvitationState::Unsupported, $invitation, $sender);
        }

        $key = $invitation->recurrenceKey();
        $links = MailInvitationLink::query()->withoutGlobalScopes()
            ->where('attendee_user_id', (int) $user->id)
            ->where('uid_hash', MailInvitationLink::uidHash($invitation->uid))
            ->whereIn('recurrence_key', array_values(array_unique(['', $key])))
            ->when($lock, static fn ($q) => $q->lockForUpdate())
            ->get()
            ->keyBy('recurrence_key');
        $series = $links->get('');
        $instance = $key !== '' ? $links->get($key) : null;
        $anchor = $instance ?? $series;

        if ($anchor === null) {
            $state = $invitation->method === MailInvitation::METHOD_CANCEL ? InvitationState::CancelUnknown : InvitationState::New;

            return new InvitationAssessment($state, $invitation, $sender);
        }
        if ($anchor->organizer_address !== $sender) {
            return new InvitationAssessment(InvitationState::Unverified, $invitation, $sender, $series, $instance);
        }
        $organizerChanged = $invitation->organizer !== '' && $invitation->organizer !== $anchor->organizer_address;
        $state = $invitation->method === MailInvitation::METHOD_REQUEST
            ? $this->requestState($invitation, $anchor, $instance === null && $key !== '', $organizerChanged)
            : $this->cancelState($invitation, $anchor, $instance === null && $key !== '');

        return new InvitationAssessment($state, $invitation, $sender, $series, $instance, $organizerChanged);
    }

    /**
     * Alles für die Karte an der Mail; null ohne Einladung. Konflikte nur,
     * solange eine Antwort möglich ist; Kolleginnen für die Frei/Gebucht-Abfrage.
     *
     * @return array{invitation: MailInvitation, assessment: InvitationAssessment, block: string|null, own: EloquentCollection<int, Event>, rooms: list<array{room: Room, busy: int}>, event: Event|null, colleagues: EloquentCollection<int, User>}|null
     */
    public function panel(User $user, MailMessage $message): ?array {
        $invitation = $this->reader->forMessage($message);
        if ($invitation === null) {
            return null;
        }
        $assessment = $this->assess($user, $message, $invitation);
        $eventId = $assessment->link()?->event_id;
        $event = $eventId !== null ? Event::query()->find($eventId) : null;
        $open = $assessment->state->allowsResponse();
        $addresses = array_values(array_unique([...array_map(static fn (InvitationAttendee $a): string => $a->address, $invitation->people()), ...$this->ownAddresses($user, $message)]));

        return [
            'invitation' => $invitation,
            'assessment' => $assessment,
            'block' => $this->calendarBlock($user),
            'own' => $open ? $this->conflicts->own($user, $invitation, $eventId) : new EloquentCollection,
            'rooms' => $open ? $this->conflicts->rooms($invitation, $eventId) : [],
            'event' => $event !== null && Gate::forUser($user)->allows('view', $event) ? $event : null,
            'colleagues' => $open
                ? User::query()->where('organization_id', $user->organization_id)->whereIn('email', $addresses)->orderBy('name')->limit(self::MAX_COLLEAGUES)->get(['id', 'name', 'email', 'organization_id'])
                : new EloquentCollection,
        ];
    }

    /** null = Antwort samt Termin; sonst warum nur die Antwort hinausgeht. */
    public function calendarBlock(User $user): ?string {
        $organization = Organization::query()->find($user->organization_id);
        if ($organization instanceof Organization && $this->ownership->ownerFor($organization, DataDomain::Calendar) !== DataOwnershipResolver::NATIVE) {
            return self::BLOCK_LED_ELSEWHERE;
        }

        return Gate::forUser($user)->allows('createIn', [Event::class, $user]) ? null : self::BLOCK_NO_PERMISSION;
    }

    /**
     * Postfächer, aus denen die Person antworten kann: Senden und Entwürfe.
     *
     * @return Collection<int, MailAccount>
     */
    public function replyAccounts(User $user): Collection {
        $editable = $this->access->accounts($user, MailRight::Edit)->modelKeys();

        return $this->access->accounts($user, MailRight::Send)
            ->filter(static fn (MailAccount $account): bool => in_array($account->id, $editable, true) && $account->status === MailAccountStatus::Active)
            ->values();
    }

    /**
     * Annehmen, vorläufig oder ablehnen; mit `$from` geht die iTIP-Antwort aus
     * diesem Postfach an den Organisator. Das Konto prüft der Aufrufer
     * ({@see replyAccounts()}).
     *
     * @throws MailInvitationNotApplicableException
     */
    public function respond(User $user, MailMessage $message, MailInvitationResponse $response, ?MailAccount $from, string $clientKey): InvitationOutcome {
        $invitation = $this->reader->forMessage($message) ?? throw new MailInvitationNotApplicableException(null);
        $writes = $this->calendarBlock($user) === null;
        try {
            [$event, $notice, $replyTo] = $this->answer($user, $message, $invitation, $response, $writes);
        } catch (UniqueConstraintViolationException) {
            // Paralleler Klick: der andere Lauf hat die Einladung schon angelegt; jetzt ist es derselbe Stand.
            [$event, $notice, $replyTo] = $this->answer($user, $message, $invitation, $response, $writes);
        }

        $dispatch = null;
        $sendError = null;
        if ($from !== null) {
            try {
                $dispatch = $this->replies->send($user, $from, $invitation, $response, $replyTo, $clientKey);
            } catch (MailSendRefusedException $e) {
                $sendError = $e->errorCode;
            }
        }

        return new InvitationOutcome($event, $dispatch, $sendError, $notice);
    }

    /**
     * Absage des Organisators übernehmen: Termin oder Instanz abgesagt, eine
     * noch nicht angelegte Instanz fällt aus der Serie.
     *
     * @throws MailInvitationNotApplicableException
     */
    public function cancel(User $user, MailMessage $message): InvitationOutcome {
        $invitation = $this->reader->forMessage($message) ?? throw new MailInvitationNotApplicableException(null);
        $writes = $this->calendarBlock($user) === null;

        return DB::transaction(function () use ($user, $message, $invitation, $writes): InvitationOutcome {
            $assessment = $this->assess($user, $message, $invitation, true);
            if (! $assessment->state->allowsCancel()) {
                throw new MailInvitationNotApplicableException($assessment->state);
            }
            $slot = $invitation->recurrenceId;
            [$instanceEvent, $seriesEvent, $master] = $this->targets($assessment);
            $event = null;
            $notice = null;
            if ($writes) {
                if ($slot !== null && $master !== null && ($instanceEvent === null || $instanceEvent->is($master))) {
                    // Eine Instanz trifft nie die ganze Serie, auch wenn ihr Bezug am Serienkopf hängt.
                    $event = $this->calendar->cancelInstance($master, $slot);
                    $notice = $event === null ? self::NOTICE_SERIES_HEAD : null;
                } else {
                    $target = $slot !== null ? $instanceEvent : $seriesEvent;
                    $event = $target !== null ? $this->calendar->cancel($target) : null;
                }
            }
            $link = $assessment->instanceLink ?? ($slot === null ? $assessment->seriesLink : null);
            if ($link !== null) {
                $link->forceFill(['cancelled_at' => now(), 'sequence' => max((int) $link->sequence, $invitation->sequence)])->save();
            } elseif ($assessment->seriesLink !== null) {
                $this->saveLink($user, $message, $invitation, $assessment->seriesLink->organizer_address, $assessment->seriesLink->response, $event !== null && ! $event->is($master) ? (int) $event->id : null, true);
            }

            return new InvitationOutcome($event, notice: $notice);
        });
    }

    /** Teilnahme laut Einladung: optional, wer unter einer eigenen Adresse optional eingeladen ist. */
    private function participantRole(User $user, MailMessage $message, MailInvitation $invitation): ParticipantRole {
        foreach ($this->ownAddresses($user, $message) as $address) {
            $attendee = $invitation->attendee($address);
            if ($attendee !== null) {
                return $attendee->isOptional() ? ParticipantRole::Optional : ParticipantRole::Attendee;
            }
        }

        return ParticipantRole::Attendee;
    }

    /** @return list<string> Adressen, unter denen die Person eingeladen sein kann */
    private function ownAddresses(User $user, MailMessage $message): array {
        $account = MailAccount::query()->withoutGlobalScopes()->find($message->mail_account_id);
        $addresses = [(string) $account?->email_address, (string) $account?->graph_mailbox_address, (string) $user->email];

        return array_values(array_unique(array_filter(array_map(static fn (string $a): string => mb_strtolower(trim($a)), $addresses))));
    }

    /** @return array{0: Event|null, 1: string|null, 2: string} Termin, Hinweis, Empfänger der Antwort */
    private function answer(User $user, MailMessage $message, MailInvitation $invitation, MailInvitationResponse $response, bool $writes): array {
        return DB::transaction(function () use ($user, $message, $invitation, $response, $writes): array {
            $assessment = $this->assess($user, $message, $invitation, true);
            if (! $assessment->state->allowsResponse()) {
                throw new MailInvitationNotApplicableException($assessment->state);
            }
            $role = $this->participantRole($user, $message, $invitation);
            $organizer = match (true) {
                $assessment->state === InvitationState::New => $invitation->organizer !== '' ? $invitation->organizer : $assessment->sender,
                $assessment->organizerChanged => $invitation->organizer,
                default => (string) $assessment->link()?->organizer_address,
            };
            [$instanceEvent, $seriesEvent, $master] = $this->targets($assessment);
            $event = null;
            $notice = null;

            if ($invitation->recurrenceId !== null && $master !== null && ($instanceEvent === null || $instanceEvent->is($master))) {
                // Instanz einer angenommenen Serie: nur dieses Vorkommen, nie der Serienkopf.
                if ($writes) {
                    $event = $this->calendar->instance($master, $user, $invitation, $response, $role);
                    $notice = $event === null && $response->keepsEvent() && ! $invitation->cancelled && $this->calendar->isHead($master, $invitation->recurrenceId) ? self::NOTICE_SERIES_HEAD : null;
                }
            } else {
                $existing = $invitation->recurrenceId !== null ? $instanceEvent : $seriesEvent;
                if ($writes) {
                    if ($response->keepsEvent()) {
                        $event = match (true) {
                            $existing === null => $this->calendar->create($user, $invitation, $response, $role),
                            $assessment->state === InvitationState::Update => $this->calendar->update($existing, $user, $invitation, $response, $role),
                            default => $this->calendar->answer($existing, $user, $response, $role),
                        };
                    } elseif ($existing !== null) {
                        $this->calendar->decline($existing);
                    }
                }
            }
            $this->saveLink($user, $message, $invitation, $organizer, $response, $event?->id, false);
            if ($assessment->organizerChanged) {
                MailInvitationLink::query()->withoutGlobalScopes()
                    ->where('attendee_user_id', (int) $user->id)
                    ->where('uid_hash', MailInvitationLink::uidHash($invitation->uid))
                    ->update(['organizer_address' => $organizer]);
            }

            return [$event, $notice, $assessment->replyTo()];
        });
    }

    /**
     * Termine hinter den Bezügen: der der Instanz, der der Besprechung und —
     * ist das eine Serie — ihr Kopf.
     *
     * @return array{0: Event|null, 1: Event|null, 2: Event|null}
     */
    private function targets(InvitationAssessment $assessment): array {
        $find = static fn (?MailInvitationLink $link): ?Event => $link?->event_id !== null ? Event::query()->find($link->event_id) : null;
        $instance = $find($assessment->instanceLink);
        $series = $find($assessment->seriesLink);
        $master = $series !== null && $series->series_id === null && ! empty($series->recurrence_rule) ? $series : null;

        return [$instance, $series, $master];
    }

    private function requestState(MailInvitation $invitation, MailInvitationLink $link, bool $instanceOfSeries, bool $organizerChanged): InvitationState {
        // Eine Instanz trägt oft dieselbe SEQUENCE wie die Serie; Neues bringt sie trotzdem.
        if ($instanceOfSeries) {
            return $invitation->sequence >= (int) $link->sequence ? InvitationState::Update : InvitationState::Stale;
        }

        return match (true) {
            $invitation->sequence > (int) $link->sequence => InvitationState::Update,
            $invitation->sequence < (int) $link->sequence, $link->cancelled_at !== null => InvitationState::Stale,
            $organizerChanged => InvitationState::Update,
            default => InvitationState::Current,
        };
    }

    private function cancelState(MailInvitation $invitation, MailInvitationLink $link, bool $instanceOfSeries): InvitationState {
        if ($invitation->sequence < (int) $link->sequence) {
            return InvitationState::CancelStale;
        }
        if ($instanceOfSeries) {
            return $link->event_id !== null ? InvitationState::Cancel : InvitationState::Cancelled;
        }

        return $link->cancelled_at !== null || $link->event_id === null ? InvitationState::Cancelled : InvitationState::Cancel;
    }

    private function saveLink(User $user, MailMessage $message, MailInvitation $invitation, string $organizer, MailInvitationResponse $response, ?int $eventId, bool $cancelled): void {
        $link = MailInvitationLink::query()->withoutGlobalScopes()->firstOrNew([
            'attendee_user_id' => (int) $user->id,
            'uid_hash' => MailInvitationLink::uidHash($invitation->uid),
            'recurrence_key' => $invitation->recurrenceKey(),
        ]);
        $link->forceFill([
            'organization_id' => (int) $message->organization_id,
            'event_id' => $eventId,
            'mail_account_id' => (int) $message->mail_account_id,
            'organizer_address' => mb_substr($organizer, 0, 254),
            'sequence' => max((int) $link->sequence, $invitation->sequence),
            'response' => $response,
            'responded_at' => $cancelled ? $link->responded_at : now(),
            'cancelled_at' => $cancelled ? now() : null,
            'details' => array_filter([
                'organizer_name' => $invitation->organizerName,
                'location' => $invitation->location,
                'online_url' => $invitation->onlineUrl,
                'online_provider' => $invitation->onlineProvider,
            ], static fn (?string $value): bool => $value !== null && $value !== ''),
        ])->save();
    }
}
