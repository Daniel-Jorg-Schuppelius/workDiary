<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientPruneMigrationsCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\MailClient;

use App\Enums\MailClient\MailMigrationStatus;
use App\Models\MailClient\MailMigrationRun;
use App\Modules\Attributes\RunsWhenModuleInactive;
use App\Services\MailClient\Migration\{MailMigrationFiles, MailMigrationService};
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\{Builder, Collection};

/**
 * Räumt Umstiegsläufe ab (Feature 209, MVP-2091): abgeschlossene nach
 * {@see FINISHED_DAYS} Tagen, liegengebliebene (vorbereitet, angehalten,
 * unvollständig oder ohne Fortschritt laufend) nach {@see STALE_DAYS} Tagen,
 * dazu Rohdateien ohne Eintrag.
 * Übernommenes bleibt; es gehört dann seinem Bereich.
 */
#[RunsWhenModuleInactive('Löschung: Vorschau und Rohdateien eines Umstiegs sind Mailinhalt auf Zeit und werden auch bei abgeschaltetem Modul entfernt (Datensparsamkeit).')]
final class MailClientPruneMigrationsCommand extends Command {
    public const int FINISHED_DAYS = 30;

    public const int STALE_DAYS = 14;

    private const int ORPHAN_GRACE_HOURS = 24;

    protected $signature = 'mailclient:prune-migrations {--organization= : Nur diese Organisation (ID)}';

    protected $description = 'Umstiegsläufe des Mailclients und ihre Dateien nach Frist löschen';

    public function handle(MailMigrationService $migrations, MailMigrationFiles $files): int {
        $only = NumberHelper::toIntOrNull($this->option('organization'));
        $now = CarbonImmutable::now();
        $runs = 0;

        MailMigrationRun::query()->withoutGlobalScopes()
            ->when($only !== null, static fn (Builder $q) => $q->where('organization_id', $only))
            ->where(static fn (Builder $q) => $q
                ->where(static fn (Builder $w) => $w->where('status', MailMigrationStatus::Completed->value)->where('finished_at', '<', $now->subDays(self::FINISHED_DAYS)))
                ->orWhere(static fn (Builder $w) => $w->whereIn('status', [MailMigrationStatus::Prepared->value, MailMigrationStatus::Running->value, MailMigrationStatus::Paused->value, MailMigrationStatus::Incomplete->value])
                    ->where('updated_at', '<', $now->subDays(self::STALE_DAYS))))
            ->chunkById(100, function (Collection $chunk) use ($migrations, &$runs): void {
                foreach ($chunk as $run) {
                    $migrations->discard($run);
                    $runs++;
                }
            });

        $orphans = 0;
        foreach ($files->organizationIds() as $organizationId) {
            if ($only === null || $organizationId === $only) {
                $orphans += $files->pruneOrphans($organizationId, $now->subHours(self::ORPHAN_GRACE_HOURS));
            }
        }

        $this->info(sprintf('%d Umstiegsläufe und %d verwaiste Dateien gelöscht.', $runs, $orphans));

        return self::SUCCESS;
    }
}
