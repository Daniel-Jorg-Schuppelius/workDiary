<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : handover.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// Scheda di passaggio di consegne e «Mentre era via» (Feature 202, MVP-2056).
return [
    'title' => 'Scheda di passaggio di consegne',
    'subtitle' => ':represented a :deputy · :period',
    'open_end' => 'senza fine (anteprima fino al :date)',
    'intro' => 'Stato attuale: pratiche aperte della persona sostituita. Lei vede solo ciò che può aprire personalmente; la sostituzione non concede diritti aggiuntivi.',
    'pdf' => 'Come PDF',
    'empty_section' => 'Nulla in sospeso.',
    'hidden' => '{1} :count altra voce non è visibile per Lei.|[2,*] :count altre voci non sono visibili per Lei.',
    'section' => [
        'open_orders' => 'Ordini aperti',
        'waiting_for_customer' => 'In attesa del cliente',
        'customer_deadlines' => 'Scadenze clienti nel periodo',
        'callbacks' => 'Richieste di richiamata aperte',
        'questions' => 'Domande aperte',
    ],
    'column' => [
        'subject' => 'Pratica',
        'status' => 'Stato',
        'context' => 'Riferimento',
        'due' => 'Scadenza',
    ],
    'note' => [
        'add' => 'Aggiungi nota di consegna',
        'edit' => 'Modifica nota di consegna',
        'dialog_title' => 'Nota di consegna',
        'label' => 'Nota di consegna',
        'hint' => 'Ciò che il sostituto deve sapere su questa pratica. Salvare vuoto rimuove la nota.',
        'by' => ':name, :date',
        'submit' => 'Salva nota',
    ],
    'waiting' => [
        'answered' => 'Il cliente ha risposto',
        'days' => '{0} da oggi|{1} da 1 giorno|[2,*] da :count giorni',
        'missing' => 'Manca ancora: :items',
    ],
    'questions' => [
        'from' => 'da :name',
    ],
    'flash' => [
        'note_saved' => 'La nota di consegna è stata salvata.',
        'note_removed' => 'La nota di consegna è stata rimossa.',
    ],
    'action' => [
        'sheet' => 'Scheda di passaggio di consegne',
    ],
    'return' => [
        'title' => 'Mentre era via',
        'subtitle' => 'Sostituito/a da :deputy dal :date',
        'intro' => 'Ciò che è successo ai Suoi ordini dall’inizio della sostituzione, per pratica. Le Sue azioni sono nascoste.',
        'empty' => 'Nel frattempo non è successo nulla ai Suoi ordini.',
        'banner' => 'Bentornato/a. :name La ha sostituito/a.',
        'banner_open' => 'Mentre era via',
        'dismiss' => 'Nascondi',
    ],
];
