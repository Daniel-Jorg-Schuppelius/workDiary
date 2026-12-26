<?php
/*
 * Created on   : Sun Jul 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'E-Mail-Eingang',
    'intro' => 'Postfächer werden regelmäßig ab dem zuletzt erreichten Stand abgerufen, auch bereits gelesene Mails. Neue Mails landen als Vorschläge in der Integrations-Inbox, Rechnungen im Rechnungseingang; verarbeitete Mails werden nur markiert oder verschoben, nie gelöscht.',
    'to_inbox' => 'Zur Zuordnungs-Inbox',
    'title_edit' => 'Postfach bearbeiten',
    'to_inbox_count' => 'Zur Zuordnungs-Inbox (:count)',

    'mailboxes_heading' => 'Postfächer',
    'no_connections' => 'Noch kein Postfach verbunden.',
    'add_heading' => 'Postfach hinzufügen',

    'inbox' => [
        'invoice_action' => 'Als Eingangsrechnung übernehmen',
        'no_subject' => '(ohne Betreff)',
        'invoice_mailbox' => 'Rechnungspostfach · :from',
        'book_action' => 'Als Kommunikationsnotiz buchen',
        'book_ticket_action' => 'Als Service-Ticket buchen',
        'book_customer_placeholder' => '… Kunde (leer = erkannter Absender)',
        // Rechnungsnachfrage und Notiz am Auftrag (Feature 166, MVP-1201)
        'inquiry_action' => 'Als Rechnungsnachfrage erfassen',
        'inquiry_number_placeholder' => 'Rechnungs-/Belegnummer',
        'order_action' => 'Als Notiz am Auftrag buchen',
        'order_placeholder' => '… Auftrag wählen',
        'order_no_customer' => 'Ohne Kunde',
        'invoice_review' => [
            'multiple' => 'Mehrere Rechnungen erkannt – bitte zuordnen',
            'sender_unknown' => 'Rechnung erkannt, Absender unbekannt – bitte prüfen',
            'no_customer' => 'Beleg erkannt, kein Kunde zugeordnet – bitte prüfen',
            'generic' => 'Rechnung erkannt – bitte prüfen',
        ],
    ],

    'dms' => [
        'action' => 'In die Dokumentenablage übernehmen',
        'origin' => 'Aus E-Mail übernommen: :subject (Message-ID :message_id)',
        'imported' => ':count Anhang/Anhänge in die Dokumentenablage übernommen.',
        'none' => 'Keine übernehmbaren Anhänge vorhanden.',
    ],

    'encryption' => [
        'none' => 'Keine',
    ],

    'field' => [
        'mailbox_address' => 'Postfachadresse',
        'mailbox_address_hint' => 'Leer lassen für das Postfach des verbundenen Kontos. Für ein freigegebenes Postfach (z. B. rechnungen@…) braucht das Konto in Exchange Vollzugriff darauf, und der Mail-Versand im Microsoft-365-Plugin muss danach neu verbunden werden, damit die App das Recht Mail.ReadWrite.Shared erhält.',
        'password_keep' => 'Leer lassen, um das gespeicherte Passwort zu behalten.',
        'fetch_since' => 'Abruf ab',
        'fetch_since_hint' => 'Mails, die vor diesem Tag eingegangen sind, werden nicht abgerufen. Ein früheres Datum holt ältere Mails nach.',
        'folder_hint_error' => 'Die Ordnerliste ließ sich nicht laden (:error). Ordner von Hand eintragen, Unterordner mit „/“ trennen.',
        'folder_hint_select' => 'Ordner des Postfachs; nach einer geänderten Postfachadresse lädt die Liste neu.',
        'folder_hint_unavailable' => 'Die Ordnerliste ließ sich nicht laden (:error). Postfachadresse und Zugriff prüfen.',
        'folder_hint_free' => 'Nach dem ersten Speichern schlägt der Dialog die Ordner des Postfachs vor. Unterordner mit „/“ trennen, z. B. INBOX/Rechnungen.',
        'einvoice_intake' => 'Rechnungspostfach: Rechnungen aus den Anhängen in den Rechnungseingang übernehmen',
        'einvoice_intake_hint' => 'Jede PDF-, XML- oder Bilddatei einer Mail wird ein Eingang. Am besten einen eigenen Ordner wählen, in den eine Regel die Rechnungen sortiert.',
        'callreport_intake' => 'Telefonbericht-Postfach: FRITZ!Box-Anruflisten (CSV) in den Anruflisten-Import übernehmen',
        'name' => 'Bezeichnung',
        'transport' => 'Transport',
        'host' => 'IMAP-Server',
        'port' => 'Port',
        'encryption' => 'Verschlüsselung',
        'username' => 'Benutzername',
        'password' => 'Passwort',
        'folder' => 'Ordner',
        'processed_folder' => 'Zielordner (verarbeitet)',
        'processed_folder_placeholder' => 'optional, z. B. Verarbeitet',
        'processed_folder_none' => 'nicht verschieben',
        // Phase 209: B — Gesendet-Ordner (MVP-2109) und Ordner je Bearbeiter (MVP-2110).
        'sent_folder' => 'Gesendet-Ordner',
        'sent_folder_none' => 'nicht ablegen',
        'sent_folder_placeholder' => 'optional, z. B. Sent',
        'sent_folder_hint' => 'Verschickte Mails mit Auftragskennung im Betreff werden als ausgehende Notiz am Auftrag abgelegt, ab dem Tag der Einstellung.',
        'filing_folder_pattern' => 'Ordner je Bearbeiter',
        'filing_folder_pattern_placeholder' => 'optional, z. B. Ablage/:placeholder',
        'filing_folder_pattern_hint' => 'Automatisch abgelegte Mails verschiebt der Abruf auf dem Server in diesen Ordner; :placeholder steht für den Namen der zuständigen Person. Leer lassen, um nichts zu verschieben.',
        'active' => 'Aktiv',
        'private_network' => 'Server im eigenen Netz zulassen',
        'private_network_hint' => 'Nur für einen Mailserver im eigenen Netz oder auf diesem Rechner, z. B. 192.168.… oder localhost. Ohne Verschlüsselung ist ein Server nur damit erlaubt.',
    ],

    'action' => [
        'create' => 'Neues Postfach',
        'edit' => 'Bearbeiten',
        'backfill' => 'Ältere Mails nachholen',
        'activate' => 'Aktivieren',
        'poll' => 'Jetzt abrufen',
        'disconnect' => 'Trennen',
        'save' => 'Speichern',
    ],

    'col' => [
        'purpose' => 'Verwendung',
        'fetch_since' => 'ab :date',
        'sent_folder' => 'Gesendet: :folder',
        'filing_folder' => 'je Bearbeiter: :folder',
        'host' => 'Konto',
        'status' => 'Status',
        'last_polled' => 'Zuletzt abgerufen',
    ],

    'status' => [
        'error' => 'Fehler',
        'backfill_running' => 'Nachholen läuft · :count verarbeitet',
        'active' => 'Aktiv',
        'inactive' => 'Inaktiv',
    ],

    'flash' => [
        'invoice_imported' => 'In den Rechnungseingang übernommen: :count.',
        'invoice_duplicate' => 'Diese Rechnung liegt schon im Rechnungseingang.',
        'invoice_none' => 'Unter den Anhängen ist keine PDF-, XML- oder Bilddatei.',
        'invoice_failed' => 'Übernahme in den Rechnungseingang fehlgeschlagen.',
        'backfill_started' => 'Nachholen gestartet. Die nächsten Abrufe arbeiten die älteren Mails in Stapeln ab.',
        'activated' => 'Postfach aktiviert.',
        'chained_folders' => 'Hinweis: Ein Ordner dieses Postfachs ist zugleich Abruf- bzw. Verarbeitet-Ordner von „:name“. Mails würden zwischen den Einträgen weitergereicht.',
        'saved' => 'Postfach gespeichert.',
        'disconnected' => 'Postfach getrennt.',
        'polled' => 'Abruf gestartet.',
        'booked' => 'Mail als Kommunikationseintrag übernommen.',
        'book_failed' => 'Übernahme fehlgeschlagen.',
        'ticket_booked' => 'Mail als Service-Ticket übernommen.',
        'ticket_failed' => 'Ticket-Übernahme fehlgeschlagen.',
        'dms_failed' => 'DMS-Übernahme fehlgeschlagen.',
        'already_resolved' => 'Der Eintrag ist bereits aufgelöst.',
        'password_required' => 'Für ein neues Postfach ist ein Passwort erforderlich.',
        'customer_required' => 'Kein Kunde zugeordnet.',
        'inquiry_booked' => 'Nachfrage zu :number erfasst.',
        'inquiry_not_found' => 'Zu :number gibt es weder eine Rechnung noch einen Beleg.',
        'inquiry_ambiguous' => 'Zu :number gibt es mehrere Belege – bitte die genaue Nummer eingeben.',
        'inquiry_duplicate' => 'Diese Nachricht ist schon als Nachfrage erfasst.',
        'inquiry_failed' => 'Die Nachfrage konnte nicht erfasst werden.',
        'order_booked' => 'Mail als Notiz am Auftrag übernommen.',
        'order_required' => 'Kein Auftrag gewählt.',
        'order_failed' => 'Übernahme an den Auftrag fehlgeschlagen.',
    ],
    'transport' => [
        'imap' => 'IMAP-Postfach',
    ],
    'access' => [
        'own_mailbox' => 'Postfach des verbundenen Kontos',
    ],
    'group' => [
        'mailbox' => 'Postfach',
        'folders' => 'Ordner und Startpunkt',
        'purpose' => 'Verwendung',
    ],
    'purpose' => [
        'invoices' => 'Rechnungen',
        'callreports' => 'Anruflisten',
        'inbox' => 'Inbox',
    ],
    'validation' => [
        'duplicate_folder' => 'Für diesen Zugang gibt es schon einen Eintrag mit diesem Ordner.',
    ],
    'backfill' => [
        'title' => 'Ältere Mails nachholen',
        'submit' => 'Nachholen',
        'intro' => 'Die nächsten Abrufe verarbeiten alle Mails im Ordner „:folder“ ab dem gewählten Tag, auch bereits gelesene.',
        'note_folder' => 'Nachgeholt wird nur dieser Ordner. Für ein allgemeines Postfach legen Sie einen zweiten Eintrag mit dem Rechnungsordner an.',
        'note_inbox' => 'Mails ohne Rechnung landen wie immer in der Integrations-Inbox.',
        'note_duplicates' => 'Schon übernommene Mails und Dateien werden erkannt und nicht doppelt angelegt.',
        'note_graph_limit' => 'Microsoft 365 liefert je Durchgang höchstens 5.000 Mails.',
    ],
    'error' => [
        'transport_switched_off' => 'Das Plugin zum Abrufweg „:transport“ ist abgeschaltet. Schalten Sie es ein; der nächste Abruf holt die Nachrichten nach.',
        'folder_missing' => 'Der Ordner „:folder“ wurde im Postfach nicht gefunden.',
    ],
    'host_guard' => [
        'invalid_host' => '„:host“ ist kein gültiger Servername.',
        'internal' => 'Der Server „:host“ liegt in einem internen Netz.',
        'unresolved' => 'Der Server „:host“ ließ sich nicht auflösen.',
        'plaintext' => 'Ohne Verschlüsselung ist nur ein Server im eigenen Netz erlaubt, über das Internet ginge das Passwort im Klartext.',
        'opt_in_hint' => 'Für einen Server im eigenen Netz setzen Sie „:option“.',
        'port' => 'Der Port muss zwischen 1 und 65535 liegen.',
        'encryption' => 'Unbekannte Verschlüsselung; erlaubt sind SSL, STARTTLS und keine.',
    ],
    'reference' => [
        'customer_number' => 'Kundennummer im Text: :number',
        'invoice_number' => 'Rechnungsnummer im Text: :number',
        'project_number' => 'Projektnummer im Text: :number',
        // Phase 206: Mail-Ablage (Feature 215, MVP-2062)
        'order_tag' => 'Kennung des Auftrags: :title',
    ],
];
