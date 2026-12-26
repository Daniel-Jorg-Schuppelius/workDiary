<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_actions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'read' => 'Als gelesen markieren',
        'unread' => 'Als ungelesen markieren',
        'flag' => 'Markieren',
        'unflag' => 'Markierung entfernen',
        'archive' => 'Archivieren',
        'trash' => 'In den Papierkorb',
        'move' => 'Verschieben …',
    ],
    'bulk' => [
        'selected' => ':n Nachrichten ausgewählt',
    ],
    'done' => [
        'read' => '{1} Die Nachricht ist als gelesen markiert.|[2,*] :count Nachrichten sind als gelesen markiert.',
        'unread' => '{1} Die Nachricht ist als ungelesen markiert.|[2,*] :count Nachrichten sind als ungelesen markiert.',
        'flag' => '{1} Die Nachricht ist markiert.|[2,*] :count Nachrichten sind markiert.',
        'unflag' => '{1} Die Markierung ist entfernt.|[2,*] Die Markierung von :count Nachrichten ist entfernt.',
        'archive' => '{1} Die Nachricht ist archiviert.|[2,*] :count Nachrichten sind archiviert.',
        'trash' => '{1} Die Nachricht liegt im Papierkorb.|[2,*] :count Nachrichten liegen im Papierkorb.',
        'move' => '{1} Die Nachricht ist verschoben.|[2,*] :count Nachrichten sind verschoben.',
    ],
    'awaiting_sync' => '{1} Im Zielordner erscheint sie nach dem nächsten Abruf; der Abruf ist angestoßen.|[2,*] :count davon erscheinen im Zielordner nach dem nächsten Abruf; der Abruf ist angestoßen.',
    'stale' => '{1} Eine Nachricht wurde inzwischen verschoben oder entfernt. Die Ansicht war veraltet; an dieser Nachricht wurde nichts geändert.|[2,*] :count Nachrichten wurden inzwischen verschoben oder entfernt. Die Ansicht war veraltet; an diesen Nachrichten wurde nichts geändert.',
    'gone' => '{1} Eine Nachricht gibt es beim Anbieter nicht mehr; sie ist aus der Liste entfernt.|[2,*] :count Nachrichten gibt es beim Anbieter nicht mehr; sie sind aus der Liste entfernt.',
    'not_applied' => '{1} Die Änderung ist noch nicht übernommen: :reason|[2,*] Für :count Nachrichten ist die Änderung noch nicht übernommen: :reason',
    'reason' => [
        'unsupported_move' => 'Der Mailserver kann Nachrichten nicht sicher verschieben (MOVE oder UIDPLUS fehlt). Es wurde nichts verschoben und nichts gelöscht.',
        'unsupported_flags' => 'Der Mailserver lässt diesen Merker nicht dauerhaft setzen.',
        'unsupported' => 'Der Mailserver unterstützt diese Aktion nicht.',
        'no_folder_archive' => 'Für dieses Postfach ist kein Archivordner bekannt.',
        'no_folder_trash' => 'Für dieses Postfach ist kein Papierkorb bekannt.',
        'no_folder_target' => 'Den Zielordner gibt es in diesem Postfach nicht mehr.',
        'inactive' => 'Das Postfach ist nicht aktiv. Prüfen Sie es in der Postfachverwaltung.',
        'provider_unavailable' => 'Der Anbieter dieses Postfachs ist für Ihre Organisation nicht eingeschaltet.',
        'forbidden' => 'Ihre Rechte an diesem Postfach reichen dafür nicht mehr aus.',
        'unknown' => 'Der Mailserver hat die Aktion nicht ausgeführt.',
    ],
    'notice' => [
        'inactive' => 'Aktionen sind erst wieder möglich, wenn das Postfach aktiv ist.',
        'provider_unavailable' => 'Aktionen sind nicht möglich, weil der Anbieter dieses Postfachs für Ihre Organisation nicht eingeschaltet ist.',
        'move_unsupported' => 'Verschieben, Archivieren und Papierkorb sind nicht möglich, weil der Mailserver kein sicheres Verschieben bestätigt hat.',
    ],
    'dialog' => [
        'title' => '{1} Nachricht verschieben|[2,*] :count Nachrichten verschieben',
        'target' => 'Zielordner',
        'hint' => 'Verschoben wird beim Anbieter. Die Nachricht bleibt erhalten und lässt sich zurückverschieben.',
        'submit' => 'Verschieben',
        'no_targets' => 'In diesem Postfach gibt es keinen anderen Ordner.',
    ],
    'error' => [
        'target' => 'Wählen Sie einen Ordner dieses Postfachs.',
    ],
];
