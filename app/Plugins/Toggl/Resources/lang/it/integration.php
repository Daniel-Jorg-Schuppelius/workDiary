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
        'entries_locked' => ':n registrazioni ricadono in un mese approvato — non registrate. Sono elencate nella posta in arrivo delle integrazioni; dopo la riapertura del mese, una nuova importazione le acquisisce.',
    ],
    'ownership' => [
        'migration_refused' => 'Clienti e fornitori sono gestiti da :owner. La migrazione quindi non crea il cliente «:name»: lo crei lì e sincronizzi, oppure assegni l’area di lavoro a un cliente esistente.',
    ],
];
