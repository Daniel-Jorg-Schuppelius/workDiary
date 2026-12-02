<?php
/*
 * Created on   : Fri Jun 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CycleCountsCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Models\Inventory\Warehouse;
use App\Models\Platform\Organization;
use App\Modules\Attributes\BelongsToModule;
use App\Services\Inventory\{CycleCountPlanner, StocktakeService};
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Terminierte zyklische Inventur (Feature 048, E6). Eröffnet je Lager eine
 * Zählung der fälligen ABC-Klasse (A häufig, C selten). Für den Scheduler
 * gedacht – z. B. A wöchentlich, B monatlich, C quartalsweise.
 */
#[BelongsToModule('inventory')]
class CycleCountsCommand extends Command {
    use IteratesModuleOrganizations;

    protected $signature = 'inventory:cycle-counts {--class=A : ABC-Klasse (A/B/C)} {--org= : Organisations-ID (sonst alle)}';

    protected $description = 'Eröffnet zyklische Inventuren je Lager für die fällige ABC-Klasse';

    public function handle(CycleCountPlanner $planner, StocktakeService $stocktake): int {
        $class = strtoupper((string) $this->option('class'));

        $opened = 0;
        foreach ($this->organizationsToProcess('org') as $organization) {
            $this->withOrganizationContext($organization, function (Organization $organization) use ($planner, $stocktake, $class, &$opened): void {
                foreach (Warehouse::query()->where('organization_id', $organization->id)->get() as $warehouse) {
                    $due = $planner->dueVariants($warehouse, [$class]);
                    // Was eine offene Zählung schon umfasst, wartet bis zum nächsten Lauf.
                    $variantIds = $due === [] ? [] : $stocktake->withoutOpenCounts($warehouse, $due);
                    if ($variantIds === []) {
                        if ($due !== []) {
                            $this->line(sprintf('Org #%d / %s: Zyklus %s übersprungen – offene Zählung.', $organization->id, $warehouse->name, $class));
                        }
                        continue;
                    }
                    try {
                        $stocktake->openCycle($warehouse, $variantIds);
                    } catch (RuntimeException $e) {
                        $this->warn(sprintf('Org #%d / %s: %s', $organization->id, $warehouse->name, $e->getMessage()));
                        continue;
                    }
                    $opened++;
                    $this->line(sprintf('Org #%d / %s: Zyklus %s (%d Varianten).', $organization->id, $warehouse->name, $class, count($variantIds)));
                }
            });
        }

        $this->info(sprintf('Fertig – %d Zählung(en) eröffnet.', $opened));

        return self::SUCCESS;
    }
}
