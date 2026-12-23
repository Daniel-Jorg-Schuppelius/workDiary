<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_workspace.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Arbeitsplatz',
    'back' => 'Zurück zur Mail',

    'area' => [
        'mail' => 'E-Mail',
        'today' => 'Heute',
        'calendar' => 'Kalender',
        'contacts' => 'Kontakte',
        'tasks' => 'Arbeitsvorrat',
        'notes' => 'Notizen',
    ],

    'action' => [
        'open' => 'Termin, Aufgabe, Notiz …',
    ],

    'dialog' => [
        'title' => 'Mit dieser Mail weiterarbeiten',
        'intro' => 'Legen Sie in den vorhandenen Bereichen einen Termin, eine Aufgabe, eine Notiz oder einen Kontakt an. Sie bleiben dabei auf dieser Mail. Aus der Mail wird nur übernommen, was Sie ausdrücklich wählen; was Sie eintragen, sehen die Personen, die den Bereich sehen.',
        'empty' => 'Für Termine, Aufgaben, Notizen und Kontakte fehlen Ihnen Rechte oder Module.',
        'open' => ':area öffnen',
        'close' => 'Schließen',
    ],

    'section' => [
        'event' => [
            'title' => 'Termin',
            'hint' => 'Termine sind Veranstaltungen der Organisation: Verantwortliche und Teilnehmende sehen sie, die Veranstaltungsliste zeigt sie allen. Private Termine gibt es noch nicht.',
        ],
        'task' => [
            'title' => 'Aufgabe',
            'hint' => 'Die Aufgabe liegt in einem Projekt: Wer das Projekt sieht, sieht die Aufgabe, nicht aber die Mail. Sie erscheint mit ihrer Fälligkeit im Arbeitsvorrat der zuständigen Person.',
        ],
        'note' => [
            'title' => 'Notiz',
            'hint' => 'Die Wiedervorlage ist eine private Notiz: Nur Sie sehen sie, auch die Administration nicht, und der Arbeitsvorrat erinnert Sie. Eine Notiz für andere legen Sie intern oder beim Kunden an.',
        ],
        'contact' => [
            'title' => 'Kontakt',
            'hint' => 'Kontakte sind Geschäftskontakte der Organisation. Ein persönliches Adressbuch gibt es noch nicht.',
        ],
    ],

    'create' => [
        'appointment' => 'Termin anlegen',
        'address_book_contact' => 'Absender ins Adressbuch übernehmen',
        'event' => 'Veranstaltung anlegen',
        'mail_task' => 'Aufgabe zur Mail anlegen',
        'mail_note' => 'Private Wiedervorlage anlegen',
        'note' => 'Notiz anlegen',
        'external_contact' => 'Externen Kontakt anlegen',
        'customer' => 'Kunden anlegen',
    ],
];
