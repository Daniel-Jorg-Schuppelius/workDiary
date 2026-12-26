<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : since_visit.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// „Neu seit letztem Öffnen“ (Feature 213, MVP-2055).
return [
    'title' => 'Neu seit Ihrem letzten Besuch',
    'basis' => [
        'visit' => 'Neu seit Ihrem letzten Besuch am :date',
        'order' => 'Neu seit Abschluss des letzten Auftrags am :date',
        'default' => 'Neu in den letzten :days Tagen',
        'days' => 'Neu in den letzten :days Tagen',
    ],
    'choice' => [
        'label' => 'Zeitraum',
        'visit' => 'Seit letztem Besuch',
        'days' => ':days Tage',
    ],
    'empty' => 'Seitdem ist nichts Neues dazugekommen.',
    'more' => 'und :count weitere',
    'own_hidden' => 'Eigene Einträge sind ausgeblendet.',
    'group' => [
        'orders' => 'Aufträge',
        'mails' => 'Zugeordnete Mails',
        'notes' => 'Kommunikationsnotizen',
        'documents' => 'Dokumente',
        'portal' => 'Kundenportal',
        'activity' => 'Änderungen',
    ],
    'order' => [
        'created' => 'Neuer Auftrag: :order',
        'completed' => 'Abgeschlossen: :order',
    ],
    'portal_reply' => 'Antwort im Kundenportal zu :intake',
];
