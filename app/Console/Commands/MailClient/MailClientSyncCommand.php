<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientSyncCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\MailClient;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Enums\MailClient\MailAccountStatus;
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\Organization;
use App\Services\MailClient\Lifecycle\MailSyncSchedule;
use App\Services\MailClient\MailProviderRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reiht den Abgleich fälliger Postfächer ein (Feature 209, MVP-2038). Fällig
 * ist ein Konto nach {@see MailSyncSchedule} (Grundtakt, Backoff nach
 * Fehlschlägen). Abgerufen wird im {@see SyncMailAccountJob}, nie im Befehl selbst.
 */
final class MailClientSyncCommand extends Command {
    use IteratesModuleOrganizations;

    protected $signature = 'mailclient:sync ' . self::ORGANIZATION_OPTION;

    protected $description = 'Fällige Mailclient-Postfächer zum Abgleich einreihen (Grundtakt, Backoff nach Fehlschlägen)';

    public function handle(MailProviderRegistry $providers): int {
        $syncable = array_values(array_filter(MailAccountStatus::cases(), static fn (MailAccountStatus $status): bool => $status->allowsSync()));
        $organizationIds = MailAccount::query()->withoutGlobalScopes()->whereIn('status', $syncable)->distinct()->pluck('organization_id')->all();
        $now = CarbonImmutable::now();
        $queued = 0;

        $failures = $this->forEachOrganization(function (Organization $organization) use ($providers, $syncable, $now, &$queued): void {
            $available = $providers->available($organization);
            $accounts = MailAccount::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)
                ->whereIn('status', $syncable)
                ->orderBy('id')
                ->get();

            foreach ($accounts as $account) {
                if (! MailSyncSchedule::isDue($account, $now)) {
                    continue;
                }
                // Fehlt der Anbieter und ist das am Konto schon vermerkt, änderte ein Lauf nichts.
                if (! isset($available[(string) $account->provider]) && $account->last_sync_error === 'provider_unavailable') {
                    continue;
                }
                SyncMailAccountJob::dispatch((int) $account->id);
                $queued++;
            }
        }, scope: static fn (Builder $query) => $query->whereIn('id', $organizationIds));

        $this->info(sprintf('%d Postfächer zum Abgleich eingereiht.', $queued));

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
