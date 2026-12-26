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
        'subject' => 'Ihr Arbeitsvorrat am :date: :count offen',
        'title' => 'Ihr Arbeitsvorrat am :date',
        'greeting' => 'Guten Tag :name,',
        'intro' => '{0} im Arbeitsvorrat wartet gerade kein Vorgang auf Sie.|{1} im Arbeitsvorrat wartet ein Vorgang auf Sie.|[2,*] im Arbeitsvorrat warten :count Vorgänge auf Sie.',
        'sources' => 'Nach Quelle',
        'source' => 'Quelle',
        'count' => 'Anzahl',
        'urgent' => 'Am dringendsten',
        'due' => 'fällig :date',
        'on_behalf_of' => 'in Vertretung für :name',
        'action' => 'Arbeitsvorrat öffnen',
        'footer' => 'Sie erhalten diese Kurzfassung, weil Sie sie in Ihrem Profil eingeschaltet haben. Abschalten können Sie sie dort unter „Benachrichtigungen“.',
    ],
    'settings' => [
        'enabled' => 'Tageskurzfassung des Arbeitsvorrats per E-Mail',
        'enabled_hint' => 'Einmal am Tag: Anzahl je Quelle und die dringendsten Vorgänge — nur, was Sie im Arbeitsvorrat sehen.',
        'at' => 'Versandzeit der Tageskurzfassung',
        'at_hint' => 'In Ihrer Ortszeit. Ohne Angabe um 07:30 Uhr.',
    ],
];
