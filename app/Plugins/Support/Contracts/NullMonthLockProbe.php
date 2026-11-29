<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NullMonthLockProbe.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Support\Contracts;

use App\Models\Platform\User;
use Carbon\CarbonImmutable;

/** Ohne Zeiterfassung gibt es keine Monatsfreigabe — nichts ist gesperrt. */
final class NullMonthLockProbe implements MonthLockProbe {
    public function isPeriodLockedForUser(User $user, CarbonImmutable $day): bool {
        return false;
    }
}
