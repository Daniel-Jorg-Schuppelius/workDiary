<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReopenRepairReturnsCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Claims;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Enums\Claims\{ClaimRmaDisposition, ClaimRmaStatus};
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Platform\Organization;
use App\Services\Claims\ClaimRmaService;
use Illuminate\Console\Command;

/**
 * Rücksendungen mit „Reparatur“ aus der Zeit vor MVP-1902: die Entscheidung
 * schloss sie ab, die Ware blieb in Quarantäne und war nicht mehr entscheidbar.
 * Der Befehl setzt sie auf „In Reparatur“, solange ihre Ware noch in Quarantäne
 * steht. Er bucht nichts und ist idempotent.
 */
final class ReopenRepairReturnsCommand extends Command {
    use IteratesModuleOrganizations;

    protected $signature = 'claims:returns:reopen-repairs
        {--dry-run : Nur anzeigen, was wieder geöffnet würde}
        ' . self::ORGANIZATION_OPTION;

    protected $description = 'Öffnet mit „Reparatur“ abgeschlossene Rücksendungen, deren Ware noch in Quarantäne liegt (MVP-1902)';

    public function handle(ClaimRmaService $service): int {
        $dryRun = (bool) $this->option('dry-run');
        $rows = [];

        $failures = $this->forEachOrganization(function (Organization $organization) use ($service, $dryRun, &$rows): void {
            $returns = ClaimRmaReturn::query()
                ->where('organization_id', $organization->id)
                ->where('status', ClaimRmaStatus::Completed->value)
                ->where('disposition', ClaimRmaDisposition::Repair->value)
                ->orderBy('id')
                ->get();
            foreach ($returns as $rma) {
                if ($service->reopenRepair($rma, ! $dryRun)) {
                    $rows[] = ['#' . $organization->id, (string) $rma->rma_number, $dryRun ? 'würde wieder geöffnet' : 'wieder geöffnet'];
                }
            }
        });

        if ($rows === []) {
            $this->info('Keine Rücksendung nach „Reparatur“ mit Ware in Quarantäne.');
        } else {
            $this->table(['Organisation', 'Rücksendung', 'Ergebnis'], $rows);
        }
        if ($dryRun) {
            $this->line('Probelauf — geöffnet wird erst ohne --dry-run.');
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
