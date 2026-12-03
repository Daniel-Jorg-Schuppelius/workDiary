<?php
/*
 * Created on   : Tue May 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MaintenanceDueScanCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Console\Commands\Asset;

use App\Models\Asset\MaintenancePlan;
use App\Services\Asset\MaintenanceDueService;
use App\Support\Query\DateRange;
use App\Support\Tz;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class MaintenanceDueScanCommand extends Command {
    protected $signature = 'maintenance:scan-due {--lookahead=0 : Zusätzliche Tage Vorlauf, die ebenfalls als fällig markiert werden}';

    protected $description = 'Scannt aktive Wartungspläne auf Fälligkeit, erzeugt konfigurierte Vorgänge und schreibt einen Audit-Trail.';

    public function handle(MaintenanceDueService $dueService): int {
        $lookahead = max(0, (int) $this->option('lookahead'));

        $due = 0;
        $created = 0;
        MaintenancePlan::query()
            ->where('is_active', true)
            ->whereNotNull('next_due_on')
            ->where('next_due_on', '<', DateRange::dayAfter(Tz::latestToday()->addDays($lookahead)))
            ->with('organization')
            ->chunkById(200, function (Collection $plans) use (&$due, &$created, $lookahead, $dueService): void {
                /** @var Collection<int, MaintenancePlan> $plans */
                foreach ($plans as $plan) {
                    $reference = Tz::today($plan->organization)->addDays($lookahead);
                    if (! $plan->isDue($reference)) {
                        continue;
                    }
                    $plan->audit('maintenance_plan.due_detected', [
                        'next_due_on' => $plan->next_due_on?->toDateString(),
                        'reference' => $reference->toDateString(),
                    ]);
                    $due++;

                    // Konfigurierten Vorgang erzeugen (idempotent je Fälligkeit).
                    if ($dueService->handleDue($plan)) {
                        $created++;
                    }
                }
            });

        $this->info(sprintf(
            '%d fällige Wartungsplan-Einträge erkannt, %d Vorgänge erzeugt (Vorlauf: %d Tage).',
            $due,
            $created,
            $lookahead,
        ));

        return self::SUCCESS;
    }
}
