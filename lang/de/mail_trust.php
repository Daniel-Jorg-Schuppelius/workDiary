<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_trust.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Echtheitsprüfung eingehender Mails (Feature 214, MVP-2059/2060).
return [
    'label' => 'Echtheit',
    'level' => 'Echtheit: :level',
    'unknown_reason' => 'Unbekannter Grund',
    'attachment_unknown' => 'Anhang',
    'attachment_blocked' => 'Gesperrt',
    'attachment_released' => 'Freigegeben',
    'release_action' => 'Freigeben',
    'release_confirm' => 'Diesen Anhang trotz Warnung freigeben? Er lässt sich danach übernehmen und herunterladen.',
    'iban_tail' => 'IBAN …:last4',
    'iban_state' => [
        'first' => 'Erstmals genannt',
        'changed' => 'Neu bei bekanntem Absender',
        'own_domain' => 'Von eigener Domain',
        'known' => 'Bekannt',
    ],
    'verify_action' => 'Telefonisch geprüft',
    'verify_confirm' => 'Haben Sie die Bankverbindung über eine bekannte Telefonnummer beim Absender bestätigt? Danach gilt sie für diesen Absender als bekannt.',
    'flash' => [
        'released' => 'Der Anhang ist freigegeben.',
        'closed' => 'Der Fall ist bereits erledigt; Anhänge lassen sich nicht mehr freigeben.',
        'not_blocked' => 'Dieser Anhang ist nicht gesperrt.',
        'verified' => 'Die Bankverbindung ist als telefonisch geprüft vermerkt.',
        'not_verifiable' => 'Diese Bankverbindung lässt sich hier nicht als geprüft vermerken.',
    ],
    'group' => 'Echtheitsprüfung',
    'field' => [
        'authserv_ids' => 'Kennung des eigenen Prüfdienstes (authserv-id)',
        'authserv_ids_hint' => 'Name, mit dem Ihr Eingangsserver seine Authentication-Results-Kopfzeile beginnt, etwa mx.example.test; mehrere durch Komma getrennt. Ohne Angabe gilt keine Mail als bestätigt. Der Server muss jede eingehende Mail selbst mit dieser Zeile versehen.',
        'topmost' => 'Oberste Prüfzeile ohne Kennung annehmen (Microsoft 365)',
        'topmost_hint' => 'Nur für Postfächer bei Microsoft 365: dort trägt die Prüfzeile keine Kennung. Gilt nur für die oberste Zeile.',
    ],
    'privacy' => [
        'title' => 'Echtheitsprüfung von Mails',
        'family' => [
            'fingerprints' => 'In Mails genannte Bankverbindungen',
            'events' => 'Freigaben und Prüfvermerke',
        ],
        'column' => [
            'sender' => 'Absender',
            'iban_last4' => 'IBAN (letzte vier Stellen)',
            'first_seen_at' => 'Erstmals gesehen',
            'is_change' => 'Wechsel',
            'verified_at' => 'Telefonisch geprüft am',
            'occurred_at' => 'Zeitpunkt',
            'event' => 'Vorgang',
            'sender_domain' => 'Absenderdomain',
        ],
    ],
    // Phase 206: Weitere eigene Domains (Feature 214, MVP-2082)
    'own_domains' => [
        'action' => 'Eigene Domains',
        'title' => 'Weitere eigene Domains',
        'legend' => 'Domains Ihrer Organisation',
        'description' => 'Schreibt Ihre Organisation auch unter einer zweiten Endung (etwa „firma.com“ neben „firma.de“), tragen Sie sie hier ein. Mails von dort gelten dann nicht als Nachahmung Ihrer Domain. Kommen sie von einem fremden Server oder nennen sie eine Bankverbindung, warnt die Prüfung weiter.',
        'field' => 'Domains',
        'hint' => 'Eine Domain je Zeile, etwa firma.com. Freemail-Anbieter und Domains von Kunden oder Lieferanten sind nicht zulässig.',
        'detected' => 'Bereits als eigen erkannt (Eingangspostfächer, gemeinsame Mailkonten, Kontaktadresse für E-Rechnungen): :domains',
        'saved' => 'Die eigenen Domains sind gespeichert.',
        'error' => [
            'invalid' => '„:domain“ ist keine gültige Domain.',
            'freemail' => '„:domain“ gehört zu einem Freemail-Anbieter und kann keine eigene Domain sein.',
            'party' => '„:domain“ ist die Domain eines Kunden oder Lieferanten und kann keine eigene Domain sein.',
            'too_many' => 'Höchstens :max Domains.',
        ],
    ],
    // Phase 206: Echtheitsurteil an der Eingangsrechnung (Feature 214, MVP-2096)
    'invoice' => [
        'title' => 'Echtheit der Herkunfts-Mail',
        'new_party_untrusted' => 'Die Mail, mit der diese Rechnung kam, ist rot bewertet: E-Mail und IBAN des Absenders werden nicht vorbelegt. Tragen Sie sie nur nach einer Rückfrage über einen bekannten Weg ein.',
        'checked_at' => 'Geprüft am',
        'released_at' => 'Für die Zahlung freigegeben',
        'held' => 'Die Mail, mit der diese Rechnung kam, ist rot bewertet. Der Zahllauf nimmt die Rechnung erst auf, wenn jemand mit dem Recht zur Zahlungsfreigabe sie freigibt — am besten nach einer Rückfrage beim Absender über einen bekannten Weg.',
        'yellow_hint' => 'Die Mail, mit der diese Rechnung kam, ist gelb bewertet. Das ist ein Hinweis; die Zahlung ist nicht gesperrt.',
        'released_hint' => 'Rot bewertet und für die Zahlung freigegeben. Ein neues rotes Urteil sperrt wieder.',
        'note' => 'Grund der Freigabe',
        'note_hint' => 'Etwa: Rückruf beim Lieferanten unter der bekannten Nummer, Absender und Bankverbindung bestätigt.',
        'release_action' => 'Für die Zahlung freigeben',
        'release_confirm' => 'Rechnung trotz rot bewerteter Mail für die Zahlung freigeben? Die Freigabe steht mit Ihrem Namen und dem Grund im Journal.',
        'badge_released' => 'Echtheit: rot, freigegeben',
        'open' => 'Echtheit prüfen',
        'flash' => [
            'released' => 'Die Rechnung ist für die Zahlung freigegeben.',
            'stale' => 'Das Urteil hat sich inzwischen geändert. Bitte prüfen Sie es erneut.',
            'not_held' => 'Diese Rechnung ist nicht wegen der Echtheit gesperrt.',
        ],
    ],
];
