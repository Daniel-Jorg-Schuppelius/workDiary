<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'provider_label' => 'Microsoft 365 (Graph)',
    'attachment_unnamed' => 'Anhang ohne Namen',
    'flash' => [
        'connected' => 'Das Postfach „:name“ ist mit Microsoft 365 verbunden.',
        'state_invalid' => 'Die Anmeldung ist abgelaufen oder gehört zu einer anderen Sitzung. Bitte starten Sie sie erneut.',
        'consent_denied' => 'Die Anmeldung bei Microsoft wurde abgebrochen oder die Einwilligung verweigert.',
        'token_failed' => 'Microsoft hat die Anmeldung nicht bestätigt. Bitte versuchen Sie es erneut.',
        'scope_missing' => 'Microsoft hat nicht alle nötigen Berechtigungen erteilt. Bitte stimmen Sie bei der Anmeldung allen Berechtigungen zu.',
        'not_configured' => 'Die Microsoft-Anbindung ist für Ihre Organisation noch nicht eingerichtet.',
        'provider_unavailable' => 'Das Microsoft-Plugin ist für Ihre Organisation nicht eingeschaltet.',
        'forbidden' => 'Sie dürfen dieses Postfach nicht verwalten.',
        'access_denied' => 'Ihr Microsoft-Konto hat keinen Zugriff auf dieses Postfach. Lassen Sie sich in Exchange Vollzugriff und „Senden als“ einräumen.',
        'identity_missing' => 'Microsoft hat keine Postfachadresse genannt.',
        'mailbox_mismatch' => 'Sie haben sich mit einem anderen Microsoft-Konto angemeldet als bisher. Melden Sie sich mit dem bisherigen Konto an oder legen Sie ein neues Postfach an.',
        'unavailable' => 'Microsoft ist gerade nicht erreichbar. Bitte versuchen Sie es später erneut.',
        'shared_address_missing' => 'Für das gemeinsame Postfach fehlt die Adresse.',
        'mailbox_settings_personal_only' => 'Abwesenheit, Serverregeln und Outlook-Farben gibt es nur für persönliche Microsoft-Postfächer.',
        'mailbox_settings_denied' => 'Microsoft hat die Berechtigung für Postfacheinstellungen nicht erteilt. Das Postfach arbeitet unverändert weiter.',
        'mailbox_settings_granted' => 'Für „:name“ sind Abwesenheit, Serverregeln und Outlook-Farben jetzt freigegeben.',
    ],
];
