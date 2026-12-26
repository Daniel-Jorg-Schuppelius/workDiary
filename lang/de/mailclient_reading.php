<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_reading.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'body' => [
        'heading' => 'Nachricht',
        'show_text' => 'Nur Text',
        'show_html' => 'Formatiert anzeigen',
        'frame_title' => 'Inhalt der Nachricht, abgeschottet dargestellt',
        'html_hint' => 'Externe Bilder, Skripte und Formulare sind gesperrt.',
        'html_omitted' => 'Die formatierte Fassung ist zu umfangreich; gezeigt wird der Text.',
        'text_truncated' => 'Der Text ist sehr lang und wurde gekürzt.',
        'empty' => 'Diese Nachricht enthält keinen Text.',
        'unavailable' => 'Der Text konnte nicht geladen werden.',
        'gone' => 'Die Nachricht erscheint nicht mehr im Postfach.',
    ],
    'failure' => [
        'account_inactive' => 'Das Postfach ist pausiert, getrennt oder braucht eine neue Anmeldung; neue Inhalte werden erst danach geladen.',
    ],
    'attachments' => [
        'heading' => 'Anhänge',
        'inline' => 'eingebettet',
        'type' => ':type-Datei',
        'no_type' => 'Datei ohne Endung',
        'size_unknown' => 'Größe unbekannt',
        'misleading' => 'Irreführender Name: Die Datei ist vom Typ :type.',
        'unchecked' => 'Dieser Dateityp wird nicht geprüft und nur als .bin heruntergeladen.',
        'too_large' => 'Der Anhang ist größer als :max und wird nicht geladen.',
        'open' => 'Ansehen',
        'download' => 'Herunterladen',
        'preview_heading' => 'Vorschau: :name',
        'preview_close' => 'Vorschau schließen',
    ],
    'thread' => [
        'heading' => 'Zusammengehörige Nachrichten',
        'hint' => 'Zugeordnet über die Antwortbezüge der Nachrichten, nicht über den Betreff.',
    ],
    'flash' => [
        'download_failed' => 'Der Anhang konnte nicht geladen werden: :reason',
        'attachment_gone' => 'Der Anbieter hat den Anhang nicht gefunden. Die Nachricht wird neu geladen.',
    ],
];
