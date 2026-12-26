<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientSendScheduledCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\MailClient;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Enums\MailClient\MailDispatchStatus;
use App\Models\MailClient\MailDispatch;
use App\Models\Platform\Organization;
use App\Services\MailClient\Send\MailDispatchService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Geplanter Versand (Feature 209, MVP-2090): reiht Aufträge ein, deren
 * Termin gekommen ist. Die Prüfung von Recht, Konto und Team-Lage folgt erst
 * im Job unmittelbar vor der Übergabe; ein doppeltes Einreihen ist harmlos.
 */
final class MailClientSendScheduledCommand extends Command {
    use IteratesModuleOrganizations;

    protected $signature = 'mailclient:send-scheduled ' . self::ORGANIZATION_OPTION;

    protected $description = 'Mailclient: geplante Mails zum Termin an die Warteschlange übergeben';

    public function handle(MailDispatchService $dispatches): int {
        $now = CarbonImmutable::now();
        $organizationIds = MailDispatch::query()->withoutGlobalScopes()
            ->where('status', MailDispatchStatus::Queued->value)
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [$now->subHours(MailDispatchService::MAX_LATENESS_HOURS), $now])
            ->distinct()
            ->pluck('organization_id')
            ->all();

        $queued = 0;
        $failures = $this->forEachOrganization(function (Organization $organization) use ($dispatches, $now, &$queued): void {
            foreach ($dispatches->dueScheduled((int) $organization->id, $now) as $dispatch) {
                $dispatches->enqueue($dispatch);
                $queued++;
            }
        }, scope: static fn (Builder $query) => $query->whereIn('id', $organizationIds));

        $this->info(sprintf('%d geplante Mails eingereiht.', $queued));

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
