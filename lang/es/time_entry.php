<?php
/*
 * Created on   : Fri Jun 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : time_entry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'activity_type' => [
        'project' => 'Proyecto',
        'admin' => 'Administración',
        'training' => 'Formación',
        'meeting' => 'Reunión',
        'internal' => 'Interno',
        'travel' => 'Viaje',
        'break' => 'Pausa',
        'absence' => 'Ausencia',
        'standby' => 'Disponibilidad',
        'other' => 'Otro',
    ],
    // Projektvorschläge für offene Zeitblöcke (MVP-923).
    'suggestion' => [
        'source' => [
            'order' => 'Sugerencia: pedido «:title»',
            'day' => 'Sugerencia: hoy «:title»',
            'recent' => 'Sugerencia: último registrado',
        ],
        'book_all' => 'Registrar :count sugerencia|Registrar las :count sugerencias',
        'booked' => ':count bloque de tiempo registrado.|:count bloques de tiempo registrados.',
    ],
];
