<?php
/*
 * Created on   : Mon Nov 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SlaDeadlinesPending.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Scheduling\Guards;

use App\Models\ServiceTicket\ServiceTicket;
use App\Scheduling\Contracts\JobGuard;

/** SLA-Fristen (tickets:scan-sla-breaches): nur, wenn ein offenes Ticket eine verstrichene, noch nicht vermerkte Frist hat — derselbe Scope wie der Befehl. */
final class SlaDeadlinesPending implements JobGuard {
    public function shouldRun(): bool {
        return ServiceTicket::query()->slaBreachPending(now())->exists();
    }
}
