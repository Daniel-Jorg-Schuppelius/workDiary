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
    'title' => 'Novità dalla Sua ultima visita',
    'basis' => [
        'visit' => 'Novità dalla Sua ultima visita del :date',
        'order' => 'Novità dalla chiusura dell\'ultimo ordine del :date',
        'default' => 'Novità degli ultimi :days giorni',
        'days' => 'Novità degli ultimi :days giorni',
    ],
    'choice' => [
        'label' => 'Periodo',
        'visit' => 'Dall\'ultima visita',
        'days' => ':days giorni',
    ],
    'empty' => 'Nessuna novità da allora.',
    'more' => 'e altri :count',
    'own_hidden' => 'Le Sue voci sono nascoste.',
    'group' => [
        'orders' => 'Ordini',
        'mails' => 'E-mail assegnate',
        'notes' => 'Note di comunicazione',
        'documents' => 'Documenti',
        'portal' => 'Portale clienti',
        'activity' => 'Modifiche',
    ],
    'order' => [
        'created' => 'Nuovo ordine: :order',
        'completed' => 'Completato: :order',
    ],
    'portal_reply' => 'Risposta nel portale clienti su :intake',
];
