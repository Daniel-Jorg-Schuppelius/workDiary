<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_templates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Modelli di e-mail',
    'subtitle' => 'Testi ricorrenti con allegati per i nuovi messaggi. Solo Lei vede i Suoi modelli personali.',
    'back' => 'Bozze',
    'inactive' => 'Inattivo',
    'column' => [
        'name' => 'Nome',
        'kind' => 'Tipo',
        'attachments' => 'Allegati',
        'actions' => 'Azioni',
    ],
    'kind' => [
        'personal' => 'Personale',
        'shared' => 'Condiviso',
    ],
    'action' => [
        'create' => 'Nuovo modello',
        'edit' => 'Modifica :name',
        'delete' => 'Elimina :name',
        'delete_short' => 'Elimina',
        'remove_attachment_short' => 'Rimuovi',
    ],
    'confirm' => [
        'delete' => 'Eliminare il modello «:name» con i suoi allegati? I messaggi già scritti restano invariati.',
        'remove_attachment' => 'Rimuovere l’allegato «:name» dal modello?',
    ],
    'dialog' => [
        'create_title' => 'Nuovo modello di e-mail',
        'edit_title' => 'Modifica modello di e-mail',
        'submit' => 'Salva modello',
        'group' => 'Modello',
        'group_attachments' => 'Allegati',
        'placeholder_hint' => 'I segnaposto come {{customer_name}} vengono compilati all’inserimento con i dati del primo destinatario, se è un cliente noto.',
        'shared_hint' => 'I modelli condivisi sono disponibili per tutta la Sua organizzazione.',
        'shared_fixed' => 'Questo modello è condiviso. Lo gestisce perché può amministrare i blocchi di testo.',
        'attachments_hint' => 'Al massimo :count file, fino a :max ciascuno. All’inserimento la bozza ne riceve una copia.',
        'attachments_add' => 'Aggiungi file',
        'remove_attachments' => 'Rimuovi allegati',
    ],
    'field' => [
        'name' => 'Nome',
        'body' => 'Testo',
        'is_shared' => 'Condividi con tutta l’organizzazione',
    ],
    'flash' => [
        'created' => 'Modello creato.',
        'updated' => 'Modello salvato.',
        'deleted' => 'Modello eliminato.',
        'attachment_removed' => 'Allegato rimosso.',
    ],
    'error' => [
        'attachment_missing' => 'L’allegato «:name» del modello non esiste più. Lo rimuova dal modello o lo carichi di nuovo.',
        'unknown' => 'Questo modello non esiste o non esiste più.',
        'empty' => 'Il modello deve contenere un testo.',
        'shared_forbidden' => 'I modelli condivisi li gestisce solo chi può amministrare i blocchi di testo.',
    ],
    'empty' => [
        'title' => 'Ancora nessun modello di e-mail',
        'message' => 'Crei un modello personale per scrivere più velocemente i testi ricorrenti.',
        'message_share' => 'Crei un modello personale o un modello condiviso per la Sua organizzazione.',
    ],
];
