<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_followup.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'dialog' => [
        'title' => [
            'task' => 'Aufgabe zur Mail',
            'note' => 'Private Wiedervorlage',
        ],
        'submit' => [
            'task' => 'Aufgabe anlegen',
            'note' => 'Wiedervorlage anlegen',
        ],
        'intro' => [
            'task' => 'Die Aufgabe entsteht im gewählten Projekt und erscheint mit ihrer Fälligkeit im Arbeitsvorrat der zuständigen Person. Wer das Projekt sieht, sieht die Aufgabe, nicht aber die Mail.',
            'note' => 'Die Wiedervorlage ist eine private Notiz: Nur Sie sehen sie, auch die Administration nicht. Der Arbeitsvorrat erinnert Sie zum gewählten Zeitpunkt.',
        ],
        'existing' => '{1} Mit dieser Mail ist bereits eine Nachverfolgung verknüpft.|[2,*] Mit dieser Mail sind bereits :count Nachverfolgungen verknüpft.',
        'what' => 'Was ist zu tun?',
        'release' => 'Aus der Mail übernehmen',
        'release_hint' => [
            'task' => 'Ohne Haken bleibt die Mail beim Postfach. Mit Haken steht der Betreff oder der Text in der Aufgabe und ist für alle sichtbar, die das Projekt sehen.',
            'note' => 'Ohne Haken bleibt die Mail beim Postfach. Mit Haken steht der Betreff oder der Text in Ihrer privaten Notiz.',
        ],
    ],

    'field' => [
        'title' => [
            'task' => 'Titel der Aufgabe',
            'note' => 'Wiedervorlage',
        ],
        'project' => 'Projekt',
        'due_date' => 'Fällig am',
        'priority' => 'Priorität',
        'assignee' => 'Zuständig',
        'next_action_due_at' => 'Erinnern am',
        'note' => 'Eigene Notiz',
        'take_subject' => 'Betreff der Mail als Titel übernehmen',
        'take_text' => 'Text der Mail übernehmen',
        'flag' => 'Mail im Postfach markieren',
    ],

    'hint' => [
        'title' => 'Selbst formulieren oder unten den Betreff übernehmen.',
        'project' => 'Nur Projekte, die Sie sehen dürfen.',
        'assignee' => 'Die Person muss dem Projekt zugeordnet sein; ohne Zuordnung jede Person der Organisation.',
        'note' => 'Nur für Sie sichtbar.',
        'take_text' => [
            'task' => 'Der Text steht danach in der Beschreibung der Aufgabe.',
            'note' => 'Der Text steht danach in Ihrer Notiz.',
        ],
        'flag' => 'Setzt den Merker auch beim Anbieter. Eine Markierung allein legt keine Aufgabe an.',
    ],

    'error' => [
        'assignee' => 'Die zuständige Person ist dem Projekt nicht zugeordnet.',
        'title_required' => 'Bitte einen Titel angeben oder den Betreff übernehmen.',
        'text_unavailable' => 'Der Text der Mail ist nicht verfügbar: :reason',
        'text_empty' => 'Die Mail enthält keinen Text.',
    ],

    'flash' => [
        'task_created' => 'Die Aufgabe wurde angelegt und mit der Mail verknüpft.',
        'note_created' => 'Die private Wiedervorlage wurde angelegt und mit der Mail verknüpft.',
        'flag_failed' => 'Die Mail konnte beim Anbieter nicht markiert werden.',
    ],

    'panel' => [
        'title' => 'Nachverfolgung',
        'flagged_without' => 'Die Mail ist markiert, aber noch mit keiner Aufgabe oder Wiedervorlage verknüpft.',
        'due' => 'fällig :date',
        'open_project' => 'Projekt öffnen',
        'open' => 'Öffnen',
        'complete' => 'Erledigt',
    ],
];
