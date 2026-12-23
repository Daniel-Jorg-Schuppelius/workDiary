<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : circular.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

return [
    'title' => 'Circulaires',
    'subtitle' => 'Communications commerciales à un ensemble filtré de clients',
    'empty' => 'Aucune circulaire créée pour l’instant.',
    'empty_recipients' => 'Aucun destinataire enregistré.',
    'created' => 'Circulaire créée.',
    'sent' => 'Envoi lancé — il s’exécute en arrière-plan ; l’état apparaît par destinataire dans la liste de preuve.',
    'already_sent' => 'Cette circulaire a déjà été envoyée.',
    'no_recipients' => 'Le filtre sélectionné ne correspond à aucun client.',
    'mandatory_short' => 'Communication obligatoire',
    'portal_short' => 'Visible dans le portail',
    'no_email' => 'aucune adresse e-mail',
    'confirm_send' => 'Envoyer la circulaire à :count destinataires maintenant ?',
    'body_hint' => 'Espaces réservés : :firma, :kunde, :ansprechpartner',
    'attachment_hint' => 'Facultatif : un fichier joint à chaque e-mail.',
    'template' => [
        'heading' => 'Modèles',
        'save' => 'Enregistrer comme modèle',
        'saved' => 'Modèle enregistré.',
        'use' => 'Créer à partir du modèle',
        'based_on' => 'Sur la base du modèle « :subject ».',
        'attachments' => 'Repris du modèle : :names',
        'not_sendable' => 'Un modèle n’est pas envoyé — créez une circulaire à partir de celui-ci.',
    ],
    'mandatory_hint' => 'Les communications obligatoires atteignent aussi les clients ayant refusé les envois groupés — uniquement pour les informations légalement requises.',
    'portal_hint' => 'La communication apparaît également dans le portail client.',

    'audience' => [
        'heading' => 'Destinataires (:count)',
    ],

    'approved' => 'Circulaire validée.',
    'approved_by' => 'Validée par :name',
    'approval_pending' => 'Validation en attente',

    'error' => [
        'approval_missing' => 'L’envoi exige la validation d’une deuxième personne.',
        'approval_self' => 'La personne qui a créé la circulaire ne peut pas la valider elle-même.',
    ],

    'action' => [
        'approve' => 'Valider',
        'create' => 'Créer une circulaire',
        'save_draft' => 'Enregistrer comme brouillon',
        'send' => 'Envoyer',
        'show' => 'Afficher',
    ],

    'column' => [
        'subject' => 'Objet',
        'status' => 'Statut',
        'recipients' => 'Destinataires',
        'skipped' => 'Non atteints',
        'sent_at' => 'Envoyée le',
        'customer' => 'Client',
        'email' => 'E-mail',
    ],

    'field' => [
        'attachment' => 'Pièce jointe',
        'body' => 'Texte',
        'is_mandatory' => 'Communication obligatoire',
        'portal_notice' => 'Afficher dans le portail client',
    ],

    'filter' => [
        'search' => 'Recherche',
        'city' => 'Ville',
        'zip_prefix' => 'Le code postal commence par',
        'zip_hint' => 'p. ex. 30 pour la région de Hanovre',
        'with_active_projects' => 'uniquement les clients avec un projet actif',
    ],

    'status' => [
        'draft' => 'Brouillon',
        'sending' => 'envoi en cours',
        'sent' => 'envoyée',
    ],

    'recipient_status' => [
        'pending' => 'en attente',
        'sent' => 'remise',
        'skipped' => 'ignoré',
        'failed' => 'échec',
    ],

    'reason' => [
        'no_email' => 'aucune adresse e-mail enregistrée',
    ],

    // Phase 206: benannte Verteiler, Bereich und formatierter Text (Feature 119, MVP-2068).
    'list' => [
        'heading' => 'Listes de diffusion',
        'field' => 'Liste de diffusion',
        'none' => 'sans liste de diffusion (filtres ci-dessous)',
        'hint' => 'Une liste de diffusion apporte ses filtres, les clients ajoutés et exclus ainsi que le domaine ; la circulaire la reprend à l’enregistrement.',
        'name' => 'Nom',
        'included' => 'Inclure en plus',
        'included_hint' => 'Clients faisant partie de la liste indépendamment des filtres. Sans filtre, ils forment seuls le cercle.',
        'excluded' => 'Exclure',
        'excluded_hint' => 'Ces clients ne reçoivent jamais de circulaire via cette liste.',
        'count' => ':count destinataires',
        'new' => 'Nouvelle liste de diffusion',
        'edit' => 'Modifier la liste de diffusion',
        'delete' => 'Supprimer la liste de diffusion',
        'delete_confirm' => 'Supprimer la liste de diffusion ? Les circulaires déjà créées conservent leurs destinataires.',
        'saved' => 'Liste de diffusion enregistrée.',
        'deleted' => 'Liste de diffusion supprimée.',
        'empty' => 'Aucune liste de diffusion créée pour l’instant.',
        'from' => 'Liste de diffusion : :name',
    ],
    'area' => [
        'field' => 'Destinataire par client',
        'main' => 'Contact principal',
        'hint' => 'Avec un domaine, l’interlocuteur responsable reçoit l’e-mail ; à défaut, le contact principal.',
        'shown' => 'Domaine : :area',
    ],
    'body_html_hint' => 'Gras, italique, listes et liens. Espaces réservés : :firma, :kunde, :ansprechpartner',
    'insert' => [
        'company' => 'Société',
        'customer' => 'Client',
        'contact' => 'Interlocuteur',
    ],
];
