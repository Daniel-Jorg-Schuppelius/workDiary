<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_compose.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Bozze',
    'subtitle' => 'Messaggi iniziati. Solo Lei vede le Sue bozze.',
    'back' => 'E-mail',
    'no_subject' => '(senza oggetto)',
    'no_recipients' => 'Ancora nessun destinatario',
    'prefix' => [
        'reply' => 'R: ',
        'forward' => 'I: ',
    ],
    'quote' => [
        'reply_header' => 'Il :date :sender ha scritto:',
        'forward_header' => '-------- Messaggio inoltrato --------',
        'subject' => 'Oggetto',
        'date' => 'Data',
        'from' => 'Da',
        'to' => 'A',
        'cc' => 'Cc',
    ],
    'action' => [
        'compose' => 'Nuovo messaggio',
        'drafts' => 'Bozze',
        'all_drafts' => 'Tutte le bozze',
        'reply' => 'Rispondi',
        'reply_all' => 'Rispondi a tutti',
        'forward' => 'Inoltra',
        'edit' => 'Modifica',
        'delete' => 'Elimina',
    ],
    'dialog' => [
        'group_options' => 'Opzioni di invio',
        'priority' => 'Priorità',
        'scheduled_at' => 'Invia più tardi',
        'scheduled_hint' => 'Lasci vuoto per inviare subito. Fino alla consegna può annullare l’invio nella posta in uscita.',
        'read_receipt' => 'Richiedi conferma di lettura',
        'read_receipt_hint' => 'È il destinatario a decidere se inviare una conferma; non tutti i programmi la supportano.',
        'template' => 'Modello',
        'template_none' => 'Scelga un modello …',
        'template_apply' => 'Inserisci',
        'template_manage' => 'Gestisci modelli',
        'title_new' => 'Nuovo messaggio',
        'title_reply' => 'Rispondi',
        'title_reply_all' => 'Rispondi a tutti',
        'title_forward' => 'Inoltra',
        'title_edit' => 'Modifica bozza',
        'group_recipients' => 'Mittente e destinatari',
        'group_message' => 'Messaggio',
        'group_attachments' => 'Allegati',
        'account' => 'Casella di posta',
        'from' => 'Da',
        'to' => 'A',
        'cc' => 'Cc',
        'bcc' => 'Ccn',
        'subject' => 'Oggetto',
        'body' => 'Testo',
        'addresses_hint' => 'Separi più indirizzi con una virgola.',
        'bcc_hint' => 'I destinatari in Ccn non vedono gli altri destinatari e non vengono mai ripresi nelle risposte.',
        'attachments_add' => 'Allega file',
        'attachments_hint' => 'Fino a :max per file, :total in totale.',
        'source_attachments' => 'Includi gli allegati del messaggio',
        'from_source' => 'dal messaggio',
        'remove_attachment' => 'Rimuovi :name',
        'appendix' => 'Aggiunto sotto il Suo testo all’invio',
        'appendix_hint' => 'Firma, piè di pagina dell’organizzazione e citazione vengono aggiunti all’invio.',
        'private_hint' => 'Solo Lei vede questa bozza, anche in una casella di posta condivisa.',
        'save' => 'Salva bozza',
        'delete' => 'Elimina bozza',
    ],
    'status' => [
        'template_applied' => 'Modello inserito.',
        'idle' => 'Salvata automaticamente durante la scrittura.',
        'saving' => 'Salvataggio …',
        'saved' => 'Salvata alle :time.',
        'failed' => 'Salvataggio non riuscito. I Suoi dati restano nella finestra; l’ultima versione salvata viene mantenuta.',
        'invalid' => 'Non salvata: :error',
    ],
    'conflict' => [
        'message' => 'Questa bozza è stata salvata altrove nel frattempo, ad esempio in una seconda scheda. Le Sue modifiche qui non sono state salvate.',
        'reload' => 'Carica la versione più recente',
    ],
    'error' => [
        'address_invalid' => '«:address» non è un indirizzo e-mail valido.',
        'header_injection' => 'Interruzioni di riga e caratteri di controllo non sono consentiti qui.',
        'too_many_recipients' => 'Un messaggio può avere al massimo :max destinatari.',
        'attachment_too_large' => 'Un allegato può essere al massimo di :size.',
        'attachments_total' => 'Tutti gli allegati insieme possono essere al massimo di :size.',
        'too_many_attachments' => 'Un messaggio può avere al massimo :max allegati.',
        'account_invalid' => 'Non può scrivere messaggi in questa casella di posta.',
    ],
    'confirm' => [
        'delete' => 'Eliminare questa bozza con tutti gli allegati caricati?',
    ],
    'flash' => [
        'saved' => 'Bozza salvata.',
        'deleted' => 'Bozza eliminata.',
        'attachment_removed' => 'Allegato rimosso.',
    ],
    'open' => [
        'title' => 'Bozze aperte',
        'saved' => 'salvata :time',
    ],
    'column' => [
        'subject' => 'Oggetto',
        'recipients' => 'A',
        'account' => 'Casella di posta',
        'mode' => 'Tipo',
        'saved' => 'Salvata',
        'attachments' => 'Allegati',
    ],
    'empty' => [
        'title' => 'Nessuna bozza',
        'message' => 'I messaggi iniziati compaiono qui non appena vengono salvati.',
    ],
];
