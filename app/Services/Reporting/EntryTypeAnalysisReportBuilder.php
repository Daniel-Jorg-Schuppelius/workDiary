<?php
/*
 * Created on   : Mon Jun 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EntryTypeAnalysisReportBuilder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Reporting;

use App\Enums\OpenIssue\OpenIssueStatus;
use App\Enums\Protocol\ProtocolType;
use App\Models\Claims\ClaimCase;
use App\Models\Classification\{Classification, EntryType};
use App\Models\Diary\{DiaryEntry, OpenIssue};
use App\Models\Protocol\Protocol;
use App\Models\Time\TimeEntry;
use App\Support\{MorphMap, Tz};
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;

/**
 * Auftragstyp-/Gewerkeanalyse (MVP-040): Plan/Ist, Durchschnitts- und
 * Median-/P90-Dauer, Überschreitungs-, Nacharbeits- und Eskalationsquote
 * je Auftragstyp. Vollaudit 2026-07 (N7): zusätzlich Erlös/Kosten/
 * Deckungsbeitrag je Typ aus den TimeEntry-Snapshots (rate/internal_rate) —
 * gleiche Formel wie {@see EconomicsReportBuilder} (Zeit-Dimension), damit
 * Auftragstypen nach Wirtschaftlichkeit gerankt werden können.
 *
 * Reine Datenaufbereitung, getrennt vom Controller (HTTP-Filter, CSV/PDF,
 * Audit), Muster wie {@see PlanIstReportBuilder}.
 */
class EntryTypeAnalysisReportBuilder {
    private const int TOP_CAUSES = 3;

