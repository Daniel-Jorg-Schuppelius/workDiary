<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_followup.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'dialog' => [
        'title' => [
            'task' => 'Attività per questa e-mail',
            'note' => 'Promemoria privato',
        ],
        'submit' => [
            'task' => 'Crea attività',
            'note' => 'Crea promemoria',
        ],
        'intro' => [
            'task' => 'L’attività viene creata nel progetto scelto e compare con la sua scadenza nell’elenco di lavoro della persona responsabile. Chi vede il progetto vede l’attività, ma non l’e-mail.',
            'note' => 'Il promemoria è una nota privata: la vede solo Lei, nemmeno l’amministrazione. L’elenco di lavoro glielo ricorda al momento scelto.',
        ],
        'existing' => '{1} A questa e-mail è già collegato un seguito.|[2,*] A questa e-mail sono già collegati :count seguiti.',
        'what' => 'Che cosa c’è da fare?',
        'release' => 'Riprendere dall’e-mail',
        'release_hint' => [
            'task' => 'Senza spunta l’e-mail resta nella casella. Con la spunta l’oggetto o il testo finiscono nell’attività e sono visibili a chi vede il progetto.',
            'note' => 'Senza spunta l’e-mail resta nella casella. Con la spunta l’oggetto o il testo finiscono nella Sua nota privata.',
        ],
    ],

    'field' => [
        'title' => [
            'task' => 'Titolo dell’attività',
            'note' => 'Promemoria',
        ],
        'project' => 'Progetto',
        'due_date' => 'Scadenza',
        'priority' => 'Priorità',
        'assignee' => 'Responsabile',
        'next_action_due_at' => 'Ricordamelo il',
        'note' => 'Nota personale',
        'take_subject' => 'Usare l’oggetto dell’e-mail come titolo',
        'take_text' => 'Riprendere il testo dell’e-mail',
        'flag' => 'Contrassegnare l’e-mail nella casella',
    ],

    'hint' => [
        'title' => 'Lo formuli Lei o riprenda l’oggetto qui sotto.',
        'project' => 'Solo i progetti che Lei può vedere.',
        'assignee' => 'La persona deve essere assegnata al progetto; senza assegnazioni qualsiasi persona dell’organizzazione.',
        'note' => 'Visibile solo a Lei.',
        'take_text' => [
            'task' => 'Il testo compare poi nella descrizione dell’attività.',
            'note' => 'Il testo compare poi nella Sua nota.',
        ],
        'flag' => 'Imposta il contrassegno anche presso il fornitore. Un contrassegno da solo non crea un’attività.',
    ],

    'error' => [
        'assignee' => 'La persona responsabile non è assegnata al progetto.',
        'title_required' => 'Indichi un titolo o riprenda l’oggetto.',
        'text_unavailable' => 'Il testo dell’e-mail non è disponibile: :reason',
        'text_empty' => 'L’e-mail non contiene testo.',
    ],

    'flash' => [
        'task_created' => 'L’attività è stata creata e collegata all’e-mail.',
        'note_created' => 'Il promemoria privato è stato creato e collegato all’e-mail.',
        'flag_failed' => 'Non è stato possibile contrassegnare l’e-mail presso il fornitore.',
    ],

    'panel' => [
        'title' => 'Seguito',
        'flagged_without' => 'L’e-mail è contrassegnata, ma non è ancora collegata ad alcuna attività o promemoria.',
        'due' => 'scadenza :date',
        'open_project' => 'Apri progetto',
        'open' => 'Apri',
        'complete' => 'Completato',
    ],
];
