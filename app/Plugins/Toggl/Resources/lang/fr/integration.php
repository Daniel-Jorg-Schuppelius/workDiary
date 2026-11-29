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
        'entries_locked' => ':n saisies se trouvent dans un mois validé — non enregistrées. Elles figurent dans la boîte de réception des intégrations ; une fois le mois rouvert, un nouvel import les reprend.',
    ],
    'ownership' => [
        'migration_refused' => 'Les clients et fournisseurs sont gérés par :owner. La migration ne crée donc pas le client « :name » — créez-le là-bas et synchronisez, ou affectez l’espace de travail à un client existant.',
    ],
];
