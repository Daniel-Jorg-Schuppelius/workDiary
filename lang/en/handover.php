<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : handover.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// Handover sheet and "While you were away" (Feature 202, MVP-2056).
return [
    'title' => 'Handover sheet',
    'subtitle' => ':represented to :deputy · :period',
    'open_end' => 'open-ended (preview until :date)',
    'intro' => 'Current status: open items of the person being covered. You only see what you are allowed to open yourself; covering grants no additional rights.',
    'pdf' => 'As PDF',
    'empty_section' => 'Nothing open.',
    'hidden' => '{1} :count more entry is not visible to you.|[2,*] :count more entries are not visible to you.',
    'section' => [
        'open_orders' => 'Open orders',
        'waiting_for_customer' => 'Waiting for customer',
        'customer_deadlines' => 'Customer deadlines in the period',
        'callbacks' => 'Open callback requests',
        'questions' => 'Open questions',
    ],
    'column' => [
        'subject' => 'Item',
        'status' => 'Status',
        'context' => 'Reference',
        'due' => 'Due',
    ],
    'note' => [
        'add' => 'Add handover note',
        'edit' => 'Edit handover note',
        'dialog_title' => 'Handover note',
        'label' => 'Handover note',
        'hint' => 'What the deputy should know about this item. Saving an empty note removes it.',
        'by' => ':name, :date',
        'submit' => 'Save note',
    ],
    'waiting' => [
        'answered' => 'Customer has replied',
        'days' => '{0} since today|{1} for 1 day|[2,*] for :count days',
        'missing' => 'Still missing: :items',
    ],
    'questions' => [
        'from' => 'from :name',
    ],
    'flash' => [
        'note_saved' => 'The handover note has been saved.',
        'note_removed' => 'The handover note has been removed.',
    ],
    'action' => [
        'sheet' => 'Handover sheet',
    ],
    'return' => [
        'title' => 'While you were away',
        'subtitle' => 'Covered by :deputy since :date',
        'intro' => 'What happened to your orders since the cover began, per item. Your own steps are hidden.',
        'empty' => 'Nothing happened to your orders in the meantime.',
        'banner' => 'Welcome back. :name covered for you.',
        'banner_open' => 'While you were away',
        'dismiss' => 'Dismiss',
    ],
];
