<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : address_book.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Carnet d’adresses',
    'intro' => 'Vos contacts personnels et le carnet d’adresses commun. Seule la personne qui les a créés voit les contacts personnels.',
    'empty' => 'Aucun contact trouvé',
    'confirm_delete' => 'Supprimer ce contact ?',
    'conflict' => 'Le contact a été modifié entre-temps. Veuillez le rouvrir et vérifier la version actuelle.',
    'action' => [
        'create' => 'Nouveau contact',
        'edit' => 'Modifier le contact',
        'delete' => 'Supprimer',
        'save' => 'Enregistrer',
        'share' => 'Partager avec tous',
        'import' => 'Importer',
        'export' => 'Exporter',
        'external' => 'Intervenants externes',
    ],
    'export' => [
        'vcf' => 'En vCard',
        'csv' => 'En CSV (Outlook)',
    ],
    'filter' => [
        'search' => 'Recherche',
        'search_placeholder' => 'Nom, entreprise, adresse ou téléphone …',
        'book' => 'Carnet d’adresses',
    ],
    'book' => [
        'all' => 'Tous les contacts',
        'personal' => 'Personnel',
        'shared' => 'Commun',
    ],
    'field' => [
        'name' => 'Nom',
        'company' => 'Entreprise',
        'job_title' => 'Fonction',
        'email' => 'E-mail',
        'phone' => 'Téléphone',
        'mobile' => 'Mobile',
        'note' => 'Note',
        'book' => 'Carnet d’adresses',
        'shared_by' => 'Partagé par',
    ],
    'group' => [
        'contact' => 'Contact',
        'address' => 'Adresse postale',
    ],
    'flash' => [
        'created' => 'Contact ajouté à votre carnet d’adresses personnel.',
        'updated' => 'Contact enregistré.',
        'deleted' => 'Contact supprimé.',
        'shared' => 'Le contact figure désormais dans le carnet d’adresses commun.',
    ],
    'validation' => [
        'identity_required' => 'Veuillez indiquer au moins un nom, une entreprise ou une adresse e-mail.',
    ],
    'share' => [
        'title' => 'Partager avec tous',
        'intro' => 'Le contact passe dans le carnet d’adresses commun. Toute votre organisation le voit alors et peut le choisir comme destinataire ; il n’est plus personnel.',
        'submit' => 'Partager',
        'duplicates' => 'Le carnet d’adresses commun contient déjà des entrées pour cette personne (:count). Veuillez décider.',
        'decision' => 'Comment souhaitez-vous procéder ?',
        'separate' => 'Partager comme entrée distincte',
        'merge' => 'Compléter « :name » : reprendre les champs vides, mon contact personnel est supprimé',
        'merge_target_invalid' => 'L’entrée choisie ne figure plus dans le carnet d’adresses commun.',
        'duplicate_decision_required' => 'Cette personne figure déjà dans le carnet d’adresses commun. Choisissez de partager une entrée distincte ou de compléter l’entrée existante.',
    ],
    'import' => [
        'title' => 'Importer des contacts',
        'hint' => 'vCard (.vcf) ou CSV d’Outlook ou de Google, au maximum :max contacts. Les contacts vont dans votre carnet d’adresses personnel ; avant l’enregistrement, vous voyez un aperçu avec les doublons.',
        'file' => 'Fichier',
        'preview' => 'Aperçu',
        'preview_title' => 'Vérifier l’import',
        'preview_intro' => 'Vérifiez le résultat et décidez pour les doublons. Rien n’est enregistré avant « Appliquer ».',
        'confirm' => 'Appliquer',
        'rows_title' => 'Contacts du fichier',
        'line' => 'Ligne',
        'finding' => 'Résultat',
        'decision' => 'Décision',
        'unreadable' => 'Le fichier ne peut pas être lu comme vCard ou CSV.',
        'empty' => 'Le fichier ne contient aucun contact.',
        'too_many' => 'Le fichier contient plus de :max contacts. Veuillez le diviser.',
        'done' => 'Import terminé : :created nouveaux, :updated mis à jour, :skipped ignorés, :changed modifiés depuis l’aperçu, :invalid invalides.',
        'status' => [
            'new' => 'Nouveau',
            'duplicate_personal' => 'Déjà dans votre carnet d’adresses',
            'duplicate_shared' => 'Déjà dans le carnet d’adresses commun',
            'duplicate_file' => 'En double dans le fichier',
            'invalid' => 'Invalide',
        ],
        'decisions' => [
            'skip' => 'Ignorer',
            'update' => 'Mettre à jour l’existant',
            'create' => 'Créer',
        ],
    ],
    'recipients' => [
        'label' => 'Suggestions de destinataires',
    ],
    'source' => [
        'personal' => 'Personnel',
        'shared' => 'Commun',
        'customer' => 'Client',
        'supplier' => 'Fournisseur',
        'external' => 'Externe',
        'mail' => 'Correspondant',
    ],
    'privacy' => [
        'title' => 'Carnets d’adresses',
        'personal' => 'Carnets d’adresses personnels (avec votre adresse e-mail)',
        'shared' => 'Carnet d’adresses commun de l’organisation',
    ],
];
