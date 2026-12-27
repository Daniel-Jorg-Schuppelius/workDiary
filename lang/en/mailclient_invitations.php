<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_invitations.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'untitled' => 'Meeting',

    'response' => [
        'accepted' => 'Accepted',
        'tentative' => 'Tentatively accepted',
        'declined' => 'Declined',
    ],

    'state' => [
        'new' => 'You have not yet replied to this invitation.',
        'current' => 'You have replied to this invitation. You can change your reply.',
        'update' => 'The organizer has changed the meeting. Your reply applies the new version to your calendar.',
        'stale' => 'This invitation is outdated: your calendar already holds a newer version. It changes nothing.',
        'cancel' => 'The organizer has cancelled the meeting.',
        'cancelled' => 'The cancellation has been applied, or the meeting is not in your calendar.',
        'cancel_unknown' => 'Cancellation of a meeting you have not replied to here. Nothing changes in your calendar.',
        'cancel_stale' => 'This cancellation is older than the version in your calendar. It changes nothing.',
        'unverified' => 'The sender is not the organizer whose invitation you replied to. This email does not change your appointment.',
        'reply' => 'Reply to an invitation.',
        'unsupported' => 'The email contains calendar data that cannot be answered here.',
    ],

    'partstat' => [
        'needs_action' => 'pending',
        'accepted' => 'accepted',
        'tentative' => 'tentative',
        'declined' => 'declined',
        'delegated' => 'delegated',
    ],

    'panel' => [
        'title' => 'Invitation',
        'method' => [
            'request' => 'Invitation',
            'cancel' => 'Cancellation',
            'reply' => 'Reply',
            'other' => 'Calendar data',
        ],
        'when' => 'Time',
        'all_day' => 'all day',
        'series' => 'Series',
        'instance' => 'Single occurrence of the series on :date',
        'unreadable_rule' => 'The calendar cannot represent the recurrence of this invitation and only adds the first appointment.',
        'additional_dates' => 'The invitation also names these dates. The calendar does not add them, please enter them yourself:',
        'organizer' => 'Organizer',
        'sender_mismatch' => 'Sender :sender is not the stated organizer. This information is unverified.',
        'location' => 'Location',
        'online' => 'Online meeting',
        'join' => 'Join',
        'provider' => [
            'teams' => 'Microsoft Teams',
            'zoom' => 'Zoom',
            'google_meet' => 'Google Meet',
            'webex' => 'Webex',
            'jitsi' => 'Jitsi',
            'goto' => 'GoTo Meeting',
        ],
        'required' => 'Attendees',
        'optional' => 'Optional',
        'more' => 'and :count more',
        'rooms' => 'Rooms',
        'room_busy' => '{1} booked by another appointment|[2,*] booked by :count other appointments',
        'room_free' => 'available',
        'room_external' => 'not managed in workDiary',
        'own_conflicts' => 'Overlaps with your appointments',
        'answered' => 'Your reply: :response',
        'open_event' => 'Open in calendar',
        'availability' => 'Free/busy of invitees from your organization',
        'reply_from' => 'Reply from :name',
        'block' => [
            'led_elsewhere' => 'Your calendar is managed in another system. The reply is sent; the leading system enters the appointment.',
            'no_permission' => 'You are not allowed to create your own appointments. The reply is sent; your calendar remains unchanged.',
        ],
    ],

    'action' => [
        'accepted' => 'Accept',
        'tentative' => 'Tentative',
        'declined' => 'Decline',
        'cancel' => 'Apply cancellation',
    ],

    'confirm' => [
        'cancel' => 'Mark the appointment in your calendar as cancelled?',
    ],

    'dialog' => [
        'title' => [
            'accepted' => 'Accept invitation',
            'tentative' => 'Accept tentatively',
            'declined' => 'Decline invitation',
        ],
        'submit' => [
            'accepted' => 'Accept',
            'tentative' => 'Accept tentatively',
            'declined' => 'Decline',
        ],
        'effect' => [
            'create' => 'The meeting is added to your calendar as a private appointment.',
            'update' => 'Your appointment is updated to the organizer\'s new version.',
            'answer' => 'Your appointment stays; only your reply changes.',
            'remove' => 'The appointment is removed from your calendar.',
            'none' => 'Nothing changes in your calendar.',
            'instance' => 'This only affects this single occurrence of the series.',
        ],
        'reply' => 'Reply to the organizer',
        'reply_hint' => 'The reply goes to :address and carries your acceptance or refusal as a calendar reply.',
        'no_accounts' => 'You are not allowed to send from any mailbox. No reply is sent.',
        'own_conflicts' => 'Your calendar already has appointments at the same time.',
    ],

    'field' => [
        'send_reply' => 'Send reply',
        'reply_account' => 'Send from',
    ],

    'hint' => [
        'reply_account' => 'Only mailboxes from which you may send and create drafts.',
        'send_reply' => 'Without a reply, the organizer will not learn of your decision.',
    ],

    'error' => [
        'reply_account' => 'You may not reply from this mailbox.',
    ],

    'flash' => [
        'accepted' => 'The invitation has been accepted.',
        'tentative' => 'The invitation has been tentatively accepted.',
        'declined' => 'The invitation has been declined.',
        'cancelled' => 'The cancellation has been applied to your calendar.',
        'not_applicable' => 'Not applied: :reason',
    ],

    'notice' => [
        'series_head' => 'The first appointment of a series carries the whole series. It remains unchanged; please check it in the calendar.',
    ],

    'reply' => [
        'subject' => [
            'accepted' => 'Accepted: :title',
            'tentative' => 'Tentatively accepted: :title',
            'declined' => 'Declined: :title',
        ],
        'body' => [
            'accepted' => ':name has accepted the invitation ":title".',
            'tentative' => ':name has tentatively accepted the invitation ":title".',
            'declined' => ':name has declined the invitation ":title".',
        ],
        'sent' => 'The reply to the organizer has been sent.',
        'queued' => 'The reply to the organizer is being sent; the outbox shows its status.',
        'failed' => 'The reply to the organizer was not sent: :reason The draft is in Drafts.',
    ],
];
