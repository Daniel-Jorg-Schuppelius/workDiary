<?php
/*
 * Created on   : Sat May 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EntryTypeAnalysisReportController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Reporting;

use App\Enums\Diary\Status as DiaryStatus;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reporting\Concerns\{RendersReportPdf, ResolvesEntryTypeReport, WritesReportCsv};
use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Services\Reporting\{EntryTypeAnalysisReportBuilder, EntryTypeLeadTimeBuilder, ReportFilters};
use App\Support\{CarbonFmt, Sqid};
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Http\{Request, Response};
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class EntryTypeAnalysisReportController extends Controller {
    use Concerns\RequiresTeamReportAccess;
    use RendersReportPdf;
    use ResolvesCurrentOrganization;
    use ResolvesEntryTypeReport;
    use ResolvesGlobalDateRange;
    use WritesReportCsv;

    public function __construct(
        private readonly EntryTypeAnalysisReportBuilder $builder,
        private readonly EntryTypeLeadTimeBuilder $leadTimes,
    ) {}

    public function index(Request $request): View|Response|SymfonyResponse {
        $this->authorizeTeamReport();

        [$from, $to] = $this->resolveRange($request);
        $label = CarbonFmt::fdate($from) . ' – ' . CarbonFmt::fdate($to);

        $filters = $this->entryTypeFilters($request, $from, $to);
        $customerId = $filters->customerId;
        $userId = $filters->userId;

        // entry_type_id bleibt bewusst eigener Drilldown-Param — der Report gliedert nach Typ, entry_type gehört nicht ins Set.
        $entryTypeFilter = Sqid::decodeOrNumeric(EntryType::class, $request->query('entry_type_id'));
        $statusFilter = $filters->status !== null ? (int) $filters->status : null;

        // Feature 002: Ausblendung greift nur ohne explizite Kunden-/Projektwahl
        // (gleiche Übersteuerungsregel wie ReportFilters::customerExclusionActive()).
        $excludedCustomerIds = $customerId === null && $filters->projectId === null
            ? $filters->excludedCustomerIds
            : [];

        $rows = $this->builder->build($from, $to, $customerId, $userId, $entryTypeFilter, $statusFilter, $filters->projectId, $excludedCustomerIds);

        $exportContext = array_merge(['entry_type_id' => $entryTypeFilter], $filters->toAuditArray());

        if (in_array($request->query('export'), ['csv', 'xlsx'], true)) {
            return $this->exportCsv($rows, $from->toDateString(), $to->toDateString(), $exportContext, $request);
        }

        if ($request->query('export') === 'pdf') {
            return $this->exportPdf($rows, $label, $from->toDateString(), $to->toDateString(), $exportContext, $request);
        }

        return view('reports.entry-types', [
            'rows' => $rows,
            'label' => $label,
            'from' => $from,
            'to' => $to,
            'entryTypes' => EntryType::query()->ordered()->get(['id', 'label']),
            'customerId' => $customerId,
            'userId' => $userId,
            'entryTypeFilter' => $entryTypeFilter,
            'statusFilter' => $statusFilter,
            'standardFilters' => $filters,
            'filterFields' => self::ENTRY_TYPE_FILTER_FIELDS,
            // Zahl und Detailseite tragen dieselben Filter (MVP-1922).
            'drilldownParams' => fn (int $entryTypeId): array => $this->entryTypeDrilldownParams($entryTypeId, $filters),
            'orderListUrl' => fn (int $entryTypeId): string => $this->entryTypeDrilldownUrl($entryTypeId, $filters),
            'planVsIstSeries' => $this->planVsIstSeries($rows, $filters),
            'overrunSeries' => $this->overrunSeries($rows, $filters),
            // Durchlaufzeit je Auftragstyp (MVP-1670): im Zeitraum abgeschlossene Aufträge, nachrechenbar zur Leitungssicht.
            'leadTimes' => $this->leadTimes->build((int) $this->currentOrganization()->id, $from, $to, $excludedCustomerIds, $entryTypeFilter, $customerId, $filters->projectId),
            ...$this->standardFilterOptions(['customer', 'project', 'user', 'include_excluded'], $filters),
        ]);
    }

    /**
     * Ø Ist vs. Ø Plan (Minuten) je Auftragstyp — Zweitserie (y2) = Plan;
     * Drilldown öffnet die Auftragsliste des Typs mit geerbtem Filterkontext.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{x: string, y: float, y2: float, url: string}>
     */
    private function planVsIstSeries(array $rows, ReportFilters $filters): array {
        return array_values(collect($rows)
            ->filter(static fn(array $row): bool => (float) $row['avgActualMinutes'] > 0.0 || (float) $row['avgPlannedMinutes'] > 0.0)
            ->map(fn(array $row): array => [
                'x' => (string) $row['entryTypeName'],
                'y' => (float) $row['avgActualMinutes'],
                'y2' => (float) $row['avgPlannedMinutes'],
                'url' => $this->entryTypeDrilldownUrl((int) $row['entryTypeId'], $filters),
            ])
            ->all());
    }

    /**
     * Überzugsquote (%) je Auftragstyp, Top 15 — Überzüge haben keinen
     * eigenen Drilldown-Endpunkt, der passende bestehende ist die
     * Auftragsliste des Typs (wie die Typ-Spalte der Tabelle).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{x: string, y: float, url: string}>
     */
    private function overrunSeries(array $rows, ReportFilters $filters): array {
        return array_values(collect($rows)
            ->filter(static fn(array $row): bool => (float) $row['overrunShare'] > 0.0)
            ->sortByDesc('overrunShare')
            ->take(15)
            ->map(fn(array $row): array => [
                'x' => (string) $row['entryTypeName'],
                'y' => (float) $row['overrunShare'],
                'url' => $this->entryTypeDrilldownUrl((int) $row['entryTypeId'], $filters),
            ])
            ->all());
    }

    /** Auftragsbuch des Typs mit den Filtern, die es kennt; es zählt nach Ausführungszeitraum, die Analyse nach Anlage. */
    private function entryTypeDrilldownUrl(int $entryTypeId, ReportFilters $filters): string {
        return route('diary.index', array_filter([
            'from' => $filters->from->toDateString(),
            'to' => $filters->to->toDateString(),
            'customer' => Sqid::encode(Customer::class, $filters->customerId),
            'project' => Sqid::encode(Project::class, $filters->projectId),
            'entry_type' => $entryTypeId > 0 ? Sqid::encode(EntryType::class, $entryTypeId) : null,
            'status' => $filters->status,
            'user' => Sqid::encode(User::class, $filters->userId),
            'without_excluded' => $filters->excludedCustomerIds !== [] ? '1' : null,
        ]));
    }

    /**
     * @param  list<array{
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
     * }>             $rows
     * @param  array<string, mixed>  $filters
     */
    private function exportCsv(array $rows, string $from, string $to, array $filters, Request $request): Response {
        $filename = sprintf('auftragstypanalyse_%s_%s.csv', $from, $to);

        $out = [];
        $out[] = [
            (string) __('reporting.csv.entry_type'),
            (string) __('reporting.csv.orders'),
            (string) __('reporting.csv.avg_plan_minutes'),
            (string) __('reporting.csv.avg_actual_minutes'),
            (string) __('reporting.csv.plan_actual_ratio'),
            (string) __('reporting.csv.overrun_count'),
            (string) __('reporting.csv.overrun_percent'),
            (string) __('reporting.csv.rework_count'),
            (string) __('reporting.csv.rework_percent'),
            (string) __('reporting.csv.escalation_count'),
            (string) __('reporting.csv.escalation_percent'),
            (string) __('reporting.csv.first_time_right_percent'),
            (string) __('reporting.csv.median_actual_minutes'),
            (string) __('reporting.csv.p90_actual_minutes'),
            (string) __('reporting.csv.revenue'),
            (string) __('reporting.csv.cost_eur'),
            (string) __('reporting.csv.contribution_eur'),
            (string) __('reporting.csv.contribution_per_order_eur'),
            (string) __('reporting.csv.top_causes'),
        ];

        foreach ($rows as $row) {
            $out[] = [
                $row['entryTypeName'],
                $row['entryCount'],
                NumberHelper::toUSFormat((float) $row['avgPlannedMinutes'], 2),
                NumberHelper::toUSFormat((float) $row['avgActualMinutes'], 2),
                $row['planActualRatio'] === null ? '' : NumberHelper::toUSFormat((float) $row['planActualRatio'], 3),
                $row['overrunCount'],
                NumberHelper::toUSFormat((float) $row['overrunShare'], 2),
                $row['reworkCount'],
                NumberHelper::toUSFormat((float) $row['reworkShare'], 2),
                $row['escalationCount'],
                NumberHelper::toUSFormat((float) $row['escalationShare'], 2),
                NumberHelper::toUSFormat((float) $row['firstTimeRightShare'], 2),
                NumberHelper::toUSFormat((float) $row['medianActualMinutes'], 2),
                NumberHelper::toUSFormat((float) $row['p90ActualMinutes'], 2),
                NumberHelper::toUSFormat((float) $row['revenue'], 2),
                NumberHelper::toUSFormat((float) $row['cost'], 2),
                NumberHelper::toUSFormat((float) $row['contribution'], 2),
                NumberHelper::toUSFormat((float) $row['contributionPerEntry'], 2),
                implode('; ', array_map(static fn (array $cause): string => $cause['label'] . ' (' . $cause['count'] . ')', $row['topCauses'])),
            ];
        }

        return $this->csvWithMetadata($out, $filename, 'entry-types-analysis', $filters, $request);
    }

    /**
     * @param  list<array{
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
     *   p90ActualMinutes:float
     * }>  $rows
     * @param  array<string, mixed>  $filters
     */
    private function exportPdf(array $rows, string $label, string $from, string $to, array $filters, Request $request): SymfonyResponse {
        $filename = sprintf('auftragstypanalyse_%s_%s.pdf', $from, $to);

        $chartSeries = array_values(collect($rows)
            ->filter(static fn(array $row): bool => (float) $row['avgActualMinutes'] > 0.0 || (float) $row['avgPlannedMinutes'] > 0.0)
            ->sortByDesc('avgActualMinutes')
            ->take(20)
            ->map(static fn(array $row): array => [
                'x' => (string) $row['entryTypeName'],
                'y' => (float) $row['avgActualMinutes'],
                'y2' => (float) $row['avgPlannedMinutes'],
            ])
            ->all());

        return $this->pdfDownload('reports.pdf.entry-types', [
            'rows' => $rows,
            'label' => $label,
            'chart' => [
                'type' => 'bar-h',
                'title' => __('Plan vs. Ist je Auftragstyp'),
                'unit' => __('Min.'),
                'xLabel' => __('Auftragstyp'),
                'yLabel' => __('Ø Ist (Min.)'),
                'y2Label' => __('Ø Plan (Min.)'),
                'series' => $chartSeries,
            ],
        ], $filename, 'landscape', $request, 'entry-types-analysis', $filters);
    }

    /**
     * @return array<int, string>
     */
    public static function statusOptions(): array {
        $options = [];
        foreach (DiaryStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
