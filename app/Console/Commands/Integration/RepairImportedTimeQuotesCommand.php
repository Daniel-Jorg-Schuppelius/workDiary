<?php
/*
 * Created on   : Thu Dec 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RepairImportedTimeQuotesCommand.php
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
use App\Plugins\Support\{ImportedTimeEntry, MatchingTimeImportService};
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Einmalige Bereinigung (MVP-2121): Bis MVP-2113 übernahmen die CSV-Zeitimporte
 * Anführungszeichen aus gequoteten Feldern verdoppelt in die Beschreibung. Angefasst
 * werden nur Zeiten mit CSV-Referenz; abgerechnete, solche an einem Stundenzettel und
 * Zeiten in einem freigegebenen Monat werden genannt und bleiben.
 */
class RepairImportedTimeQuotesCommand extends Command {
    use IteratesOrganizations;

    private const string ESCAPED = '""';

    protected $signature = 'integration:repair-imported-time-quotes ' . self::ORGANIZATION_OPTION . '
        {--dry-run : Nur anzeigen, nichts schreiben}';

    protected $description = 'Setzt verdoppelte Anführungszeichen in der Beschreibung per CSV importierter Zeiten zurück (Altbestand vor MVP-2113). Zuerst mit --dry-run prüfen.';

    /** @var array<int, User|null> */
    private array $owners = [];

    public function handle(MonthLockProbe $locks): int {
        $apply = ! (bool) $this->option('dry-run');
        $totals = ['fixed' => 0, 'locked' => 0, 'exported' => 0, 'timesheet' => 0, 'failed' => 0];

        $failures = $this->forEachOrganization(function (Organization $organization) use ($locks, $apply, &$totals): void {
            ExternalReference::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)
                ->where('external_type', MatchingTimeImportService::EXT_TYPE_ENTRY)
                ->where('external_id', 'like', ImportedTimeEntry::SOURCE_CSV . ':%')
                ->forReferenceableType(TimeEntry::class)
                ->orderBy('id')
                ->chunkById(200, function (Collection $references) use ($organization, $locks, $apply, &$totals): void {
                    /** @var array<int, string> $pluginByEntry */
                    $pluginByEntry = [];
                    foreach ($references as $reference) {
                        $source = is_array($reference->payload) ? ($reference->payload['source'] ?? null) : null;
                        if ($source === ImportedTimeEntry::SOURCE_CSV) {
                            $pluginByEntry[(int) $reference->referenceable_id] = (string) $reference->plugin_id;
                        }
                    }
                    if ($pluginByEntry === []) {
                        return;
                    }

                    $entries = TimeEntry::query()->withoutGlobalScopes()
                        ->where('organization_id', $organization->id)
                        ->whereIn('id', array_keys($pluginByEntry))
                        ->where('description', 'like', '%' . self::ESCAPED . '%')
                        ->orderBy('id')
                        ->get();
                    foreach ($entries as $entry) {
                        $result = $this->repair($entry, $locks, $apply);
                        $totals[$result['result']]++;
                        // Nur Art und ID: die Beschreibung kann Kundennamen tragen.
                        $this->line(sprintf(
                            'Organisation #%d · Zeit #%d (%s) · %s',
                            $organization->id,
                            $entry->id,
                            $pluginByEntry[(int) $entry->id],
                            match ($result['result']) {
                                'fixed' => $apply ? 'korrigiert' : 'würde korrigiert',
                                'locked' => 'bleibt: Monat freigegeben',
                                'exported' => 'bleibt: abgerechnet',
                                'timesheet' => 'bleibt: hängt an einem Stundenzettel',
                                default => 'Fehler: ' . ($result['error'] ?? 'unbekannt'),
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

    /** @return array{result: 'fixed'|'locked'|'exported'|'timesheet'|'failed', error?: string} */
    private function repair(TimeEntry $entry, MonthLockProbe $locks, bool $apply): array {
        if ((bool) $entry->exported) {
            return ['result' => 'exported'];
        }
        if ($entry->timesheet_id !== null) {
            return ['result' => 'timesheet'];
        }
        $owner = $this->owners[(int) $entry->user_id] ??= User::query()->withoutGlobalScopes()->find($entry->user_id);
        $day = $entry->date !== null ? CarbonImmutable::parse($entry->date->toDateString()) : null;
        if ($owner instanceof User && $day !== null && $locks->isPeriodLockedForUser($owner, $day)) {
            return ['result' => 'locked'];
        }
        if (! $apply) {
            return ['result' => 'fixed'];
        }

        try {
            DB::transaction(function () use ($entry): void {
                $locked = TimeEntry::query()->withoutGlobalScopes()->whereKey($entry->getKey())->lockForUpdate()->first();
                // Zwischen Lesen und Sperre geändert: der nächste Lauf entscheidet neu.
                if ($locked instanceof TimeEntry && $locked->description === $entry->description && ! $locked->exported && $locked->timesheet_id === null) {
                    $locked->forceFill(['description' => str_replace(self::ESCAPED, '"', (string) $locked->description)])->save();
                }
            });
        } catch (Throwable $e) {
            return ['result' => 'failed', 'error' => class_basename($e)];
        }

        return ['result' => 'fixed'];
    }
}
