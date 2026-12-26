<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_tone.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Ton-Ampel eingehender Mails (Feature 216, MVP-2065).
return [
    'label' => 'Ton-Ampel',
    'badge' => 'Ton: :level',
    'source' => [
        'ai' => 'Einschätzung der KI',
        'keywords' => 'Erkannt an Stichwörtern',
    ],
    'reason' => [
        'cancellation' => 'Die Mail spricht von Kündigung oder Widerruf.',
        'legal' => 'Die Mail erwähnt Anwalt, Gericht oder rechtliche Schritte.',
        'authority' => 'Die Mail nennt Vollstreckung, Pfändung oder eine Frist einer Behörde.',
        'complaint' => 'Die Mail enthält eine Beschwerde.',
        'urgency' => 'Die Mail drängt auf Eile.',
        'waiting' => 'Die Mail fragt nach oder erinnert an eine offene Antwort.',
    ],
    'notification' => [
        'red_title' => 'Rote Ton-Ampel im Mail-Eingang',
        'red' => 'Im Postfach „:mailbox“ ist eine Mail eingegangen, die Ärger, eine Kündigung oder eine Frist vermuten lässt.',
    ],
    'digest' => [
        'title' => 'Mails mit gelber Ton-Ampel',
        'more' => '… und :count weitere',
    ],
    'settings' => [
        'action' => 'Ton-Ampel',
        'title' => 'Ton-Ampel eingehender Mails',
        'legend' => 'Einschätzung',
        'enabled' => 'Ton eingehender Mails einschätzen',
        'description' => 'Jede neue Mail im Eingang erhält eine Ampel: grün für Routine, gelb für Nachfrage oder Ungeduld, rot für Ärger, Kündigung, Anwalt oder die Frist einer Behörde. Die Ampel gilt nur für die einzelne Mail, nie für den Kunden.',
        'hint' => 'Eingeschätzt wird mit der KI-Fähigkeit „Mail-Eingang: Ton-Ampel“ und über die KI-Weiche. Ohne passende KI-Verbindung, bei ausgeschöpftem Budget oder Ausfall entscheiden Stichwörter; ohne Treffer bleibt die Mail ohne Ampel. Rot meldet die Benachrichtigungsregel sofort, gelb steht in der Tageskurzfassung. Der Mailtext wird dafür nicht gespeichert.',
    ],
    'flash' => [
        'saved' => 'Die Einstellung zur Ton-Ampel ist gespeichert.',
    ],
];
