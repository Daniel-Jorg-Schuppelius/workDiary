<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RunMailMigrationJob.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\MailClient;

use App\Enums\MailClient\MailMigrationStatus;
use App\Jobs\Contracts\ModuleJob;
use App\Models\MailClient\MailMigrationRun;
use App\Services\MailClient\Migration\MailMigrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUniqueUntilProcessing, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\{Cache, Log};
use Throwable;

/**
 * Arbeitet einen Umstiegslauf in Blöcken ab (Feature 209, MVP-2091) und
 * reiht sich neu ein, solange Einträge offen sind. Je Lauf arbeitet höchstens
 * ein Auftrag; die Sperre fällt vor dem Neueinreihen, damit der Nachfolger sie
 * bekommt — auch mit dem `sync`-Treiber.
 */
final class RunMailMigrationJob implements ModuleJob, ShouldBeUniqueUntilProcessing, ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Länger als ein Block läuft, damit ein abgebrochener Worker die Sperre nicht dauerhaft hält. */
    private const int LOCK_SECONDS = 600;

    public int $tries = 1;

    public int $timeout = 540;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $runId) {}

    public function uniqueId(): string {
        return (string) $this->runId;
    }

    public function organizationId(): ?int {
        $id = MailMigrationRun::query()->withoutGlobalScopes()->whereKey($this->runId)->value('organization_id');

        return $id !== null ? (int) $id : null;
    }

    public function handle(MailMigrationService $migrations): void {
        $lock = Cache::lock('mailclient-migration:' . $this->runId, self::LOCK_SECONDS);
        if (! $lock->get()) {
            return;
        }
        try {
            $more = $migrations->process($this->runId);
        } finally {
            $lock->release();
        }
        if ($more) {
            self::dispatch($this->runId);
        }
    }

    /** Der Lauf hält an und lässt sich fortsetzen; protokolliert wird nur die Klasse. */
    public function failed(?Throwable $e): void {
        Log::warning('mailclient.migration.job_failed', ['run' => $this->runId, 'exception' => $e !== null ? $e::class : null]);
        MailMigrationRun::query()->withoutGlobalScopes()
            ->whereKey($this->runId)
            ->where('status', MailMigrationStatus::Running->value)
            ->update(['status' => MailMigrationStatus::Paused->value, 'error_code' => 'unexpected']);
    }
}
