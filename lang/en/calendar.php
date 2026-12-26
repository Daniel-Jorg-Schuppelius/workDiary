<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : calendar.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'view' => [
        'day' => 'Day',
    ],
    'empty' => 'No appointments in this period.',
    'tabs_truncated' => 'The period has :total sections. :shown around the selected one are shown; narrow the period in the header for the others.',
    'privacy' => [
        'title' => 'Calendar',
        'family' => [
            'events' => 'Own appointments (you are responsible)',
            'participations' => 'Participation in appointments',
            'invitations' => 'Replies to email invitations',
            'shares_granted' => 'Calendar shares granted by you',
            'shares_received' => 'Calendar shares granted to you',
            // Phase 208
            'availability' => 'Your availability',
            'reminders' => 'Your appointment reminders',
            'appointments_assigned' => 'Appointment requests assigned to you',
            'appointment_requests' => 'Your appointment requests',
        ],
        'column' => [
            'started_at' => 'Start',
            'ended_at' => 'End',
            'title' => 'Title',
            'type' => 'Type',
            'visibility' => 'Visibility',
            'status' => 'Status',
            'cancelled_at' => 'Cancelled on',
            'role' => 'Role',
            'responded_at' => 'Replied on',
            'attended_at' => 'Attended on',
            'note' => 'Note',
            'organizer' => 'Invited by',
            'response' => 'Reply',
            'event' => 'Appointment',
            'location' => 'Location',
            'mailbox' => 'Mailbox',
            'person' => 'Person',
            'level' => 'Level',
            'valid_until' => 'Limited until',
            'created_at' => 'Created',
            // Phase 208
            'description' => 'Description',
            'topic' => 'Topic',
            'external_contact_note' => 'External contact',
            'cancel_reason' => 'Reason for cancellation',
            'weekday' => 'Weekday',
            'date' => 'Date',
            'start_time' => 'From',
            'end_time' => 'To',
            'priority' => 'Priority',
            'valid_from' => 'Valid from',
            'remind_at' => 'Reminder on',
            'channel' => 'Channel',
            'sent_at' => 'Sent on',
            'service' => 'Service',
            'invitee' => 'Requested by',
            'email' => 'Email address',
            'requested_at' => 'Requested on',
            'answers' => 'Your details',
            'tracking' => 'Booking source',
            'proposed_start_at' => 'Proposed start',
            'proposal_note' => 'Note on the proposal',
            'decided_at' => 'Decided on',
            'decline_reason' => 'Reason for declining',
        ],
    ],
];
