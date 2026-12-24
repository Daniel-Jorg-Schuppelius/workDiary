<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Automatische Mail-Ablage und „Anhänge verteilen“ (Feature 215).
return [
    'title' => 'Automatisch abgelegt',
    'subtitle' => 'Stufe: :mode · Schwelle :threshold',
    'empty_title' => 'Keine automatischen Ablagen',
    'empty_message' => 'Im gewählten Zeitraum hat der Mail-Eingang nichts abgelegt.',
    'score' => 'Wert :score',
    'trust_missing' => 'Ohne Urteil',
    'filter' => ['all' => 'Alle'],
    'column' => [
        'filed_at' => 'Zeit',
        'subject' => 'Betreff',
        'customer' => 'Kunde',
        'order' => 'Auftrag',
        'recipient' => 'An',
        'reason' => 'Grund',
        'checks' => 'Echtheit und Ton',
        'status' => 'Stand',
        'actions' => 'Aktionen',
    ],
    'action' => [
        'acknowledge' => 'Gesehen',
        'undo' => 'Zurücknehmen',
        'list' => 'Automatisch abgelegt',
    ],
    'settings' => [
        'title' => 'Automatische Ablage',
        'organization' => 'Organisation',
        'description' => 'Sichere Treffer legt der Mail-Eingang selbst am Auftrag ab. Beobachten Sie zuerst im Probelauf.',
        'mode' => 'Stufe',
        'threshold' => 'Schwelle',
        'threshold_hint' => 'Kennung 100, Absender mit einem offenen Auftrag 90, mit einem wartenden Auftrag 85.',
        'mailboxes' => 'Postfächer',
        'mailboxes_hint' => 'Ein Postfach kann von der Organisation abweichen. „Aus“ für die Organisation gilt für alle.',
        'inherit' => 'Wie die Organisation',
    ],
    'undo' => [
        'title' => 'Ablage zurücknehmen',
        'intro' => 'Die Mail liegt am Auftrag „:order“ (:customer) mit :documents Dokument(en) und :positions eingegangenen Position(en). Zurücknehmen löscht Notiz und Dokumente, öffnet die Positionen und den Fall im Eingang wieder.',
        'correction' => 'Richtiger Kunde',
        'correction_hint' => 'Optional: die Mail gleich als Notiz beim richtigen Kunden buchen.',
        'customer' => 'Kunde',
        'no_customer' => 'Nur zurücknehmen',
        'candidate' => 'Vorschlag des Eingangs',
        'remember_sender' => 'Absender künftig diesem Kunden zuordnen',
        'submit' => 'Zurücknehmen',
        'note_reason' => 'Automatische Ablage zurückgenommen',
        // Phase 209: verkürzte Wiedervorlage und seither Ergänztes (MVP-2107)
        'park_hint' => 'Hat der Eingang eine Wiedervorlage fällig gemacht, gilt wieder das Datum davor.',
        'kept_intro' => 'Seither ergänzt, bleibt deshalb stehen:',
        'kept_note' => 'die Notiz „:subject“ (Anhänge von Hand oder später geändert)',
        'kept_document' => 'das Dokument „:title“ (neue Fassung)',
    ],
    'flash' => [
        'undone' => 'Die Ablage ist zurückgenommen. Der Fall steht wieder im Eingang.',
        'undone_corrected' => 'Die Ablage ist zurückgenommen und die Mail beim richtigen Kunden gebucht.',
        'acknowledged' => 'Als gesehen markiert.',
        'settings_saved' => 'Die Einstellungen der automatischen Ablage sind gespeichert.',
    ],
    'error' => [
        'not_undoable' => 'Diese Ablage lässt sich nicht mehr zurücknehmen.',
        'document_in_use' => 'Das Dokument „:title“ wird inzwischen verwendet und kann nicht gelöscht werden.',
        'case_not_reopenable' => 'Der Fall im Eingang lässt sich nicht wieder öffnen.',
        'not_acknowledgeable' => 'Diese Ablage ist schon gesehen oder zurückgenommen.',
        'customer_unknown' => 'Diesen Kunden gibt es nicht oder Sie dürfen ihn nicht sehen.',
    ],
    'work_queue' => [
        'source' => 'Automatisch abgelegte Mails',
        'item' => 'Mail abgelegt: :subject (Auftrag :order)',
    ],
    'distribute' => [
        'action' => 'Anhänge verteilen',
        'title' => 'Anhänge verteilen',
        'intro' => 'Wählen Sie je Anhang ein Ziel und die Dokumentart. Anhänge ohne Ziel bleiben liegen.',
        'submit' => 'Ablegen',
        'empty_title' => 'Keine Anhänge',
        'empty_message' => 'Diese Mail hat keine abgelegten Anhänge.',
        'no_targets' => 'Es gibt kein Ziel, an dem Sie ablegen dürfen.',
        'column' => ['file' => 'Datei', 'target' => 'Ziel', 'type' => 'Dokumentart'],
        'type_auto' => 'Automatisch erkennen',
        'in_archive' => 'aus :archive',
        'blocked' => 'Gesperrt bis zur Freigabe',
        'refusal' => [
            'nested_archive' => 'Archiv im Archiv, nicht entpackt',
            'dangerous' => 'Ausführbar oder getarnt, gesperrt',
            'mime' => 'Dateityp nicht erlaubt',
            'size' => 'Zu groß',
            'archive_limit' => 'Archiv über der Grenze (100 Dateien, 50 MB)',
            'archive_unsafe' => 'Unsicherer Pfad im Archiv',
            'archive_unreadable' => 'Archiv nicht lesbar',
            'missing' => 'Datei fehlt',
        ],
        'skip' => 'Nicht ablegen',
        'not_distributable' => 'Kann nicht abgelegt werden',
        'group' => ['customers' => 'Kunde', 'orders' => 'Auftrag', 'positions' => 'Position einer Anforderung'],
        'flash' => [
            'filed' => '{0} Nichts abgelegt.|{1} Ein Anhang ist abgelegt.|[2,*] :count Anhänge sind abgelegt.',
            'existing' => 'Schon abgelegt: :names.',
            'denied' => 'Ohne Recht am Ziel: :names.',
            'refused' => 'Nicht ablegbar: :names.',
        ],
        'origin' => 'Aus E-Mail verteilt: :subject (Message-ID :message_id)',
        'origin_archive' => 'Aus E-Mail verteilt: :subject (Message-ID :message_id), Archiv :archive, Pfad :path',
    ],
    'privacy' => [
        'title' => 'Automatische Mail-Ablage',
        'family' => [
            'filings' => 'Automatisch abgelegte Mails',
            'steps' => 'Schritte im Ablageprotokoll',
            'rules' => 'Absender-Regeln',
        ],
        'column' => [
            'filed_at' => 'Zeit',
            'subject' => 'Betreff',
            'status' => 'Stand',
            'reason' => 'Grund',
            'trust' => 'Echtheit',
            'tone' => 'Ton',
            'occurred_at' => 'Zeit',
            'event' => 'Schritt',
            'sender' => 'Absender',
            'created_at' => 'Angelegt',
        ],
    ],
];
