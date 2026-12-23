<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_templates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Modèles d’e-mail',
    'subtitle' => 'Textes récurrents avec pièces jointes pour les nouveaux messages. Vous seul voyez vos modèles personnels.',
    'back' => 'Brouillons',
    'inactive' => 'Inactif',
    'column' => [
        'name' => 'Nom',
        'kind' => 'Type',
        'attachments' => 'Pièces jointes',
        'actions' => 'Actions',
    ],
    'kind' => [
        'personal' => 'Personnel',
        'shared' => 'Partagé',
    ],
    'action' => [
        'create' => 'Nouveau modèle',
        'edit' => 'Modifier :name',
        'delete' => 'Supprimer :name',
        'delete_short' => 'Supprimer',
        'remove_attachment_short' => 'Retirer',
    ],
    'confirm' => [
        'delete' => 'Supprimer le modèle « :name » et ses pièces jointes ? Les messages déjà rédigés restent inchangés.',
        'remove_attachment' => 'Retirer la pièce jointe « :name » du modèle ?',
    ],
    'dialog' => [
        'create_title' => 'Nouveau modèle d’e-mail',
        'edit_title' => 'Modifier le modèle d’e-mail',
        'submit' => 'Enregistrer le modèle',
        'group' => 'Modèle',
        'group_attachments' => 'Pièces jointes',
        'placeholder_hint' => 'Les champs comme {{customer_name}} sont remplis à l’insertion avec les données du premier destinataire, s’il est connu comme client.',
        'shared_hint' => 'Les modèles partagés sont disponibles pour toute votre organisation.',
        'shared_fixed' => 'Ce modèle est partagé. Vous le gérez parce que vous pouvez administrer les blocs de texte.',
        'attachments_hint' => 'Au plus :count fichiers, de :max chacun au maximum. À l’insertion, le brouillon en reçoit une copie.',
        'attachments_add' => 'Ajouter des fichiers',
        'remove_attachments' => 'Retirer des pièces jointes',
    ],
    'field' => [
        'name' => 'Nom',
        'body' => 'Texte',
        'is_shared' => 'Partager avec toute l’organisation',
    ],
    'flash' => [
        'created' => 'Modèle créé.',
        'updated' => 'Modèle enregistré.',
        'deleted' => 'Modèle supprimé.',
        'attachment_removed' => 'Pièce jointe retirée.',
    ],
    'error' => [
        'attachment_missing' => 'La pièce jointe « :name » du modèle n’existe plus. Retirez-la du modèle ou chargez-la à nouveau.',
        'unknown' => 'Ce modèle n’existe pas ou plus.',
        'empty' => 'Le modèle doit contenir un texte.',
        'shared_forbidden' => 'Seules les personnes autorisées à gérer les blocs de texte gèrent les modèles partagés.',
    ],
    'empty' => [
        'title' => 'Aucun modèle d’e-mail',
        'message' => 'Créez un modèle personnel pour rédiger plus vite les textes récurrents.',
        'message_share' => 'Créez un modèle personnel ou un modèle partagé pour votre organisation.',
    ],
];
