<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_organize.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'kind' => [
        'local' => 'Ici uniquement',
        'provider' => 'Chez le fournisseur',
    ],

    'field' => [
        'name' => 'Nom',
        'color' => 'Couleur',
        'kind' => 'Type',
        'categories' => 'Catégories',
    ],

    'action' => [
        'categories' => 'Catégories',
        'manage' => 'Gérer les catégories',
        'favorite_folder' => 'Ajouter le dossier aux favoris',
        'unfavorite_folder' => 'Retirer le dossier des favoris',
        'favorite_account' => 'Ajouter la boîte aux favoris',
        'unfavorite_account' => 'Retirer la boîte des favoris',
        'save_search' => 'Enregistrer comme dossier de recherche',
        'search_everywhere' => 'Rechercher dans tout le contenu',
    ],

    'scope' => [
        'all_accounts' => 'Toutes les boîtes',
        'all_folders' => 'Tous les dossiers',
    ],

    'filter' => [
        'category' => 'Catégorie',
        'any_category' => 'Toutes les catégories',
    ],

    'shortcuts' => [
        'label' => 'Favoris et dossiers de recherche',
        'unread' => ':count non lus',
        'manage' => 'Gérer les dossiers de recherche',
    ],

    'linked' => [
        'more' => '+:count autres',
    ],

    'panel' => [
        'title' => 'Catégories',
        'change' => 'Modifier',
    ],

    'assign' => [
        'title' => 'Attribuer des catégories',
        'submit' => 'Enregistrer',
        'group' => 'Catégories de cette boîte',
        'hint' => 'Les catégories « Chez le fournisseur » sont aussi définies dans la boîte du fournisseur et ne s’appliquent qu’après sa confirmation.',
        'empty' => 'Cette boîte n’a pas encore de catégories.',
    ],

    'categories' => [
        'title' => 'Catégories',
        'back' => 'Retour à la boîte',
        'hint' => [
            'local' => 'Les catégories ne valent que pour cette boîte et sont visibles par toutes les personnes qui la lisent. Le fournisseur de cette boîte ne gère pas de catégories ; elles restent ici.',
            'provider' => 'Les catégories ne valent que pour cette boîte et sont visibles par toutes les personnes qui la lisent. Les catégories « Chez le fournisseur » sont synchronisées avec lui et apparaissent aussi dans d’autres programmes ; leur nom ne peut pas être modifié ici.',
        ],
        'column' => [
            'name' => 'Catégorie',
            'kind' => 'Type',
            'usage' => 'Messages',
            'actions' => 'Actions',
        ],
        'action' => [
            'add' => 'Ajouter une catégorie',
            'edit' => 'Modifier la catégorie :name',
            'delete' => 'Supprimer la catégorie :name',
            'delete_short' => 'Supprimer',
        ],
        'confirm' => [
            'delete' => 'Supprimer la catégorie « :name » ? Elle sera retirée de tous les messages.',
        ],
        'empty' => [
            'title' => 'Aucune catégorie',
            'text' => 'Ajoutez des catégories pour classer les messages de cette boîte.',
        ],
    ],

    'category' => [
        'create_title' => 'Ajouter une catégorie',
        'edit_title' => 'Modifier la catégorie',
        'submit' => 'Enregistrer',
        'group' => 'Catégorie',
        'provider_name_hint' => 'Le nom vient du fournisseur et ne peut être modifié que chez lui.',
        'kind_hint' => '« Chez le fournisseur » apparaît aussi dans les autres programmes qui lisent cette boîte.',
    ],

    'error' => [
        'name' => 'Veuillez indiquer un nom.',
        'duplicate' => 'Une catégorie portant ce nom existe déjà dans cette boîte.',
        'limit' => 'Cette boîte a atteint le nombre maximal de catégories.',
        'provider_rename' => 'Les catégories du fournisseur ne peuvent être renommées que chez lui.',
        'provider_unsupported' => 'Le fournisseur de cette boîte ne gère pas de catégories.',
        'in_use' => 'La catégorie est encore attribuée à des messages chez le fournisseur. Veuillez d’abord l’y retirer.',
        'inactive' => 'La boîte est en pause ou déconnectée ; les catégories du fournisseur ne peuvent pas être modifiées pour le moment.',
        'provider_unavailable' => 'Le fournisseur de cette boîte est momentanément injoignable.',
        'gone' => 'Le message n’est plus disponible ou vous ne pouvez plus le modifier.',
        'provider' => 'Le fournisseur a refusé la modification : :error',
    ],

    'flash' => [
        'created' => 'Catégorie ajoutée.',
        'updated' => 'Catégorie enregistrée.',
        'deleted' => 'Catégorie supprimée.',
        'assigned' => 'Catégories enregistrées.',
        'favorite_added' => 'Ajouté aux favoris.',
        'favorite_removed' => 'Retiré des favoris.',
    ],

    'search' => [
        'label' => 'E-mails',
    ],
];