    /**
     * @param  list<int>  $excludedCustomerIds  Feature 002: Aufträge (und deren
     *         Zeiten) org-weit ausgeblendeter Kunden entfallen; Übersteuerung
     *         regelt der Aufrufer.
     * @return list<array{
     *   entryTypeId:int,
     *   entryTypeName:string,
     *   entryCount:int,
     *   avgPlannedMinutes:float,
     *   avgActualMinutes:float,
     *   planActualRatio:float|null,
     *   overrunCount:int,
     *   overrunShare:float,
     *   reworkCount:int,
     *   reworkShare:float,
     *   escalationCount:int,
     *   escalationShare:float,
     *   firstTimeRightShare:float,
     *   medianActualMinutes:float,
     *   p90ActualMinutes:float,
     *   revenue:float,
     *   cost:float,
     *   contribution:float,
     *   contributionPerEntry:float,
     *   topCauses:list<array{classificationId:int, label:string, count:int}>
     * }>
     */
    public function build(
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $customerId,
        ?int $userId,
        ?int $entryTypeFilter,
        ?int $statusFilter,
        ?int $projectId = null,
        array $excludedCustomerIds = [],
    ): array {
        $entries = DiaryEntry::query()
            ->whereBetween('created_at', Tz::dayBounds($from, $to))
            ->when($customerId !== null, fn($q) => $q->where('customer_id', $customerId))
            ->when($projectId !== null, fn($q) => $q->where('project_id', $projectId))
            // NOT IN würde NULL-Kunden mit verwerfen — kundenlose Aufträge bleiben sichtbar.
            ->when($excludedCustomerIds !== [], fn($q) => $q->where(
                fn($w) => $w->whereNull('customer_id')->orWhereNotIn('customer_id', $excludedCustomerIds),
            ))
            ->when($userId !== null, fn($q) => $q->where('user_id', $userId))
            ->when($entryTypeFilter !== null, fn($q) => $q->where('entry_type_id', $entryTypeFilter))
            ->when($statusFilter !== null, fn($q) => $q->where('status', $statusFilter))
            ->get(['id', 'entry_type_id', ...DiaryEntry::PLANNED_DURATION_COLUMNS]);

        if ($entries->isEmpty()) {
            return [];
        }

        /** @var list<int> $entryIds */
        $entryIds = $entries->pluck('id')->map(static fn($v): int => (int) $v)->values()->all();

        $actualByEntry = TimeEntry::query()
            ->whereIn('diary_entry_id', $entryIds)
            ->selectRaw('diary_entry_id, COALESCE(SUM(minutes), 0) as total_minutes')
            ->groupBy('diary_entry_id')
            ->pluck('total_minutes', 'diary_entry_id')
            ->map(static fn($v): int => (int) $v)
            ->all();

        // N7: Erlös (abrechenbare rate-Snapshots) und Kosten (internal_rate)
        // je Auftrag — Formel identisch zur Zeit-Dimension der Nachkalkulation.
        $moneyByEntry = TimeEntry::query()
            ->whereIn('diary_entry_id', $entryIds)
            ->selectRaw('diary_entry_id, COALESCE(SUM(CASE WHEN billable THEN rate ELSE 0 END), 0) AS revenue, COALESCE(SUM(internal_rate), 0) AS cost')
            ->groupBy('diary_entry_id')
            ->get()
            ->keyBy('diary_entry_id');

        /** @var list<int> $reworkEntryIds */
        $reworkEntryIds = Protocol::query()
            ->where('subject_type', MorphMap::alias(DiaryEntry::class))
            ->where('type', ProtocolType::Defect->value)
            ->whereIn('subject_id', $entryIds)
            ->whereBetween('occurred_at', Tz::dayBounds($from, $to))
            ->distinct('subject_id')
            ->pluck('subject_id')
            ->map(static fn($v): int => (int) $v)
            ->values()
            ->all();

        /** @var list<int> $escalatedEntryIds */
        $escalatedEntryIds = OpenIssue::query()
            ->where('subject_type', MorphMap::alias(DiaryEntry::class))
            ->whereIn('subject_id', $entryIds)
            ->where('status', OpenIssueStatus::Blocked->value)
            ->distinct('subject_id')
            ->pluck('subject_id')
            ->map(static fn($v): int => (int) $v)
            ->values()
            ->all();

        $causesByEntry = $this->causesByEntry($entryIds);

        $entryTypeLabels = EntryType::query()
            ->whereIn('id', $entries->pluck('entry_type_id')->filter()->all())
            ->pluck('label', 'id')
            ->all();

        /** @var array<int, array{entryTypeId:int,entryTypeName:string,entryCount:int,plannedSum:int,plannedKnownCount:int,actualValues:list<int>,overrunCount:int,reworkCount:int,escalationCount:int,revenue:float,cost:float,causes:array<int,int>}> $bucket */
        $bucket = [];

        foreach ($entries as $entry) {
            $typeId = (int) ($entry->entry_type_id ?? 0);
            if (! isset($bucket[$typeId])) {
                $bucket[$typeId] = [
                    'entryTypeId' => $typeId,
                    'entryTypeName' => $typeId > 0 ? (string) ($entryTypeLabels[$typeId] ?? ('#' . $typeId)) : (string) __('Ohne Auftragstyp'),
                    'entryCount' => 0,
                    'plannedSum' => 0,
                    'plannedKnownCount' => 0,
                    'actualValues' => [],
                    'overrunCount' => 0,
                    'reworkCount' => 0,
                    'escalationCount' => 0,
                    'revenue' => 0.0,
                    'cost' => 0.0,
                    'causes' => [],
                ];
            }
            foreach ($causesByEntry[(int) $entry->id] ?? [] as $classificationId) {
                $bucket[$typeId]['causes'][$classificationId] = ($bucket[$typeId]['causes'][$classificationId] ?? 0) + 1;
            }

            $bucket[$typeId]['entryCount']++;

            $planned = $entry->effectivePlannedMinutes();
            if ($planned !== null) {
                $bucket[$typeId]['plannedSum'] += (int) $planned;
                $bucket[$typeId]['plannedKnownCount']++;
            }

            $actual = (int) ($actualByEntry[$entry->id] ?? 0);
            $bucket[$typeId]['actualValues'][] = $actual;

            $money = $moneyByEntry->get($entry->id);
            $bucket[$typeId]['revenue'] += $money !== null ? (float) $money->getAttribute('revenue') : 0.0;
            $bucket[$typeId]['cost'] += $money !== null ? (float) $money->getAttribute('cost') : 0.0;

            if ($planned !== null && $planned > 0 && $actual > (int) round($planned * 1.2)) {
                $bucket[$typeId]['overrunCount']++;
            }

            if (in_array((int) $entry->id, $reworkEntryIds, true)) {
                $bucket[$typeId]['reworkCount']++;
            }

            if (in_array((int) $entry->id, $escalatedEntryIds, true)) {
                $bucket[$typeId]['escalationCount']++;
            }
        }

        $rows = [];
        foreach ($bucket as $row) {
            $entryCount = max(1, $row['entryCount']);
            $actualValues = $row['actualValues'];
            sort($actualValues);

            $actualTotal = array_sum($actualValues);
            $avgActual = $row['entryCount'] > 0 ? round($actualTotal / $row['entryCount'], 2) : 0.0;
            $avgPlanned = $row['plannedKnownCount'] > 0 ? round($row['plannedSum'] / $row['plannedKnownCount'], 2) : 0.0;
            $ratio = $avgPlanned > 0 ? round($avgActual / $avgPlanned, 3) : null;

            $overrunShare = round(($row['overrunCount'] / $entryCount) * 100, 2);
            $reworkShare = round(($row['reworkCount'] / $entryCount) * 100, 2);
            $escalationShare = round(($row['escalationCount'] / $entryCount) * 100, 2);
            $firstTimeRightShare = max(0.0, round(100 - $reworkShare - $escalationShare, 2));

            $rows[] = [
                'entryTypeId' => $row['entryTypeId'],
                'entryTypeName' => $row['entryTypeName'],
                'entryCount' => $row['entryCount'],
                'avgPlannedMinutes' => $avgPlanned,
                'avgActualMinutes' => $avgActual,
                'planActualRatio' => $ratio,
                'overrunCount' => $row['overrunCount'],
                'overrunShare' => $overrunShare,
                'reworkCount' => $row['reworkCount'],
                'reworkShare' => $reworkShare,
                'escalationCount' => $row['escalationCount'],
                'escalationShare' => $escalationShare,
                'firstTimeRightShare' => $firstTimeRightShare,
                'medianActualMinutes' => round(NumberHelper::percentile($actualValues, 50), 2),
                'p90ActualMinutes' => round(NumberHelper::percentile($actualValues, 90), 2),
                'revenue' => round($row['revenue'], 2),
                'cost' => round($row['cost'], 2),
                'contribution' => round($row['revenue'] - $row['cost'], 2),
                'contributionPerEntry' => round(($row['revenue'] - $row['cost']) / $entryCount, 2),
                'topCauses' => $this->topCauses($row['causes']),
            ];
        }

        usort($rows, static fn(array $a, array $b): int => strnatcasecmp($a['entryTypeName'], $b['entryTypeName']));

        return $rows;
    }

