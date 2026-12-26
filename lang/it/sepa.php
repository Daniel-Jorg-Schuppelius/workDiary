<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : sepa.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

return [
    'title' => 'Distinte di pagamento',
    'subtitle' => 'Bonifici e addebiti cumulativi come file SEPA',
    'empty' => 'Nessuna distinta di pagamento creata finora.',
    'no_items' => 'Nessuna posizione nella distinta.',
    'run_created' => 'Distinta di pagamento creata.',
    'direct_debit_created' => 'Addebito diretto creato.',
    'direct_debit_title' => 'Addebito diretto',
    'direct_debit_hint' => 'Incasso da un mandato attivo; la data più vicina deriva dal termine di preavviso.',
    'direct_debit_mandate' => 'Mandato',
    'direct_debit_amount' => 'Importo',
    'direct_debit_reference' => 'Causale',
    'direct_debit_submit' => 'Crea incasso',
    'direct_debit_invoice' => 'Fattura',
    'direct_debit_invoice_none' => '— senza riferimento a fattura —',
    'direct_debit_from_invoice' => 'Incassa con addebito diretto',
    'run_released' => 'Distinta di pagamento approvata.',
    'run_cancelled' => 'Distinta di pagamento annullata.',
    'item_removed' => 'Posizione rimossa.',
    'item_adjusted' => 'Importo del pagamento adeguato.',
    'confirm_release' => 'Approvare la distinta con :count posizione?|Approvare la distinta con :count posizioni?',
    'confirm_cancel' => 'Annullare la distinta? Le fatture tornano pagabili.',
    'released_by' => 'Approvata da',
    'file_hash' => 'Hash del file (SHA-256)',
    'execution_hint' => 'Data proposta; la banca esegue non prima di quel giorno.',
    'discount_used' => 'Sconto :percent %',
    'adjust_hint' => 'Importo fatturato: :gross. Un pagamento inferiore richiede un motivo.',
    'reference' => 'Fattura :number',
    'reference_unknown' => 'Fattura senza numero',
    'document_description' => 'File SEPA della distinta :id',

    'proposal' => [
        'title' => 'Proposta di pagamento',
        'subtitle' => 'Fatture passive approvate con la data di esecuzione più conveniente',
        'empty' => 'Nessuna fattura aperta approvata per il pagamento.',
    ],

    'action' => [
        'confirm_iban' => 'Conferma IBAN',
        'proposal' => 'Proposta di pagamento',
        'create_run' => 'Crea distinta',
        'show' => 'Visualizza',
        'release' => 'Approva',
        'export' => 'File SEPA',
        'cancel' => 'Annulla',
        'adjust' => 'Adegua importo',
        'remove_item' => 'Rimuovi posizione',
    ],

    'column' => [
        'label' => 'Denominazione',
        'kind' => 'Tipo',
        'account' => 'Conto bancario',
        'execution_date' => 'Esecuzione',
        'positions' => 'Posizioni',
        'total' => 'Totale',
        'status' => 'Stato',
        'creditor' => 'Beneficiario',
        'invoice_number' => 'Fattura',
        'due_date' => 'Scadenza',
        'execute_on' => 'Pagare il',
        'gross' => 'Importo fatturato',
        'amount' => 'Importo da pagare',
        'note' => 'Nota',
        'reference' => 'Causale',
        'deduction' => 'Detrazione',
    ],

    'status' => [
        'draft' => 'Bozza',
        'released' => 'approvata',
        'exported' => 'esportata',
        'cancelled' => 'annullata',
    ],

    'iban_confirmed' => 'L’IBAN divergente è stato confermato — la posizione è ora pagabile.',

    'blocked' => [
        'missing_iban' => 'IBAN mancante',
        'invalid_iban' => 'IBAN non valido',
        'missing_name' => 'Nome del beneficiario mancante',
        'zero_amount' => 'Importo 0',
        'iban_differs' => 'IBAN diverso dall’anagrafica o da quanto indicato finora dal mittente',
        'girocode_differs' => 'IBAN del GiroCode non verificato — conferma necessaria',
        'bundle_unresolved' => 'PDF cumulativo non ancora diviso',
        'disputed' => 'Partita aperta contestata',
        'already_paid' => 'Già pagata',
        'foreign_currency' => 'Valuta estera — bonifico manuale',
        // Phase 206: Echtheitsprüfung (Feature 214, MVP-2096)
        'mail_trust_red' => 'Autenticità dell’e-mail di origine rossa — sblocco sul documento necessario',
        'iban_changed' => 'IBAN modificato dopo la composizione della distinta — reinserisca la posizione',
        'amount_changed' => 'Importo aperto diminuito dopo la composizione della distinta — reinserisca la posizione',
    ],

    'error' => [
        'no_iban_deviation' => 'L’IBAN della fattura non differisce (più) dall’anagrafica del fornitore.',
        'no_positions' => 'La distinta non contiene posizioni.',
        'not_draft' => 'La distinta non è più una bozza.',
        'not_released' => 'La distinta non è approvata.',
        'four_eyes' => 'Principio dei quattro occhi: chi ha preparato la distinta non può approvarla da solo.',
        'girocode_unconfirmed' => 'La fattura :number riporta un GiroCode con IBAN diverso. Confermi la differenza sulla posizione della distinta oppure rimuova la posizione.',
        'position_held' => 'La fattura :number è bloccata per il pagamento (:reason). Confermi un IBAN diverso sulla posizione della distinta; chiarisca gli altri motivi sul documento oppure rimuova la posizione.',
        'position_held_released' => 'La fattura :number è bloccata per il pagamento (:reason). Chiarisca il motivo sul documento; una distinta sbloccata può anche essere annullata e composta di nuovo.',
        'confirmation_stale' => 'La situazione è cambiata da quando la pagina è stata caricata — verifichi e confermi di nuovo.',
        'exported_final' => 'Una distinta esportata non viene più annullata.',
        'invalid_amount' => 'L’importo da pagare deve essere superiore a 0 e non può superare l’importo fatturato.',
        'reason_required' => 'Un importo ridotto richiede un motivo.',
        'zero_amount' => 'L’importo deve essere superiore a 0.',
        'account_without_iban' => 'Per il conto bancario scelto non è registrato alcun IBAN.',
        'missing_creditor_id' => 'Non è registrato alcun identificativo creditore (impostazione finance.sepa_creditor_id).',
        'mandate_unusable' => 'Il mandato è revocato o inutilizzato da oltre 36 mesi.',
        'item_without_mandate' => 'Una posizione di addebito senza mandato non può essere esportata.',
        'unavailable' => 'L’esportazione SEPA non è abilitata in questa installazione. Attivazione tramite :contact.',
        'invoice_not_collectable' => 'La fattura non appartiene al cliente del mandato o non è più aperta.',
        'file_rejected' => 'La banca respingerebbe questo file: :reason',
        'invalid_creditor_id' => 'L’identificativo del creditore non è valido: la struttura o le cifre di controllo non corrispondono.',
        'purpose_too_long' => 'Nel set di caratteri SEPA la causale ha :length caratteri («ä» diventa «ae»); ne sono ammessi 140.',
    ],

    'mandate' => [
        'title' => 'Mandati SEPA',
        'subtitle' => 'Mandati di addebito dei clienti',
        'empty' => 'Nessun mandato registrato finora.',
        'created' => 'Mandato creato.',
        'revoked' => 'Mandato revocato.',
        'confirm_revoke' => 'Revocare il mandato? Da quel momento l’addebito non è più consentito.',
        'not_usable' => 'non addebitabile',
        'reference_hint' => 'Univoco per creditore; compare sull’estratto conto del cliente.',

        'action' => [
            'create' => 'Registra mandato',
            'revoke' => 'Revoca',
        ],

        'column' => [
            'reference' => 'Riferimento mandato',
            'customer' => 'Cliente',
            'kind' => 'Tipo',
            'signed_on' => 'Firmato il',
            'last_collected_on' => 'Ultimo addebito',
            'status' => 'Stato',
            'iban' => 'IBAN',
            'bic' => 'BIC',
            'account_holder' => 'Intestatario',
            'note' => 'Nota',
        ],
    ],
    // Einbehalte an Eingangsrechnungen (MVP-953).
    'retention' => [
        'title' => 'Trattenute',
        'empty' => 'Nessuna trattenuta',
        'hint' => 'Una trattenuta riduce il pagamento finché non viene svincolata.',
        'add' => 'Aggiungi trattenuta',
        'release' => 'Svincola',
        'confirm_release' => 'Svincolare la trattenuta? Verrà poi proposta per il pagamento.',
        'confirm_remove' => 'Rimuovere la trattenuta?',
        'due' => 'scaduta',
        'in_run' => 'nel lotto di pagamento',
        'select' => 'Pagare la trattenuta',
        'retained' => 'Trattenuta :amount €',
        'payable_title' => 'Trattenute svincolate',
        'deduction' => 'Trattenuta',
        'reference' => 'Trattenuta fattura :number',
        'field' => [
            'kind' => 'Tipo',
            'percent' => 'Percentuale',
            'amount' => 'Importo',
            'due_on' => 'Svincolo il',
            'released_on' => 'Svincolata il',
            'note' => 'Nota',
        ],
        'percent_hint' => 'Dell’importo lordo :amount.',
        'amount_hint' => 'Importo fisso anziché una percentuale.',
        'error' => [
            'in_run' => 'La fattura è già in un lotto di pagamento.',
            'outgoing' => 'I documenti in uscita dalla casella delle fatture non hanno trattenute.',
            'rejected' => 'I documenti respinti non hanno trattenute.', // Sicherheitsaudit 2026-11-02, sec-07
            'amount' => 'Indichi una percentuale o un importo maggiore di 0.',
            'exceeds' => 'Le trattenute superano l’importo della fattura.',
            'not_open' => 'Si possono svincolare solo le trattenute aperte.',
            'locked' => 'La trattenuta non può più essere rimossa.',
        ],
        'flash' => [
            'saved' => 'Trattenuta aggiunta.',
            'released' => 'Trattenuta svincolata.',
            'removed' => 'Trattenuta rimossa.',
        ],
        'notification' => [
            'title' => 'Trattenuta :supplier (:number)',
            'due' => 'Svincolo della trattenuta il :date.',
            'overdue' => 'Lo svincolo della trattenuta era previsto il :date.',
        ],
    ],
    'partial_payment' => [
        'deduction' => 'Pagamento parziale',
        'paid' => ':amount € pagati',
    ],
];
