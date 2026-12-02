<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReportStalledOutboxCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Integration;

use App\Enums\Integration\IntegrationOutboxStatus;
use App\Models\Integration\IntegrationOutboxEntry;
use App\Services\Integration\{IntegrationOutboxService, OutboxFailureCases};
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Queue};

/**
 * Meldet Outbox-Einträge als Fall im Integrations-Eingang, deren Zustelljob verloren ging (MVP-1907): sie hängen
 * ohne sichtbaren Ort auf „ausstehend“, „in Zustellung“ oder „fehlgeschlagen“ (wartet auf die Wiederholung). Sicher
 * nicht gesendet wurde nur, was noch kein Job angefasst hat. Mandantenübergreifender Wartungslauf.
 */
class ReportStalledOutboxCommand extends Command {
    private const int MIN_HOURS = 24;

    /** Längster Abstand zwischen zwei Versuchen samt Laufzeit: so viel jünger kann der wartende Job eines Eintrags sein. */
    private const int RETRY_SLACK_MINUTES = 15;

    protected $signature = 'integration:report-stalled-outbox
        {--hours=24 : Mindestalter in Stunden seit der letzten Änderung (nicht unter 24)}
        {--dry-run : Nur anzeigen, nichts ändern}';

    protected $description = 'Meldet hängende Outbox-Einträge (Zustelljob verloren) als Fall im Integrations-Eingang.';

    public function handle(IntegrationOutboxService $outbox, OutboxFailureCases $cases): int {
        $untouchedSince = $this->untouchedSince(max(self::MIN_HOURS, (int) $this->option('hours')));
        $dryRun = (bool) $this->option('dry-run');
        $reported = 0;

        $entries = IntegrationOutboxEntry::query()->withoutGlobalScopes()
            ->whereIn('status', [IntegrationOutboxStatus::Pending->value, IntegrationOutboxStatus::Processing->value, IntegrationOutboxStatus::Failed->value])
            ->where('updated_at', '<', $untouchedSince)
            ->lazyById(200);
        foreach ($entries as $entry) {
            $neverSent = $entry->status === IntegrationOutboxStatus::Pending && $entry->attempts === 0;
            $reason = (string) __('integration.outbox.stalled_reason', ['status' => $entry->status->label()]);
            $this->line(sprintf('Org #%d / %s / %s #%d: %s seit %s (%s).', $entry->organization_id, $entry->plugin_id, $entry->operation, $entry->id, $entry->status->value, $entry->updated_at?->toDateTimeString(), $neverSent ? 'nicht gesendet' : 'Ausgang unklar'));
            if ($dryRun) {
                $reported++;

                continue;
            }

            $reported += DB::transaction(static function () use ($outbox, $cases, $entry, $untouchedSince, $reason, $neverSent): int {
                if (! $outbox->giveUpStalled($entry, $untouchedSince, $reason)) {
                    return 0;
                }
                $cases->report($entry, $reason, $neverSent);

                return 1;
            });
        }

        $this->info(sprintf($dryRun ? 'Probelauf – %d hängende Einträge.' : 'Fertig – %d hängende Einträge gemeldet.', $reported));

        return self::SUCCESS;
    }

    /**
     * Steht die Queue selbst zurück (Server war aus, kein Worker), warten die Jobs noch und stellen später zu. Dann
     * gilt nur als verloren, was älter ist als der älteste wartende Job.
     */
    private function untouchedSince(int $hours): CarbonImmutable {
        $cutoff = CarbonImmutable::now()->subHours($hours);
        $oldest = Queue::connection()->creationTimeOfOldestPendingJob();
        if (! is_numeric($oldest)) {
            return $cutoff;
        }
        $waiting = CarbonImmutable::createFromTimestamp((int) $oldest)->subMinutes(self::RETRY_SLACK_MINUTES);

        return $waiting->lessThan($cutoff) ? $waiting : $cutoff;
    }
}
