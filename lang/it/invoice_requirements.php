<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : invoice_requirements.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Pflichtangaben einer Eingangsrechnung als PDF oder Bild (Feature 208, MVP-2079).
return [
    'title' => 'Dati obbligatori della fattura (§ 14 UStG)',
    'intro' => 'Lista di controllo ricavata dal testo del PDF o dell’immagine. Un avviso per la contabilità: non blocca né l’approvazione né il pagamento.',
    'action' => 'Controllare i dati obbligatori',
    'checked_at' => 'Controllato il :date.',
    'stale' => 'Il documento ha una nuova versione; la lista verrà ricreata per essa.',
    'lines' => '{1} :count riga|[2,*] :count righe',
    'status' => [
        'found' => 'trovato',
        'missing' => 'non trovato',
        'uncertain' => 'incerto',
    ],
    'item' => [
        'supplier' => 'Nome e indirizzo del fornitore',
        'recipient' => 'Nome e indirizzo del destinatario',
        'tax_id' => 'Codice fiscale o partita IVA del fornitore',
        'issue_date' => 'Data di emissione',
        'invoice_number' => 'Numero della fattura',
        'supply' => 'Quantità e natura della prestazione',
        'supply_date' => 'Data della cessione o prestazione',
        'net_by_rate' => 'Imponibile per aliquota',
        'tax' => 'Aliquota e importo dell’imposta o indicazione dell’esenzione',
        'credit_note' => 'Dicitura «Gutschrift» (autofatturazione)',
        'total' => 'Imponibile e imposta in un unico totale',
        'tax_rate' => 'Aliquota o indicazione dell’esenzione',
    ],
    'scope' => [
        'small_amount' => 'Fattura di importo ridotto fino a 250 euro: lista ridotta secondo il § 33 UStDV.',
    ],
    'scope_reason' => [
        'currency' => 'Totale fino a 250, ma non in euro: viene controllata la lista completa del § 14, comma 4 UStG.',
        'reverse_charge' => 'Fino a 250 euro, ma con inversione contabile (§ 13b UStG): il § 33 UStDV non si applica, viene controllata la lista completa.',
        'intra_community' => 'Fino a 250 euro, ma cessione intracomunitaria (§ 6a UStG): il § 33 UStDV non si applica, viene controllata la lista completa.',
    ],
    'exemption' => [
        'reverse_charge' => 'Inversione contabile (§ 13b UStG)',
        'intra_community' => 'Cessione intracomunitaria esente',
        'export' => 'Esportazione esente',
        'small_business' => 'Piccola impresa (§ 19 UStG)',
        'exempt' => 'Esenzione d’imposta (§ 4 UStG)',
    ],
    'note' => [
        'name_differs' => 'Il nome differisce dai dati anagrafici della Sua organizzazione.',
        'address_differs' => 'L’indirizzo differisce dai dati anagrafici della Sua organizzazione.',
        'address_missing' => 'Il nome della Sua organizzazione compare sulla fattura, ma non è stato trovato l’indirizzo.',
        'other_party' => 'È stato trovato solo un altro indirizzo: la fattura è indirizzata alla Sua organizzazione?',
        'no_master_address' => 'Senza indirizzo nei dati anagrafici dell’organizzazione (impostazioni della fattura elettronica) è stato confrontato solo il nome.',
        'address_incomplete' => 'Manca il nome o la via; è richiesto l’indirizzo completo.',
        'checksum' => 'Il numero ha il formato di una partita IVA, ma la cifra di controllo è errata.',
        'only_own' => 'È stato trovato solo il numero della Sua organizzazione, non quello del fornitore.',
        'ai' => 'Il valore proviene dal riconoscimento IA: verifichi sull’originale.',
        'order_reference' => 'È stato trovato solo un numero d’ordine.',
        'equals_issue_date' => 'La fattura indica la data della fattura come data della prestazione.',
        'several_rates' => 'Più aliquote, ma nessuna ripartizione dell’imponibile trovata.',
        'descriptive' => 'Righe trovate, ma nessuna quantità con unità.',
        'partial' => 'Trovato solo in parte: aliquota e importo dell’imposta devono comparire entrambi sulla fattura.',
        'zero_tax' => 'Nessuna imposta indicata e nessun riferimento a un’esenzione trovato.',
        'credit_note_roles' => 'Nell’autofatturazione emette il destinatario: la lista controlla la Sua organizzazione come fornitore.',
    ],
    'transition' => [
        'notice' => 'Prestazione :year: tra imprese nazionali una fattura in PDF o cartacea oltre 250 euro è ammessa solo se l’emittente ha avuto nell’anno precedente un volume d’affari complessivo non superiore a 800 000 euro o fattura tramite EDI (§ 27, comma 38 UStG). workDiary non conosce il volume d’affari dell’emittente; se necessario richieda una fattura elettronica.',
        'warning' => 'Prestazione :year: tra imprese nazionali una fattura in PDF o cartacea oltre 250 euro non è più sufficiente; la fattura deve essere elettronica (§ 27, comma 38 UStG). Richieda una fattura elettronica.',
        'basis_issue_date' => 'In assenza della data della prestazione vale qui la data della fattura.',
    ],
    'state' => [
        'none' => 'Per questa fattura ricevuta non esiste ancora una lista di controllo.',
        'pending' => 'Controllo dei dati obbligatori in corso …',
        'no_text' => 'Nel documento non è stato trovato testo leggibile.',
        'failed' => 'Non è stato possibile leggere il testo del documento.',
        'too_large' => 'Il file supera il limite del riconoscimento del testo.',
        'too_many_pages' => 'Il PDF non ha un livello di testo e ha più pagine di quante ne legga il riconoscimento del testo.',
        'unsupported' => 'Da questo formato di file non si può leggere testo.',
    ],
    'flash' => [
        'queued' => 'I dati obbligatori vengono controllati; il risultato apparirà a breve.',
        'not_applicable' => 'La lista di controllo vale solo per fatture in PDF o immagine.',
    ],
];
