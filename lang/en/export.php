<?php
/*
 * Created on   : Mon Jun 01 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : export.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

return [
    'entity' => [
        'customers' => 'Customers',
        'projects' => 'Projects',
        'users' => 'Users',
        'materials' => 'Materials',
        'scheduled_shifts' => 'Shift schedules',
        'text_blocks' => 'Text blocks',
        'tours' => 'Tours',
    ],

    'format' => [
        'csv' => 'CSV',
        'xlsx' => 'Excel (XLSX)',
    ],

    'state' => [
        'preparing' => 'Preparing',
        'ready' => 'Ready',
        'failed' => 'Failed',
    ],
];
