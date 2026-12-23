<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_routines.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Routinen: wiederkehrende Aufträge ohne Projekt (Feature 210, MVP-2048).

return [
    'title' => 'Routinen',
    'subtitle' => 'Wiederkehrende Aufträge ohne Projekt — für einen festen Kunden oder je Kunde einer Auswahl',
    'new' => 'Neue Routine',
    'edit' => 'Routine bearbeiten',
    'save' => 'Routine speichern',
    'empty' => 'Noch keine Routinen.',
    'empty_hint' => 'Eine Routine legt in jedem Turnus Aufträge an: für einen festen Kunden oder je Kunde einer Auswahl genau einen.',

    'columns' => [
        'name' => 'Routine',
        'customers' => 'Kunden',
        'rhythm' => 'Turnus',
        'next' => 'Nächster Termin',
        'assignee' => 'Zuständig',
        'procedure' => 'Ablauf',
        'status' => 'Status',
    ],

    'status' => [
        'active' => 'Aktiv',
        'inactive' => 'Inaktiv',
        'suggestion' => 'Vorschlag aus dem Branchenprofil',
    ],

    'fixed_customer' => 'Fester Kunde: :name',
    'no_customer' => 'Ohne Kunde',
    'assignee_responsibility' => 'Kundenverantwortung, sonst :name',
    'assignee_responsibility_stack' => 'Kundenverantwortung, sonst Stapel',
    'assignee_stack' => 'Stapel „Zu vergeben“',

    'actions' => [
        'preview' => 'Wer ist betroffen?',
        'run' => 'Jetzt erzeugen',
        'delete' => 'Routine löschen',
        'delete_confirm' => 'Routine löschen? Bereits erzeugte Aufträge bleiben erhalten.',
        'settings' => 'Stapel einstellen',
    ],

    'flash' => [
        'created' => 'Routine angelegt.',
        'updated' => 'Routine gespeichert.',
        'deleted' => 'Routine gelöscht.',
        'run' => '{0} Keine neuen Aufträge.|{1} :count Auftrag erzeugt.|[2,*] :count Aufträge erzeugt.',
    ],

    'form' => [
        'description' => 'Beschreibung',
        'defaults' => 'Auftrag',
        'title_hint' => 'Platzhalter: {date}, {iso_date}, {year}, {month}, {week}, {customer}',
        'title_placeholder' => 'Umsatzsteuer-Voranmeldung {month}/{year} – {customer}',
        'assignee' => 'Zuständig, wo keine Kundenverantwortung besteht',
        'assignee_hint' => 'Mit Kundenauswahl ist die Kundenverantwortung zuständig. Fehlt beides, landet der Auftrag im Stapel „Zu vergeben“.',
        'procedure' => 'Ablauf aus Verfahrensvorlage',
        'procedure_hint' => 'Startet beim Anlegen einen Verfahrenslauf am Auftrag.',
    ],

    'selection' => [
        'legend' => 'Kunden',
        'kind' => 'Kundenauswahl',
        'kind_none' => 'Keine Auswahl (fester Kunde oder ohne Kunde)',
        'kind_hint' => 'Mit Kundenauswahl entsteht je Kunde und Periode genau ein Auftrag. Archivierte Kunden zählen nie.',
        'customer' => 'Fester Kunde (ohne Auswahl)',
        'filter' => 'Gespeicherter Kundenfilter',
        'filter_all' => 'Alle aktiven Kunden',
        'filter_hint' => 'Der Filter wird beim Speichern übernommen; spätere Änderungen an Ihrem Filter wirken nicht.',
        'trait' => 'Merkmal',
        'trait_none' => 'Kein Regelsatz mit wählbaren Merkmalen eingeschaltet.',
        'service' => 'Leistung',
        'service_none' => 'Noch keine Leistungen im Leistungsplan.',
        'yes' => 'ja',
        'invalid' => 'Diese Auswahl steht nicht zur Verfügung.',
        'none' => 'Keine Kundenauswahl',
        'describe' => [
            'filter' => 'Kundenfilter „:name“',
            'trait' => 'Merkmal: :label',
            'service' => 'Leistung: :label',
        ],
    ],

    'preview' => [
        'title' => 'Wer ist betroffen?',
        'next' => 'Termin am :date, Periode :period',
        'none' => 'Kein Termin in den nächsten :days Tagen.',
        'empty' => 'Die Auswahl trifft derzeit keinen Kunden.',
        'single' => 'Ohne Kundenauswahl entsteht je Termin ein Auftrag.',
        'customer' => 'Kunde',
        'assignee' => 'Zuständig',
        'state' => 'Stand',
        'exists' => 'Auftrag besteht',
        'new' => 'Wird angelegt',
        'count' => '{1} :count Kunde betroffen|[2,*] :count Kunden betroffen',
        'inactive' => 'Die Routine ist inaktiv; erst nach dem Aktivieren entstehen Aufträge.',
    ],

    'calendar' => [
        'title' => 'Routine: :name',
    ],
];
