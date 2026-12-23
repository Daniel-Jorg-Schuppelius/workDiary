<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : since_visit.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// „Neu seit letztem Öffnen“ (Feature 213, MVP-2055).
return [
    'title' => 'New since your last visit',
    'basis' => [
        'visit' => 'New since your last visit on :date',
        'order' => 'New since the last order was completed on :date',
        'default' => 'New in the last :days days',
        'days' => 'New in the last :days days',
    ],
    'choice' => [
        'label' => 'Period',
        'visit' => 'Since last visit',
        'days' => ':days days',
    ],
    'empty' => 'Nothing new since then.',
    'more' => 'and :count more',
    'own_hidden' => 'Your own entries are hidden.',
    'group' => [
        'orders' => 'Orders',
        'mails' => 'Assigned mails',
        'notes' => 'Communication notes',
        'documents' => 'Documents',
        'portal' => 'Customer portal',
        'activity' => 'Changes',
    ],
    'order' => [
        'created' => 'New order: :order',
        'completed' => 'Completed: :order',
    ],
    'portal_reply' => 'Reply in the customer portal on :intake',
];
