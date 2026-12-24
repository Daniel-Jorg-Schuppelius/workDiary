<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : work_questions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Fragen an eine Person am Vorgang (Feature 179, MVP-2057).
return [
    'title' => 'Domanda a una persona',
    'subject_untitled' => 'Pratica senza titolo',
    'item_title' => 'Domanda di :name: :question',
    'panel' => [
        'title' => 'Domande',
        'ask' => 'Fare una domanda',
        'empty' => 'Non ci sono domande su questa pratica che Lei possa vedere.',
        'meta' => ':asker a :addressee · :date',
        'more' => 'Altre risposte',
    ],
    'dialog' => [
        'ask_title' => 'Fare una domanda a una persona',
        'ask_submit' => 'Chiedere',
        'ask_hint' => 'La domanda è visibile solo a Lei, alla persona interpellata e al suo sostituto. La notifica mostra solo il Suo nome.',
        'ask_legend' => 'Domanda',
        'choose_person' => 'Scegliere una persona',
        'question_hint' => 'Breve e con risposta sì, no o una nota.',
        'forward_title' => 'Inoltrare la domanda',
        'forward_submit' => 'Inoltrare',
        'forward_legend' => 'A chi?',
        'forward_hint' => 'La persona deve poter aprire la pratica.',
    ],
    'field' => [
        'addressee' => 'Persona interpellata',
        'question' => 'Domanda',
        'subject' => 'Pratica',
        'asked_at' => 'Posta il',
        'asker' => 'Posta da',
        'snoozed_until' => 'Rinviata fino a',
        'note' => 'Nota',
        'forward_to' => 'Nuova persona',
    ],
    'show' => [
        'subtitle' => 'Da :asker a :addressee',
        'answer_title' => 'Rispondere',
        'history' => 'Cronologia',
    ],
    'action' => [
        'forward' => 'Inoltrare',
        'withdraw' => 'Ritirare',
        'withdraw_confirm' => 'Ritirare la domanda? Scompare dalla coda di lavoro della persona interpellata.',
        'snooze' => 'Più tardi',
        'answer_note' => 'Rispondere con una nota',
    ],
    'flash' => [
        'asked' => 'La domanda è presso :name.',
        'answered' => 'Risposta salvata.',
        'forwarded' => 'La domanda è ora presso :name.',
        'snoozed' => 'La domanda è rinviata a domani.',
        'withdrawn' => 'Domanda ritirata.',
    ],
    'error' => [
        'note_required' => 'Scriva una nota, per favore.',
        'not_open' => 'La domanda non è più aperta.',
        'subject_missing' => 'La pratica di questa domanda non esiste più.',
        'same_person' => 'La domanda è già presso questa persona.',
        'self' => 'Non può interpellare se stesso.',
        'not_member' => 'Questa persona non fa (più) parte dell’organizzazione.',
        'cannot_see' => ':name non può aprire questa pratica.',
    ],
    // Phase 209: offene Fragen beim Austritt (MVP-2106).
    'offboarding' => [
        'label' => '{1} Una domanda aperta rivolta alla persona|[2,*] :count domande aperte rivolte alla persona',
    ],
    'since' => [
        'asked' => ':asker chiede a :addressee',
        'answered' => ':name risponde: :answer',
    ],
    'notification' => [
        'asked_title' => 'Domanda di :name',
        'asked_message' => 'Ha una nuova domanda su una pratica.',
        'answered_title' => 'Risposta di :name',
        'answered_message' => 'La Sua domanda su una pratica ha ricevuto risposta.',
    ],
];
