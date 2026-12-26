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
    'title' => 'Question à une personne',
    'subject_untitled' => 'Dossier sans titre',
    'item_title' => 'Question de :name : :question',
    'panel' => [
        'title' => 'Questions',
        'ask' => 'Poser une question',
        'empty' => 'Aucune question visible pour vous sur ce dossier.',
        'meta' => ':asker à :addressee · :date',
        'more' => 'Autres réponses',
    ],
    'dialog' => [
        'ask_title' => 'Poser une question à une personne',
        'ask_submit' => 'Poser la question',
        'ask_hint' => 'Seuls vous, la personne interrogée et son remplaçant voient la question. La notification ne montre que votre nom.',
        'ask_legend' => 'Question',
        'choose_person' => 'Choisir une personne',
        'question_hint' => 'Courte, avec une réponse par oui, non ou une note.',
        'forward_title' => 'Transmettre la question',
        'forward_submit' => 'Transmettre',
        'forward_legend' => 'À qui ?',
        'forward_hint' => 'La personne doit pouvoir ouvrir le dossier.',
    ],
    'field' => [
        'addressee' => 'Personne interrogée',
        'question' => 'Question',
        'subject' => 'Dossier',
        'asked_at' => 'Posée le',
        'asker' => 'Posée par',
        'snoozed_until' => 'Reportée jusqu’au',
        'note' => 'Note',
        'forward_to' => 'Nouvelle personne',
    ],
    'show' => [
        'subtitle' => 'De :asker à :addressee',
        'answer_title' => 'Répondre',
        'history' => 'Historique',
    ],
    'action' => [
        'forward' => 'Transmettre',
        'withdraw' => 'Retirer',
        'withdraw_confirm' => 'Retirer la question ? Elle disparaît de la file de travail de la personne interrogée.',
        'snooze' => 'Plus tard',
        'answer_note' => 'Répondre par une note',
    ],
    'flash' => [
        'asked' => 'La question est chez :name.',
        'answered' => 'Réponse enregistrée.',
        'forwarded' => 'La question est maintenant chez :name.',
        'snoozed' => 'La question est reportée à demain.',
        'withdrawn' => 'Question retirée.',
    ],
    'error' => [
        'note_required' => 'Veuillez écrire une note.',
        'not_open' => 'La question n’est plus ouverte.',
        'subject_missing' => 'Le dossier de cette question n’existe plus.',
        'same_person' => 'La question est déjà chez cette personne.',
        'self' => 'Vous ne pouvez pas vous interroger vous-même.',
        'not_member' => 'Cette personne ne fait pas (ou plus) partie de l’organisation.',
        'cannot_see' => ':name ne peut pas ouvrir ce dossier.',
    ],
    // Phase 209: offene Fragen beim Austritt (MVP-2106).
    'offboarding' => [
        'label' => '{1} Une question ouverte adressée à la personne|[2,*] :count questions ouvertes adressées à la personne',
    ],
    'since' => [
        'asked' => ':asker interroge :addressee',
        'answered' => ':name répond : :answer',
    ],
    'notification' => [
        'asked_title' => 'Question de :name',
        'asked_message' => 'Vous avez une nouvelle question sur un dossier.',
        'answered_title' => 'Réponse de :name',
        'answered_message' => 'Votre question sur un dossier a reçu une réponse.',
    ],
];