    /**
     * Ursachen je Auftrag (H3-05): Nacharbeitsgrund der gebuchten Zeiten und
     * Grundursache der Reklamationen zum Auftrag. Gezählt wird je Auftrag und
     * Klassifikation einmal — zehn Nacharbeitszeiten am selben Auftrag sind
     * eine Ursache, nicht zehn.
     *
     * @param  list<int>  $entryIds
     * @return array<int, list<int>>
     */
    private function causesByEntry(array $entryIds): array {
        $pairs = TimeEntry::query()
            ->whereIn('diary_entry_id', $entryIds)
            ->whereNotNull('rework_reason_classification_id')
            ->distinct()
            ->get(['diary_entry_id', 'rework_reason_classification_id'])
            ->map(static fn (TimeEntry $e): array => [(int) $e->diary_entry_id, (int) $e->rework_reason_classification_id])
            ->concat(ClaimCase::query()
                ->whereIn('diary_entry_id', $entryIds)
                ->whereNotNull('root_cause_classification_id')
                ->distinct()
                ->get(['diary_entry_id', 'root_cause_classification_id'])
                ->map(static fn (ClaimCase $c): array => [(int) $c->diary_entry_id, (int) $c->root_cause_classification_id]));

        $byEntry = [];
        foreach ($pairs as [$entryId, $classificationId]) {
            $byEntry[$entryId][$classificationId] = $classificationId;
        }

        return array_map(static fn (array $ids): array => array_values($ids), $byEntry);
    }

    /**
     * @param  array<int, int>  $causes  Klassifikation → Zahl der Aufträge
     * @return list<array{classificationId:int, label:string, count:int}>
     */
    private function topCauses(array $causes): array {
        if ($causes === []) {
            return [];
        }
        arsort($causes);
        $top = array_slice($causes, 0, self::TOP_CAUSES, true);
        $labels = Classification::query()->whereKey(array_keys($top))->get()->keyBy('id');

        $out = [];
        foreach ($top as $classificationId => $count) {
            $classification = $labels->get($classificationId);
            $out[] = [
                'classificationId' => (int) $classificationId,
                'label' => $classification instanceof Classification ? $classification->displayLabel() : '#' . $classificationId,
                'count' => $count,
            ];
        }

        return $out;
    }
}
