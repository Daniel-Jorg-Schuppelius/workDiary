<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RepairImportedTimeDatesCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Integration;

use App\Console\Concerns\IteratesOrganizations;
use App\Models\Integration\ExternalReference;
use App\Models\Platform\{Organization, User};
use App\Models\Time\TimeEntry;
use App\Plugins\Support\Contracts\MonthLockProbe;
use App\Plugins\Support\MatchingTimeImportService;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Einmalige Reparatur: importierte Zeiten, deren `date` nicht der Ortstag
 * ihres Beginns ist. Bis MVP-1841 zog der Nachzug einer im Fremdsystem
 * verschobenen Zeit nur die Uhrzeit nach. Angefasst werden nur Einträge aus
 * einem Import mit Uhrzeiten (Referenz mit Quelle, nicht `push`); Zeiten in
 * einem freigegebenen Monat, abgerechnete und solche an einem Stundenzettel
 * werden genannt und bleiben.
 */
class RepairImportedTimeDatesCommand extends Command {
    use IteratesOrganizations;

    private const string SOURCE_PUSH = 'push';

    protected $signature = 'integration:repair-imported-time-dates ' . self::ORGANIZATION_OPTION . '
        {--dry-run : Nur anzeigen, nichts schreiben}';

    protected $description = 'Setzt das Datum importierter Zeiten auf den Ortstag ihres Beginns (Altbestand vor MVP-1841). Zuerst mit --dry-run prüfen.';

    /** @var array<int, User|null> */
    private array $owners = [];

    public function handle(MonthLockProbe $locks): int {
        $apply = ! (bool) $this->option('dry-run');
        $totals = ['fixed' => 0, 'locked' => 0, 'exported' => 0, 'timesheet' => 0, 'failed' => 0];

        $failures = $this->forEachOrganization(function (Organization $organization) use ($locks, $apply, &$totals): void {
            $timezone = Tz::ofOrganization($organization);
            $seen = [];

            ExternalReference::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)
                ->where('external_type', MatchingTimeImportService::EXT_TYPE_ENTRY)
                ->forReferenceableType(TimeEntry::class)
                ->orderBy('id')
                ->chunkById(200, function (Collection $references) use ($organization, $timezone, $locks, $apply, &$totals, &$seen): void {
                    /** @var array<int, string> $pluginByEntry */
                    $pluginByEntry = [];
                    foreach ($references as $reference) {
                        $source = is_array($reference->payload) ? ($reference->payload['source'] ?? null) : null;
                        $entryId = (int) $reference->referenceable_id;
                        // Ohne Quelle: Dauer-Importe (Tag und Dauer führt das Fremdsystem). `push`: hier erfasst, das Datum stammt aus der Erfassung.
                        if (is_string($source) && $source !== '' && $source !== self::SOURCE_PUSH && ! isset($seen[$entryId])) {
                            $pluginByEntry[$entryId] = (string) $reference->plugin_id;
                            $seen[$entryId] = true;
                        }
                    }
                    if ($pluginByEntry === []) {
                        return;
                    }

                    $entries = TimeEntry::query()->withoutGlobalScopes()
                        ->where('organization_id', $organization->id)
                        ->whereIn('id', array_keys($pluginByEntry))
                        ->whereNotNull('started_at')
                        ->orderBy('id')
                        ->get();
                    foreach ($entries as $entry) {
                        $outcome = $this->repair($entry, $timezone, $locks, $apply);
                        if ($outcome === null) {
                            continue;
                        }
                        $totals[$outcome['result']]++;
                        $this->line(sprintf(
                            'Organisation #%d · Zeit #%d (%s) · %s → %s · %s',
                            $organization->id,
                            $entry->id,
                            $pluginByEntry[(int) $entry->id],
                            $outcome['from'],
                            $outcome['to'],
                            match ($outcome['result']) {
                                'fixed' => $apply ? 'korrigiert' : 'würde korrigiert',
                                'locked' => 'bleibt: Monat freigegeben',
                                'exported' => 'bleibt: abgerechnet',
                                'timesheet' => 'bleibt: hängt an einem Stundenzettel',
                                default => 'Fehler: ' . ($outcome['error'] ?? 'unbekannt'),
                            },
                        ));
                    }
                });
        });

        $this->info(sprintf(
            '%d Zeit(en) %s; unverändert: %d in freigegebenen Monaten, %d abgerechnet, %d an Stundenzetteln, %d mit Fehler.',
            $totals['fixed'],
            $apply ? 'korrigiert' : 'zu korrigieren (Probelauf, nichts geschrieben)',
            $totals['locked'],
            $totals['exported'],
            $totals['timesheet'],
            $totals['failed'],
        ));

        return $failures === 0 && $totals['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{result: 'fixed'|'locked'|'exported'|'timesheet'|'failed', from: string, to: string, error?: string}|null null = Datum stimmt */
    private function repair(TimeEntry $entry, string $timezone, MonthLockProbe $locks, bool $apply): ?array {
        if ($entry->started_at === null) {
            return null;
        }
        $day = CarbonImmutable::instance($entry->started_at)->setTimezone($timezone)->startOfDay();
        $current = $entry->date?->toDateString();
        if ($current === $day->toDateString()) {
            return null;
        }
        $outcome = ['from' => $current ?? '—', 'to' => $day->toDateString()];

        if ((bool) $entry->exported) {
            return ['result' => 'exported'] + $outcome;
        }
        if ($entry->timesheet_id !== null) {
            return ['result' => 'timesheet'] + $outcome;
        }
        $owner = $this->owners[(int) $entry->user_id] ??= User::query()->withoutGlobalScopes()->find($entry->user_id);
        $booked = $current !== null ? CarbonImmutable::parse($current) : null;
        if ($owner instanceof User && ($locks->isPeriodLockedForUser($owner, $day) || ($booked !== null && $locks->isPeriodLockedForUser($owner, $booked)))) {
            return ['result' => 'locked'] + $outcome;
        }
        if (! $apply) {
            return ['result' => 'fixed'] + $outcome;
        }

        try {
            DB::transaction(function () use ($entry, $day): void {
                $locked = TimeEntry::query()->withoutGlobalScopes()->whereKey($entry->getKey())->lockForUpdate()->first();
                // Zwischen Lesen und Sperre geändert: der nächste Lauf entscheidet neu.
                if ($locked instanceof TimeEntry && $entry->started_at !== null && $locked->started_at?->equalTo($entry->started_at) && ! $locked->exported && $locked->timesheet_id === null) {
                    $locked->forceFill(['date' => $day->toDateString()])->save();
                }
            });
        } catch (Throwable $e) {
            return ['result' => 'failed', 'error' => class_basename($e)] + $outcome;
        }

        return ['result' => 'fixed'] + $outcome;
    }
}
