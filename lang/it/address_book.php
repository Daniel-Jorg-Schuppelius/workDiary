<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : address_book.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Rubrica',
    'intro' => 'I Suoi contatti personali e la rubrica comune. I contatti personali sono visibili solo a chi li ha creati.',
    'empty' => 'Nessun contatto trovato',
    'confirm_delete' => 'Eliminare questo contatto?',
    'conflict' => 'Il contatto è stato modificato nel frattempo. Lo riapra e verifichi la versione attuale.',
    'action' => [
        'create' => 'Nuovo contatto',
        'edit' => 'Modifica contatto',
        'delete' => 'Elimina',
        'save' => 'Salva',
        'share' => 'Condividi con tutti',
        'import' => 'Importa',
        'export' => 'Esporta',
        'external' => 'Partecipanti esterni',
    ],
    'export' => [
        'vcf' => 'Come vCard',
        'csv' => 'Come CSV (Outlook)',
    ],
    'filter' => [
        'search' => 'Ricerca',
        'search_placeholder' => 'Nome, azienda, indirizzo o telefono …',
        'book' => 'Rubrica',
    ],
    'book' => [
        'all' => 'Tutti i contatti',
        'personal' => 'Personale',
        'shared' => 'Comune',
    ],
    'field' => [
        'name' => 'Nome',
        'company' => 'Azienda',
        'job_title' => 'Funzione',
        'email' => 'E-mail',
        'phone' => 'Telefono',
        'mobile' => 'Cellulare',
        'note' => 'Nota',
        'book' => 'Rubrica',
        'shared_by' => 'Condiviso da',
    ],
    'group' => [
        'contact' => 'Contatto',
        'address' => 'Indirizzo postale',
    ],
    'flash' => [
        'created' => 'Contatto aggiunto alla Sua rubrica personale.',
        'updated' => 'Contatto salvato.',
        'deleted' => 'Contatto eliminato.',
        'shared' => 'Il contatto è ora nella rubrica comune.',
    ],
    'validation' => [
        'identity_required' => 'Indichi almeno un nome, un’azienda o un indirizzo e-mail.',
    ],
    'share' => [
        'title' => 'Condividi con tutti',
        'intro' => 'Il contatto passa nella rubrica comune. Tutta la Sua organizzazione lo vede e può sceglierlo come destinatario; non è più personale.',
        'submit' => 'Condividi',
        'duplicates' => 'Nella rubrica comune esistono già voci per questa persona (:count). Decida come procedere.',
        'decision' => 'Come desidera procedere?',
        'separate' => 'Condividi come voce separata',
        'merge' => 'Completa «:name»: riprendi i campi vuoti, il mio contatto personale viene eliminato',
        'merge_target_invalid' => 'La voce scelta non è più nella rubrica comune.',
        'duplicate_decision_required' => 'Questa persona è già nella rubrica comune. Scelga se condividere una voce separata o completare quella esistente.',
    ],
    'import' => [
        'title' => 'Importa contatti',
        'hint' => 'vCard (.vcf) o CSV da Outlook o Google, al massimo :max contatti. I contatti vanno nella Sua rubrica personale; prima del salvataggio vede un’anteprima con i duplicati.',
        'file' => 'File',
        'preview' => 'Anteprima',
        'preview_title' => 'Verifica importazione',
        'preview_intro' => 'Verifichi l’esito e decida sui duplicati. Nulla viene salvato prima di «Applica».',
        'confirm' => 'Applica',
        'rows_title' => 'Contatti dal file',
        'line' => 'Riga',
        'finding' => 'Esito',
        'decision' => 'Decisione',
        'unreadable' => 'Il file non può essere letto come vCard o CSV.',
        'empty' => 'Il file non contiene contatti.',
        'too_many' => 'Il file contiene più di :max contatti. Lo suddivida.',
        'done' => 'Importazione conclusa: :created nuovi, :updated aggiornati, :skipped saltati, :changed modificati dopo l’anteprima, :invalid non validi.',
        'status' => [
            'new' => 'Nuovo',
            'duplicate_personal' => 'Già nella Sua rubrica',
            'duplicate_shared' => 'Già nella rubrica comune',
            'duplicate_file' => 'Doppio nel file',
            'invalid' => 'Non valido',
        ],
        'decisions' => [
            'skip' => 'Salta',
            'update' => 'Aggiorna esistente',
            'create' => 'Crea nuovo',
        ],
    ],
    'recipients' => [
        'label' => 'Destinatari suggeriti',
    ],
    'source' => [
        'personal' => 'Personale',
        'shared' => 'Comune',
        'customer' => 'Cliente',
        'supplier' => 'Fornitore',
        'external' => 'Esterno',
        'mail' => 'Corrispondente',
    ],
    'privacy' => [
        'title' => 'Rubriche',
        'personal' => 'Rubriche personali (con il suo indirizzo e-mail)',
        'shared' => 'Rubrica comune dell’organizzazione',
    ],
];
