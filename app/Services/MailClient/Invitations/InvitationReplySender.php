<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvitationReplySender.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations;

use App\Enums\MailClient\MailInvitationResponse;
use App\Models\MailClient\{MailAccount, MailDispatch, MailDraftAttachment};
use App\Models\Platform\User;
use App\Services\MailClient\Compose\Exceptions\MailDraftConflictException;
use App\Services\MailClient\Compose\MailDraftService;
use App\Services\MailClient\Invitations\Dto\MailInvitation;
use App\Services\MailClient\Send\Exceptions\{MailSendConfirmationRequiredException, MailSendRefusedException};
use App\Services\MailClient\Send\MailDispatchService;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Http\UploadedFile;
use Spatie\IcalendarGenerator\Components\{Calendar, Event as CalendarEvent};
use Spatie\IcalendarGenerator\Properties\{DateTimeProperty, TextProperty};

/**
 * iTIP-Antwort (METHOD:REPLY) an den Organisator (MVP-2085), gesendet wie
 * jede Mail über {@see MailDispatchService::send()} aus dem gewählten Postfach:
 * Entwurf mit Kalenderteil, dann Auftrag mit dem Schlüssel des Dialogs —
 * ein doppelter Klick sendet nicht zweimal. Lehnt der Versand ab, bleibt der
 * Entwurf liegen und kann von Hand gesendet werden.
 */
final class InvitationReplySender {
    public const string FILENAME = 'reply.ics';

    public const string MIME = 'text/calendar; method=REPLY';

    public function __construct(
        private readonly MailDraftService $drafts,
        private readonly MailDispatchService $dispatches,
    ) {}

    /**
     * @throws MailSendRefusedException
     */
    public function send(User $user, MailAccount $from, MailInvitation $invitation, MailInvitationResponse $response, string $to, string $clientKey): MailDispatch {
        $existing = $this->dispatches->existing($user, $clientKey);
        if ($existing !== null) {
            return $existing;
        }
        $path = File::createTemp($this->calendar($invitation, $response, $this->attendeeAddress($user, $from, $invitation), (string) $user->name), 'invitation-reply', 'ics');
        try {
            $title = $invitation->summary !== '' ? $invitation->summary : (string) __('mailclient_invitations.untitled');
            $draft = $this->drafts->create($user, $from, [
                'to_addresses' => [['address' => $to, 'name' => $to === $invitation->organizer ? $invitation->organizerName : null]],
                'subject' => (string) __('mailclient_invitations.reply.subject.' . $response->value, ['title' => $title]),
                'body_text' => (string) __('mailclient_invitations.reply.body.' . $response->value, ['name' => (string) $user->name, 'title' => $title]),
            ], [new UploadedFile($path, self::FILENAME, 'text/calendar', null, true)]);
        } finally {
            File::delete($path);
        }
        // Die Ablage bestimmt den Typ am Inhalt; die Methode gehört in den Content-Type des Teils.
        MailDraftAttachment::query()->withoutGlobalScopes()->where('mail_draft_id', $draft->id)->update(['mime' => self::MIME, 'filename' => self::FILENAME]);

        try {
            return $this->dispatches->send($user, $draft, (int) $draft->version, $clientKey);
        } catch (MailSendConfirmationRequiredException|MailDraftConflictException) {
            throw new MailSendRefusedException('forbidden');
        }
    }

    /** Die Adresse, unter der die Person eingeladen ist; sonst die des Postfachs. */
    public function attendeeAddress(User $user, MailAccount $from, MailInvitation $invitation): string {
        foreach ([(string) $from->email_address, (string) $from->graph_mailbox_address, (string) $user->email] as $address) {
            if (trim($address) !== '' && $invitation->attendee($address) !== null) {
                return mb_strtolower(trim($address));
            }
        }

        return mb_strtolower(trim((string) $from->email_address));
    }

    public function calendar(MailInvitation $invitation, MailInvitationResponse $response, string $attendee, string $name): string {
        $start = $invitation->start ?? CarbonImmutable::now('UTC');
        $end = $invitation->end ?? $start;
        $event = CalendarEvent::create()
            ->uniqueIdentifier($invitation->uid)
            ->createdAt(CarbonImmutable::now('UTC'))
            ->attendee($attendee, $name !== '' ? $name : null, $response->participationStatus(), false);
        if ($invitation->organizer !== '') {
            $event->organizer($invitation->organizer, $invitation->organizerName);
        }
        if ($invitation->allDay) {
            $event->startsAt($start, false)->endsAt($end, false);
        } else {
            $event->startsAt($start->utc())->endsAt($end->utc());
        }
        if ($invitation->sequence > 0) {
            $event->sequence($invitation->sequence);
        }
        if ($invitation->recurrenceId !== null) {
            $event->appendProperty(DateTimeProperty::fromDateTime('RECURRENCE-ID', $invitation->recurrenceId->utc(), true, true));
        }

        $calendar = Calendar::create()
            ->productIdentifier((string) config('events.ics.product_id', '-//workDiary//Events//DE'))
            ->withoutAutoTimezoneComponents()
            ->event($event);
        $calendar->appendProperty(TextProperty::create('METHOD', 'REPLY'));

        return $calendar->get();
    }
}
