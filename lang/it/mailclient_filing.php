<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'open' => 'Archivia',
    ],

    'dialog' => [
        'title' => 'Archivia nel fascicolo',
        'submit' => 'Archivia',
        'existing' => 'Questo messaggio è già archiviato qui:',
        'body_failure' => 'Il testo non può essere caricato al momento; senza di esso l’archiviazione non è possibile. :reason',
        'target_group' => 'Destinazione',
        'target_hint' => 'Il messaggio viene archiviato nella destinazione più precisa: ordine prima di progetto prima di cliente. I suggerimenti provengono dal mittente e dai numeri di riferimento; La preghiamo di verificarli.',
        'customer_search' => 'Cerca cliente…',
        'suggested' => 'Suggerimenti',
        'all_customers' => 'Tutti i clienti',
        'order_hint' => 'Ordini aperti che Lei può vedere.',
        'attachments_group' => 'Allegati',
        'attachments_hint' => 'Vengono archiviati solo gli allegati selezionati.',
        'attachment_too_large' => 'Troppo grande per l’archiviazione.',
        'attachment_unchecked' => 'Tipo di file non consentito.',
        'storage_hint' => 'Nella gestione documentale gli allegati diventano documenti separati nella destinazione.',
        'storage' => [
            'note' => 'Sulla nota',
            'documents' => 'Nella gestione documentale',
        ],
        'visibility_title' => 'Chi lo vedrà',
        'visibility_body' => 'Il messaggio diventa una nota nella destinazione. Può leggerla chiunque sia autorizzato a vedere le note lì, anche senza accesso a questa casella di posta.',
        'visibility_scope' => 'Vengono archiviati mittente, destinatari, data, oggetto, testo e gli allegati selezionati. Ccn, il resto della conversazione e la gestione del team restano nella casella; la casella stessa non si apre a nessuno.',
        'confidential_hint' => 'Le note riservate sono visibili solo a Lei e alle persone con il diritto sulle note riservate.',
    ],

    'field' => [
        'customer' => 'Cliente',
        'project' => 'Progetto',
        'order' => 'Ordine',
        'storage_target' => 'Archivia allegati',
        'confidential' => 'Riservato',
    ],

    'reason' => [
        'vat_id' => 'Partita IVA',
        'accounting_number' => 'Numero cliente contabile',
        'email' => 'Indirizzo e-mail',
        'company_zip' => 'Ditta e CAP',
        'name' => 'Nome',
    ],

    'error' => [
        'target_required' => 'Scelga un cliente, un progetto o un ordine.',
        'body_unavailable' => 'Il testo del messaggio non può essere caricato al momento.',
        'attachment_unavailable' => 'L’allegato «:name» non può essere caricato al momento.',
        'attachment_rejected' => 'Il tipo di file dell’allegato «:name» non è consentito.',
        'attachment_too_large' => 'L’allegato «:name» è troppo grande.',
        'total_too_large' => 'Gli allegati selezionati sono troppo grandi insieme. Ne selezioni di meno.',
        'busy' => 'Questo messaggio è in fase di archiviazione. Riprovi tra un momento.',
    ],

    'flash' => [
        'created' => 'Archiviato nel fascicolo (:kind: :target).',
        'existing' => 'Il messaggio era già nel fascicolo (:kind: :target); non è stato creato nulla due volte.',
    ],

    'panel' => [
        'title' => 'Fascicolo',
        'filed_by' => 'Archiviato da :name il :at',
        'someone' => 'Qualcuno',
        'open' => 'Apri nota',
    ],

    'order_fallback' => 'Ordine senza titolo',
];
