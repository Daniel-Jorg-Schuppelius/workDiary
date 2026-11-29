<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MonthLockProbe.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Support\Contracts;

use App\Models\Platform\User;
use Carbon\CarbonImmutable;

/**
 * Monatssperre für die Zeit-Importe ({@see \App\Plugins\Support\GuardsLockedMonths}):
 * definiert von der Integration, gebunden von der Zeiterfassung
 * (`MonthClosureService`).
 */
interface MonthLockProbe {
    /** Liegt der lokale Kalendertag für die Person in einem freigegebenen Monat? */
    public function isPeriodLockedForUser(User $user, CarbonImmutable $day): bool;
}
