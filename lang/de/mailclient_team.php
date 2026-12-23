<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_team.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'someone' => 'Jemand',
    'nobody' => 'Niemand',

    'members' => [
        'title' => 'Mitglieder',
        'back' => 'Zurück zu den Postfächern',
        'hint' => 'Rechte gelten nur für dieses Postfach. Bearbeiten und Senden setzen Lesen voraus; Verwalten erlaubt, Mitglieder und Verbindung zu pflegen. Ein entzogenes Recht wirkt sofort, auch auf offene Entwürfe.',
        'column' => [
            'person' => 'Person',
            'actions' => 'Aktionen',
        ],
        'granted' => 'erteilt',
        'not_granted' => 'nicht erteilt',
        'badge' => [
            'you' => 'Sie',
            'deactivated' => 'Deaktiviert',
            'without_module' => 'Ohne Mailclient',
            'without_module_hint' => 'Der Person fehlt das Recht, den Mailclient zu nutzen. Sie sieht das Postfach erst, wenn ihre Rolle es erhält.',
            'grant_holder' => 'Hält die Anmeldung',
            'grant_holder_hint' => 'Über die Anmeldung dieser Person ruft workDiary das Postfach ab. Wird sie entfernt, muss jemand das Postfach neu anmelden.',
            'delegate_until' => 'Vertretung bis :date',
            'delegate_expired' => 'Vertretung abgelaufen',
        ],
        'action' => [
            'add' => 'Mitglied hinzufügen',
            'open' => 'Mitglieder',
            'edit' => 'Rechte von :name ändern',
            'remove' => ':name entfernen',
            'remove_short' => 'Entfernen',
        ],
        'confirm' => [
            'remove' => ':name aus diesem Postfach entfernen? Lesen, Senden und offene Entwürfe enden sofort, Zuweisungen werden gelöst.',
            'remove_grant_holder' => ':name aus diesem Postfach entfernen? Über diese Person ist das Postfach angemeldet: Der Abruf stoppt, bis jemand es neu anmeldet. Zuweisungen werden gelöst.',
        ],
    ],

    'dialog' => [
        'title_add' => 'Mitglied hinzufügen',
        'title_edit' => 'Rechte ändern',
        'add' => 'Hinzufügen',
        'save' => 'Speichern',
        'no_candidates' => 'Alle aktiven Personen Ihrer Organisation sind bereits Mitglied.',
        'group_person' => 'Person',
        'group_rights' => 'Rechte',
        'rights_hint' => 'Mindestens ein Recht. Bearbeiten und Senden nur zusammen mit Lesen.',
    ],

    'field' => [
        'user' => 'Person',
        'assignee' => 'Zuständig',
    ],

    'list' => [
        'column' => 'Zuständig',
    ],

    'panel' => [
        'title' => 'Bearbeitung im Team',
        'assignee' => 'Zuständig',
        'assigned_by' => 'zugewiesen von :name am :at',
        'status' => 'Stand',
        'done_by' => 'erledigt von :name am :at',
        'last_reply' => 'Letzte Antwort',
        'last_reply_value' => ':name am :at',
        'action' => [
            'take' => 'Übernehmen',
            'assign' => 'Zuweisen',
            'done' => 'Erledigt',
            'reopen' => 'Wieder öffnen',
        ],
    ],

    'assign' => [
        'title' => 'Mail zuweisen',
        'group' => 'Zuständigkeit',
        'hint' => 'Zur Auswahl stehen Mitglieder mit Leserecht. „Niemand“ löst die Zuständigkeit.',
        'submit' => 'Zuweisen',
    ],

    'flash' => [
        'added' => ':name wurde hinzugefügt.',
        'updated' => 'Die Rechte von :name wurden geändert.',
        'removed' => ':name wurde entfernt.',
        'assigned' => 'Die Mail ist jetzt :name zugewiesen.',
        'unassigned' => 'Die Zuständigkeit wurde gelöst.',
        'status_done' => 'Die Mail ist als erledigt markiert.',
        'status_open' => 'Die Mail ist wieder offen.',
        'message_gone' => 'Die Mail liegt nicht mehr im Postfach. Sie wurde verschoben oder gelöscht.',
    ],

    'error' => [
        'user' => 'Wählen Sie eine aktive Person Ihrer Organisation.',
        'already_member' => ':name ist bereits Mitglied.',
        'personal' => 'Ein persönliches Postfach hat nur seine Inhaberin oder seinen Inhaber.',
        'no_rights' => 'Wählen Sie mindestens ein Recht.',
        'read_required' => 'Bearbeiten und Senden setzen das Leserecht voraus.',
        'last_manager' => 'Das Postfach braucht mindestens eine Person, die es verwaltet.',
        'delegate_manage' => 'Eine Vertretung verwaltet nie. Beenden Sie die Vertretung und tragen Sie die Person unbefristet ein.',
        'manage_forbidden' => 'Mitglieder pflegt nur, wer das Postfach verwaltet.',
        'edit_forbidden' => 'Für diese Mail fehlt Ihnen das Recht zum Bearbeiten.',
        'assignee' => 'Zuweisen lässt sich nur an Mitglieder mit Leserecht.',
        'stale_assignee' => 'Inzwischen ist :name zuständig. Prüfen Sie die Zuweisung und versuchen Sie es erneut.',
        'invalid_transition' => 'Dieser Wechsel des Stands ist nicht möglich.',
    ],

    'conflict' => [
        'replied' => [
            'label' => 'Antwort aus dem Team',
            'text' => ':name hat am :at bereits geantwortet.',
        ],
        'replied_elsewhere' => [
            'label' => 'Antwort aus einem anderen Programm',
            'text' => '{1} Aus dem Postfach wurde am :at geantwortet, etwa über ein anderes Mailprogramm.|[2,*] Aus dem Postfach wurde :count-mal geantwortet, zuletzt am :at.',
        ],
        'new_message' => [
            'label' => 'Neue Nachricht im Verlauf',
            'text' => '{1} Im Verlauf ist am :at eine neue Nachricht eingegangen.|[2,*] Im Verlauf sind :count neue Nachrichten eingegangen, zuletzt am :at.',
        ],
        'reassigned' => [
            'label' => 'Neue Zuständigkeit',
            'text' => 'Die Mail wurde am :at :name zugewiesen.',
        ],
        'completed' => [
            'label' => 'Erledigt',
            'text' => ':name hat die Mail am :at als erledigt markiert.',
        ],
    ],

    'send_notice' => [
        'title' => 'Seit Sie die Mail geöffnet haben, hat sich etwas geändert:',
        'confirm' => 'Ich habe die Änderungen gesehen und möchte trotzdem senden.',
    ],

    'notification' => [
        'assigned_title' => 'Mail zugewiesen',
        'assigned' => 'Ihnen wurde eine Mail im Postfach :account zugewiesen (von :name).',
    ],

    'work_queue' => [
        'label' => 'Mir zugewiesene Mails',
        'item' => 'Zugewiesene Mail in :account',
        'assigned_by' => 'zugewiesen von :name',
    ],
];
