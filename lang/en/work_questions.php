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
    'title' => 'Question for a person',
    'subject_untitled' => 'Untitled item',
    'item_title' => 'Question from :name: :question',
    'panel' => [
        'title' => 'Questions',
        'ask' => 'Ask a question',
        'empty' => 'There are no questions on this item that you can see.',
        'meta' => ':asker to :addressee · :date',
        'more' => 'More answers',
    ],
    'dialog' => [
        'ask_title' => 'Ask a person a question',
        'ask_submit' => 'Ask',
        'ask_hint' => 'Only you, the person asked and their deputy can see the question. The notification only shows your name.',
        'ask_legend' => 'Question',
        'choose_person' => 'Choose a person',
        'question_hint' => 'Short and answerable with yes, no or a note.',
        'forward_title' => 'Pass on the question',
        'forward_submit' => 'Pass on',
        'forward_legend' => 'To whom?',
        'forward_hint' => 'The person must be able to open the item.',
    ],
    'field' => [
        'addressee' => 'Person asked',
        'question' => 'Question',
        'subject' => 'Item',
        'asked_at' => 'Asked on',
        'asker' => 'Asked by',
        'snoozed_until' => 'Postponed until',
        'note' => 'Note',
        'forward_to' => 'New person',
    ],
    'show' => [
        'subtitle' => 'From :asker to :addressee',
        'answer_title' => 'Answer',
        'history' => 'History',
    ],
    'action' => [
        'forward' => 'Pass on',
        'withdraw' => 'Withdraw',
        'withdraw_confirm' => 'Withdraw the question? It disappears from the work queue of the person asked.',
        'snooze' => 'Later',
        'answer_note' => 'Answer with a note',
    ],
    'flash' => [
        'asked' => 'The question is with :name.',
        'answered' => 'Answer saved.',
        'forwarded' => 'The question is now with :name.',
        'snoozed' => 'The question is postponed until tomorrow.',
        'withdrawn' => 'Question withdrawn.',
    ],
    'error' => [
        'note_required' => 'Please write a note.',
        'not_open' => 'The question is no longer open.',
        'subject_missing' => 'The item of this question no longer exists.',
        'same_person' => 'The question is already with this person.',
        'self' => 'You cannot ask yourself.',
        'not_member' => 'This person is not (or no longer) part of the organisation.',
        'cannot_see' => ':name cannot open this item.',
    ],
    // Phase 209: offene Fragen beim Austritt (MVP-2106).
    'offboarding' => [
        'label' => '{1} One open question to the person|[2,*] :count open questions to the person',
    ],
    'since' => [
        'asked' => ':asker asks :addressee',
        'answered' => ':name answers: :answer',
    ],
    'notification' => [
        'asked_title' => 'Question from :name',
        'asked_message' => 'You have a new question about an item.',
        'answered_title' => 'Answer from :name',
        'answered_message' => 'Your question about an item has been answered.',
    ],
];
