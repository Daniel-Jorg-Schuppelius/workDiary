<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FetchKnowledgeSourcesJob.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\Knowledge;

use App\Jobs\Contracts\ModuleJob;
use App\Models\Platform\Organization;
use App\Services\Knowledge\Radar\KnowledgeRadarService;
use App\Support\OrganizationContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Wissens-Radar (Feature 191, MVP-2078): ruft die aktiven Fachquellen einer
 * Organisation ab. Ein Auftrag je Organisation; ein langsamer Anbieter hält
 * die anderen Organisationen nicht auf.
 */
final class FetchKnowledgeSourcesJob implements ModuleJob, ShouldBeUnique, ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $organizationId) {}

    public function organizationId(): int {
        return $this->organizationId;
    }

    public function uniqueId(): string {
        return 'knowledge-radar:' . $this->organizationId;
    }

    public function handle(KnowledgeRadarService $radar): void {
        $organization = Organization::query()->find($this->organizationId);
        if (! $organization instanceof Organization) {
            return;
        }
        OrganizationContext::run($organization, static fn (): array => $radar->fetchOrganization($organization));
    }
}
