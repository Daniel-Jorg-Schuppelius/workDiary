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
        'entries_locked' => ':n registros corresponden a un mes aprobado: no se han registrado. Figuran en la bandeja de entrada de integraciones; tras reabrir el mes, una nueva importación los adopta.',
    ],
    'ownership' => [
        'migration_refused' => 'Los clientes y proveedores los gestiona :owner. Por ello, la migración no crea el cliente «:name»: créelo allí y sincronice, o asigne el espacio de trabajo a un cliente existente.',
    ],
];
