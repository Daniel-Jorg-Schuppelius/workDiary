<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_actions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'read' => 'Marquer comme lu',
        'unread' => 'Marquer comme non lu',
        'flag' => 'Marquer d’un indicateur',
        'unflag' => 'Retirer l’indicateur',
        'archive' => 'Archiver',
        'trash' => 'Mettre à la corbeille',
        'move' => 'Déplacer …',
    ],
    'bulk' => [
        'selected' => ':n messages sélectionnés',
    ],
    'done' => [
        'read' => '{1} Le message est marqué comme lu.|[2,*] :count messages sont marqués comme lus.',
        'unread' => '{1} Le message est marqué comme non lu.|[2,*] :count messages sont marqués comme non lus.',
        'flag' => '{1} Le message est marqué d’un indicateur.|[2,*] :count messages sont marqués d’un indicateur.',
        'unflag' => '{1} L’indicateur est retiré.|[2,*] L’indicateur est retiré de :count messages.',
        'archive' => '{1} Le message est archivé.|[2,*] :count messages sont archivés.',
        'trash' => '{1} Le message est dans la corbeille.|[2,*] :count messages sont dans la corbeille.',
        'move' => '{1} Le message est déplacé.|[2,*] :count messages sont déplacés.',
    ],
    'awaiting_sync' => '{1} Il apparaîtra dans le dossier cible après la prochaine relève ; la relève est lancée.|[2,*] :count d’entre eux apparaîtront dans le dossier cible après la prochaine relève ; la relève est lancée.',
    'stale' => '{1} Un message a été déplacé ou supprimé entre-temps. L’affichage n’était plus à jour ; rien n’a été modifié sur ce message.|[2,*] :count messages ont été déplacés ou supprimés entre-temps. L’affichage n’était plus à jour ; rien n’a été modifié sur ces messages.',
    'gone' => '{1} Un message n’existe plus chez le fournisseur ; il a été retiré de la liste.|[2,*] :count messages n’existent plus chez le fournisseur ; ils ont été retirés de la liste.',
    'not_applied' => '{1} La modification n’est pas encore appliquée : :reason|[2,*] La modification n’est pas encore appliquée pour :count messages : :reason',
    'reason' => [
        'unsupported_move' => 'Le serveur de messagerie ne peut pas déplacer les messages en toute sécurité (MOVE ou UIDPLUS manque). Rien n’a été déplacé ni supprimé.',
        'unsupported_flags' => 'Le serveur de messagerie ne conserve pas cet indicateur durablement.',
        'unsupported' => 'Le serveur de messagerie ne prend pas en charge cette action.',
        'no_folder_archive' => 'Aucun dossier d’archives n’est connu pour cette boîte aux lettres.',
        'no_folder_trash' => 'Aucune corbeille n’est connue pour cette boîte aux lettres.',
        'no_folder_target' => 'Le dossier cible n’existe plus dans cette boîte aux lettres.',
        'inactive' => 'La boîte aux lettres n’est pas active. Vérifiez-la dans la gestion des boîtes aux lettres.',
        'provider_unavailable' => 'Le fournisseur de cette boîte aux lettres n’est pas activé pour votre organisation.',
        'forbidden' => 'Vos droits sur cette boîte aux lettres ne suffisent plus pour cela.',
        'unknown' => 'Le serveur de messagerie n’a pas exécuté l’action.',
    ],
    'notice' => [
        'inactive' => 'Les actions seront de nouveau possibles lorsque la boîte aux lettres sera active.',
        'provider_unavailable' => 'Les actions ne sont pas possibles, car le fournisseur de cette boîte aux lettres n’est pas activé pour votre organisation.',
        'move_unsupported' => 'Déplacer, archiver et mettre à la corbeille ne sont pas possibles, car le serveur de messagerie n’a pas confirmé un déplacement sûr.',
    ],
    'dialog' => [
        'title' => '{1} Déplacer le message|[2,*] Déplacer :count messages',
        'target' => 'Dossier cible',
        'hint' => 'Le déplacement a lieu chez le fournisseur. Le message est conservé et peut être déplacé à nouveau.',
        'submit' => 'Déplacer',
        'no_targets' => 'Il n’y a aucun autre dossier dans cette boîte aux lettres.',
    ],
    'error' => [
        'target' => 'Choisissez un dossier de cette boîte aux lettres.',
    ],
];
