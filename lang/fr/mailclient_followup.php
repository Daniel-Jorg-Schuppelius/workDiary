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
            'task' => 'Tâche pour cet e-mail',
            'note' => 'Rappel privé',
        ],
        'submit' => [
            'task' => 'Créer la tâche',
            'note' => 'Créer le rappel',
        ],
        'intro' => [
            'task' => 'La tâche est créée dans le projet choisi et apparaît avec son échéance dans la liste de travail de la personne responsable. Qui voit le projet voit la tâche, mais pas l’e-mail.',
            'note' => 'Le rappel est une note privée : vous seul la voyez, pas même l’administration. La liste de travail vous le rappelle au moment choisi.',
        ],
        'existing' => '{1} Un suivi est déjà lié à cet e-mail.|[2,*] :count suivis sont déjà liés à cet e-mail.',
        'what' => 'Que faut-il faire ?',
        'release' => 'Reprendre de l’e-mail',
        'release_hint' => [
            'task' => 'Sans coche, l’e-mail reste dans la boîte. Avec une coche, l’objet ou le texte est repris dans la tâche et visible par tous ceux qui voient le projet.',
            'note' => 'Sans coche, l’e-mail reste dans la boîte. Avec une coche, l’objet ou le texte est repris dans votre note privée.',
        ],
    ],

    'field' => [
        'title' => [
            'task' => 'Titre de la tâche',
            'note' => 'Rappel',
        ],
        'project' => 'Projet',
        'due_date' => 'Échéance',
        'priority' => 'Priorité',
        'assignee' => 'Responsable',
        'next_action_due_at' => 'Me rappeler le',
        'note' => 'Note personnelle',
        'take_subject' => 'Reprendre l’objet de l’e-mail comme titre',
        'take_text' => 'Reprendre le texte de l’e-mail',
        'flag' => 'Marquer l’e-mail dans la boîte',
    ],

    'hint' => [
        'title' => 'Formulez-le vous-même ou reprenez l’objet ci-dessous.',
        'project' => 'Uniquement les projets que vous pouvez voir.',
        'assignee' => 'La personne doit être affectée au projet ; sans affectation, toute personne de l’organisation.',
        'note' => 'Visible uniquement par vous.',
        'take_text' => [
            'task' => 'Le texte figure ensuite dans la description de la tâche.',
            'note' => 'Le texte figure ensuite dans votre note.',
        ],
        'flag' => 'Place aussi l’indicateur chez le fournisseur. Un marquage seul ne crée pas de tâche.',
    ],

    'error' => [
        'assignee' => 'La personne responsable n’est pas affectée au projet.',
        'title_required' => 'Veuillez saisir un titre ou reprendre l’objet.',
        'text_unavailable' => 'Le texte de l’e-mail n’est pas disponible : :reason',
        'text_empty' => 'L’e-mail ne contient pas de texte.',
    ],

    'flash' => [
        'task_created' => 'La tâche a été créée et liée à l’e-mail.',
        'note_created' => 'Le rappel privé a été créé et lié à l’e-mail.',
        'flag_failed' => 'L’e-mail n’a pas pu être marqué chez le fournisseur.',
    ],

    'panel' => [
        'title' => 'Suivi',
        'flagged_without' => 'L’e-mail est marqué, mais n’est encore lié à aucune tâche ni aucun rappel.',
        'due' => 'échéance :date',
        'open_project' => 'Ouvrir le projet',
        'open' => 'Ouvrir',
        'complete' => 'Terminé',
    ],
];
