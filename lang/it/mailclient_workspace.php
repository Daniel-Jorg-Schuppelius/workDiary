<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_workspace.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Postazione di lavoro',
    'back' => 'Torna all’e-mail',

    'area' => [
        'mail' => 'E-mail',
        'today' => 'Oggi',
        'calendar' => 'Calendario',
        'contacts' => 'Contatti',
        'tasks' => 'Coda di lavoro',
        'notes' => 'Note',
    ],

    'action' => [
        'open' => 'Appuntamento, attività, nota …',
    ],

    'dialog' => [
        'title' => 'Continuare a lavorare con questa e-mail',
        'intro' => 'Crei un appuntamento, un’attività, una nota o un contatto nelle aree esistenti. Lei resta su questa e-mail. Dall’e-mail viene ripreso solo ciò che Lei sceglie espressamente; ciò che inserisce è visibile alle persone che vedono quell’area.',
        'empty' => 'Le mancano diritti o moduli per appuntamenti, attività, note e contatti.',
        'open' => 'Apri :area',
        'close' => 'Chiudi',
    ],

    'section' => [
        'event' => [
            'title' => 'Appuntamento',
            'hint' => 'Gli appuntamenti sono eventi dell’organizzazione: responsabili e partecipanti li vedono, e l’elenco degli eventi li mostra a tutti. Gli appuntamenti privati non sono ancora disponibili.',
        ],
        'task' => [
            'title' => 'Attività',
            'hint' => 'L’attività appartiene a un progetto: chi vede il progetto vede l’attività, ma non l’e-mail. Compare con la sua scadenza nell’elenco di lavoro della persona responsabile.',
        ],
        'note' => [
            'title' => 'Nota',
            'hint' => 'Il promemoria è una nota privata: la vede solo Lei, nemmeno l’amministrazione, e l’elenco di lavoro glielo ricorda. Una nota per altri la crea internamente o presso un cliente.',
        ],
        'contact' => [
            'title' => 'Contatto',
            'hint' => 'I contatti sono contatti commerciali dell’organizzazione. Una rubrica personale non è ancora disponibile.',
        ],
    ],

    'create' => [
        'appointment' => 'Creare un appuntamento',
        'address_book_contact' => 'Salvare il mittente nella rubrica',
        'event' => 'Crea evento',
        'mail_task' => 'Crea attività per questa e-mail',
        'mail_note' => 'Crea promemoria privato',
        'note' => 'Crea nota',
        'external_contact' => 'Crea contatto esterno',
        'customer' => 'Crea cliente',
    ],
];
