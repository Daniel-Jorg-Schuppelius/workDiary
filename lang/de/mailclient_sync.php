<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_sync.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'provider_imap' => 'IMAP/SMTP',
    'error' => [
        'smtp_sender_identity' => 'Der Absender passt nicht zu diesem Postfach.',
        'smtp_invalid_message' => 'Die Nachricht enthält eine ungültige Adresse oder Kennung.',
        'smtp_host_rejected' => 'Der Postausgangsserver liegt in einem gesperrten Netz oder ist unverschlüsselt.',
        'smtp_connect' => 'Der Postausgangsserver ist nicht erreichbar oder sein Zertifikat ist ungültig.',
        'smtp_auth' => 'Der Postausgangsserver hat die Anmeldung abgelehnt. Prüfen Sie Benutzername und Passwort.',
        'smtp_sender' => 'Der Postausgangsserver hat den Absender abgelehnt.',
        'smtp_recipient' => 'Der Postausgangsserver hat einen Empfänger abgelehnt.',
        'smtp_data' => 'Der Postausgangsserver hat die Übergabe der Nachricht abgelehnt.',
        'smtp_message' => 'Der Postausgangsserver hat die Nachricht abgelehnt.',
        'smtp_unknown' => 'Die Verbindung brach nach der Übergabe ab. Prüfen Sie im Ordner „Gesendet“, ob die Nachricht angekommen ist, bevor Sie sie erneut senden.',
    ],
];
