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
        // Phase 209: A — abgeleitete Domains, die auch eine Partei nutzt (MVP-2103)
        'conflicts' => 'Nicht als eigen gewertet, weil auch ein Kunde oder Lieferant sie nutzt: :domains. Ist die Domain Ihre eigene, steht beim Kunden oder Lieferanten vermutlich eine falsche Adresse; korrigieren Sie sie dort.',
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
        'held' => 'Die Mail, mit der diese Rechnung kam, ist rot bewertet. Der Zahllauf nimmt die Rechnung erst auf, wenn zwei Personen mit dem Recht zur Zahlungsfreigabe sie freigeben — eine, wenn es keine zweite gibt. Fragen Sie am besten vorher beim Absender über einen bekannten Weg nach.',
        'yellow_hint' => 'Die Mail, mit der diese Rechnung kam, ist gelb bewertet. Das ist ein Hinweis; die Zahlung ist nicht gesperrt.',
        'released_hint' => 'Rot bewertet und für die Zahlung freigegeben. Ein neues rotes Urteil sperrt wieder.',
        'note' => 'Grund der Freigabe',
        'note_hint' => 'Etwa: Rückruf beim Lieferanten unter der bekannten Nummer, Absender und Bankverbindung bestätigt.',
        'release_action' => 'Für die Zahlung freigeben',
        'release_confirm' => 'Rechnung trotz rot bewerteter Mail für die Zahlung freigeben? Die Freigabe steht mit Ihrem Namen und dem Grund im Journal.',
        'badge_released' => 'Echtheit: rot, freigegeben',
        'open' => 'Echtheit prüfen',
        // Phase 209: A — vier Augen (MVP-2098), Prüfung der Bankverbindung (MVP-2099), Urteil über den Datei-Hash (MVP-2100)
        'first_released_at' => 'Erste Freigabe',
        'awaiting_second' => ':name hat diese Fassung freigegeben. Die Zahlung bleibt gesperrt, bis eine zweite Person mit dem Recht zur Zahlungsfreigabe ebenfalls freigibt.',
        'awaiting_second_self' => 'Sie haben diese Fassung freigegeben. Die zweite Freigabe gibt eine andere Person mit dem Recht zur Zahlungsfreigabe.',
        'release_action_second' => 'Zweite Freigabe erteilen',
        'sole_hint' => 'Allein freigegeben: In der Organisation gibt es keine zweite Person mit dem Recht zur Zahlungsfreigabe.',
        'iban_verified_hint' => 'Freigegeben über die telefonische Prüfung der Bankverbindung beim Absender.',
        'verify_hint' => 'Rot ist die Rechnung nur wegen der Bankverbindung (IBAN …:last4). Haben Sie sie über eine bekannte Telefonnummer beim Absender bestätigt, hebt der Vermerk die Sperre; eine zweite Freigabe ist dann nicht nötig.',
        'verify_action' => 'Bankverbindung telefonisch geprüft',
        'verify_confirm' => 'Haben Sie die Bankverbindung über eine bekannte Telefonnummer beim Absender bestätigt? Danach gilt sie für diesen Absender als bekannt, und die Rechnung ist für die Zahlung freigegeben.',
        'inherited_hint' => 'Diese Datei kam schon mit einer geprüften Mail. Das Urteil gilt auch für diesen Eingang; eine frühere Freigabe gilt hier nicht.',
        'flash' => [
            'released' => 'Die Rechnung ist für die Zahlung freigegeben.',
            'stale' => 'Das Urteil hat sich inzwischen geändert. Bitte prüfen Sie es erneut.',
            'not_held' => 'Diese Rechnung ist nicht wegen der Echtheit gesperrt.',
            'first_released' => 'Ihre Freigabe ist vermerkt. Die Zahlung bleibt gesperrt, bis eine zweite Person mit dem Recht zur Zahlungsfreigabe freigibt.',
            'same_person' => 'Sie haben diese Fassung schon freigegeben. Die zweite Freigabe muss eine andere Person geben.',
            'iban_verified' => 'Die Bankverbindung ist als telefonisch geprüft vermerkt, die Rechnung ist für die Zahlung freigegeben.',
            'not_verifiable' => 'Die Sperre beruht nicht allein auf der Bankverbindung; die Prüfung hebt sie hier nicht.',
            'inherited' => 'Diese Datei kam am :date schon mit einer Mail (Echtheit: :level). Der Eingang übernimmt dieses Urteil; ist es rot, braucht die Zahlung eine neue Freigabe.',
            'inherited_count' => ':count davon kamen schon mit einer Mail und übernehmen deren Echtheitsurteil.',
        ],
    ],
    // Phase 209: A — Urteil in der Einzelansicht des Mailclients (Feature 214, MVP-2102)
    'mailclient' => [
        'title' => 'Echtheit laut Mail-Eingang',
        'hint' => 'Das Urteil stammt aus dem Mail-Eingang der Organisation, der dieselbe Mail geprüft hat. Der Mailclient prüft nicht selbst.',
        'open' => 'Zum Vorgang',
    ],
];
