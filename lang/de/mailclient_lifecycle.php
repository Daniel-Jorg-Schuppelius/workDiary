<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_lifecycle.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'cause' => [
        'server_changed' => 'Server oder Benutzer geändert',
        'offboarding' => 'Austritt eines Mitglieds',
        'handover' => 'Übergabe nach einem Austritt',
    ],
    'offboarding' => [
        'handover' => '{1} Ein gemeinsames Postfach ohne weitere Verwaltung|[2,*] :count gemeinsame Postfächer ohne weitere Verwaltung',
    ],
    'diagnostics' => [
        'title' => 'Diagnose',
        'title_account' => 'Diagnose: :name',
        'overview_title' => 'Diagnose der Postfächer',
        'subtitle' => 'Betriebsstand aller Postfächer ohne Mailinhalt',
        'back' => 'Postfächer',
        'empty' => 'Noch kein Postfach verbunden',
        'no_content_note' => 'Die Diagnose zeigt keinen Mailinhalt, keine Adressen und keine Zugangsdaten.',
        'section' => [
            'sync' => 'Abruf',
            'queue' => 'Warteschlange',
            'cache' => 'Zwischenspeicher',
            'network' => 'Server und Netz',
            'errors' => 'Letzte Fehler',
            'journal' => 'Verlauf im gewählten Zeitraum',
        ],
        'field' => [
            'last_synced' => 'Letzter erfolgreicher Abruf',
            'next_run' => 'Nächster Abruf',
            'interval' => 'Takt',
            'last_error' => 'Letzter Fehler',
            'paused_at' => 'Pausiert seit',
            'disconnected_at' => 'Getrennt seit',
            'initial_sync' => 'Erster Abruf',
            'sent_copy_pending' => 'Ablage in „Gesendet“ offen',
            'sent_copy_failed' => 'Ablage in „Gesendet“ fehlgeschlagen',
            'folders' => 'Ordner',
            'messages' => 'Nachrichten',
            'removed' => 'Beim Anbieter entfernt',
            'bodies' => 'Geladene Texte',
            'attachments' => 'Anhangslisten',
            'drafts' => 'Entwürfe',
            'open_handlings' => 'Offene Bearbeitungen',
            'oldest' => 'Älteste Nachricht',
            'provider' => 'Anbieter',
            'certificate' => 'Zertifikatsprüfung',
            'private_network' => 'Eigenes Netz',
            'token_expires' => 'Anmeldung gültig bis',
            'grant_holder' => 'Angemeldet durch',
        ],
        'next_run_none' => 'Kein Abruf in diesem Status',
        'next_run_due' => 'Beim nächsten Takt',
        'interval' => 'Alle :minutes Minuten',
        'backoff' => '{1} Nach einem Fehlschlag: in :minutes Minuten|[2,*] Nach :count Fehlschlägen in Folge: in :minutes Minuten',
        'of_limit' => ':value von :limit',
        'limits' => 'Grenzen: Nachrichten :message_days Tage, geladene Texte :body_days Tage, beim Anbieter entfernte Nachrichten :removed_days Tage, getrennte Postfächer :disconnected_days Tage; Anhänge bis :attachment je Abruf.',
        'server' => [
            'imap' => 'Posteingang (IMAP)',
            'smtp' => 'Postausgang (SMTP)',
        ],
        'provider_managed' => 'Server und Anmeldung führt der Anbieter',
        'certificate_always' => 'Immer aktiv',
        'private_network_on' => 'Für dieses Postfach freigegeben',
        'private_network_off' => 'Nicht freigegeben',
        'private_network_operator_off' => 'vom Betreiber gesperrt',
        'no_errors' => 'Keine Fehler verzeichnet.',
        'column' => [
            'at' => 'Zeitpunkt',
            'source' => 'Vorgang',
            'code' => 'Code',
            'text' => 'Bedeutung',
            'failures' => 'Fehlschläge',
            'queue' => 'Offen',
        ],
        'source' => [
            'sync' => 'Abruf',
            'test' => 'Verbindungstest',
            'send' => 'Versand',
        ],
        'queue_summary' => ':dispatches Versand · :copies Ablage',
        'journal_empty' => 'Im gewählten Zeitraum keine Ereignisse.',
        'cancelled_dispatches' => '{1} Ein wartender Versand abgebrochen|[2,*] :count wartende Versandaufträge abgebrochen',
    ],
];
