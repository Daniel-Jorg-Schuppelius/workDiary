<?php
/*
 * Created on   : Sun May 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OperationsReportController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Reporting;

use App\Enums\Diary\{Priority, Status as DiaryStatus};
use App\Enums\Task\{TaskPriority, TaskStatus};
use App\Enums\Tour\TourStatus;
use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reporting\Concerns\{RendersReportPdf, RequiresTeamReportAccess, ResolvesReportScope, ResolvesStandardReportFilters, WritesReportCsv};
use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, Tour};
use App\Models\Platform\User;
use App\Models\Project\{Project, Task};
use App\Services\Reporting\ReportFilters;
use App\Support\Query\DateRange;
use App\Support\{Sqid, Tz};
use Carbon\{Carbon, CarbonImmutable};
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Operations-Auswertung: Service-Aufträge (DiaryEntries vom EntryType
 * "service"), Tasks und Touren im Zeitraum.
 */
class OperationsReportController extends Controller {
    use RendersReportPdf;
    use RequiresTeamReportAccess;
    use ResolvesGlobalDateRange;
    use ResolvesReportScope;
    use ResolvesStandardReportFilters;
    use WritesReportCsv;

    /**
     * Gruppierter Auftragsstatus (Statusdimension des Reports) →
     * zugehörige Roh-Status. Storniert bleibt bewusst außen vor.
     *
     * @var array<string, list<DiaryStatus>>
     */
    private const array STATUS_GROUPS = [
        'open' => [DiaryStatus::Planned, DiaryStatus::Accepted],
        // Prüfzustände (Feature 198) nach ihrer Stufe: zur Prüfung/freigegeben laufen, die Rückfrage ist ein Problem.
        'in_progress' => [DiaryStatus::InProgress, DiaryStatus::InReview, DiaryStatus::ReviewApproved],
        'problem' => [DiaryStatus::WaitingCustomer, DiaryStatus::WaitingMaterial, DiaryStatus::ReviewQueried],
        'done' => [DiaryStatus::Completed, DiaryStatus::AcceptedFinal, DiaryStatus::Invoiced],
    ];

    /** E10: Sicht „Nur eigene“. */
    protected function exportIsPersonal(Request $request): bool {
        return $this->resolveScopeWithAdmin($request)[0] === 'mine';
    }

