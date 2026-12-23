<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OffersExternalIntake.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Sales\Intake\Contracts;

/**
 * Optional zu {@see IntakeCheckPackage} (Feature 219, MVP-2075): Felder und
 * Unterlagen, die der Interessent über den befristeten Link selbst ausfüllt.
 * Prüfung, Risiko und Entscheidung gehören nie dazu; ein Paket ohne diese
 * Angabe bietet außen nichts an.
 */
interface OffersExternalIntake {
    /**
     * Schlüssel ohne Paketpräfix, Unterlagen als `doc_<schlüssel>`.
     *
     * @return list<string>
     */
    public function externalFields(): array;
}
