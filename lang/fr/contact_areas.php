<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : contact_areas.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Ansprechpartner je Bereich und Geburtstage (Feature 217, MVP-2066/2067).
return [
    'title' => 'Interlocuteurs par domaine',
    'subtitle' => 'Domaines pour le choix des destinataires et option des anniversaires',
    'notice' => 'La personne responsable d’un domaine chez un client reçoit les e-mails correspondants. Sans personne responsable, l’e-mail est adressé au contact principal.',
    'empty' => 'Aucun domaine pour l’instant',
    'empty_hint' => 'Créez des domaines comme la comptabilité ou les factures, ou installez un profil sectoriel.',
    'main_contact' => 'Contact principal (sans domaine)',
    'field' => [
        'label' => 'Libellé',
        'key' => 'Clé',
        'sort_order' => 'Ordre',
        'is_active' => 'Actif',
        'areas' => 'Domaines',
        'area' => 'Domaine',
        'birth_date' => 'Date de naissance',
    ],
    'help' => [
        'key' => 'Minuscules, chiffres et tiret bas ; non modifiable après la création.',
        'birth_date' => 'Uniquement pour entretenir la relation client. La tuile et le calendrier affichent le jour sans l’année.',
        'area' => 'Le destinataire est l’interlocuteur de ce domaine ou, à défaut de personne responsable, le contact principal.',
    ],
    'action' => [
        'new' => 'Nouveau domaine',
        'edit' => 'Modifier le domaine',
        'submit' => 'Enregistrer',
        'activate' => 'Activer',
        'deactivate' => 'Désactiver',
    ],
    'flash' => [
        'saved' => 'Domaine enregistré.',
        'activated' => 'Domaine activé.',
        'deactivated' => 'Domaine désactivé.',
        'birthdays_on' => 'Anniversaires activés.',
        'birthdays_off' => 'Anniversaires désactivés ; dates de naissance supprimées pour :count clients et fournisseurs.',
    ],
    'birthdays' => [
        'title' => 'Anniversaires',
        'on' => 'activée',
        'off' => 'désactivée',
        'purpose' => 'Date de naissance sur les interlocuteurs et sur les clients en tant que personne, avec tuile et calendrier. La désactivation supprime toutes les dates de naissance enregistrées.',
        'switch_on' => 'Activer',
        'switch_off' => 'Désactiver',
        'confirm_off' => 'Désactiver les anniversaires ? Toutes les dates de naissance enregistrées de l’organisation seront supprimées.',
        'event' => 'Anniversaire : :name (:party)',
        'event_self' => 'Anniversaire : :name',
        'day_format' => 'ddd D MMMM',
        'widget' => [
            'title' => 'Anniversaires de la semaine',
            'description' => 'Anniversaires des interlocuteurs et des clients de cette semaine, sans l’année.',
            'count' => 'Anniversaires',
            'empty' => 'Personne n’a son anniversaire cette semaine.',
        ],
    ],
    'cockpit' => [
        'title' => 'Interlocuteurs par domaine',
        'none' => 'Aucune personne joignable',
        'fallback' => 'Contact principal',
    ],
    'export' => [
        'column' => 'Interlocuteurs par domaine',
    ],
];
