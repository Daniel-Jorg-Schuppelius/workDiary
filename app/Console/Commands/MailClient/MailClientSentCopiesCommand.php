<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientSentCopiesCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\MailClient;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Enums\MailClient\{MailDispatchStatus, MailSentCopyStatus};
use App\Models\MailClient\MailDispatch;
use App\Models\Platform\Organization;
use App\Services\MailClient\Send\{MailDispatchService, SentMimeStore};
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Nacharbeit des Versands (Feature 209, MVP-2041): Ungeklärte Aufträge, deren
 * Message-ID im Gesendet-Ordner aufgetaucht ist, gelten als angenommen;
 * gescheiterte Ablagen der Gesendet-Kopie werden mit wachsendem Abstand
 * wiederholt — nie die Zustellung. Gesicherte Mails ohne Ablage verfallen
 * nach einer Frist, verwaiste Dateien werden gelöscht; beides auch bei
 * abgeschaltetem Modul (Datensparsamkeit).
 */
final class MailClientSentCopiesCommand extends Command {
    use IteratesModuleOrganizations;

    /** So lange bleibt eine gesendete Mail für die Ablage gesichert. */
    private const int KEEP_DAYS = 7;

    /** Schonfrist für Dateien ohne Auftrag: Das Sichern kann gerade laufen. */
    private const int ORPHAN_GRACE_HOURS = 24;

    protected $signature = 'mailclient:sent-copies ' . self::ORGANIZATION_OPTION;

    protected $description = 'Mailclient: ungeklärte Versände über den Gesendet-Ordner klären, Gesendet-Kopien nachträglich ablegen, gesicherte Mails aufräumen';

    public function handle(MailDispatchService $dispatches, SentMimeStore $mimes): int {
        $now = CarbonImmutable::now();
        $expired = $dispatches->expireStoredMail($now->subDays(self::KEEP_DAYS));
        $pruned = 0;
        foreach ($mimes->organizationIds() as $organizationId) {
            $pruned += $mimes->pruneOrphans($organizationId, $now->subHours(self::ORPHAN_GRACE_HOURS));
        }

        $organizationIds = MailDispatch::query()->withoutGlobalScopes()
            ->where(static fn (Builder $q) => $q->where(static fn (Builder $u) => $u->where('status', MailDispatchStatus::Unknown->value)->whereNull('resolved_at'))
                ->orWhere(static fn (Builder $a) => $a->where('status', MailDispatchStatus::Accepted->value)
                    ->whereIn('sent_copy_status', [MailSentCopyStatus::Pending->value, MailSentCopyStatus::Failed->value])))
            ->distinct()
            ->pluck('organization_id')
            ->all();
        $resolved = 0;
        $queued = 0;
        $failures = $this->forEachOrganization(function (Organization $organization) use ($dispatches, $now, &$resolved, &$queued): void {
            $resolved += $dispatches->resolveFromSentFolder(organizationId: (int) $organization->id);
            foreach ($dispatches->dueCopies((int) $organization->id, $now) as $dispatch) {
                $dispatches->enqueue($dispatch);
                $queued++;
            }
        }, scope: static fn (Builder $query) => $query->whereIn('id', $organizationIds));

        $this->info(sprintf('%d Versände über den Gesendet-Ordner geklärt, %d Ablagen eingereiht, %d gesicherte Mails verfallen, %d verwaiste Dateien gelöscht.', $resolved, $queued, $expired, $pruned));

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