    public function index(Request $request): View|SymfonyResponse {
        $userId = (int) Auth::id();
        [$scope, $isAdmin] = $this->resolveScopeWithAdmin($request);

        [$fromDate, $toDate] = $this->resolveRange($request);
        $from = $fromDate->toDateString();
        $to = $toDate->toDateString();

        $filterFields = ['customer', 'project', 'user', 'status', 'include_excluded'];
        $filters = $this->standardFilters(
            $request,
            $filterFields,
            $fromDate,
            $toDate,
            array_keys(self::STATUS_GROUPS),
            scope: $scope,
        );

        $orders = $this->aggregateOrders($fromDate, $toDate, $scope, $userId, $filters);
        $tasks = $this->aggregateTasks($fromDate, $toDate, $scope, $userId, $filters);
        $tours = $this->aggregateTours($fromDate, $toDate, $scope, $userId, $filters);
        $weeklyFlowSeries = $this->weeklyOrderFlowSeries($fromDate, $toDate, $scope, $userId, $filters);
        $exportFilters = array_merge(['scope' => $scope], $filters->toAuditArray());

        if (in_array($request->query('export'), ['csv', 'xlsx'], true)) {
            return $this->exportCsv($orders, $tasks, $tours, $from, $to, $request, $exportFilters);
        }
        if ($request->query('export') === 'pdf') {
            return $this->exportPdf($orders, $tasks, $tours, $from, $to, $scope, $weeklyFlowSeries, $request, $exportFilters);
        }

        return view('reports.operations', [
            'from' => $from,
            'to' => $to,
            'scope' => $scope,
            'isAdmin' => $isAdmin,
            'orders' => $orders,
            'tasks' => $tasks,
            'tours' => $tours,
            'standardFilters' => $filters,
            'filterFields' => $filterFields,
            'statusOptions' => [
                'open' => __('Offen'),
                'in_progress' => __('In Arbeit'),
                'problem' => __('Problem'),
                'done' => __('Erledigt'),
            ],
            'weeklyFlowSeries' => $weeklyFlowSeries,
            'backlogSeries' => $this->backlogByCustomerSeries($fromDate, $toDate, $scope, $userId, $filters),
            ...$this->standardFilterOptions(['customer', 'project', 'user', 'include_excluded'], $filters),
        ]);
    }
    /**
     * @return array{
     *   total:int,
     *   service_minutes:int,
     *   by_status: array<string, int>,
     *   by_priority: array<string, int>,
     *   completion_rate: float|null
     * }
     */
    private function aggregateOrders(CarbonImmutable $from, CarbonImmutable $to, string $scope, int $userId, ReportFilters $filters): array {
        $q = DiaryEntry::query()
            ->whereHas('entryType', fn($t) => $t->where('slug', EntryType::SLUG_SERVICE))
            ->whereBetween('scheduled_for', DateRange::days($from, $to));
        if ($scope === 'mine') {
            $q->where('assigned_user_id', $userId);
        }
        // Standardfilter: Status ist hier die GRUPPIERTE Dimension des Reports
        // (open/in_progress/problem/done) → eigene Whitelist statt Roh-Enum.
        $filters->applyToDiaryEntryQuery($q, ['user' => 'assigned_user_id', 'status' => null]);
        $this->applyStatusGroup($q, $filters);
        /** @var Collection<int, DiaryEntry> $rows */
        $rows = $q->get(['status', 'priority', 'service_minutes']);

        $statusMap = [
            DiaryStatus::Planned->value => 'open',
            DiaryStatus::Accepted->value => 'open',
            DiaryStatus::InProgress->value => 'in_progress',
            DiaryStatus::InReview->value => 'in_progress',
            DiaryStatus::ReviewApproved->value => 'in_progress',
            DiaryStatus::WaitingCustomer->value => 'problem',
            DiaryStatus::WaitingMaterial->value => 'problem',
            DiaryStatus::ReviewQueried->value => 'problem',
            DiaryStatus::Completed->value => 'done',
            DiaryStatus::AcceptedFinal->value => 'done',
            DiaryStatus::Invoiced->value => 'done',
        ];
        $byStatus = ['open' => 0, 'in_progress' => 0, 'problem' => 0, 'done' => 0];
        /** @var array<string, int> $byPriority */
        $byPriority = array_fill_keys(Priority::values(), 0);
        $minutes = 0;
        $cancelled = 0;
        foreach ($rows as $r) {
            $label = $statusMap[$r->status->value] ?? null;
            if ($label === null) {
                $cancelled++; // Stornierte Aufträge zählen nicht in die Statusverteilung.
            } else {
                $byStatus[$label]++;
            }
            if ($r->priority !== null) {
                $byPriority[$r->priority->value]++;
            }
            $minutes += (int) $r->service_minutes;
        }
        $total = $rows->count();
        // "problem" zählt nicht als abgeschlossen, wirkt aber nicht als Erfolg.
        $done = $byStatus['done'];
        $relevant = $total - $cancelled; // Stornierte Aufträge fließen nicht in die Abschlussquote ein.

        return [
            'total' => $total,
            'service_minutes' => $minutes,
            'by_status' => $byStatus,
            'by_priority' => $byPriority,
            'completion_rate' => $relevant > 0 ? $done / $relevant : null,
        ];
    }

