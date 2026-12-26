<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'open' => 'Classer',
    ],

    'dialog' => [
        'title' => 'Classer dans le dossier',
        'submit' => 'Classer',
        'existing' => 'Ce message est déjà classé ici :',
        'body_failure' => 'Le texte ne peut pas être chargé pour le moment ; le classement est impossible sans lui. :reason',
        'target_group' => 'Destination',
        'target_hint' => 'Le message est classé à la destination la plus précise : commande avant projet avant client. Les suggestions proviennent de l’expéditeur et des numéros de référence ; veuillez les vérifier.',
        'customer_search' => 'Rechercher un client…',
        'suggested' => 'Suggestions',
        'all_customers' => 'Tous les clients',
        'order_hint' => 'Commandes ouvertes que vous êtes autorisé à voir.',
        'attachments_group' => 'Pièces jointes',
        'attachments_hint' => 'Seules les pièces jointes cochées sont classées.',
        'attachment_too_large' => 'Trop volumineuse pour être classée.',
        'attachment_unchecked' => 'Type de fichier non autorisé.',
        'storage_hint' => 'Dans la gestion documentaire, les pièces jointes deviennent des documents distincts à la destination.',
        'storage' => [
            'note' => 'Sur la note',
            'documents' => 'Dans la gestion documentaire',
        ],
        'visibility_title' => 'Qui le verra',
        'visibility_body' => 'Le message devient une note à la destination. Toute personne autorisée à y voir les notes peut la lire, même sans accès à cette boîte aux lettres.',
        'visibility_scope' => 'Sont classés l’expéditeur, les destinataires, la date, l’objet, le texte et les pièces jointes cochées. Le Cci, le reste de la conversation et le suivi en équipe restent dans la boîte aux lettres ; celle-ci ne s’ouvre à personne.',
        'confidential_hint' => 'Les notes confidentielles ne sont visibles que par vous et par les personnes disposant du droit sur les notes confidentielles.',
    ],

    'field' => [
        'customer' => 'Client',
        'project' => 'Projet',
        'order' => 'Commande',
        'storage_target' => 'Classer les pièces jointes',
        'confidential' => 'Confidentiel',
    ],

    'reason' => [
        'vat_id' => 'N° de TVA',
        'accounting_number' => 'Numéro client comptable',
        'email' => 'Adresse e-mail',
        'company_zip' => 'Société et code postal',
        'name' => 'Nom',
    ],

    'error' => [
        'target_required' => 'Veuillez choisir un client, un projet ou une commande.',
        'body_unavailable' => 'Le texte du message ne peut pas être chargé pour le moment.',
        'attachment_unavailable' => 'La pièce jointe « :name » ne peut pas être chargée pour le moment.',
        'attachment_rejected' => 'Le type de fichier de la pièce jointe « :name » n’est pas autorisé.',
        'attachment_too_large' => 'La pièce jointe « :name » est trop volumineuse.',
        'total_too_large' => 'Les pièces jointes cochées sont trop volumineuses ensemble. Veuillez en choisir moins.',
        'busy' => 'Ce message est en cours de classement. Veuillez réessayer dans un instant.',
    ],

    'flash' => [
        'created' => 'Classé dans le dossier (:kind : :target).',
        'existing' => 'Le message était déjà classé (:kind : :target) ; rien n’a été créé en double.',
    ],

    'panel' => [
        'title' => 'Dossier',
        'filed_by' => 'Classé par :name le :at',
        'someone' => 'Quelqu’un',
        'open' => 'Ouvrir la note',
    ],

    'order_fallback' => 'Commande sans titre',
];
