<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_organize.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'kind' => [
        'local' => 'Nur hier',
        'provider' => 'Beim Anbieter',
    ],

    'field' => [
        'name' => 'Name',
        'color' => 'Farbe',
        'kind' => 'Art',
        'categories' => 'Kategorien',
    ],

    'action' => [
        'categories' => 'Kategorien',
        'manage' => 'Kategorien verwalten',
        'favorite_folder' => 'Ordner als Favorit',
        'unfavorite_folder' => 'Ordner nicht mehr Favorit',
        'favorite_account' => 'Postfach als Favorit',
        'unfavorite_account' => 'Postfach nicht mehr Favorit',
        'save_search' => 'Als Suchordner speichern',
        'search_everywhere' => 'In allen Inhalten suchen',
    ],

    'scope' => [
        'all_accounts' => 'Alle Postfächer',
        'all_folders' => 'Alle Ordner',
    ],

    'filter' => [
        'category' => 'Kategorie',
        'any_category' => 'Alle Kategorien',
    ],

    'shortcuts' => [
        'label' => 'Favoriten und Suchordner',
        'unread' => ':count ungelesen',
        'manage' => 'Suchordner verwalten',
    ],

    'linked' => [
        'more' => '+:count weitere',
    ],

    'panel' => [
        'title' => 'Kategorien',
        'change' => 'Ändern',
    ],

    'assign' => [
        'title' => 'Kategorien zuordnen',
        'submit' => 'Speichern',
        'group' => 'Kategorien dieses Postfachs',
        'hint' => 'Kategorien „Beim Anbieter“ werden auch im Postfach des Anbieters gesetzt und erst übernommen, wenn er sie bestätigt.',
        'empty' => 'Dieses Postfach hat noch keine Kategorien.',
    ],

    'categories' => [
        'title' => 'Kategorien',
        'back' => 'Zurück zum Postfach',
        'hint' => [
            'local' => 'Kategorien gelten nur in diesem Postfach und sind für alle sichtbar, die es lesen. Der Anbieter dieses Postfachs führt keine Kategorien; sie bleiben hier.',
            'provider' => 'Kategorien gelten nur in diesem Postfach und sind für alle sichtbar, die es lesen. Kategorien „Beim Anbieter“ stimmen mit dem Anbieter ab und erscheinen dort auch in anderen Programmen; ihr Name lässt sich hier nicht ändern.',
        ],
        'column' => [
            'name' => 'Kategorie',
            'kind' => 'Art',
            'usage' => 'Nachrichten',
            'actions' => 'Aktionen',
        ],
        'action' => [
            'add' => 'Kategorie anlegen',
            'edit' => 'Kategorie :name bearbeiten',
            'delete' => 'Kategorie :name löschen',
            'delete_short' => 'Löschen',
        ],
        'confirm' => [
            'delete' => 'Kategorie „:name“ löschen? Die Zuordnungen an Nachrichten entfallen.',
        ],
        'empty' => [
            'title' => 'Noch keine Kategorien',
            'text' => 'Legen Sie Kategorien an, um Nachrichten dieses Postfachs zu ordnen.',
        ],
    ],

    'category' => [
        'create_title' => 'Kategorie anlegen',
        'edit_title' => 'Kategorie bearbeiten',
        'submit' => 'Speichern',
        'group' => 'Kategorie',
        'provider_name_hint' => 'Der Name kommt vom Anbieter und lässt sich nur dort ändern.',
        'kind_hint' => '„Beim Anbieter“ erscheint auch in anderen Programmen, die dieses Postfach lesen.',
    ],

    'error' => [
        'name' => 'Bitte geben Sie einen Namen an.',
        'duplicate' => 'Eine Kategorie mit diesem Namen gibt es in diesem Postfach schon.',
        'limit' => 'Dieses Postfach hat die Höchstzahl an Kategorien erreicht.',
        'provider_rename' => 'Kategorien des Anbieters lassen sich nur beim Anbieter umbenennen.',
        'provider_unsupported' => 'Der Anbieter dieses Postfachs führt keine Kategorien.',
        'in_use' => 'Die Kategorie ist beim Anbieter noch an Nachrichten gesetzt. Entfernen Sie sie dort zuerst.',
        'inactive' => 'Das Postfach ist pausiert oder getrennt; Kategorien des Anbieters lassen sich gerade nicht ändern.',
        'provider_unavailable' => 'Der Anbieter dieses Postfachs ist gerade nicht erreichbar.',
        'gone' => 'Die Nachricht ist nicht mehr verfügbar oder Sie dürfen sie nicht mehr ändern.',
        'provider' => 'Der Anbieter hat die Änderung abgelehnt: :error',
    ],

    'flash' => [
        'created' => 'Kategorie angelegt.',
        'updated' => 'Kategorie gespeichert.',
        'deleted' => 'Kategorie gelöscht.',
        'assigned' => 'Kategorien gespeichert.',
        'favorite_added' => 'Als Favorit gemerkt.',
        'favorite_removed' => 'Favorit entfernt.',
    ],

    'search' => [
        'label' => 'E-Mails',
    ],
];
