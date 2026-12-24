<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Archiviazione automatica delle e-mail e «Distribuisci allegati» (Feature 215).
return [
    'title' => 'Archiviato automaticamente',
    'subtitle' => 'Livello: :mode · soglia :threshold',
    'empty_title' => 'Nessuna archiviazione automatica',
    'empty_message' => 'Nel periodo selezionato la ricezione delle e-mail non ha archiviato nulla.',
    'score' => 'Valore :score',
    'trust_missing' => 'Senza verdetto',
    'filter' => ['all' => 'Tutti'],
    'column' => [
        'filed_at' => 'Ora',
        'subject' => 'Oggetto',
        'customer' => 'Cliente',
        'order' => 'Ordine',
        'recipient' => 'A',
        'reason' => 'Motivo',
        'checks' => 'Autenticità e tono',
        'status' => 'Stato',
        'actions' => 'Azioni',
    ],
    'action' => [
        'acknowledge' => 'Visto',
        'undo' => 'Annulla',
        'list' => 'Archiviato automaticamente',
    ],
    'settings' => [
        'title' => 'Archiviazione automatica',
        'organization' => 'Organizzazione',
        'description' => 'La ricezione delle e-mail archivia da sola nell’ordine le corrispondenze sicure. Osservi prima in simulazione.',
        'mode' => 'Livello',
        'threshold' => 'Soglia',
        'threshold_hint' => 'Riferimento 100, mittente con un ordine aperto 90, con un ordine in attesa 85.',
        'mailboxes' => 'Caselle',
        'mailboxes_hint' => 'Una casella può differire dall’organizzazione. «Disattivato» per l’organizzazione vale per tutte.',
        'inherit' => 'Come l’organizzazione',
    ],
    'undo' => [
        'title' => 'Annulla l’archiviazione',
        'intro' => 'L’e-mail è archiviata nell’ordine «:order» (:customer) con :documents documento/i e :positions posizione/i ricevuta/e. Annullare elimina nota e documenti e riapre le posizioni e il caso nella ricezione.',
        'correction' => 'Cliente corretto',
        'correction_hint' => 'Facoltativo: registrare subito l’e-mail come nota presso il cliente corretto.',
        'customer' => 'Cliente',
        'no_customer' => 'Solo annullare',
        'candidate' => 'Proposta della ricezione',
        'remember_sender' => 'Assegnare d’ora in poi il mittente a questo cliente',
        'submit' => 'Annulla',
        'note_reason' => 'Archiviazione automatica annullata',
        // Phase 209: verkürzte Wiedervorlage und seither Ergänztes (MVP-2107)
        'park_hint' => 'Se la ricezione ha reso scaduta una ripresa, vale di nuovo la data precedente.',
        'kept_intro' => 'Integrato nel frattempo, quindi resta:',
        'kept_note' => 'la nota «:subject» (allegati aggiunti a mano o modificata in seguito)',
        'kept_document' => 'il documento «:title» (nuova versione)',
    ],
    'flash' => [
        'undone' => 'L’archiviazione è stata annullata. Il caso è di nuovo nella ricezione.',
        'undone_corrected' => 'L’archiviazione è stata annullata e l’e-mail registrata presso il cliente corretto.',
        'acknowledged' => 'Segnato come visto.',
        'settings_saved' => 'Le impostazioni dell’archiviazione automatica sono state salvate.',
    ],
    'error' => [
        'not_undoable' => 'Questa archiviazione non può più essere annullata.',
        'document_in_use' => 'Il documento «:title» è ormai in uso e non può essere eliminato.',
        'case_not_reopenable' => 'Il caso nella ricezione non può essere riaperto.',
        'not_acknowledgeable' => 'Questa archiviazione è già stata vista o annullata.',
        'customer_unknown' => 'Questo cliente non esiste o non è autorizzato a vederlo.',
    ],
    'work_queue' => [
        'source' => 'E-mail archiviate automaticamente',
        'item' => 'E-mail archiviata: :subject (ordine :order)',
    ],
    'distribute' => [
        'action' => 'Distribuisci allegati',
        'title' => 'Distribuisci allegati',
        'intro' => 'Scelga per ogni allegato una destinazione e il tipo di documento. Gli allegati senza destinazione restano da parte.',
        'submit' => 'Archivia',
        'empty_title' => 'Nessun allegato',
        'empty_message' => 'Questa e-mail non ha allegati salvati.',
        'no_targets' => 'Non c’è nessuna destinazione in cui può archiviare.',
        'column' => ['file' => 'File', 'target' => 'Destinazione', 'type' => 'Tipo di documento'],
        'type_auto' => 'Rileva automaticamente',
        'in_archive' => 'da :archive',
        'blocked' => 'Bloccato fino allo sblocco',
        'refusal' => [
            'nested_archive' => 'Archivio in un archivio, non estratto',
            'dangerous' => 'Eseguibile o camuffato, bloccato',
            'mime' => 'Tipo di file non consentito',
            'size' => 'Troppo grande',
            'archive_limit' => 'Archivio oltre il limite (100 file, 50 MB)',
            'archive_unsafe' => 'Percorso non sicuro nell’archivio',
            'archive_unreadable' => 'Archivio illeggibile',
            'missing' => 'File mancante',
        ],
        'skip' => 'Non archiviare',
        'not_distributable' => 'Non archiviabile',
        'group' => ['customers' => 'Cliente', 'orders' => 'Ordine', 'positions' => 'Posizione di una richiesta'],
        'flash' => [
            'filed' => '{0} Nulla è stato archiviato.|{1} Un allegato è stato archiviato.|[2,*] :count allegati sono stati archiviati.',
            'existing' => 'Già archiviati: :names.',
            'denied' => 'Senza autorizzazione sulla destinazione: :names.',
            'refused' => 'Non archiviabili: :names.',
        ],
        'origin' => 'Distribuito dall’e-mail: :subject (Message-ID :message_id)',
        'origin_archive' => 'Distribuito dall’e-mail: :subject (Message-ID :message_id), archivio :archive, percorso :path',
    ],
    'privacy' => [
        'title' => 'Archiviazione automatica delle e-mail',
        'family' => [
            'filings' => 'E-mail archiviate automaticamente',
            'steps' => 'Passi nel registro di archiviazione',
            'rules' => 'Regole mittente',
        ],
        'column' => [
            'filed_at' => 'Ora',
            'subject' => 'Oggetto',
            'status' => 'Stato',
            'reason' => 'Motivo',
            'trust' => 'Autenticità',
            'tone' => 'Tono',
            'occurred_at' => 'Ora',
            'event' => 'Passo',
            'sender' => 'Mittente',
            'created_at' => 'Creato',
        ],
    ],
];