    /**
     * @return array{
     *   total:int,
     *   by_status: array<string, int>,
     *   by_priority: array<string, int>,
     *   overdue:int,
     *   completion_rate: float|null
     * }
     */
    private function aggregateTasks(CarbonImmutable $from, CarbonImmutable $to, string $scope, int $userId, ReportFilters $filters): array {
        // Tasks: aufgenommen werden Tasks, die im Zeitraum erstellt
        // oder fällig sind oder zuletzt aktualisiert wurden.
        $q = Task::query()
            ->where(function ($w) use ($from, $to): void {
                $w->whereBetween('created_at', Tz::dayBounds($from, $to))
                    ->orWhereBetween('updated_at', Tz::dayBounds($from, $to))
                    ->orWhereBetween('due_date', DateRange::days($from, $to));
            })
            ->whereNull('archived_at');
        if ($scope === 'mine') {
            $q->where(function ($w) use ($userId): void {
                $w->where('assigned_to', $userId)->orWhere('created_by', $userId);
            });
        }
        // Standardfilter: Mitarbeiter = Bearbeiter; Kunde über die Projektliste
        // (Tasks kennen keinen Kunden direkt). Status-Gruppe gilt nur für
        // Service-Aufträge (eigenes Task-Enum).
        if ($filters->userId !== null) {
            $q->where('assigned_to', $filters->userId);
        }
        if ($filters->projectId !== null) {
            $q->where('project_id', $filters->projectId);
        } elseif ($filters->customerId !== null) {
            $q->whereIn('project_id', Project::query()->where('customer_id', $filters->customerId)->select('id'));
        } elseif ($filters->excludedCustomerIds !== []) {
            // Feature 002: Tasks auf Projekten org-weit ausgeblendeter Kunden entfallen —
            // NOT IN würde projektlose Tasks mit verwerfen, daher NULL-Guard.
            $q->where(fn($w) => $w->whereNull('project_id')->orWhereNotIn(
                'project_id',
                Project::query()->whereIn('customer_id', $filters->excludedCustomerIds)->select('id'),
            ));
        }
        /** @var Collection<int, Task> $rows */
        $rows = $q->get(['status', 'priority', 'due_date']);

        /** @var array<string, int> $byStatus */
        $byStatus = array_fill_keys(TaskStatus::values(), 0);
        /** @var array<string, int> $byPriority */
        $byPriority = array_fill_keys(TaskPriority::values(), 0);
        $overdue = 0;
        $today = Tz::today();
        foreach ($rows as $r) {
            $statusValue = $r->status->value;
            $priorityValue = $r->priority->value;
            $byStatus[$statusValue] = ($byStatus[$statusValue] ?? 0) + 1;
            $byPriority[$priorityValue] = ($byPriority[$priorityValue] ?? 0) + 1;
            $dueRaw = $r->getAttribute('due_date');
            if ($r->status !== TaskStatus::Done && $dueRaw !== null) {
                $due = $dueRaw instanceof \DateTimeInterface ? Carbon::instance($dueRaw) : Carbon::parse((string) $dueRaw);
                if ($due->lt($today)) {
                    $overdue++;
                }
            }
        }
        $total = $rows->count();
        $done = $byStatus[TaskStatus::Done->value] ?? 0;

        return [
            'total' => $total,
            'by_status' => $byStatus,
            'by_priority' => $byPriority,
            'overdue' => $overdue,
            'completion_rate' => $total > 0 ? (float) $done / $total : null,
        ];
    }

    /**
     * @return array{
     *   total:int,
     *   completed:int,
     *   planned_distance_km: float,
     *   planned_minutes: int,
     *   per_user: array<int, array{user: User, count:int, distance_km:float, minutes:int}>
     * }
     */
    private function aggregateTours(CarbonImmutable $from, CarbonImmutable $to, string $scope, int $userId, ReportFilters $filters): array {
        $q = Tour::query()->whereBetween('tour_date', DateRange::days($from, $to));
        if ($scope === 'mine') {
            $q->where('user_id', $userId);
        }
        // Touren kennen weder Kunde noch Projekt — nur der Mitarbeiter-Filter greift.
        if ($filters->userId !== null) {
            $q->where('user_id', $filters->userId);
        }
        /** @var Collection<int, Tour> $rows */
        $rows = $q->get(['user_id', 'planned_distance_km', 'planned_duration_minutes', 'status']);

        $total = $rows->count();
        $completed = 0;
        $distance = 0.0;
        $minutes = 0;
        /** @var array<int, array{count:int, distance_km:float, minutes:int}> $byUser */
        $byUser = [];
        foreach ($rows as $r) {
            $uid = (int) $r->user_id;
            if (! isset($byUser[$uid])) {
                $byUser[$uid] = ['count' => 0, 'distance_km' => 0.0, 'minutes' => 0];
            }
            $byUser[$uid]['count']++;
            $byUser[$uid]['distance_km'] += (float) $r->planned_distance_km;
            $byUser[$uid]['minutes'] += (int) $r->planned_duration_minutes;
            $distance += (float) $r->planned_distance_km;
            $minutes += (int) $r->planned_duration_minutes;
            if ($r->status === TourStatus::Completed) {
                $completed++;
            }
        }

        $perUser = [];
        if ($byUser !== []) {
            /** @var Collection<int, User> $users */
            $users = User::query()->whereIn('id', array_keys($byUser))->orderBy('name')->get();
            foreach ($users as $u) {
                $uid = (int) $u->id;
                $perUser[$uid] = [
                    'user' => $u,
                    'count' => $byUser[$uid]['count'],
                    'distance_km' => $byUser[$uid]['distance_km'],
                    'minutes' => $byUser[$uid]['minutes'],
                ];
            }
        }

        return [
            'total' => $total,
            'completed' => $completed,
            'planned_distance_km' => $distance,
            'planned_minutes' => $minutes,
            'per_user' => $perUser,
        ];
    }

