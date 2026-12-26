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
    'title' => 'Frage an eine Person',
    'subject_untitled' => 'Vorgang ohne Titel',
    'item_title' => 'Frage von :name: :question',
    'panel' => [
        'title' => 'Fragen',
        'ask' => 'Frage stellen',
        'empty' => 'Zu diesem Vorgang gibt es keine Fragen, die Sie sehen können.',
        'meta' => ':asker an :addressee · :date',
        'more' => 'Weitere Antworten',
    ],
    'dialog' => [
        'ask_title' => 'Frage an eine Person stellen',
        'ask_submit' => 'Frage stellen',
        'ask_hint' => 'Die Frage sehen nur Sie, die gefragte Person und ihre Vertretung. Die Benachrichtigung nennt nur Ihren Namen.',
        'ask_legend' => 'Frage',
        'choose_person' => 'Person wählen',
        'question_hint' => 'Kurz und beantwortbar mit Ja, Nein oder einer Notiz.',
        'forward_title' => 'Frage weitergeben',
        'forward_submit' => 'Weitergeben',
        'forward_legend' => 'An wen?',
        'forward_hint' => 'Die Person muss den Vorgang öffnen können.',
    ],
    'field' => [
        'addressee' => 'Gefragte Person',
        'question' => 'Frage',
        'subject' => 'Vorgang',
        'asked_at' => 'Gestellt am',
        'asker' => 'Gefragt von',
        'snoozed_until' => 'Zurückgestellt bis',
        'note' => 'Notiz',
        'forward_to' => 'Neue Person',
    ],
    'show' => [
        'subtitle' => 'Von :asker an :addressee',
        'answer_title' => 'Antworten',
        'history' => 'Verlauf',
    ],
    'action' => [
        'forward' => 'Weitergeben',
        'withdraw' => 'Zurückziehen',
        'withdraw_confirm' => 'Frage zurückziehen? Sie verschwindet aus dem Arbeitsvorrat der gefragten Person.',
        'snooze' => 'Später',
        'answer_note' => 'Mit Notiz antworten',
    ],
    'flash' => [
        'asked' => 'Die Frage ist bei :name.',
        'answered' => 'Antwort gespeichert.',
        'forwarded' => 'Die Frage ist jetzt bei :name.',
        'snoozed' => 'Die Frage ist bis morgen zurückgestellt.',
        'withdrawn' => 'Frage zurückgezogen.',
    ],
    'error' => [
        'note_required' => 'Bitte schreiben Sie eine Notiz.',
        'not_open' => 'Die Frage ist nicht mehr offen.',
        'subject_missing' => 'Den Vorgang zu dieser Frage gibt es nicht mehr.',
        'same_person' => 'Die Frage liegt schon bei dieser Person.',
        'self' => 'Sie können sich nicht selbst fragen.',
        'not_member' => 'Diese Person gehört nicht (mehr) zur Organisation.',
        'cannot_see' => ':name kann diesen Vorgang nicht öffnen.',
    ],
    // Phase 209: offene Fragen beim Austritt (MVP-2106).
    'offboarding' => [
        'label' => '{1} Eine offene Frage an die Person|[2,*] :count offene Fragen an die Person',
    ],
    'since' => [
        'asked' => ':asker fragt :addressee',
        'answered' => ':name antwortet: :answer',
    ],
    'notification' => [
        'asked_title' => 'Frage von :name',
        'asked_message' => 'Sie haben eine neue Frage zu einem Vorgang.',
        'answered_title' => 'Antwort von :name',
        'answered_message' => 'Ihre Frage zu einem Vorgang ist beantwortet.',
    ],
];
