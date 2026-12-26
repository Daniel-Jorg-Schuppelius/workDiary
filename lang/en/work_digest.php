<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : work_digest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Tageskurzfassung des Arbeitsvorrats per Mail (Feature 179, MVP-2057).
return [
    'mail' => [
        'subject' => 'Your work queue on :date: :count open',
        'title' => 'Your work queue on :date',
        'greeting' => 'Hello :name,',
        'intro' => '{0} no item is waiting for you in the work queue right now.|{1} one item is waiting for you in the work queue.|[2,*] :count items are waiting for you in the work queue.',
        'sources' => 'By source',
        'source' => 'Source',
        'count' => 'Count',
        'urgent' => 'Most urgent',
        'due' => 'due :date',
        'on_behalf_of' => 'deputising for :name',
        'action' => 'Open work queue',
        'footer' => 'You receive this summary because you switched it on in your profile. You can switch it off there under “Notifications”.',
    ],
    'settings' => [
        'enabled' => 'Daily work queue summary by email',
        'enabled_hint' => 'Once a day: count per source and the most urgent items — only what you see in your work queue.',
        'at' => 'Sending time of the daily summary',
        'at_hint' => 'In your local time. Without a value at 07:30.',
    ],
];