    /**
     * Wendet die gewählte Status-Gruppe (open/in_progress/problem/done) auf
     * eine Service-Auftrags-Query an.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<DiaryEntry>  $q
     */
    private function applyStatusGroup(\Illuminate\Database\Eloquent\Builder $q, ReportFilters $filters): void {
        if ($filters->status === null) {
            return;
        }
        $statuses = self::STATUS_GROUPS[$filters->status] ?? [];
        $q->whereIn('status', array_map(static fn(DiaryStatus $s): int => $s->value, $statuses));
    }

    /**
     * Service-Aufträge: erstellt vs. erledigt je ISO-Woche des Zeitraums.
     * Die Status-Gruppe bleibt hier bewusst außen vor — die beiden Serien
     * SIND die Statusdimension. Leere Serie statt Null-Achse (§Diagramm-UX).
     *
     * @return list<array{x: string, y: int, y2: int}>
     */
    private function weeklyOrderFlowSeries(CarbonImmutable $from, CarbonImmutable $to, string $scope, int $userId, ReportFilters $filters): array {
        $weeks = [];
        $cursor = $from->startOfWeek();
        for ($i = 0; $i < 160 && $cursor->lte($to); $i++) {
            $weeks[sprintf('%04d-W%02d', $cursor->isoWeekYear, $cursor->isoWeek)] = 'KW ' . $cursor->isoWeek;
            $cursor = $cursor->addWeek();
        }

        $base = function () use ($scope, $userId, $filters): \Illuminate\Database\Eloquent\Builder {
            $q = DiaryEntry::query()
                ->whereHas('entryType', fn($t) => $t->where('slug', EntryType::SLUG_SERVICE));
            if ($scope === 'mine') {
                $q->where('assigned_user_id', $userId);
            }

            return $filters->applyToDiaryEntryQuery($q, ['user' => 'assigned_user_id', 'status' => null]);
        };

        /** @var array<string, int> $created */
        $created = [];
        foreach ($base()->whereBetween('created_at', Tz::dayBounds($from, $to))->get(['created_at']) as $entry) {
            $date = Tz::day(Carbon::parse((string) $entry->created_at));
            $key = sprintf('%04d-W%02d', $date->isoWeekYear, $date->isoWeek);
            $created[$key] = ($created[$key] ?? 0) + 1;
        }
        /** @var array<string, int> $completed */
        $completed = [];
        foreach ($base()->whereBetween('completed_at', Tz::dayBounds($from, $to))->get(['completed_at']) as $entry) {
            $date = Tz::day(Carbon::parse((string) $entry->completed_at));
            $key = sprintf('%04d-W%02d', $date->isoWeekYear, $date->isoWeek);
            $completed[$key] = ($completed[$key] ?? 0) + 1;
        }

        if (array_sum($created) === 0 && array_sum($completed) === 0) {
            return [];
        }

        $series = [];
        foreach ($weeks as $key => $label) {
            $series[] = [
                'x' => $label,
                'y' => (int) ($created[$key] ?? 0),
                'y2' => (int) ($completed[$key] ?? 0),
            ];
        }

        return $series;
    }

