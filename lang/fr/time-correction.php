<?php
/*
 * Created on   : Tue Nov 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : time-correction.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    // Auftrag einer Zeitbuchung im Korrekturantrag (MVP-1552).
    'order' => [
        'none' => '— sans commande —',
        'current' => 'actuel',
    ],
    // Feldnamen der Ansicht, wo der allgemeine Feldname etwas anderes sagt.
    'field' => [
        'activity_type' => 'Type d’activité',
        'diary_entry_id' => 'Commande',
        'source' => 'Origine',
    ],
    // Änderungen des Antrags als Formularfelder (MVP-1973).
    'items' => [
        'title' => 'Modifications',
        'count' => 'Modifications (:n)',
        'add' => 'Ajouter une modification',
        'remove' => 'Retirer la modification',
        'intro' => 'Choisissez ce qu’il faut corriger. Lors d’une modification, les champs affichent déjà les valeurs actuelles ; seul ce que vous changez est enregistré.',
        'kind' => 'Type d’entrée',
        'no_targets' => 'Il n’y a aucune entrée ce jour-là.',
        'end_date' => 'Fin le',
        'duration' => 'Durée en minutes (sans heures)',
        'no_project' => '— sans projet —',
        'billable_default' => 'Valeur par défaut du projet',
        'zone_note' => 'Heures dans le fuseau de :name (:zone).',
    ],
    'locked_days' => 'Mois verrouillé : :days. La demande ne peut être appliquée qu’après la réouverture du mois.',
    'error' => [
        'no_items' => 'Une demande de correction nécessite au moins une modification.',
        'no_change' => 'Vous n’avez rien modifié.',
        'target_required' => 'Veuillez choisir l’entrée.',
        'target_missing' => 'Cette entrée n’existe pas pour la personne choisie.',
        'times_or_duration' => 'Indiquez un début et une fin, ou une durée.',
        'no_such_time' => 'Cette heure n’existe pas ce jour-là (changement d’heure).',
        'not_available' => 'Ce choix n’est pas possible pour « :field ».',
        'foreign_owner' => 'Les corrections ne s’appliquent qu’à la personne concernée.',
        'foreign_reference' => '« :field » renvoie à un enregistrement inconnu.',
        'field_not_allowed' => 'Le champ « :field » ne peut pas être modifié par une correction.',
        'field_missing' => 'Le champ « :field » manque.',
        'invalid_action' => 'Action « :action » invalide.',
    ],
    // Eigene Stempelung korrigieren, auch offline (MVP-1595).
    'attendance' => [
        'title' => 'Corriger le pointage',
        'action' => 'Corriger le pointage',
        'submit' => 'Envoyer la correction',
        'intro' => 'La correction suit le circuit de validation sous forme de demande ; si votre organisation autorise l’autocorrection, elle s’applique immédiatement. Sans connexion, elle est enregistrée sur l’appareil et transmise au prochain contact.',
        'span' => 'Début et fin',
        'reason' => 'Motif',
        'reason_placeholder' => 'Au moins :min caractères, p. ex. « oubli du pointage de départ »',
        'changed' => 'Le pointage a été modifié entre-temps — veuillez rouvrir la boîte de dialogue.',
        'applied' => 'Pointage corrigé.',
        'submitted' => 'Correction soumise à validation.',
    ],
];
