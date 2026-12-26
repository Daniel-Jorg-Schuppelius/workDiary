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
    'title' => 'Espace de travail',
    'back' => 'Retour à l’e-mail',

    'area' => [
        'mail' => 'E-mail',
        'today' => 'Aujourd’hui',
        'calendar' => 'Calendrier',
        'contacts' => 'Contacts',
        'tasks' => 'File de travail',
        'notes' => 'Notes',
    ],

    'action' => [
        'open' => 'Rendez-vous, tâche, note …',
    ],

    'dialog' => [
        'title' => 'Poursuivre avec cet e-mail',
        'intro' => 'Créez un rendez-vous, une tâche, une note ou un contact dans les espaces existants. Vous restez sur cet e-mail. Seul ce que vous choisissez expressément est repris de l’e-mail ; ce que vous saisissez est visible par les personnes qui voient cet espace.',
        'empty' => 'Il vous manque des droits ou des modules pour les rendez-vous, tâches, notes et contacts.',
        'open' => 'Ouvrir :area',
        'close' => 'Fermer',
    ],

    'section' => [
        'event' => [
            'title' => 'Rendez-vous',
            'hint' => 'Les rendez-vous sont des événements de l’organisation : les responsables et les participants les voient, et la liste des événements les montre à tous. Les rendez-vous privés ne sont pas encore disponibles.',
        ],
        'task' => [
            'title' => 'Tâche',
            'hint' => 'La tâche appartient à un projet : qui voit le projet voit la tâche, mais pas l’e-mail. Elle apparaît avec son échéance dans la liste de travail de la personne responsable.',
        ],
        'note' => [
            'title' => 'Note',
            'hint' => 'Le rappel est une note privée : vous seul la voyez, pas même l’administration, et la liste de travail vous le rappelle. Créez une note pour d’autres en interne ou auprès d’un client.',
        ],
        'contact' => [
            'title' => 'Contact',
            'hint' => 'Les contacts sont des contacts professionnels de l’organisation. Un carnet d’adresses personnel n’est pas encore disponible.',
        ],
    ],

    'create' => [
        'appointment' => 'Créer un rendez-vous',
        'address_book_contact' => 'Enregistrer l’expéditeur dans le carnet d’adresses',
        'event' => 'Créer un événement',
        'mail_task' => 'Créer une tâche pour cet e-mail',
        'mail_note' => 'Créer un rappel privé',
        'note' => 'Créer une note',
        'external_contact' => 'Créer un contact externe',
        'customer' => 'Créer un client',
    ],
];
