<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : contact_areas.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Ansprechpartner je Bereich und Geburtstage (Feature 217, MVP-2066/2067).
return [
    'title' => 'Contact persons by area',
    'subtitle' => 'Areas for choosing recipients and the birthday switch',
    'notice' => 'Whoever is responsible for an area at a customer receives the emails for it. Without a responsible person the email goes to the main contact.',
    'empty' => 'No areas yet',
    'empty_hint' => 'Create areas such as accounting or invoices, or install an industry profile.',
    'main_contact' => 'Main contact (no area)',
    'field' => [
        'label' => 'Label',
        'key' => 'Key',
        'sort_order' => 'Order',
        'is_active' => 'Active',
        'areas' => 'Areas',
        'area' => 'Area',
        'birth_date' => 'Date of birth',
    ],
    'help' => [
        'key' => 'Lower-case letters, digits and underscore; cannot be changed after creation.',
        'birth_date' => 'Only for maintaining the customer relationship. Tile and calendar show the day without the year.',
        'area' => 'The recipient is the contact person for this area, or the main contact if nobody is responsible.',
    ],
    'action' => [
        'new' => 'New area',
        'edit' => 'Edit area',
        'submit' => 'Save',
        'activate' => 'Switch on',
        'deactivate' => 'Switch off',
    ],
    'flash' => [
        'saved' => 'Area saved.',
        'activated' => 'Area switched on.',
        'deactivated' => 'Area switched off.',
        'birthdays_on' => 'Birthdays switched on.',
        'birthdays_off' => 'Birthdays switched off; dates of birth deleted for :count customers and suppliers.',
    ],
    'birthdays' => [
        'title' => 'Birthdays',
        'on' => 'on',
        'off' => 'off',
        'purpose' => 'Date of birth on contact persons and on customers as persons, plus tile and calendar. Switching off deletes all stored dates of birth.',
        'switch_on' => 'Switch on',
        'switch_off' => 'Switch off',
        'confirm_off' => 'Switch off birthdays? All stored dates of birth of the organisation will be deleted.',
        'event' => 'Birthday: :name (:party)',
        'event_self' => 'Birthday: :name',
        'day_format' => 'ddd, MMMM D',
        'widget' => [
            'title' => 'Birthdays this week',
            'description' => 'Birthdays of contact persons and customers this week, without the year.',
            'count' => 'Birthdays',
            'empty' => 'Nobody has a birthday this week.',
        ],
    ],
    'cockpit' => [
        'title' => 'Contact persons by area',
        'none' => 'No reachable person',
        'fallback' => 'Main contact',
    ],
    'export' => [
        'column' => 'Contact persons by area',
    ],
];
