<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SyncMailAccountJob.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\MailClient;

use App\Enums\MailClient\MailSyncOutcome;
use App\Jobs\Concerns\RetriesTransientFailures;
use App\Jobs\Contracts\ModuleJob;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\User;
use App\Services\MailClient\MailSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Abgleich eines Postfachs im Hintergrund (Feature 209, MVP-2038), eingereiht
 * von `mailclient:sync` oder über „Jetzt abrufen“. Je Konto steht höchstens
 * ein Auftrag in der Warteschlange und läuft höchstens einer. Drosselung und
 * Ausfall des Anbieters versucht der Auftrag später erneut; eine abgelehnte
 * Anmeldung nicht — der Abgleich setzt das Konto dann auf „Anmeldung nötig“,
 * und erst eine neue Anmeldung gibt es wieder frei.
 */
final class SyncMailAccountJob implements ModuleJob, ShouldBeUnique, ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use RetriesTransientFailures;

    /** Fehlercodes aus `MailProviderException::errorCode()`, nach denen ein späterer Versuch Aussicht hat. */
    private const array RETRYABLE_ERRORS = ['rate_limited', 'unavailable'];

    /** Länger als ein Versuch läuft, damit ein abgebrochener Worker die Sperre nicht dauerhaft hält. */
    private const int RUN_LOCK_SECONDS = 360;

    /** Warteschlangensperre über alle Versuche samt Wartezeiten. */
    public int $uniqueFor = 1800;

    /**
     * @param  int|null  $requestedByUserId  Person hinter „Jetzt abrufen“; der Abgleich prüft ihre Mitgliedschaft vor jeder Seite neu
     */
    public function __construct(
        public readonly int $accountId,
        public readonly ?int $requestedByUserId = null,
    ) {}

    public function uniqueId(): string {
        return (string) $this->accountId;
    }

    /** @return list<object> */
    public function middleware(): array {
        return [(new WithoutOverlapping('mailclient-sync:' . $this->accountId))->dontRelease()->expireAfter(self::RUN_LOCK_SECONDS)];
    }

    public function organizationId(): ?int {
        $id = MailAccount::query()->withoutGlobalScopes()->whereKey($this->accountId)->value('organization_id');

        return $id !== null ? (int) $id : null;
    }

    public function handle(MailSyncService $sync): void {
        $account = MailAccount::query()->withoutGlobalScopes()->find($this->accountId);
        if (! $account instanceof MailAccount) {
            return;
        }
        $requestedBy = null;
        if ($this->requestedByUserId !== null) {
            $requestedBy = User::query()->withoutGlobalScopes()->find($this->requestedByUserId);
            if (! $requestedBy instanceof User) {
                return;
            }
        }

        $report = $sync->syncAccount($account, $requestedBy);
        if ($report->outcome === MailSyncOutcome::Failed && in_array($report->errorCode, self::RETRYABLE_ERRORS, true) && $this->attempts() < $this->tries) {
            $delays = $this->backoff();
            $this->release($delays[min($this->attempts(), count($delays)) - 1]);
        }
    }
}
