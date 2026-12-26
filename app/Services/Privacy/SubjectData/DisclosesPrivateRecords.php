<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DisclosesPrivateRecords.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use Illuminate\Database\Eloquent\Model;

/**
 * Abschnitt, der private Einträge anderer in die Auskunft aufnimmt (Feature 209):
 * persönliche Adressbücher, private Notizen. Der Exporter benachrichtigt die
 * Eigentümer ohne Inhalt und protokolliert nur Anzahlen.
 */
interface DisclosesPrivateRecords {
    /**
     * Eigentümer der offengelegten privaten Einträge — die betroffene Person selbst nie.
     *
     * @return array<int, int> Nutzer-ID → Anzahl
     */
    public function privateRecordOwners(Model $subject): array;
}
