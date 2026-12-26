<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_routines.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Routines : commandes récurrentes sans projet (Feature 210, MVP-2048).

return [
    'title' => 'Routines',
    'subtitle' => 'Commandes récurrentes sans projet — pour un client fixe ou pour chaque client d’une sélection',
    'new' => 'Nouvelle routine',
    'edit' => 'Modifier la routine',
    'save' => 'Enregistrer la routine',
    'empty' => 'Aucune routine pour l’instant.',
    'empty_hint' => 'Une routine crée des commandes à chaque cycle : pour un client fixe, ou exactement une pour chaque client d’une sélection.',

    'columns' => [
        'name' => 'Routine',
        'customers' => 'Clients',
        'rhythm' => 'Cycle',
        'next' => 'Prochaine date',
        'assignee' => 'Responsable',
        'procedure' => 'Procédure',
        'status' => 'Statut',
    ],

    'status' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'suggestion' => 'Suggestion du profil sectoriel',
    ],

    'fixed_customer' => 'Client fixe : :name',
    'no_customer' => 'Sans client',
    'assignee_responsibility' => 'Responsable du client, sinon :name',
    'assignee_responsibility_stack' => 'Responsable du client, sinon pile',
    'assignee_stack' => 'Pile « À attribuer »',

    'actions' => [
        'preview' => 'Qui est concerné ?',
        'run' => 'Générer maintenant',
        'delete' => 'Supprimer la routine',
        'delete_confirm' => 'Supprimer la routine ? Les commandes déjà créées sont conservées.',
        'settings' => 'Paramétrer la pile',
    ],

    'flash' => [
        'created' => 'Routine créée.',
        'updated' => 'Routine enregistrée.',
        'deleted' => 'Routine supprimée.',
        'run' => '{0} Aucune nouvelle commande.|{1} :count commande créée.|[2,*] :count commandes créées.',
    ],

    'form' => [
        'description' => 'Description',
        'defaults' => 'Commande',
        'title_hint' => 'Espaces réservés : {date}, {iso_date}, {year}, {month}, {week}, {customer}',
        'title_placeholder' => 'Déclaration de TVA {month}/{year} – {customer}',
        'assignee' => 'Responsable là où aucun responsable client n’est défini',
        'assignee_hint' => 'Avec une sélection de clients, le responsable du client est compétent. Si aucun n’existe, la commande va dans la pile « À attribuer ».',
        'procedure' => 'Procédure à partir d’un modèle',
        'procedure_hint' => 'Démarre une procédure sur la commande lors de sa création.',
    ],

    'selection' => [
        'legend' => 'Clients',
        'kind' => 'Sélection des clients',
        'kind_none' => 'Aucune sélection (client fixe ou sans client)',
        'kind_hint' => 'Avec une sélection de clients, exactement une commande est créée par client et par période. Les clients archivés ne comptent jamais.',
        'customer' => 'Client fixe (sans sélection)',
        'filter' => 'Filtre clients enregistré',
        'filter_all' => 'Tous les clients actifs',
        'filter_hint' => 'Le filtre est repris à l’enregistrement ; les modifications ultérieures de votre filtre n’ont pas d’effet.',
        'trait' => 'Caractéristique',
        'trait_none' => 'Aucun jeu de règles avec des caractéristiques sélectionnables n’est activé.',
        'service' => 'Prestation',
        'service_none' => 'Aucune prestation dans le plan de prestations pour l’instant.',
        'yes' => 'oui',
        'invalid' => 'Cette sélection n’est pas disponible.',
        'none' => 'Aucune sélection de clients',
        'describe' => [
            'filter' => 'Filtre clients « :name »',
            'trait' => 'Caractéristique : :label',
            'service' => 'Prestation : :label',
        ],
    ],

    'preview' => [
        'title' => 'Qui est concerné ?',
        'next' => 'Date :date, période :period',
        'none' => 'Aucune date dans les :days prochains jours.',
        'empty' => 'La sélection ne correspond actuellement à aucun client.',
        'single' => 'Sans sélection de clients, une commande est créée par date.',
        'customer' => 'Client',
        'assignee' => 'Responsable',
        'state' => 'État',
        'exists' => 'La commande existe',
        'new' => 'Sera créée',
        'count' => '{1} :count client concerné|[2,*] :count clients concernés',
        'inactive' => 'La routine est inactive ; les commandes ne sont créées qu’après son activation.',
    ],

    'calendar' => [
        'title' => 'Routine : :name',
    ],
];