    /**
     * Backlog (offene Service-Aufträge, Gruppen open/in_progress/problem) je
     * Kunde — Top 15; Drilldown in die Offene-Punkte-Liste des Kunden
     * (Drilldown-Controller liest die Legacy-Parameternamen customer_id/…),
     * nur mit dem Recht, das der Drilldown verlangt — sonst endete der Klick in 403.
     *
     * @return list<array{x: string, y: int, url?: string}>
     */
    private function backlogByCustomerSeries(CarbonImmutable $from, CarbonImmutable $to, string $scope, int $userId, ReportFilters $filters): array {
        $openStatuses = array_map(
            static fn(DiaryStatus $s): int => $s->value,
            array_merge(self::STATUS_GROUPS['open'], self::STATUS_GROUPS['in_progress'], self::STATUS_GROUPS['problem']),
        );

        $q = DiaryEntry::query()
            ->whereHas('entryType', fn($t) => $t->where('slug', EntryType::SLUG_SERVICE))
            ->whereBetween('scheduled_for', DateRange::days($from, $to))
            ->whereIn('status', $openStatuses);
        if ($scope === 'mine') {
            $q->where('assigned_user_id', $userId);
        }
        $filters->applyToDiaryEntryQuery($q, ['user' => 'assigned_user_id', 'status' => null]);

        /** @var array<int, int> $byCustomer */
        $byCustomer = [];
        foreach ($q->get(['customer_id']) as $entry) {
            $cid = (int) ($entry->customer_id ?? 0);
            $byCustomer[$cid] = ($byCustomer[$cid] ?? 0) + 1;
        }
        if ($byCustomer === []) {
            return [];
        }

        arsort($byCustomer);
        $byCustomer = array_slice($byCustomer, 0, 15, true);
        $drilldown = self::mayViewTeamReports(Auth::user());

        $names = Customer::query()
            ->whereIn('id', array_filter(array_keys($byCustomer)))
            ->pluck('name', 'id');

        $series = [];
        foreach ($byCustomer as $cid => $count) {
            $point = [
                'x' => $cid > 0 ? (string) ($names[$cid] ?? ('#' . $cid)) : (string) __('Ohne Kunde'),
                'y' => $count,
            ];
            if ($cid > 0 && $drilldown) {
                $point['url'] = route('reports.customers.drilldown.open-issues', array_filter([
                    'customer_id' => Sqid::encode(Customer::class, $cid),
                    'project_id' => Sqid::encode(Project::class, $filters->projectId),
                    'user_id' => Sqid::encode(User::class, $filters->userId),
                ]));
            }
            $series[] = $point;
        }

        return $series;
    }

