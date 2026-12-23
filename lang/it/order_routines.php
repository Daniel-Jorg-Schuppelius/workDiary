<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_routines.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Routine: ordini ricorrenti senza progetto (Feature 210, MVP-2048).

return [
    'title' => 'Routine',
    'subtitle' => 'Ordini ricorrenti senza progetto — per un cliente fisso o per ogni cliente di una selezione',
    'new' => 'Nuova routine',
    'edit' => 'Modifica routine',
    'save' => 'Salva routine',
    'empty' => 'Ancora nessuna routine.',
    'empty_hint' => 'Una routine crea ordini a ogni ciclo: per un cliente fisso o esattamente uno per ogni cliente di una selezione.',

    'columns' => [
        'name' => 'Routine',
        'customers' => 'Clienti',
        'rhythm' => 'Ciclo',
        'next' => 'Prossima data',
        'assignee' => 'Responsabile',
        'procedure' => 'Procedura',
        'status' => 'Stato',
    ],

    'status' => [
        'active' => 'Attiva',
        'inactive' => 'Inattiva',
        'suggestion' => 'Proposta dal profilo di settore',
    ],

    'fixed_customer' => 'Cliente fisso: :name',
    'no_customer' => 'Senza cliente',
    'assignee_responsibility' => 'Responsabile del cliente, altrimenti :name',
    'assignee_responsibility_stack' => 'Responsabile del cliente, altrimenti pila',
    'assignee_stack' => 'Pila «Da assegnare»',

    'actions' => [
        'preview' => 'Chi è interessato?',
        'run' => 'Genera ora',
        'delete' => 'Elimina routine',
        'delete_confirm' => 'Eliminare la routine? Gli ordini già creati restano.',
        'settings' => 'Imposta la pila',
    ],

    'flash' => [
        'created' => 'Routine creata.',
        'updated' => 'Routine salvata.',
        'deleted' => 'Routine eliminata.',
        'run' => '{0} Nessun nuovo ordine.|{1} :count ordine creato.|[2,*] :count ordini creati.',
    ],

    'form' => [
        'description' => 'Descrizione',
        'defaults' => 'Ordine',
        'title_hint' => 'Segnaposto: {date}, {iso_date}, {year}, {month}, {week}, {customer}',
        'title_placeholder' => 'Liquidazione IVA {month}/{year} – {customer}',
        'assignee' => 'Responsabile dove manca un responsabile del cliente',
        'assignee_hint' => 'Con una selezione di clienti è competente il responsabile del cliente. Se mancano entrambi, l’ordine finisce nella pila «Da assegnare».',
        'procedure' => 'Procedura da modello',
        'procedure_hint' => 'Avvia una procedura sull’ordine al momento della creazione.',
    ],

    'selection' => [
        'legend' => 'Clienti',
        'kind' => 'Selezione clienti',
        'kind_none' => 'Nessuna selezione (cliente fisso o senza cliente)',
        'kind_hint' => 'Con una selezione di clienti si crea esattamente un ordine per cliente e periodo. I clienti archiviati non contano mai.',
        'customer' => 'Cliente fisso (senza selezione)',
        'filter' => 'Filtro clienti salvato',
        'filter_all' => 'Tutti i clienti attivi',
        'filter_hint' => 'Il filtro viene copiato al salvataggio; le modifiche successive al Suo filtro non hanno effetto.',
        'trait' => 'Caratteristica',
        'trait_none' => 'Nessun insieme di regole con caratteristiche selezionabili è attivo.',
        'service' => 'Servizio',
        'service_none' => 'Ancora nessun servizio nel piano dei servizi.',
        'yes' => 'sì',
        'invalid' => 'Questa selezione non è disponibile.',
        'none' => 'Nessuna selezione clienti',
        'describe' => [
            'filter' => 'Filtro clienti «:name»',
            'trait' => 'Caratteristica: :label',
            'service' => 'Servizio: :label',
        ],
    ],

    'preview' => [
        'title' => 'Chi è interessato?',
        'next' => 'Data :date, periodo :period',
        'none' => 'Nessuna data nei prossimi :days giorni.',
        'empty' => 'La selezione al momento non comprende alcun cliente.',
        'single' => 'Senza selezione di clienti si crea un ordine per data.',
        'customer' => 'Cliente',
        'assignee' => 'Responsabile',
        'state' => 'Stato',
        'exists' => 'L’ordine esiste',
        'new' => 'Sarà creato',
        'count' => '{1} :count cliente interessato|[2,*] :count clienti interessati',
        'inactive' => 'La routine è inattiva; gli ordini si creano solo dopo l’attivazione.',
    ],

    'calendar' => [
        'title' => 'Routine: :name',
    ],
];
