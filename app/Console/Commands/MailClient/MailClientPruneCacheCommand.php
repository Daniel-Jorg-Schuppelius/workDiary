<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientPruneCacheCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\MailClient;

use App\Models\MailClient\MailAccount;
use App\Modules\Attributes\RunsWhenModuleInactive;
use App\Services\MailClient\Lifecycle\MailCacheRetention;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Hält den Mail-Zwischenspeicher aller Konten in den Grenzen aus
 * `config/mailclient.php` (Feature 209, MVP-2045, {@see MailCacheRetention}).
 */
#[RunsWhenModuleInactive('Löschung: der Zwischenspeicher fremder Postfächer wird nach seinen Fristen auch bei abgeschaltetem Modul verkleinert (Datensparsamkeit).')]
final class MailClientPruneCacheCommand extends Command {
    protected $signature = 'mailclient:prune-cache {--organization= : Nur diese Organisation (ID)}';

    protected $description = 'Mailclient-Zwischenspeicher auf die Aufbewahrungsgrenzen zurückschneiden';

    public function handle(MailCacheRetention $retention): int {
        $only = NumberHelper::toIntOrNull($this->option('organization'));
        $now = CarbonImmutable::now();
        $totals = ['messages' => 0, 'bodies' => 0, 'attachments' => 0];
        $failures = 0;

        MailAccount::query()->withoutGlobalScopes()
            ->when($only !== null, static fn ($query) => $query->where('organization_id', $only))
            ->chunkById(100, function (Collection $accounts) use ($retention, $now, &$totals, &$failures): void {
                foreach ($accounts as $account) {
                    try {
                        foreach ($retention->prune($account, $now) as $key => $count) {
                            $totals[$key] += $count;
                        }
                    } catch (Throwable $e) {
                        // Ein Konto darf die übrigen nicht aufhalten; der Text nennt keinen Mailinhalt.
                        $failures++;
                        report($e);
                    }
                }
            });

        $links = $retention->pruneInvitationLinks($only, $now);

        $this->info(sprintf('%d Nachrichten, %d Texte und %d Anhangslisten aus dem Zwischenspeicher entfernt, %d Einladungszuordnungen ohne Termin.', $totals['messages'], $totals['bodies'], $totals['attachments'], $links));

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
