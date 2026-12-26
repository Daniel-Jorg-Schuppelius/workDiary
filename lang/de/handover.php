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

// Übergabezettel und „Während Sie weg waren“ (Feature 202, MVP-2056).
return [
    'title' => 'Übergabezettel',
    'subtitle' => ':represented an :deputy · :period',
    'open_end' => 'offen (Vorschau bis :date)',
    'intro' => 'Stand jetzt: offene Vorgänge der vertretenen Person. Sie sehen nur, was Sie selbst öffnen dürfen; die Vertretung erhält dadurch keine zusätzlichen Rechte.',
    'pdf' => 'Als PDF',
    'empty_section' => 'Nichts offen.',
    'hidden' => '{1} :count weiterer Eintrag ist für Sie nicht sichtbar.|[2,*] :count weitere Einträge sind für Sie nicht sichtbar.',
    'section' => [
        'open_orders' => 'Offene Aufträge',
        'waiting_for_customer' => 'Wartet auf Kunde',
        'customer_deadlines' => 'Kundenfristen im Zeitraum',
        'callbacks' => 'Offene Rückrufbitten',
        'questions' => 'Offene Fragen',
    ],
    'column' => [
        'subject' => 'Vorgang',
        'status' => 'Status',
        'context' => 'Bezug',
        'due' => 'Fällig',
    ],
    'note' => [
        'add' => 'Übergabenotiz hinzufügen',
        'edit' => 'Übergabenotiz bearbeiten',
        'dialog_title' => 'Übergabenotiz',
        'label' => 'Übergabenotiz',
        'hint' => 'Was die Vertretung zu diesem Vorgang wissen sollte. Leer speichern entfernt die Notiz.',
        'by' => ':name, :date',
        'submit' => 'Notiz speichern',
    ],
    'waiting' => [
        'answered' => 'Kunde hat geantwortet',
        'days' => '{0} seit heute|{1} seit 1 Tag|[2,*] seit :count Tagen',
        'missing' => 'Fehlt noch: :items',
    ],
    'questions' => [
        'from' => 'von :name',
    ],
    'flash' => [
        'note_saved' => 'Die Übergabenotiz wurde gespeichert.',
        'note_removed' => 'Die Übergabenotiz wurde entfernt.',
    ],
    'action' => [
        'sheet' => 'Übergabezettel',
    ],
    'return' => [
        'title' => 'Während Sie weg waren',
        'subtitle' => 'Vertreten durch :deputy seit :date',
        'intro' => 'Was an Ihren Aufträgen seit Beginn der Vertretung geschehen ist, je Vorgang. Ihre eigenen Schritte sind ausgeblendet.',
        'empty' => 'An Ihren Aufträgen hat sich in der Zwischenzeit nichts getan.',
        'banner' => 'Willkommen zurück. :name hat Sie vertreten.',
        'banner_open' => 'Während Sie weg waren',
        'dismiss' => 'Ausblenden',
    ],
];
