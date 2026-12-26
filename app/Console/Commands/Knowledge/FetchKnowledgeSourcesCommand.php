<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FetchKnowledgeSourcesCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Knowledge;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Jobs\Knowledge\FetchKnowledgeSourcesJob;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Platform\Organization;
use App\Services\Knowledge\Radar\KnowledgeRadarService;
use Illuminate\Console\Command;

/**
 * Wissens-Radar (Feature 191, MVP-2078): je Organisation mit aktiven
 * Fachquellen einen Abruf-Auftrag in die Queue, mit `--sync` sofort.
 */
class FetchKnowledgeSourcesCommand extends Command {
    use IteratesModuleOrganizations;

    protected $signature = 'knowledge-sources:fetch
        {--organization= : Nur diese Organisation (ID)}
        {--sync : Sofort abrufen statt über die Queue}';

    protected $description = 'Fachquellen des Wissens-Radars abrufen (ein Auftrag je Organisation)';

    public function handle(KnowledgeRadarService $radar): int {
        $sync = (bool) $this->option('sync');
        $queued = 0;
        $failures = $this->forEachOrganization(function (Organization $organization) use ($radar, $sync, &$queued): void {
            if (! KnowledgeSource::query()->where('organization_id', $organization->id)->where('is_active', true)->exists()) {
                return;
            }
            if ($sync) {
                $result = $radar->fetchOrganization($organization);
                $this->line(sprintf('Organisation #%d: %d Quelle(n), %d neue Treffer, %d gestört.', $organization->id, $result['sources'], $result['hits'], $result['failed']));
            } else {
                FetchKnowledgeSourcesJob::dispatch((int) $organization->id);
            }
            $queued++;
        });
        $this->info(sprintf('%d Organisation(en) %s.', $queued, $sync ? 'abgerufen' : 'eingeplant'));

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