    /**
     * @param  array{total:int, service_minutes:int, by_status: array<string,int>, by_priority: array<string,int>, completion_rate: float|null}  $orders
     * @param  array{total:int, by_status: array<string,int>, by_priority: array<string,int>, overdue:int, completion_rate: float|null}  $tasks
     * @param  array{total:int, completed:int, planned_distance_km:float, planned_minutes:int, per_user: array<int, array{user: User, count:int, distance_km:float, minutes:int}>}  $tours
     * @param  array<string, mixed>  $exportFilters
     */
    private function exportCsv(array $orders, array $tasks, array $tours, string $from, string $to, Request $request, array $exportFilters): Response {
        $filename = sprintf('operations_%s_%s.csv', $from, $to);
        $rows = [];
        $ordersLabel = (string) __('reporting.csv.service_orders');
        $tasksLabel = (string) __('reporting.csv.tasks');
        $toursLabel = (string) __('reporting.csv.tours');
        $totalLabel = (string) __('reporting.csv.total');
        $completionLabel = (string) __('reporting.csv.completion_rate_percent');
        $rows[] = [(string) __('reporting.csv.area'), (string) __('reporting.csv.metric'), (string) __('reporting.csv.value')];
        $rows[] = [$ordersLabel, $totalLabel, $orders['total']];
        $rows[] = [$ordersLabel, (string) __('reporting.csv.service_minutes'), $orders['service_minutes']];
        foreach ($orders['by_status'] as $st => $c) {
            $rows[] = [$ordersLabel, (string) __('reporting.csv.status_of', ['status' => $st]), $c];
        }
        foreach ($orders['by_priority'] as $p => $c) {
            $rows[] = [$ordersLabel, (string) __('reporting.csv.priority_of', ['priority' => $p]), $c];
        }
        $rows[] = [$ordersLabel, $completionLabel, $orders['completion_rate'] !== null ? NumberHelper::toUSFormat($orders['completion_rate'] * 100, 1) : ''];

        $rows[] = [$tasksLabel, $totalLabel, $tasks['total']];
        $rows[] = [$tasksLabel, (string) __('reporting.csv.overdue'), $tasks['overdue']];
        foreach ($tasks['by_status'] as $st => $c) {
            $rows[] = [$tasksLabel, (string) __('reporting.csv.status_of', ['status' => $st]), $c];
        }
        foreach ($tasks['by_priority'] as $p => $c) {
            $rows[] = [$tasksLabel, (string) __('reporting.csv.priority_of', ['priority' => $p]), $c];
        }
        $rows[] = [$tasksLabel, $completionLabel, $tasks['completion_rate'] !== null ? NumberHelper::toUSFormat($tasks['completion_rate'] * 100, 1) : ''];

        $rows[] = [$toursLabel, $totalLabel, $tours['total']];
        $rows[] = [$toursLabel, (string) __('reporting.csv.completed'), $tours['completed']];
        $rows[] = [$toursLabel, (string) __('reporting.csv.planned_km_total'), NumberHelper::toUSFormat($tours['planned_distance_km'], 2)];
        $rows[] = [$toursLabel, (string) __('reporting.csv.planned_minutes_total'), $tours['planned_minutes']];
        foreach ($tours['per_user'] as $u) {
            $rows[] = [
                $toursLabel,
                (string) __('reporting.csv.user_tours', ['name' => $u['user']->name]),
                sprintf('%s / %d / %d', NumberHelper::toUSFormat($u['distance_km'], 2), $u['minutes'], $u['count']),
            ];
        }

        return $this->csvWithMetadata($rows, $filename, 'operations', $exportFilters, $request);
    }

    /**
     * @param  array{total:int, service_minutes:int, by_status: array<string,int>, by_priority: array<string,int>, completion_rate: float|null}  $orders
     * @param  array{total:int, by_status: array<string,int>, by_priority: array<string,int>, overdue:int, completion_rate: float|null}  $tasks
     * @param  array{total:int, completed:int, planned_distance_km:float, planned_minutes:int, per_user: array<int, array{user: User, count:int, distance_km:float, minutes:int}>}  $tours
     * @param  list<array{x: string, y: int, y2: int}>  $weeklyFlowSeries
     * @param  array<string, mixed>  $exportFilters
     */
    private function exportPdf(array $orders, array $tasks, array $tours, string $from, string $to, string $scope, array $weeklyFlowSeries, Request $request, array $exportFilters): SymfonyResponse {
        $filename = sprintf('operations_%s_%s.pdf', $from, $to);
        return $this->pdfDownload('reports.pdf.operations', [
            'orders' => $orders,
            'tasks' => $tasks,
            'tours' => $tours,
            'from' => $from,
            'to' => $to,
            'scope' => $scope,
            'chart' => [
                'type' => 'bar-h',
                'title' => __('Service-Aufträge: erstellt vs. erledigt je Woche'),
                'unit' => __('Aufträge'),
                'xLabel' => __('Woche'),
                'yLabel' => __('Erstellt'),
                'y2Label' => __('Erledigt'),
                'note' => __('Vereinfachte Druckdarstellung.'),
                'series' => array_values(array_filter($weeklyFlowSeries, static fn(array $point): bool => $point['y'] > 0 || $point['y2'] > 0)),
            ],
        ], $filename, request: $request, reportCode: 'operations', filters: $exportFilters);
    }
}
