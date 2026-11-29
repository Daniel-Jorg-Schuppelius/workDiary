<?php
/*
 * Created on   : Wed Nov 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : integration.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'export_import' => [
        'entries_locked' => ':n entries fall into an approved month — not booked. They are listed in the integration inbox; after the month is reopened, a repeated import adopts them.',
    ],
    'ownership' => [
        'migration_refused' => 'Customers and suppliers are led by :owner. The migration therefore does not create the customer “:name” — create it there and synchronise, or assign the workspace to an existing customer.',
    ],
];
