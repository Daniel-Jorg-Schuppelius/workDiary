<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : calendar_sharing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'level' => [
        'availability' => 'Availability only',
        'read' => 'Read details',
        'edit' => 'Edit',
    ],
    'level_hint' => [
        'availability' => 'Sees only when you are busy — without title, location or participants.',
        'read' => 'Sees your appointments with title, location and participants. Private appointments remain “busy”.',
        'edit' => 'May also create and change appointments in your calendar. Private appointments remain “busy”.',
    ],
    'busy' => 'Busy',
    'busy_of' => 'Busy · :name',
    'conflict' => 'Someone else has changed this appointment in the meantime. Close the dialog and open the appointment again to see the current state.',
    'page' => [
        'subtitle' => 'Your appointments, shared calendars, on-call duty, emergency service and deadlines at a glance.',
    ],
    'layer' => [
        'label' => 'Calendars',
        'own' => 'My appointments',
        'duty' => 'Duties',
        'modules' => 'Deadlines',
    ],
    'legend' => [
        'own' => 'My appointments',
        'shared' => 'Shared calendars',
    ],
    'action' => [
        'new_appointment' => 'Appointment',
        'shares' => 'Share calendar',
        'edit' => 'Edit',
        'cancel' => 'Cancel appointment',
        'delete' => 'Delete',
    ],
    'flash' => [
        'created' => 'Appointment created.',
        'updated' => 'Appointment saved.',
        'cancelled' => 'Appointment cancelled.',
        'deleted' => 'Appointment deleted.',
        'shared' => 'Calendar shared with :name.',
        'share_updated' => 'Share for :name changed.',
        'revoked' => 'Share for :name revoked.',
    ],
    'error' => [
        'owner' => 'You may not add appointments to this calendar.',
        'grantee' => 'This person cannot receive the calendar.',
        'room' => 'This room does not exist or cannot be booked.',
        'room_private' => 'A private appointment cannot book a room: room occupancy does not show private appointments. Clear “Private” or leave the room empty.',
        'room_series' => 'Only a single appointment can book a room. For a series with a room, create an event.',
    ],
    'field' => [
        'title' => 'Title',
        'description' => 'Description',
        'period' => 'Period',
        'started_at' => 'Start',
        'ended_at' => 'End',
        'is_all_day' => 'All day',
        'is_all_day_hint' => 'Covers the whole days from start to end in the time zone of the appointment.',
        'is_private' => 'Private',
        'is_private_hint' => 'Others only see “busy” — including admins and people with a share. Private appointments are not sent to any connected calendar.',
        'timezone' => 'Time zone',
        'category_id' => 'Category',
        'recurrence_rule' => 'Recurrence (iCal RRULE)',
        'recurrence_rule_hint' => 'Optional, e.g. FREQ=WEEKLY;BYDAY=MO for every Monday.',
        'series_until' => 'Series until',
        'owner' => 'Calendar',
        'owner_self' => 'My calendar',
        'room_id' => 'Room',
        'room_id_hint' => 'Optional. Books the room for the duration of the appointment; if it is already booked, nothing is saved.',
        'rooms_fixed' => 'The rooms of this appointment are managed in the event.',
        'cancel_reason' => 'Reason for cancellation',
        'grantee' => 'Person',
        'level' => 'Share',
    ],
    'dialog' => [
        'eyebrow' => 'Calendar',
        'title_create' => 'New appointment',
        'title_edit' => 'Edit appointment',
        'create' => 'Create',
        'save' => 'Save',
        'group_appointment' => 'Appointment',
        'group_series' => 'Series',
        'occurrence_hint' => 'This appointment belongs to a series. Changes apply to this single appointment only.',
        'series_hint' => 'This is the first appointment of a series. If you change the time or the rule, all future appointments are created anew; future appointments changed individually are discarded.',
    ],
    'badge' => [
        'private' => 'Private',
    ],
    'show' => [
        'status' => 'Status',
        'cancelled' => 'Cancelled',
        'series' => 'Series',
        'occurrence' => 'Appointment of a series',
        'series_master' => 'First appointment of the series',
        'owner' => 'Calendar of',
        'rooms' => 'Rooms',
        'participants' => 'Participants',
    ],
    'confirm' => [
        'cancel' => 'Cancel this appointment?',
        'cancel_series' => 'Cancel the series? All future appointments of the series will be cancelled as well.',
        'delete' => 'Delete this appointment?',
        'delete_series' => 'Delete the series? All future appointments of the series will be deleted as well; past ones remain as single appointments.',
    ],
    'shares' => [
        'title' => 'Calendar shares',
        'subtitle' => 'Who may view or edit your calendar.',
        'back' => 'Back to calendar',
        'hint' => 'Nobody but you and the participants sees private appointments — not even with a share. A revoked share takes effect immediately.',
        'direction' => [
            'granted' => 'Shared by me',
            'received' => 'Shared with me',
        ],
        'empty' => 'No shares. You have not shared your calendar with anyone, and nobody has shared a calendar with you.',
        'column' => [
            'person' => 'Person',
            'direction' => 'Direction',
            'level' => 'Share',
            'actions' => 'Actions',
        ],
        'badge' => [
            'deactivated' => 'Deactivated',
            'until' => 'until :date',
            'expired' => 'expired',
        ],
        'action' => [
            'add' => 'Share',
            'edit' => 'Change share for :name',
            'revoke' => 'Revoke share for :name',
            'revoke_short' => 'Revoke',
            'open' => 'Open calendar of :name',
        ],
        'confirm' => [
            'revoke' => 'Revoke the share for :name? Your appointments disappear from this person’s calendar view immediately.',
        ],
        'dialog' => [
            'title_add' => 'Share calendar',
            'title_edit' => 'Change share',
            'add' => 'Share',
            'save' => 'Save',
            'no_candidates' => 'There is no other person you can share your calendar with.',
        ],
    ],
];
