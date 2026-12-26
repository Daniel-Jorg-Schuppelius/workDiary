<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_templates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Mailvorlagen',
    'subtitle' => 'Wiederkehrende Texte mit Anhängen für neue Nachrichten. Persönliche Vorlagen sehen nur Sie.',
    'back' => 'Entwürfe',
    'inactive' => 'Inaktiv',
    'column' => [
        'name' => 'Name',
        'kind' => 'Art',
        'attachments' => 'Anhänge',
        'actions' => 'Aktionen',
    ],
    'kind' => [
        'personal' => 'Persönlich',
        'shared' => 'Gemeinsam',
    ],
    'action' => [
        'create' => 'Neue Vorlage',
        'edit' => ':name bearbeiten',
        'delete' => ':name löschen',
        'delete_short' => 'Löschen',
        'remove_attachment_short' => 'Entfernen',
    ],
    'confirm' => [
        'delete' => 'Vorlage „:name“ mit ihren Anhängen löschen? Bereits verfasste Nachrichten bleiben, wie sie sind.',
        'remove_attachment' => 'Anhang „:name“ aus der Vorlage entfernen?',
    ],
    'dialog' => [
        'create_title' => 'Neue Mailvorlage',
        'edit_title' => 'Mailvorlage bearbeiten',
        'submit' => 'Vorlage speichern',
        'group' => 'Vorlage',
        'group_attachments' => 'Anhänge',
        'placeholder_hint' => 'Platzhalter wie {{customer_name}} werden beim Einfügen mit den Angaben zum ersten Empfänger gefüllt, sofern er als Kunde bekannt ist.',
        'shared_hint' => 'Gemeinsame Vorlagen stehen allen in Ihrer Organisation zur Verfügung.',
        'shared_fixed' => 'Diese Vorlage ist gemeinsam. Sie pflegen sie, weil Sie Textbausteine verwalten dürfen.',
        'attachments_hint' => 'Höchstens :count Dateien, je bis :max. Beim Einfügen bekommt der Entwurf eine Kopie.',
        'attachments_add' => 'Dateien hinzufügen',
        'remove_attachments' => 'Anhänge entfernen',
    ],
    'field' => [
        'name' => 'Name',
        'body' => 'Text',
        'is_shared' => 'Für die ganze Organisation freigeben',
    ],
    'flash' => [
        'created' => 'Vorlage angelegt.',
        'updated' => 'Vorlage gespeichert.',
        'deleted' => 'Vorlage gelöscht.',
        'attachment_removed' => 'Anhang entfernt.',
    ],
    'error' => [
        'attachment_missing' => 'Der Anhang „:name“ der Vorlage ist nicht mehr vorhanden. Entfernen Sie ihn aus der Vorlage oder laden Sie ihn neu hoch.',
        'unknown' => 'Diese Vorlage gibt es nicht oder nicht mehr.',
        'empty' => 'Die Vorlage braucht einen Text.',
        'shared_forbidden' => 'Gemeinsame Vorlagen pflegt nur, wer Textbausteine verwalten darf.',
    ],
    'empty' => [
        'title' => 'Noch keine Mailvorlagen',
        'message' => 'Legen Sie eine persönliche Vorlage an, um wiederkehrende Texte schneller zu schreiben.',
        'message_share' => 'Legen Sie eine persönliche oder eine gemeinsame Vorlage für Ihre Organisation an.',
    ],
];
