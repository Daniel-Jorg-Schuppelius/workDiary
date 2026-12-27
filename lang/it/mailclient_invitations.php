<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_invitations.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'untitled' => 'Riunione',

    'response' => [
        'accepted' => 'Accettato',
        'tentative' => 'Accettato provvisoriamente',
        'declined' => 'Rifiutato',
    ],

    'state' => [
        'new' => 'Non ha ancora risposto a questo invito.',
        'current' => 'Ha risposto a questo invito. Può modificare la Sua risposta.',
        'update' => 'L\'organizzatore ha modificato la riunione. Con la Sua risposta riporta la nuova versione nel Suo calendario.',
        'stale' => 'Questo invito è superato: il Suo calendario contiene già una versione più recente. Non modifica nulla.',
        'cancel' => 'L\'organizzatore ha annullato la riunione.',
        'cancelled' => 'L\'annullamento è stato applicato, oppure la riunione non è nel Suo calendario.',
        'cancel_unknown' => 'Annullamento di una riunione a cui non ha risposto qui. Nel Suo calendario non cambia nulla.',
        'cancel_stale' => 'Questo annullamento è precedente alla versione nel Suo calendario. Non modifica nulla.',
        'unverified' => 'Il mittente non è l\'organizzatore del cui invito ha risposto. Questa e-mail non modifica il Suo appuntamento.',
        'reply' => 'Risposta a un invito.',
        'unsupported' => 'L\'e-mail contiene dati di calendario a cui non è possibile rispondere qui.',
    ],

    'partstat' => [
        'needs_action' => 'in sospeso',
        'accepted' => 'accettato',
        'tentative' => 'provvisorio',
        'declined' => 'rifiutato',
        'delegated' => 'delegato',
    ],

    'panel' => [
        'title' => 'Invito',
        'method' => [
            'request' => 'Invito',
            'cancel' => 'Annullamento',
            'reply' => 'Risposta',
            'other' => 'Dati di calendario',
        ],
        'when' => 'Orario',
        'all_day' => 'tutto il giorno',
        'series' => 'Serie',
        'instance' => 'Singolo appuntamento della serie del :date',
        'unreadable_rule' => 'Il calendario non può rappresentare la ricorrenza di questo invito e riprende solo il primo appuntamento.',
        'additional_dates' => 'L’invito indica anche queste date. Il calendario non le riprende, La preghiamo di inserirle manualmente:',
        'organizer' => 'Organizzatore',
        'sender_mismatch' => 'Il mittente :sender non è l\'organizzatore indicato. L\'indicazione non è verificata.',
        'location' => 'Luogo',
        'online' => 'Riunione online',
        'join' => 'Partecipa',
        'provider' => [
            'teams' => 'Microsoft Teams',
            'zoom' => 'Zoom',
            'google_meet' => 'Google Meet',
            'webex' => 'Webex',
            'jitsi' => 'Jitsi',
            'goto' => 'GoTo Meeting',
        ],
        'required' => 'Partecipanti',
        'optional' => 'Facoltativi',
        'more' => 'e altri :count',
        'rooms' => 'Sale',
        'room_busy' => '{1} occupata da un altro appuntamento|[2,*] occupata da :count altri appuntamenti',
        'room_free' => 'libera',
        'room_external' => 'non gestita in workDiary',
        'own_conflicts' => 'Si sovrappone ai Suoi appuntamenti',
        'answered' => 'La Sua risposta: :response',
        'open_event' => 'Apri nel calendario',
        'availability' => 'Disponibilità degli invitati della Sua organizzazione',
        'reply_from' => 'Risposta di :name',
        'block' => [
            'led_elsewhere' => 'Il Suo calendario è gestito in un altro sistema. La risposta viene inviata; l\'appuntamento lo registra il sistema di riferimento.',
            'no_permission' => 'Non è autorizzato a creare appuntamenti propri. La risposta viene inviata; il Suo calendario resta invariato.',
        ],
    ],

    'action' => [
        'accepted' => 'Accetta',
        'tentative' => 'Provvisorio',
        'declined' => 'Rifiuta',
        'cancel' => 'Applica annullamento',
    ],

    'confirm' => [
        'cancel' => 'Contrassegnare l\'appuntamento nel Suo calendario come annullato?',
    ],

    'dialog' => [
        'title' => [
            'accepted' => 'Accetta invito',
            'tentative' => 'Accetta provvisoriamente',
            'declined' => 'Rifiuta invito',
        ],
        'submit' => [
            'accepted' => 'Accetta',
            'tentative' => 'Accetta provvisoriamente',
            'declined' => 'Rifiuta',
        ],
        'effect' => [
            'create' => 'La riunione viene inserita nel Suo calendario come appuntamento privato.',
            'update' => 'Il Suo appuntamento viene aggiornato alla nuova versione dell\'organizzatore.',
            'answer' => 'Il Suo appuntamento resta; cambia solo la Sua risposta.',
            'remove' => 'L\'appuntamento viene rimosso dal Suo calendario.',
            'none' => 'Nel Suo calendario non cambia nulla.',
            'instance' => 'Riguarda solo questo singolo appuntamento della serie.',
        ],
        'reply' => 'Risposta all\'organizzatore',
        'reply_hint' => 'La risposta va a :address e riporta la Sua accettazione o il Suo rifiuto come risposta di calendario.',
        'no_accounts' => 'Non è autorizzato a inviare da alcuna casella di posta. Non viene inviata alcuna risposta.',
        'own_conflicts' => 'Nel Suo calendario ci sono già appuntamenti alla stessa ora.',
    ],

    'field' => [
        'send_reply' => 'Invia risposta',
        'reply_account' => 'Invia da',
    ],

    'hint' => [
        'reply_account' => 'Solo caselle di posta da cui può inviare e creare bozze.',
        'send_reply' => 'Senza risposta l\'organizzatore non viene a sapere della Sua decisione.',
    ],

    'error' => [
        'reply_account' => 'Non può rispondere da questa casella di posta.',
    ],

    'flash' => [
        'accepted' => 'L\'invito è stato accettato.',
        'tentative' => 'L\'invito è stato accettato provvisoriamente.',
        'declined' => 'L\'invito è stato rifiutato.',
        'cancelled' => 'L\'annullamento è stato riportato nel Suo calendario.',
        'not_applicable' => 'Non applicato: :reason',
    ],

    'notice' => [
        'series_head' => 'Il primo appuntamento di una serie rappresenta l\'intera serie. Resta invariato; La preghiamo di verificarlo nel calendario.',
    ],

    'reply' => [
        'subject' => [
            'accepted' => 'Accettato: :title',
            'tentative' => 'Accettato provvisoriamente: :title',
            'declined' => 'Rifiutato: :title',
        ],
        'body' => [
            'accepted' => ':name ha accettato l\'invito «:title».',
            'tentative' => ':name ha accettato provvisoriamente l\'invito «:title».',
            'declined' => ':name ha rifiutato l\'invito «:title».',
        ],
        'sent' => 'La risposta all\'organizzatore è stata inviata.',
        'queued' => 'La risposta all\'organizzatore è in fase di invio; lo stato è visibile nella posta in uscita.',
        'failed' => 'La risposta all\'organizzatore non è stata inviata: :reason La bozza si trova in Bozze.',
    ],
];
