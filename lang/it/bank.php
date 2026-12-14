<?php
/*
 * Created on   : Sat Jun 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : bank.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => [
        'menu' => 'Riconciliazione dei pagamenti',
        'index' => 'Estratti conto',
        'statement' => 'Estratto conto',
        'transactions' => 'Movimenti bancari',
        'suggestions' => 'Proposte di assegnazione',
        'allocations' => 'Assegnazioni confermate',
        'accounts' => 'Conti bancari',
        'account' => 'Conto bancario',
    ],
    'subtitle' => [
        'index' => 'Importare estratti conto (CAMT.053/MT940), verificare i movimenti e assegnarli a fatture o spese aperte.',
        'accounts' => 'Conti bancari dell’organizzazione per l’assegnazione automatica degli estratti in entrata.',
    ],
    'field' => [
        'format' => 'Formato',
        'imported_at' => 'Importato il',
        'imported_by' => 'Importato da',
        'account' => 'Conto bancario',
        'period' => 'Periodo',
        'opening_balance' => 'Saldo iniziale',
        'closing_balance' => 'Saldo finale',
        'balance_check' => 'Catena dei saldi',
        'chain_check' => 'Collegamento all\'estratto precedente',
        'tx_count' => 'Movimenti',
        'open' => 'Aperto',
        'matched' => 'Assegnato',
        'booking_date' => 'Contabilizzazione',
        'valuta_date' => 'Data valuta',
        'amount' => 'Importo',
        'direction' => 'Direzione',
        'currency' => 'Valuta',
        'counterparty' => 'Controparte',
        'purpose' => 'Causale',
        'reference' => 'Riferimento',
        'status' => 'Stato',
        'score' => 'Punteggio',
        'kind' => 'Tipo',
        'note' => 'Nota',
        'label' => 'Etichetta',
        'iban' => 'IBAN',
        'bic' => 'BIC',
        'account_holder' => 'Intestatario del conto',
        'datev_account_no' => 'N. conto DATEV',
        'is_active' => 'Attivo',
        'amount_in' => 'Importo (:currency)',
        'document_amount' => 'Importo nella valuta del documento',
        'document_amount_in' => 'Importo del documento (:currency)',
    ],
    'reason' => [
        'reference' => 'Numero fattura',
        'amount' => 'Importo corrisponde',
        'skonto' => 'Sconto',
        'iban' => 'Corrispondenza IBAN',
        'date' => 'Prossimità di data',
        'foreign_currency' => 'Valuta estera – verificare manualmente',
        'customer_name' => 'Nome cliente',
        'exchange_rate' => 'L’importo corrisponde al cambio',
    ],
    'action' => [
        'import' => 'Importa file bancario',
        'upload' => 'Importa',
        'show' => 'Mostra',
        'download' => 'Scarica file originale',
        'confirm' => 'Conferma',
        'confirm_selected' => 'Conferma selezione',
        'ignore' => 'Accantona',
        'unassignable' => 'Non assegnabile',
        'unmatch' => 'Annulla assegnazione',
        'manual' => 'Assegna manualmente',
        'new_account' => 'Aggiungi conto bancario',
        'edit_account' => 'Modifica conto bancario',
        'delete_account' => 'Elimina conto bancario',
        'manage_accounts' => 'Gestisci conti bancari',
    ],
    'import' => [
        'dialog_title' => 'Importa file bancario',
        'dialog_hint' => 'CAMT.053 (XML) o MT940. L’importazione crea i movimenti solo nell’area di verifica e non modifica alcuno stato di fattura o spesa.',
        'format_hint' => 'Formati supportati: CAMT.053, MT940, OFX, QIF, QXF e, come provvisori, CAMT.052/054, MT942 e PAIN.001/008 (anteprima fino all’estratto definitivo). Il riconoscimento avviene in base al contenuto, non all’estensione del file.',
        'file' => 'File',
        'account_optional' => 'Conto bancario (facoltativo, altrimenti assegnazione automatica tramite IBAN)',
        'flash' => [
            'imported' => ':count movimento importato.|:count movimenti importati.',
        ],
        'error' => [
            'empty' => 'L’estratto conto non contiene movimenti.',
            'empty_file' => 'Il file è vuoto.',
            'duplicate_file' => 'Questo file è già stato importato (duplicato).',
            'unavailable' => 'L’importazione bancaria è un modulo aggiuntivo opzionale e a pagamento, non attivato in questa installazione. L’attivazione è possibile su richiesta a :contact.',
            'unavailable_badge' => 'Modulo aggiuntivo non attivato',
            'unsupported_format' => 'Il formato :format non è supportato per l\'importazione degli estratti conto (previsti: CAMT.053, CAMT.052/054, MT940, MT942, OFX, QIF, QXF, PAIN.001/008).',
        ],
    ],
    'reconcile' => [
        'flash' => [
            'confirmed' => 'Assegnazione confermata.',
            'ignored' => 'Movimento accantonato.',
            'unassignable' => 'Movimento contrassegnato come non assegnabile.',
            'unmatched' => 'Assegnazione annullata.',
        ],
        'error' => [
            'provisional' => 'I movimenti provvisori (CAMT.052/054, MT942, PAIN) non vengono riconciliati. Attenda l\'estratto conto definitivo.',
            'no_allocations' => 'Nessuna assegnazione indicata.',
            'target_not_found' => 'Destinazione dell’assegnazione non trovata.',
            'document_amount_missing' => 'Il documento è in :document, il pagamento in :currency. Indichi quale importo in :document viene saldato.',
        ],
    ],
    // Sammelbuchungs-Auflösung je TransactionDetail (Toolkit-Folgepaket 2).
    // Freie Belegsuche beim Einzelumsatz (MVP-1557).
    'assign' => [
        'title' => 'Cerca e assegna un documento',
        'hint' => 'Tutte le fatture aperte, le fatture ricevute e le spese approvate, le quote associative e i conti cliente — anche senza proposta. Un importo minore è un pagamento parziale, uno maggiore un pagamento in eccesso.',
        'target' => 'Documento',
        'kind' => 'Tipo',
        'kind_auto' => 'Automaticamente dall’importo',
        'note' => 'Nota',
        'action' => 'Cerca documento',
        'document_amount_hint' => 'Necessario solo se il documento non è in :currency: l’importo nella sua valuta che questo pagamento salda. L’importo aperto è precompilato; ne risulta il cambio del pagamento.',
        'settles' => 'salda :amount (cambio :rate)',
    ],
    'split' => [
        'title' => 'Scomponi registrazione cumulativa',
        'return_title' => 'Storno cumulativo di addebito — elabora per singola transazione',
        'target' => 'Posta',
        'target_placeholder' => '— Seleziona posta —',
        'no_match' => 'Nessuna posta trovata',
    ],
    // Lastschrift-Rückläufer-Workflow (MVP-334).
    'return' => [
        'badge' => 'Storno',
        'title' => 'Elabora storno di addebito',
        'action' => 'Compensa',
        'reason_placeholder' => 'Motivo (es. AC04)',
        'flash' => [
            'processed' => 'Storno elaborato — assegnazione originale compensata, posta riaperta.',
        ],
        'error' => [
            'same_transaction' => 'L’assegnazione appartiene allo stesso movimento di storno.',
            'not_compensatable' => 'Questa assegnazione non può essere compensata.',
            'already_compensated' => 'Questa assegnazione è già stata compensata.',
        ],
        'reason' => [
            'amount' => 'Importo corrispondente',
            'reference' => 'Riferimento corrispondente',
            'mandate' => 'Riferimento del mandato',
            'date' => 'Prossimità di data',
        ],
    ],
    'account' => [
        'flash' => [
            'created' => 'Conto bancario creato.',
            'updated' => 'Conto bancario aggiornato.',
            'deleted' => 'Conto bancario eliminato.',
        ],
        'error' => [
            'duplicate_iban' => 'Esiste già un conto bancario per questo IBAN.',
        ],
    ],
    'statement' => [
        'provisional' => 'provvisorio',
        'superseded' => 'sostituito',
        'provisional_hint' => 'Estratto provvisorio (:format): i movimenti servono solo come anteprima. Non vengono riconciliati né contabilizzati e non rientrano nella liquidità né negli indicatori. L\'estratto conto definitivo (CAMT.053 o MT940) dello stesso conto li sostituisce.',
        'superseded_hint' => 'Sostituito il :date dall\'estratto conto definitivo.',
        'chain_gap_hint' => 'Mancano giorni lavorativi tra l\'estratto precedente (fino al :date) e questo. Importare l\'estratto mancante.',
        'chain_mismatch_hint' => 'Il saldo iniziale (:opening) differisce dal saldo finale dell\'estratto precedente (:previous).',
    ],
    'empty' => [
        'statements' => 'Nessun estratto conto importato finora.',
        'transactions' => 'Nessun movimento in questo estratto conto.',
        'suggestions' => 'Nessuna proposta – assegni manualmente o accantoni.',
        'accounts' => 'Nessun conto bancario creato finora.',
    ],
    'incoming' => [
        'label' => 'Fattura ricevuta',
        'discount_note' => 'Sconto cassa del fornitore',
        'payments' => 'Pagamenti',
        'show_statement' => 'Apri l’estratto conto',
        'open_amount' => 'Ancora aperto',
        'paid' => 'Interamente pagata',
    ],
];
