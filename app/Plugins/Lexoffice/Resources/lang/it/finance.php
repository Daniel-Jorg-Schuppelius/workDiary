<?php
/*
 * Created on   : Wed Sep 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : finance.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    // Steuerfall der Übergabe (MVP-1712)
    'tax_case' => [
        'not_taxable_outside_third_country' => 'Per le prestazioni non imponibili in Germania Lexoffice conosce solo «servizi verso paesi terzi». Se il luogo della prestazione è nell’UE (ad esempio un immobile in un altro paese UE) o in più aree, non esiste un tipo d’imposta adatto: fatturi in workDiary o registri il documento manualmente in Lexoffice.',
        'contact_required' => 'Per «:case» Lexoffice richiede un contatto creato in Lexoffice; il cliente non è ancora collegato. Trasferisca prima il contatto.',
        'time_voucher' => 'Per il caso fiscale «:case» l’interfaccia dei giustificativi di Lexoffice non conosce alcuna categoria contabile (ad esempio § 13b in Germania o esenzione ai sensi del § 4 UStG). Trasferisca i tempi a Lexoffice tramite la consegna fatturazione, che invia il tipo d’imposta adatto.',
        'time_voucher_mixed' => 'I tempi danno luogo a più casi fiscali (:case); un giustificativo ne porta solo uno. Fatturi i tempi separatamente, ad esempio tramite la consegna fatturazione per caso fiscale.',
        'time_voucher_currency' => 'Un giustificativo Lexoffice contiene importi solo in euro, ma il cliente viene fatturato in :currency. Fatturi in workDiary o registri il giustificativo manualmente in Lexoffice.',
    ],
    'time_voucher' => [
        'flat_repeat' => 'Il giustificativo contiene di nuovo un forfait per :count ordine, benché tempi di questo ordine fossero già stati fatturati (:orders). Verifichi il giustificativo in Lexoffice.|Il giustificativo contiene di nuovo un forfait per :count ordini, benché tempi di questi ordini fossero già stati fatturati (:orders). Verifichi il giustificativo in Lexoffice.',
        'outcome_unclear' => 'Lexoffice non ha risposto per il giustificativo dei tempi :number. Ripeta il trasferimento tra qualche minuto: verrà prima verificato se Lexoffice ha creato il giustificativo e i tempi non saranno inviati due volte.',
        'incomplete' => 'Il giustificativo dei tempi :number non è ancora completato: la risposta di Lexoffice è in sospeso o l\'acquisizione si è interrotta. Il prossimo trasferimento lo completa per primo.',
        'preview' => [
            'title' => 'Tempi come giustificativo a Lexoffice',
            'period' => 'Periodo di prestazione :from – :to. L’anteprima non invia nulla; solo «Crea giustificativo» trasferisce a Lexoffice.',
            'submit' => 'Crea giustificativo',
            'submit_open' => 'Completa il giustificativo aperto',
            'open_note' => 'I suoi tempi non compaiono in questa anteprima. Se Lexoffice non lo ha creato, partono con il prossimo giustificativo.',
            'flat_repeat' => 'Viene addebitato di nuovo un forfait per :count ordine, benché tempi di questo ordine siano già stati fatturati (:orders). Se non deve essere addebitato un’altra volta, annulli ed escluda i tempi (altro periodo o non fatturabile).|Viene addebitato di nuovo un forfait per :count ordini, benché tempi di questi ordini siano già stati fatturati (:orders). Se non deve essere addebitato un’altra volta, annulli ed escluda i tempi (altro periodo o non fatturabile).',
            'entry_count' => ':count registrazione di tempo|:count registrazioni di tempo',
            'hint' => 'Lexoffice riceve un giustificativo contabile con gli importi per aliquota, non le singole posizioni.',
            'column' => ['position' => 'Posizione', 'quantity' => 'Quantità', 'unit_price' => 'Prezzo unitario', 'vat' => 'IVA', 'net' => 'Netto'],
            'total' => ['net' => 'Netto', 'tax' => 'IVA', 'gross' => 'Lordo'],
        ],
    ],
    'error' => [
        'lexoffice_contact_missing' => 'Nessun contatto Lexoffice per il cliente — sincronizzare prima il contatto.',
        'lexoffice_delivery_no_customer' => 'Una consegna senza cliente non può essere trasmessa come documento di trasporto.',
        'lexoffice_delivery_not_linked' => 'Nessun documento di trasporto Lexoffice è collegato a questa consegna.',
        'lexoffice_dunning_not_invoice' => 'Un sollecito può essere creato solo per una fattura.',
        'lexoffice_not_configured' => 'Lexoffice non è configurato per questa organizzazione (chiave API mancante).',
        'lexoffice_outcome_unclear' => 'Esito del trasferimento a Lexoffice incerto (timeout dopo l\'invio): non ripetere alla cieca; la prossima esecuzione cerca la bozza tramite il marcatore di origine.',
        'contact_billing_address' => 'Il contatto «:customer» deve avere esattamente un indirizzo di fatturazione in Lexoffice, ma ne ha :count. Corregga l’indirizzo lì e ripeta il trasferimento.',
        'lexoffice_oc_no_customer' => 'Un ordine di produzione senza cliente non può essere trasmesso come conferma d\'ordine.',
        'lexoffice_oc_not_linked' => 'Nessuna conferma d\'ordine Lexoffice è collegata a questo ordine di produzione.',
        'lexoffice_quote_no_customer' => 'Un ordine di produzione senza cliente non può essere trasmesso come offerta.',
        'lexoffice_document_no_customer' => 'Un documento senza cliente non può essere trasmesso a Lexoffice.',
        'lexoffice_quote_not_linked' => 'Nessuna offerta Lexoffice è collegata a questo ordine di produzione.',
    ],
    'lexoffice' => [
        'introduction' => 'Vi fatturiamo come segue le nostre forniture e prestazioni.',
        'delivery_title' => 'Documento di trasporto',
        'transfer_marker' => 'Riferimento di trasferimento :marker',
    ],
    'vouchers' => [
        'sync_now' => 'Sincronizza documenti adesso',
        'sync_confirm' => "Sincronizzare adesso i documenti con Lexoffice? L'esecuzione recupera in background i documenti nuovi e modificati; il sync completo giornaliero non viene toccato.",
        'sync_hint' => "Recupera in background i documenti Lexoffice nuovi e modificati: la controparte manuale del sync documenti pianificato.",
    ],
];
