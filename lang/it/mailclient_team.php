<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_team.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'someone' => 'Qualcuno',
    'nobody' => 'Nessuno',

    'members' => [
        'title' => 'Membri',
        'back' => 'Torna alle caselle di posta',
        'hint' => 'I diritti valgono solo per questa casella di posta. Modificare e inviare richiedono la lettura; gestire consente di amministrare membri e connessione. Un diritto revocato ha effetto immediato, anche sulle bozze aperte.',
        'column' => [
            'person' => 'Persona',
            'actions' => 'Azioni',
        ],
        'granted' => 'concesso',
        'not_granted' => 'non concesso',
        'badge' => [
            'you' => 'Lei',
            'deactivated' => 'Disattivato',
            'without_module' => 'Senza client di posta',
            'without_module_hint' => 'Questa persona non ha il diritto di usare il client di posta. Vedrà la casella non appena il suo ruolo lo concederà.',
            'grant_holder' => 'Detiene l’accesso',
            'grant_holder_hint' => 'workDiary scarica questa casella tramite l’accesso di questa persona. Se viene rimossa, qualcuno deve riconnettere la casella.',
            'delegate_until' => 'Delega fino al :date',
            'delegate_expired' => 'Delega scaduta',
        ],
        'action' => [
            'add' => 'Aggiungi membro',
            'open' => 'Membri',
            'edit' => 'Modifica i diritti di :name',
            'remove' => 'Rimuovi :name',
            'remove_short' => 'Rimuovi',
        ],
        'confirm' => [
            'remove' => 'Rimuovere :name da questa casella di posta? Lettura, invio e bozze aperte terminano subito; le assegnazioni vengono liberate.',
            'remove_grant_holder' => 'Rimuovere :name da questa casella di posta? La casella è connessa tramite questa persona: lo scaricamento si ferma finché qualcuno non la riconnette. Le assegnazioni vengono liberate.',
        ],
    ],

    'dialog' => [
        'title_add' => 'Aggiungi membro',
        'title_edit' => 'Modifica diritti',
        'add' => 'Aggiungi',
        'save' => 'Salva',
        'no_candidates' => 'Tutte le persone attive della Sua organizzazione sono già membri.',
        'group_person' => 'Persona',
        'group_rights' => 'Diritti',
        'rights_hint' => 'Almeno un diritto. Modificare e inviare solo insieme alla lettura.',
    ],

    'field' => [
        'user' => 'Persona',
        'assignee' => 'Responsabile',
    ],

    'list' => [
        'column' => 'Responsabile',
    ],

    'panel' => [
        'title' => 'Gestione in team',
        'assignee' => 'Responsabile',
        'assigned_by' => 'assegnato da :name il :at',
        'status' => 'Stato',
        'done_by' => 'evaso da :name il :at',
        'last_reply' => 'Ultima risposta',
        'last_reply_value' => ':name il :at',
        'action' => [
            'take' => 'Prendi in carico',
            'assign' => 'Assegna',
            'done' => 'Evaso',
            'reopen' => 'Riapri',
        ],
    ],

    'assign' => [
        'title' => 'Assegna e-mail',
        'group' => 'Responsabilità',
        'hint' => 'Sono disponibili i membri con diritto di lettura. «Nessuno» libera l’assegnazione.',
        'submit' => 'Assegna',
    ],

    'flash' => [
        'added' => ':name è stato aggiunto.',
        'updated' => 'I diritti di :name sono stati modificati.',
        'removed' => ':name è stato rimosso.',
        'assigned' => 'L’e-mail è ora assegnata a :name.',
        'unassigned' => 'L’assegnazione è stata liberata.',
        'status_done' => 'L’e-mail è contrassegnata come evasa.',
        'status_open' => 'L’e-mail è di nuovo aperta.',
        'message_gone' => 'L’e-mail non si trova più nella casella di posta. È stata spostata o eliminata.',
    ],

    'error' => [
        'user' => 'Selezioni una persona attiva della Sua organizzazione.',
        'already_member' => ':name è già membro.',
        'personal' => 'Una casella di posta personale ha solo il suo titolare.',
        'no_rights' => 'Selezioni almeno un diritto.',
        'read_required' => 'Modificare e inviare richiedono il diritto di lettura.',
        'last_manager' => 'La casella di posta deve avere almeno una persona che la gestisce.',
        'delegate_manage' => 'Una delega non gestisce mai. Terminate la delega e aggiungete la persona senza scadenza.',
        'manage_forbidden' => 'Solo chi gestisce la casella di posta può amministrarne i membri.',
        'edit_forbidden' => 'Non dispone del diritto di modificare questa e-mail.',
        'assignee' => 'Un’e-mail può essere assegnata solo a membri con diritto di lettura.',
        'stale_assignee' => 'Nel frattempo il responsabile è :name. Verifichi l’assegnazione e riprovi.',
        'invalid_transition' => 'Questo cambio di stato non è possibile.',
    ],

    'conflict' => [
        'replied' => [
            'label' => 'Risposta dal team',
            'text' => ':name ha già risposto il :at.',
        ],
        'replied_elsewhere' => [
            'label' => 'Risposta da un altro programma',
            'text' => '{1} Il :at è stata inviata una risposta dalla casella di posta, ad esempio da un altro programma di posta.|[2,*] Dalla casella di posta sono state inviate :count risposte, l’ultima il :at.',
        ],
        'new_message' => [
            'label' => 'Nuovo messaggio nella conversazione',
            'text' => '{1} Il :at è arrivato un nuovo messaggio nella conversazione.|[2,*] Nella conversazione sono arrivati :count nuovi messaggi, l’ultimo il :at.',
        ],
        'reassigned' => [
            'label' => 'Nuova assegnazione',
            'text' => 'Il :at l’e-mail è stata assegnata a :name.',
        ],
        'completed' => [
            'label' => 'Evaso',
            'text' => ':name ha contrassegnato l’e-mail come evasa il :at.',
        ],
    ],

    'send_notice' => [
        'title' => 'Da quando ha aperto l’e-mail è cambiato qualcosa:',
        'confirm' => 'Ho preso visione delle modifiche e desidero inviare comunque.',
    ],

    'notification' => [
        'assigned_title' => 'E-mail assegnata',
        'assigned' => 'Le è stata assegnata un’e-mail nella casella di posta :account (da :name).',
    ],

    'work_queue' => [
        'label' => 'E-mail assegnate a me',
        'item' => 'E-mail assegnata in :account',
        'assigned_by' => 'assegnata da :name',
    ],
];
