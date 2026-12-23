<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_stack.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Stapel „Zu vergeben“ (Feature 212, MVP-2052/2053).

return [
    'title' => 'Zu vergeben',
    'subtitle' => 'Offene Aufträge ohne Zuständige — sortiert nach Frist, Startklar und Eingang der letzten Unterlage',
    'take' => 'Nächsten nehmen',
    'untitled' => 'Auftrag ohne Titel',

    'kpi' => [
        'total' => 'Zu vergeben',
        'ready' => 'Startklar',
    ],

    'filter' => [
        'all_teams' => 'Alle Teams',
        'all_types' => 'Alle Eintragsarten',
        'team' => 'Team',
        'entry_type' => 'Eintragsart',
    ],

    'columns' => [
        'order' => 'Auftrag',
        'deadline' => 'Frist',
        'readiness' => 'Startklar',
        'created' => 'Angelegt',
    ],

    'readiness_none' => 'Ohne Unterlagen',
    'empty_title' => 'Nichts zu vergeben',
    'empty_message' => 'Alle offenen Aufträge, die Sie nehmen dürfen, haben eine zuständige Person.',

    'flash' => [
        'empty' => 'Im Stapel ist gerade kein Auftrag, den Sie nehmen dürfen.',
        'taken' => 'Sie sind jetzt zuständig für „:title“.',
        'given_back' => 'Der Auftrag liegt wieder im Stapel.',
        'give_back_failed' => 'Dieser Auftrag kann nicht in den Stapel zurück.',
    ],

    'give_back' => [
        'action' => 'Zurück in den Stapel',
        'title' => 'Zurück in den Stapel',
        'reason' => 'Grund',
        'reason_hint' => 'Der Grund steht im Verlauf des Auftrags.',
        'submit' => 'Zurückgeben',
    ],

    'settings' => [
        'title' => 'Stapel „Zu vergeben“',
        'enabled' => 'Stapel einschalten',
        'enabled_hint' => 'Offene Aufträge ohne Zuständige liegen im Stapel; mit „Nächsten nehmen“ übernimmt eine Person den nächsten. Ausgeschaltet bleibt die Verteilung, wie sie ist.',
        'teams' => 'Teams je Eintragsart',
        'teams_hint' => 'Ohne Team darf jede Person mit dem Recht nehmen; mit Teams nur deren Mitglieder.',
        'no_teams' => 'Noch keine Teams angelegt — dann darf jede Person mit dem Recht nehmen.',
        'saved' => 'Einstellungen des Stapels gespeichert.',
        'open' => 'Stapel einstellen',
    ],

    'work_queue' => [
        'label' => 'Zu vergeben',
        'title' => '{1} :count Auftrag zu vergeben|[2,*] :count Aufträge zu vergeben',
        'detail' => '{0} keiner startklar|{1} :count startklar|[2,*] :count startklar',
    ],

    'widget' => [
        'title' => 'Zu vergeben',
        'description' => 'Offene Aufträge ohne Zuständige im Stapel, davon startklar.',
        'open' => 'Zum Stapel',
    ],
];
