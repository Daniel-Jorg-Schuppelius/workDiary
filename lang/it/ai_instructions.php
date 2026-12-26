<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ai_instructions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Anweisungsbibliothek und Kurzfassungen (Feature 025, MVP-2076).
return [
    'title' => 'Istruzioni',
    'subtitle' => 'Istruzioni approvate per bozze di risposta, riassunti e traduzioni',
    'notice' => 'Un\'istruzione approvata sostituisce tono e lunghezza dell\'istruzione integrata. Le regole fisse su contenuto, segnaposto e protezione dei dati restano sempre valide. Si usa solo una versione approvata; non la approva mai chi l\'ha scritta o modificata.',
    'empty' => 'Ancora nessuna istruzione: ovunque vale l\'istruzione integrata.',
    'version_label' => ':purpose · versione :version',
    'version_no' => 'Versione :version',
    'approved_by' => 'approvata il :date da :name',
    'written_by' => 'modificata per ultimo da :name',
    'none_approved' => 'nessuna: istruzione integrata',
    'default' => 'Predefinita',
    'choose' => 'Scegliere l\'istruzione',
    'used' => 'Istruzione: :label',
    'builtin' => 'Istruzione integrata',
    'field' => [
        'capability' => 'Funzione',
        'purpose' => 'Scopo',
        'body' => 'Istruzione',
        'in_use' => 'In uso',
        'draft' => 'Bozza',
        'author' => 'Redatta da',
        'editor' => 'Modificata per ultimo da',
        'approved' => 'Approvata',
        'withdrawn' => 'Ritirata',
    ],
    'help' => [
        'purpose' => 'A cosa serve l\'istruzione, ad es. «Breve, scadenze prima». Compare nella scelta e sul risultato.',
        'body' => 'Tono, lunghezza e struttura del risultato. Non indichi nomi di clienti né credenziali; il testo viene inviato al servizio IA.',
        'four_eyes' => 'Viene salvata una bozza. Un\'altra persona con il permesso «Approvare istruzioni IA» la approva; fino ad allora resta in uso la versione precedente.',
    ],
    'action' => [
        'new' => 'Nuova istruzione',
        'edit_draft' => 'Modificare la bozza',
        'new_version' => 'Nuova versione',
        'save_draft' => 'Salvare come bozza',
        'versions' => 'Versioni',
        'approve' => 'Approvare',
        'discard' => 'Scartare la bozza',
        'withdraw' => 'Ritirare',
        'make_default' => 'Usare come predefinita',
    ],
    'confirm' => [
        'approve' => 'Approvare questa versione? Sostituisce subito la versione approvata finora.',
        'discard' => 'Scartare questa bozza?',
        'withdraw' => 'Ritirare la versione approvata? Poi vale l\'istruzione predefinita o quella integrata.',
    ],
    'flash' => [
        'saved' => 'Istruzione creata. La bozza attende l\'approvazione.',
        'draft_saved' => 'Bozza salvata. Attende l\'approvazione.',
        'approved' => 'Versione approvata.',
        'discarded' => 'Bozza scartata.',
        'withdrawn' => 'Istruzione ritirata.',
        'default_set' => 'L\'istruzione è ora quella predefinita per questa funzione.',
    ],
    'error' => [
        'not_draft' => 'Solo una bozza può essere approvata o scartata.',
        'own_version' => 'Una versione che Lei ha scritto o modificato deve essere approvata da un\'altra persona.',
        'not_approved' => 'Questa istruzione non è approvata.',
    ],
    'summary' => [
        'title' => 'Riassunto',
        'hint' => 'Riassume la versione attuale con l\'IA; il riassunto precedente viene sostituito.',
        'create' => 'Creare il riassunto',
        'regenerate' => 'Ricreare',
        'empty' => 'Ancora nessun riassunto.',
        'meta' => 'Creato il :date da :name',
        'stale' => [
            'version' => 'Dopo il riassunto esiste una nuova versione del documento.',
            'instruction' => 'L\'istruzione è cambiata dopo il riassunto.',
        ],
        'error' => [
            'failed' => 'Non è stato possibile creare il riassunto.',
        ],
        'flash' => [
            'created' => 'Riassunto creato.',
        ],
    ],
    'since_visit' => [
        'action' => 'Riassunto',
        'hint' => 'Riassume le novità con l\'IA; non viene salvato nulla.',
        'busy' => 'Creazione del riassunto …',
        'error' => [
            'empty' => 'Dal punto di riferimento non c\'è nulla di nuovo da riassumere.',
        ],
    ],
];
