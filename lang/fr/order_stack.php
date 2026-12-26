<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_stack.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Pile « À attribuer » (Feature 212, MVP-2052/2053).

return [
    'title' => 'À attribuer',
    'subtitle' => 'Commandes ouvertes sans responsable — triées par échéance, état de préparation et réception du dernier document',
    'take' => 'Prendre la suivante',
    'untitled' => 'Commande sans titre',

    'kpi' => [
        'total' => 'À attribuer',
        'ready' => 'Prêtes à démarrer',
    ],

    'filter' => [
        'all_teams' => 'Toutes les équipes',
        'all_types' => 'Tous les types de saisie',
        'team' => 'Équipe',
        'entry_type' => 'Type de saisie',
    ],

    'columns' => [
        'order' => 'Commande',
        'deadline' => 'Échéance',
        'readiness' => 'Prête à démarrer',
        'created' => 'Créée',
    ],

    'readiness_none' => 'Sans documents',
    'empty_title' => 'Rien à attribuer',
    'empty_message' => 'Toutes les commandes ouvertes que vous pouvez prendre ont un responsable.',

    'flash' => [
        'empty' => 'La pile ne contient actuellement aucune commande que vous pouvez prendre.',
        'taken' => 'Vous êtes désormais responsable de « :title ».',
        'given_back' => 'La commande est de nouveau dans la pile.',
        'give_back_failed' => 'Cette commande ne peut pas retourner dans la pile.',
    ],

    'give_back' => [
        'action' => 'Remettre dans la pile',
        'title' => 'Remettre dans la pile',
        'reason' => 'Motif',
        'reason_hint' => 'Le motif figure dans l’historique de la commande.',
        'submit' => 'Remettre',
    ],

    'settings' => [
        'title' => 'Pile « À attribuer »',
        'enabled' => 'Activer la pile',
        'enabled_hint' => 'Les commandes ouvertes sans responsable vont dans la pile ; avec « Prendre la suivante », une personne prend en charge la suivante. Désactivée, la répartition reste inchangée.',
        'teams' => 'Équipes par type de saisie',
        'teams_hint' => 'Sans équipe, toute personne disposant du droit peut prendre ; avec des équipes, seulement leurs membres.',
        'no_teams' => 'Aucune équipe pour l’instant — toute personne disposant du droit peut prendre.',
        'saved' => 'Paramètres de la pile enregistrés.',
        'open' => 'Paramétrer la pile',
    ],

    'work_queue' => [
        'label' => 'À attribuer',
        'title' => '{1} :count commande à attribuer|[2,*] :count commandes à attribuer',
        'detail' => '{0} aucune prête à démarrer|{1} :count prête à démarrer|[2,*] :count prêtes à démarrer',
    ],

    'widget' => [
        'title' => 'À attribuer',
        'description' => 'Commandes ouvertes sans responsable dans la pile, et combien sont prêtes à démarrer.',
        'open' => 'Vers la pile',
    ],
];
