<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_stack.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Pila «Da assegnare» (Feature 212, MVP-2052/2053).

return [
    'title' => 'Da assegnare',
    'subtitle' => 'Ordini aperti senza responsabile — ordinati per scadenza, prontezza e arrivo dell’ultimo documento',
    'take' => 'Prendi il successivo',
    'untitled' => 'Ordine senza titolo',

    'kpi' => [
        'total' => 'Da assegnare',
        'ready' => 'Pronti per iniziare',
    ],

    'filter' => [
        'all_teams' => 'Tutti i team',
        'all_types' => 'Tutti i tipi di voce',
        'team' => 'Team',
        'entry_type' => 'Tipo di voce',
    ],

    'columns' => [
        'order' => 'Ordine',
        'deadline' => 'Scadenza',
        'readiness' => 'Pronto per iniziare',
        'created' => 'Creato',
    ],

    'readiness_none' => 'Senza documenti',
    'empty_title' => 'Niente da assegnare',
    'empty_message' => 'Tutti gli ordini aperti che Lei può prendere hanno un responsabile.',

    'flash' => [
        'empty' => 'Nella pila non c’è al momento alcun ordine che Lei possa prendere.',
        'taken' => 'Ora è Lei responsabile di «:title».',
        'given_back' => 'L’ordine è di nuovo nella pila.',
        'give_back_failed' => 'Questo ordine non può tornare nella pila.',
    ],

    'give_back' => [
        'action' => 'Rimetti nella pila',
        'title' => 'Rimetti nella pila',
        'reason' => 'Motivo',
        'reason_hint' => 'Il motivo compare nella cronologia dell’ordine.',
        'submit' => 'Restituisci',
    ],

    'settings' => [
        'title' => 'Pila «Da assegnare»',
        'enabled' => 'Attiva la pila',
        'enabled_hint' => 'Gli ordini aperti senza responsabile finiscono nella pila; con «Prendi il successivo» una persona prende in carico il successivo. Disattivata, la distribuzione resta com’è.',
        'teams' => 'Team per tipo di voce',
        'teams_hint' => 'Senza team può prendere chiunque abbia il permesso; con i team, solo i loro membri.',
        'no_teams' => 'Ancora nessun team — può prendere chiunque abbia il permesso.',
        'saved' => 'Impostazioni della pila salvate.',
        'open' => 'Imposta la pila',
    ],

    'work_queue' => [
        'label' => 'Da assegnare',
        'title' => '{1} :count ordine da assegnare|[2,*] :count ordini da assegnare',
        'detail' => '{0} nessuno pronto per iniziare|{1} :count pronto per iniziare|[2,*] :count pronti per iniziare',
    ],

    'widget' => [
        'title' => 'Da assegnare',
        'description' => 'Ordini aperti senza responsabile nella pila e quanti sono pronti per iniziare.',
        'open' => 'Alla pila',
    ],
];
