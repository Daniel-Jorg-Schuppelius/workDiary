<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderStackNavigationCondition.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Distribution;

use App\Models\Platform\{Organization, User};
use App\Services\Navigation\Contracts\NavigationCondition;

/** Stapel „Zu vergeben“ (Feature 212) nur mit eingeschaltetem Schalter und dem Recht zu nehmen. */
final class OrderStackNavigationCondition implements NavigationCondition {
    public function __construct(private readonly OrderStack $stack) {}

    public function key(): string {
        return 'diary.order-stack';
    }

    public function passes(?User $user, ?Organization $organization): bool {
        return $user !== null && $organization !== null && $this->stack->availableFor($user, $organization);
    }
}
