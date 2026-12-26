<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 *
 * Mailclient (Feature 209, MVP-2045): Aufbewahrung des Zwischenspeichers.
 * Der Mailserver führt, workDiary hält nur eine begrenzte Kopie; Vollzug
 * täglich über `mailclient:prune-cache`. Werte unter 1 gelten als 1.
 *
 * Feste Grenzen anderer Stellen (dort die einzige Quelle):
 * - Erster Abruf: SaveMailAccountRequest::SYNC_DAYS (Auswahl je Konto, 7 bis 365 Tage).
 * - Nachladen je Lauf: MailSyncService (100 Kopfzeilen je Seite, 20 Seiten je Ordner);
 *   Takt und Backoff: Lifecycle\MailSyncSchedule.
 * - Texte je Konto: MailReader::MAX_CACHE_BYTES_PER_ACCOUNT; Anhänge nur auf Abruf bis
 *   MailReader::MAX_ATTACHMENT_BYTES, nie abgelegt.
 * - Entwürfe: MailDraftService (Empfänger, Anhänge, Größe).
 */

return [
    'cache' => [
        // Kopfzeilen nach Eingang; ein Konto mit längerem ersten Abruf behält diesen Zeitraum.
        // Gilt auch für Zuordnungen beantworteter Einladungen ohne Termin (MVP-2085).
        'message_days' => (int) env('MAILCLIENT_CACHE_MESSAGE_DAYS', 365),
        // Höchstzahl zwischengespeicherter Nachrichten je Konto; darüber fallen die ältesten heraus.
        'max_messages_per_account' => (int) env('MAILCLIENT_CACHE_MAX_MESSAGES', 50000),
        // Texte und Anhangslisten, seit dem Laden; das nächste Öffnen holt sie neu.
        'body_days' => (int) env('MAILCLIENT_CACHE_BODY_DAYS', 30),
        // Beim Anbieter entfernte Nachrichten; die Frist fängt Verschieben ab, das als Entfernen ankommt.
        'removed_days' => (int) env('MAILCLIENT_CACHE_REMOVED_DAYS', 7),
        // Zwischenspeicher getrennter Konten; Konto, Journal und Entwürfe bleiben.
        'disconnected_days' => (int) env('MAILCLIENT_CACHE_DISCONNECTED_DAYS', 30),
    ],
];
