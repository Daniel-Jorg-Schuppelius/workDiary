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
    'someone' => 'Quelqu’un',
    'nobody' => 'Personne',

    'members' => [
        'title' => 'Membres',
        'back' => 'Retour aux boîtes aux lettres',
        'hint' => 'Les droits ne valent que pour cette boîte aux lettres. Modifier et envoyer exigent la lecture ; gérer permet d’administrer les membres et la connexion. Un droit retiré prend effet immédiatement, y compris sur les brouillons ouverts.',
        'column' => [
            'person' => 'Personne',
            'actions' => 'Actions',
        ],
        'granted' => 'accordé',
        'not_granted' => 'non accordé',
        'badge' => [
            'you' => 'Vous',
            'deactivated' => 'Désactivé',
            'without_module' => 'Sans client de messagerie',
            'without_module_hint' => 'Cette personne n’a pas le droit d’utiliser le client de messagerie. Elle verra la boîte aux lettres dès que son rôle le lui accordera.',
            'grant_holder' => 'Détient la connexion',
            'grant_holder_hint' => 'workDiary relève cette boîte aux lettres via la connexion de cette personne. Si elle est retirée, quelqu’un doit reconnecter la boîte aux lettres.',
            'delegate_until' => 'Suppléance jusqu’au :date',
            'delegate_expired' => 'Suppléance expirée',
        ],
        'action' => [
            'add' => 'Ajouter un membre',
            'open' => 'Membres',
            'edit' => 'Modifier les droits de :name',
            'remove' => 'Retirer :name',
            'remove_short' => 'Retirer',
        ],
        'confirm' => [
            'remove' => 'Retirer :name de cette boîte aux lettres ? La lecture, l’envoi et les brouillons ouverts prennent fin immédiatement ; les attributions sont libérées.',
            'remove_grant_holder' => 'Retirer :name de cette boîte aux lettres ? La boîte est connectée via cette personne : la relève s’arrête jusqu’à ce que quelqu’un la reconnecte. Les attributions sont libérées.',
        ],
    ],

    'dialog' => [
        'title_add' => 'Ajouter un membre',
        'title_edit' => 'Modifier les droits',
        'add' => 'Ajouter',
        'save' => 'Enregistrer',
        'no_candidates' => 'Toutes les personnes actives de votre organisation sont déjà membres.',
        'group_person' => 'Personne',
        'group_rights' => 'Droits',
        'rights_hint' => 'Au moins un droit. Modifier et envoyer uniquement avec la lecture.',
    ],

    'field' => [
        'user' => 'Personne',
        'assignee' => 'Responsable',
    ],

    'list' => [
        'column' => 'Responsable',
    ],

    'panel' => [
        'title' => 'Traitement en équipe',
        'assignee' => 'Responsable',
        'assigned_by' => 'attribué par :name le :at',
        'status' => 'État',
        'done_by' => 'traité par :name le :at',
        'last_reply' => 'Dernière réponse',
        'last_reply_value' => ':name le :at',
        'action' => [
            'take' => 'Prendre en charge',
            'assign' => 'Attribuer',
            'done' => 'Traité',
            'reopen' => 'Rouvrir',
        ],
    ],

    'assign' => [
        'title' => 'Attribuer l’e-mail',
        'group' => 'Responsabilité',
        'hint' => 'Les membres disposant du droit de lecture sont proposés. « Personne » libère l’attribution.',
        'submit' => 'Attribuer',
    ],

    'flash' => [
        'added' => ':name a été ajouté(e).',
        'updated' => 'Les droits de :name ont été modifiés.',
        'removed' => ':name a été retiré(e).',
        'assigned' => 'L’e-mail est maintenant attribué à :name.',
        'unassigned' => 'L’attribution a été libérée.',
        'status_done' => 'L’e-mail est marqué comme traité.',
        'status_open' => 'L’e-mail est de nouveau ouvert.',
        'message_gone' => 'L’e-mail ne se trouve plus dans la boîte aux lettres. Il a été déplacé ou supprimé.',
    ],

    'error' => [
        'user' => 'Choisissez une personne active de votre organisation.',
        'already_member' => ':name est déjà membre.',
        'personal' => 'Une boîte aux lettres personnelle n’a que son titulaire.',
        'no_rights' => 'Choisissez au moins un droit.',
        'read_required' => 'Modifier et envoyer exigent le droit de lecture.',
        'last_manager' => 'La boîte aux lettres doit avoir au moins une personne qui la gère.',
        'delegate_manage' => 'Une suppléance ne gère jamais. Mettez fin à la suppléance et ajoutez la personne sans limite de durée.',
        'manage_forbidden' => 'Seules les personnes qui gèrent la boîte aux lettres peuvent administrer ses membres.',
        'edit_forbidden' => 'Vous n’avez pas le droit de modifier cet e-mail.',
        'assignee' => 'Un e-mail ne peut être attribué qu’à des membres disposant du droit de lecture.',
        'stale_assignee' => ':name en est désormais responsable. Vérifiez l’attribution et réessayez.',
        'invalid_transition' => 'Ce changement d’état n’est pas possible.',
    ],

    'conflict' => [
        'replied' => [
            'label' => 'Réponse de l’équipe',
            'text' => ':name a déjà répondu le :at.',
        ],
        'replied_elsewhere' => [
            'label' => 'Réponse depuis un autre programme',
            'text' => '{1} Une réponse a été envoyée depuis la boîte aux lettres le :at, par exemple depuis un autre programme de messagerie.|[2,*] :count réponses ont été envoyées depuis la boîte aux lettres, la dernière le :at.',
        ],
        'new_message' => [
            'label' => 'Nouveau message dans la conversation',
            'text' => '{1} Un nouveau message est arrivé dans la conversation le :at.|[2,*] :count nouveaux messages sont arrivés dans la conversation, le dernier le :at.',
        ],
        'reassigned' => [
            'label' => 'Nouvelle attribution',
            'text' => 'L’e-mail a été attribué à :name le :at.',
        ],
        'completed' => [
            'label' => 'Traité',
            'text' => ':name a marqué l’e-mail comme traité le :at.',
        ],
    ],

    'send_notice' => [
        'title' => 'Quelque chose a changé depuis que vous avez ouvert l’e-mail :',
        'confirm' => 'J’ai pris connaissance des changements et je souhaite tout de même envoyer.',
    ],

    'notification' => [
        'assigned_title' => 'E-mail attribué',
        'assigned' => 'Un e-mail de la boîte aux lettres :account vous a été attribué (par :name).',
    ],

    'work_queue' => [
        'label' => 'E-mails qui me sont attribués',
        'item' => 'E-mail attribué dans :account',
        'assigned_by' => 'attribué par :name',
    ],
];
