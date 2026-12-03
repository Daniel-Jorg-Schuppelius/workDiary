<?php
/*
 * Created on   : Sun May 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : time_entry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'activity_type' => [
        'project' => 'Projet',
        'admin' => 'Administration',
        'training' => 'Formation',
        'meeting' => 'Réunion',
        'internal' => 'Interne',
        'travel' => 'Déplacement',
        'break' => 'Pause',
        'absence' => 'Absence',
        'standby' => 'Astreinte',
        'other' => 'Autre',
    ],
    // Projektvorschläge für offene Zeitblöcke (MVP-923).
    'suggestion' => [
        'source' => [
            'order' => 'Suggestion : intervention « :title »',
            'day' => 'Suggestion : aujourd\'hui « :title »',
            'recent' => 'Suggestion : dernière imputation',
        ],
        'book_all' => 'Imputer :count suggestion|Imputer les :count suggestions',
        'booked' => ':count bloc de temps imputé.|:count blocs de temps imputés.',
    ],
];
