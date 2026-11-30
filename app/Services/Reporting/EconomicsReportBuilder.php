<?php
/*
 * Created on   : Sat Jun 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EconomicsReportBuilder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Reporting;

use App\Enums\Expense\ExpenseStatus;
use App\Models\Customer\Customer;
use App\Models\Gaeb\{BoqItemMapping, BoqItemProgress};
use App\Models\Material\{Material, MaterialUsage};
use App\Models\Project\Project;
use App\Models\Time\{TimeEntry, Timesheet};
use App\Models\Travel\{Expense, TravelLog};
use App\Services\Billing\Travel\TravelChargeService;
use App\Support\ChartBucket;
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Feature 014 (Nachkalkulation & Wirtschaftlichkeit): Berechnet die
 * Deckungsbeitrags-/Wirtschaftlichkeitssicht je Projekt und je Kunde aus den
 * ECHTEN Modellfeldern. Reine Auswertung, additiv zu den bestehenden Reports.
 *
 * Erlös-Quellen (abrechenbar):
 *  - TimeEntry.rate   (Snapshot des Abrechnungsbetrags; billable=true)
 *  - MaterialUsage.line_total_net (billed=true; Projektbezug über Timesheet)
 *  - Expense.amount_net (billable=true und freigegeben/erstattet/fakturiert)
 *  - Anfahrt-Konditionen des {@see TravelChargeService} (Projektion über die
 *    Touren des Zeitraums inkl. bereits abgerechneter — Vollaudit 2026-07, M7)
 *
 * Kosten-Quellen (direkte Aufwände):
 *  - TimeEntry.internal_rate (Snapshot des internen Kostensatzes × Zeit;
 *    aufgelöst über User/Task/Project/Customer.internal_rate im RateCalculator)
 *  - MaterialUsage.line_total_net (Einkaufs-/Direktaufwand; es existiert KEIN
 *    separates Materialkosten-Feld → Netto-Wert wird als Direktaufwand geführt)
 *  - Expense.amount_net (Beleg-Direktaufwand)
 *  - TravelLog.reimbursement_total (Fahrt-Erstattungsaufwand im Zeitraum, M7)
 *
 * Deckungsbeitrag = Erlös − direkte Kosten. Da TimeEntry.internal_rate als
 * echter Kostensatz existiert, ist ein voller Deckungsbeitrag (nicht nur DB I)
 * möglich. Fehlt der interne Satz für Einträge, fließen diese mit 0 Kosten ein
 * (→ {@see RowResult::costRateMissing()} markiert die Lücke transparent).
 *
 * Nacharbeit/Kulanz: TimeEntry trägt KEINEN dedizierten „Nacharbeit"-Typ. Als
 * ehrlicher Proxy werden nicht-abrechenbare Zeiten (billable=false) ausgewiesen.
 *
 * Plan-vs-Ist: Project.time_budget (Minuten) und Project.budget (€) als
 * Plan-Werte gegen Ist-Minuten und Ist-Kosten.
 */
class EconomicsReportBuilder {
    public function __construct(private readonly TravelChargeService $travelCharges = new TravelChargeService()) {}

    /**
     * Wirtschaftlichkeit je Projekt im Zeitraum.
     *
     * @param  list<int>|null  $projectIds  Optionaler Filter auf Projekt-IDs.
     * @param  int|null  $customerId  Optionaler Kundenfilter (Feature 002).
     * @param  list<int>  $excludedCustomerIds  Feature 002: Projekte org-weit
     *         ausgeblendeter Kunden entfallen; Übersteuerung regelt der Aufrufer.
     * @return list<array{
     *   projectId:int,
     *   projectName:string,
     *   customerId:int|null,
     *   customerName:string,
     *   billableMinutes:int,
     *   nonBillableMinutes:int,
     *   totalMinutes:int,
     *   nonBillableShare:float,
     *   revenueTime:float,
     *   revenueMaterial:float,
     *   revenueExpense:float,
     *   revenueTravel:float,
     *   revenue:float,
     *   costTime:float,
     *   costMaterial:float,
     *   costExpense:float,
     *   costTravel:float,
     *   cost:float,
     *   contribution:float,
     *   margin:float,
     *   costRateMissing:bool,
     *   reworkMinutes:int,
     *   goodwillMinutes:int,
     *   reworkCost:float,
     *   goodwillCost:float,
     *   reworkShare:float,
     *   planMinutes:int|null,
     *   actualMinutes:int,
     *   planMinutesDelta:int|null,
     *   planBudget:float|null,
     *   actualCost:float,
     *   planBudgetDelta:float|null
     * }>
     */
    public function byProject(CarbonImmutable $from, CarbonImmutable $to, ?array $projectIds = null, ?int $customerId = null, array $excludedCustomerIds = []): array {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $projects = Project::query()
            ->when($projectIds !== null && $projectIds !== [], fn($q) => $q->whereIn('id', $projectIds))
            ->when($customerId !== null, fn($q) => $q->where('customer_id', $customerId))
            // NOT IN würde NULL-Kunden mit verwerfen — kundenlose Projekte bleiben sichtbar.
            ->when($excludedCustomerIds !== [], fn($q) => $q->where(
                fn($w) => $w->whereNull('customer_id')->orWhereNotIn('customer_id', $excludedCustomerIds),
            ))
            ->orderBy('name')
            ->get(['id', 'name', 'customer_id', 'time_budget', 'budget']);

        if ($projects->isEmpty()) {
            return [];
        }

        $customers = Customer::query()
            ->whereIn('id', $projects->pluck('customer_id')->filter()->unique()->all())
            ->get()
            ->keyBy('id');
        $customerNames = $customers->map(static fn(Customer $c): string => (string) $c->name);

        $pool = $this->pool($fromDate, $toDate, array_values(array_map(intval(...), $projects->modelKeys())));

        return array_values($projects
            ->map(function (Project $project) use ($fromDate, $toDate, $customerNames, $customers, $pool): array {
                $time = $this->timeAggregate($pool['time'][(int) $project->id] ?? []);

                $material = self::pooledMaterial($pool, [(int) $project->id]);
                $expense = self::pooledExpense($pool, projectId: (int) $project->id);
                $travel = $this->travelAggregate(
                    $fromDate,
                    $toDate,
                    self::pooledTravelCost($pool, projectId: (int) $project->id),
                    customer: $customers->get($project->customer_id),
                    project: $project,
                );

                $row = $this->composeRow(
                    $time,
                    $material,
                    $expense,
                    $travel,
                    planMinutes: $project->time_budget !== null ? (int) $project->time_budget : null,
                    planBudget: $project->budget?->toFloat(),
                );

                return array_merge([
                    'projectId' => (int) $project->id,
                    'projectName' => (string) $project->name,
                    'customerId' => $project->customer_id !== null ? (int) $project->customer_id : null,
                    'customerName' => (string) ($customerNames[$project->customer_id] ?? '—'),
                ], $row);
            })
            ->all());
    }

    /**
     * Wirtschaftlichkeit je Kunde im Zeitraum (über alle Kunden-Projekte sowie
     * direkt am Kunden hängende Spesen).
     *
     * Feature 002: optionaler Kunden-/Projektfilter. Mit Projektfilter werden
     * die Geld-Aggregate projektgebunden erhoben (direkt am Kunden hängende
     * Spesen/Fahrten ohne Projektanker bleiben dann bewusst außen vor).
     *
     * @param  list<int>  $excludedCustomerIds  Feature 002: org-weit ausgeblendete
     *         Kunden entfallen als Zeilen; Übersteuerung regelt der Aufrufer.
     * @return list<array{
     *   customerId:int,
     *   customerName:string,
     *   billableMinutes:int,
     *   nonBillableMinutes:int,
     *   totalMinutes:int,
     *   nonBillableShare:float,
     *   revenueTime:float,
     *   revenueMaterial:float,
     *   revenueExpense:float,
     *   revenueTravel:float,
     *   revenue:float,
     *   costTime:float,
     *   costMaterial:float,
     *   costExpense:float,
     *   costTravel:float,
     *   cost:float,
     *   contribution:float,
     *   margin:float,
     *   costRateMissing:bool,
     *   reworkMinutes:int,
     *   goodwillMinutes:int,
     *   reworkCost:float,
     *   goodwillCost:float,
     *   reworkShare:float,
     *   planMinutes:int|null,
     *   actualMinutes:int,
     *   planMinutesDelta:int|null,
     *   planBudget:float|null,
     *   actualCost:float,
     *   planBudgetDelta:float|null
     * }>
     */
    public function byCustomer(CarbonImmutable $from, CarbonImmutable $to, ?int $customerId = null, ?int $projectId = null, array $excludedCustomerIds = []): array {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $customers = Customer::query()
            ->when($customerId !== null, fn($q) => $q->whereKey($customerId))
            ->when($excludedCustomerIds !== [], fn($q) => $q->whereNotIn('id', $excludedCustomerIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        // Projekte (inkl. Budget) einmal laden + nach Kunde gruppieren statt N×3 Queries; Geld-Aggregate bleiben
        // kundenweise, um die Semantik der Projekt-/Kundenfilter unverändert zu lassen.
        $projectsByCustomer = Project::query()
            ->when($projectId !== null, fn($q) => $q->whereKey($projectId))
            ->get(['id', 'customer_id', 'time_budget', 'budget'])
            ->groupBy(static fn(Project $p): int => (int) $p->customer_id);

        $pool = $this->pool($fromDate, $toDate, array_values($projectsByCustomer->flatten(1)->map(static fn(Project $p): int => (int) $p->id)->all()));

        return array_values($customers
            ->map(function (Customer $customer) use ($fromDate, $toDate, $projectsByCustomer, $projectId, $pool): array {
                /** @var \Illuminate\Support\Collection<int, Project> $customerProjects */
                $customerProjects = $projectsByCustomer->get((int) $customer->id, collect());

                $projectIds = array_values($customerProjects->pluck('id')->map(static fn($v): int => (int) $v)->all());

                $entries = [];
                foreach ($projectIds as $id) {
                    array_push($entries, ...($pool['time'][$id] ?? []));
                }
                $time = $this->timeAggregate($entries);

                $material = self::pooledMaterial($pool, $projectIds);
                if ($projectId !== null) {
                    // Projektfilter: strikt projektgebundene Aggregate — Spesen/
                    // Fahrten, die nur am Kunden hängen, zählen hier nicht mit.
                    $projectModel = $customerProjects->firstWhere('id', $projectId);
                    $expense = self::pooledExpense($pool, projectIds: $projectIds);
                    $travel = $projectModel instanceof Project
                        ? $this->travelAggregate($fromDate, $toDate, self::pooledTravelCost($pool, projectId: $projectId), customer: $customer, project: $projectModel)
                        : ['revenue' => 0.0, 'cost' => 0.0];
                } else {
                    $expense = self::pooledExpense($pool, customerId: (int) $customer->id, projectIds: $projectIds);
                    $travel = $this->travelAggregate($fromDate, $toDate, self::pooledTravelCost($pool, customerId: (int) $customer->id, projectIds: $projectIds), customer: $customer);
                }

                $planMinutes = $customerProjects->sum(static fn(Project $p): int => (int) $p->time_budget);
                $planBudget = $customerProjects->sum(static fn(Project $p): float => ($p->budget?->toFloat() ?? 0.0));

                $row = $this->composeRow(
                    $time,
                    $material,
                    $expense,
                    $travel,
                    planMinutes: $planMinutes > 0 ? (int) $planMinutes : null,
                    planBudget: $planBudget > 0 ? (float) $planBudget : null,
                );

                return array_merge([
                    'customerId' => (int) $customer->id,
                    'customerName' => (string) $customer->name,
                ], $row);
            })
            ->filter(static fn(array $r): bool => $r['totalMinutes'] > 0 || $r['revenue'] > 0.0 || $r['cost'] > 0.0)
            ->values()
            ->all());
    }

    /**
     * Aggregiert Zeiteinträge zu Minuten, Erlös und internen Kosten.
     *
     * @param  iterable<TimeEntry>  $entries
     * @return array{
     *   billableMinutes:int, nonBillableMinutes:int, totalMinutes:int,
     *   revenue:float, cost:float, costRateMissing:bool,
     *   reworkMinutes:int, goodwillMinutes:int, reworkCost:float, goodwillCost:float
     * }
     */
    private function timeAggregate(iterable $entries): array {
        $billableMinutes = 0;
        $nonBillableMinutes = 0;
        $revenue = 0.0;
        $cost = 0.0;
        $costRateMissing = false;
        // Rang 59a: klassifizierte Nacharbeit/Kulanz getrennt ausweisen.
        $reworkMinutes = 0;
        $goodwillMinutes = 0;
        $reworkCost = 0.0;
        $goodwillCost = 0.0;

        foreach ($entries as $e) {
            $minutes = (int) $e->minutes;
            if ($e->billable) {
                $billableMinutes += $minutes;
                $revenue += ($e->rate?->toFloat() ?? 0.0);
            } else {
                $nonBillableMinutes += $minutes;
            }

            $internal = ($e->internal_rate?->toFloat() ?? 0.0);
            $cost += $internal;
            if ($minutes > 0 && $internal <= 0.0) {
                $costRateMissing = true;
            }

            if ($e->rework_reason_classification_id !== null) {
                $reworkMinutes += $minutes;
                $reworkCost += $internal;
            }
            if ($e->goodwill_reason_classification_id !== null) {
                $goodwillMinutes += $minutes;
                $goodwillCost += $internal;
            }
        }

        return [
            'billableMinutes' => $billableMinutes,
            'nonBillableMinutes' => $nonBillableMinutes,
            'totalMinutes' => $billableMinutes + $nonBillableMinutes,
            'revenue' => round($revenue, 2),
            'cost' => round($cost, 2),
            'costRateMissing' => $costRateMissing,
            'reworkMinutes' => $reworkMinutes,
            'goodwillMinutes' => $goodwillMinutes,
            'reworkCost' => round($reworkCost, 2),
            'goodwillCost' => round($goodwillCost, 2),
        ];
    }

    /**
     * Rohdaten des Zeitraums in vier Abfragen statt je Projekt und Kunde: Zeiteinträge und
     * Materialsummen je Projekt, Spesen- und Fahrtsummen je Anker (Projekt, Kunde).
     *
     * @param  list<int>  $projectIds
     * @return array{
     *   time: array<int, list<TimeEntry>>,
     *   material: array<int, array{revenue: float, cost: float}>,
     *   expense: list<array{project: int|null, customer: int|null, billable: bool, sum: float}>,
     *   travel: list<array{project: int|null, customer: int|null, sum: float}>
     * }
     */
    private function pool(string $from, string $to, array $projectIds): array {
        $nullableInt = static fn(mixed $value): ?int => $value === null ? null : (int) $value;

        $time = [];
        $material = [];
        if ($projectIds !== []) {
            $entries = TimeEntry::query()
                ->whereBetween('date', DateRange::days($from, $to))
                ->whereIn('project_id', $projectIds)
                ->get(['project_id', 'minutes', 'billable', 'rate', 'internal_rate', 'rework_reason_classification_id', 'goodwill_reason_classification_id']);
            foreach ($entries as $entry) {
                $time[(int) $entry->project_id][] = $entry;
            }

            // Material hängt am Stundenzettel, der Projektbezug läuft über ihn.
            $timesheets = Timesheet::query()
                ->whereBetween('work_date', DateRange::days($from, $to))
                ->whereIn('project_id', $projectIds)
                ->pluck('project_id', 'id');
            if ($timesheets->isNotEmpty()) {
                $usages = MaterialUsage::query()
                    ->whereIn('timesheet_id', $timesheets->keys()->all())
                    ->groupBy('timesheet_id', 'billed')
                    ->toBase()
                    ->get(['timesheet_id', 'billed', DB::raw('SUM(line_total_net) AS total')]);
                foreach ($usages as $usage) {
                    $project = (int) $timesheets[$usage->timesheet_id];
                    $material[$project] ??= ['revenue' => 0.0, 'cost' => 0.0];
                    $material[$project]['cost'] += (float) $usage->total;
                    if ((bool) $usage->billed) {
                        $material[$project]['revenue'] += (float) $usage->total;
                    }
                }
            }
        }

        $expense = [];
        $rows = Expense::query()
            ->whereBetween('date', DateRange::days($from, $to))
            ->whereIn('status', self::settledExpenseStatuses())
            ->groupBy('project_id', 'customer_id', 'billable')
            ->toBase()
            ->get(['project_id', 'customer_id', 'billable', DB::raw('SUM(amount_net) AS total')]);
        foreach ($rows as $row) {
            $expense[] = ['project' => $nullableInt($row->project_id), 'customer' => $nullableInt($row->customer_id), 'billable' => (bool) $row->billable, 'sum' => (float) $row->total];
        }

        $travel = [];
        $rows = TravelLog::query()
            ->whereBetween('date', DateRange::days($from, $to))
            ->where('reimbursable', true)
            ->groupBy('project_id', 'customer_id')
            ->toBase()
            ->get(['project_id', 'customer_id', DB::raw('SUM(reimbursement_total) AS total')]);
        foreach ($rows as $row) {
            $travel[] = ['project' => $nullableInt($row->project_id), 'customer' => $nullableInt($row->customer_id), 'sum' => (float) $row->total];
        }

        return ['time' => $time, 'material' => $material, 'expense' => $expense, 'travel' => $travel];
    }

    /**
     * Material-Erlös (berechnet) und Direktaufwand (alle) der Projekte.
     *
     * @param  array{material: array<int, array{revenue: float, cost: float}>}  $pool
     * @param  list<int>  $projectIds
     * @return array{revenue:float, cost:float}
     */
    private static function pooledMaterial(array $pool, array $projectIds): array {
        $revenue = 0.0;
        $cost = 0.0;
        foreach ($projectIds as $id) {
            $revenue += $pool['material'][$id]['revenue'] ?? 0.0;
            $cost += $pool['material'][$id]['cost'] ?? 0.0;
        }

        return ['revenue' => round($revenue, 2), 'cost' => round($cost, 2)];
    }

    /**
     * Spesen aus dem Vorrat mit denselben Ankerregeln wie {@see expenseAggregate()}.
     *
     * @param  array{expense: list<array{project: int|null, customer: int|null, billable: bool, sum: float}>}  $pool
     * @param  list<int>|null  $projectIds
     * @return array{revenue:float, cost:float}
     */
    private static function pooledExpense(array $pool, ?int $projectId = null, ?int $customerId = null, ?array $projectIds = null): array {
        $revenue = 0.0;
        $cost = 0.0;
        foreach ($pool['expense'] as $row) {
            if (! self::anchored($row, $projectId, $customerId, $projectIds)) {
                continue;
            }
            $cost += $row['sum'];
            if ($row['billable']) {
                $revenue += $row['sum'];
            }
        }

        return ['revenue' => round($revenue, 2), 'cost' => round($cost, 2)];
    }

    /**
     * Erstattungsaufwand der Fahrten aus dem Vorrat: Projekt-Anker, sonst Kunde oder dessen Projekte.
     *
     * @param  array{travel: list<array{project: int|null, customer: int|null, sum: float}>}  $pool
     * @param  list<int>|null  $projectIds
     */
    private static function pooledTravelCost(array $pool, ?int $projectId = null, ?int $customerId = null, ?array $projectIds = null): float {
        $cost = 0.0;
        foreach ($pool['travel'] as $row) {
            // Fahrten kennen keinen reinen Projektlisten-Filter: ohne Projekt und Kunde zählt alles.
            if (self::anchored($row, $projectId, $customerId, $projectId === null && $customerId === null ? null : $projectIds)) {
                $cost += $row['sum'];
            }
        }

        return $cost;
    }

    /**
     * Trifft der Anker der Zeile den Filter? Ein Projekt gewinnt; mit Kunde zählt der Kunde oder eines
     * seiner Projekte; nur mit Projektliste eines daraus (leer = nichts); ohne Filter alles.
     *
     * @param  array{project: int|null, customer: int|null}  $row
     * @param  list<int>|null  $projectIds
     */
    private static function anchored(array $row, ?int $projectId, ?int $customerId, ?array $projectIds): bool {
        if ($projectId !== null) {
            return $row['project'] === $projectId;
        }
        if ($customerId !== null) {
            return $row['customer'] === $customerId || ($row['project'] !== null && $projectIds !== null && in_array($row['project'], $projectIds, true));
        }
        if ($projectIds !== null) {
            return $row['project'] !== null && in_array($row['project'], $projectIds, true);
        }

        return true;
    }

    /** @return list<string> Spesen, die als Aufwand zählen: freigegeben, erstattet, fakturiert. */
    private static function settledExpenseStatuses(): array {
        return [ExpenseStatus::Approved->value, ExpenseStatus::Reimbursed->value, ExpenseStatus::Invoiced->value];
    }

    /**
     * Spesen-Erlös (billable=true, freigegeben/erstattet/fakturiert) und
     * Direktaufwand (alle erstattungsfähigen) je Projekt- oder Kundenbezug.
     *
     * @param  list<int>|null  $projectIds
     * @return array{revenue:float, cost:float}
     */
    public function expenseAggregate(
        string $from,
        string $to,
        ?int $projectId = null,
        ?int $customerId = null,
        ?array $projectIds = null
    ): array {
        $base = Expense::query()
            ->whereBetween('date', DateRange::days($from, $to))
            ->whereIn('status', self::settledExpenseStatuses());

        if ($projectId !== null) {
            $base->where('project_id', $projectId);
        } elseif ($customerId !== null) {
            $base->where(function ($q) use ($customerId, $projectIds): void {
                $q->where('customer_id', $customerId);
                if ($projectIds !== null && $projectIds !== []) {
                    $q->orWhereIn('project_id', $projectIds);
                }
            });
        } elseif ($projectIds !== null) {
            $projectIds === [] ? $base->whereRaw('1=0') : $base->whereIn('project_id', $projectIds);
        }

        $revenue = (float) $base->clone()->where('billable', true)->sum('amount_net');
        $cost = (float) $base->clone()->sum('amount_net');

        return ['revenue' => round($revenue, 2), 'cost' => round($cost, 2)];
    }

    /**
     * Fahrt-Dimension (Vollaudit 2026-07, M7): Kosten = Erstattungsaufwand aus
     * TravelLog.reimbursement_total im Zeitraum (Projekt- bzw. Kunden-Anker;
     * Fahrten ohne Anker fließen bewusst nirgends ein — kein stilles Raten).
     * Erlös = Projektion der Anfahrt-Konditionen des {@see TravelChargeService}
     * über ALLE Touren des Zeitraums (inkl. bereits abgerechneter), analog zur
     * Material-Logik „abrechenbar = Erlös". Kunden ohne aktivierte
     * Anfahrt-Konditionen tragen 0 Erlös.
     *
     * @param  float  $cost  Erstattungsaufwand aus {@see pooledTravelCost()}
     * @return array{revenue:float, cost:float}
     */
    private function travelAggregate(string $from, string $to, float $cost, ?Customer $customer = null, ?Project $project = null): array {
        $revenue = 0.0;
        if ($customer instanceof Customer) {
            $revenue = (float) $this->travelCharges
                ->chargesForRange($customer, $project, ['from' => $from, 'to' => $to], null, pureMaterialOnly: false, includeBilled: true)
                ->sum(static fn(\App\Services\Billing\Travel\TravelCharge $c): float => $c->amount());
        }

        return ['revenue' => round($revenue, 2), 'cost' => round($cost, 2)];
    }

    /**
     * Setzt eine Ergebniszeile aus den vier Aggregaten zusammen.
     *
     * @param  array{billableMinutes:int, nonBillableMinutes:int, totalMinutes:int, revenue:float, cost:float, costRateMissing:bool, reworkMinutes:int, goodwillMinutes:int, reworkCost:float, goodwillCost:float}  $time
     * @param  array{revenue:float, cost:float}  $material
     * @param  array{revenue:float, cost:float}  $expense
     * @param  array{revenue:float, cost:float}  $travel
     * @return array{
     *   billableMinutes:int, nonBillableMinutes:int, totalMinutes:int, nonBillableShare:float,
     *   revenueTime:float, revenueMaterial:float, revenueExpense:float, revenueTravel:float, revenue:float,
     *   costTime:float, costMaterial:float, costExpense:float, costTravel:float, cost:float,
     *   contribution:float, margin:float, costRateMissing:bool,
     *   reworkMinutes:int, goodwillMinutes:int, reworkCost:float, goodwillCost:float, reworkShare:float,
     *   planMinutes:int|null, actualMinutes:int, planMinutesDelta:int|null,
     *   planBudget:float|null, actualCost:float, planBudgetDelta:float|null
     * }
     */
    private function composeRow(array $time, array $material, array $expense, array $travel, ?int $planMinutes, ?float $planBudget): array {
        $revenue = round($time['revenue'] + $material['revenue'] + $expense['revenue'] + $travel['revenue'], 2);
        $cost = round($time['cost'] + $material['cost'] + $expense['cost'] + $travel['cost'], 2);
        $contribution = round($revenue - $cost, 2);
        $margin = $revenue > 0.0 ? round(($contribution / $revenue) * 100, 2) : 0.0;

        $totalMinutes = $time['totalMinutes'];
        $nonBillableShare = $totalMinutes > 0
            ? round(($time['nonBillableMinutes'] / $totalMinutes) * 100, 2)
            : 0.0;

        $actualMinutes = $totalMinutes;
        $actualCost = $cost;

        return [
            'billableMinutes' => $time['billableMinutes'],
            'nonBillableMinutes' => $time['nonBillableMinutes'],
            'totalMinutes' => $totalMinutes,
            'nonBillableShare' => $nonBillableShare,
            'revenueTime' => $time['revenue'],
            'revenueMaterial' => $material['revenue'],
            'revenueExpense' => $expense['revenue'],
            'revenueTravel' => $travel['revenue'],
            'revenue' => $revenue,
            'costTime' => $time['cost'],
            'costMaterial' => $material['cost'],
            'costExpense' => $expense['cost'],
            'costTravel' => $travel['cost'],
            'cost' => $cost,
            'contribution' => $contribution,
            'margin' => $margin,
            'costRateMissing' => $time['costRateMissing'],
            'reworkMinutes' => $time['reworkMinutes'],
            'goodwillMinutes' => $time['goodwillMinutes'],
            'reworkCost' => $time['reworkCost'],
            'goodwillCost' => $time['goodwillCost'],
            'reworkShare' => $totalMinutes > 0 ? round(($time['reworkMinutes'] / $totalMinutes) * 100, 2) : 0.0,
            'planMinutes' => $planMinutes,
            'actualMinutes' => $actualMinutes,
            'planMinutesDelta' => $planMinutes !== null ? $actualMinutes - $planMinutes : null,
            'planBudget' => $planBudget,
            'actualCost' => $actualCost,
            'planBudgetDelta' => $planBudget !== null ? round($actualCost - $planBudget, 2) : null,
        ];
    }

    /**
     * Zeit-Erlös (abrechenbare rate-Snapshots) und Zeit-Kosten (internal_rate)
     * je Monat des Zeitraums (Feature 002, Monats-Chart). Bewusst NUR die
     * Zeit-Dimension mit einer Query — Material/Spesen/Fahrt haben keine
     * gemeinsame Monatsquelle ohne weitere Aggregationsläufe.
     *
     * @param  list<int>  $excludedCustomerIds  Feature 002: Zeiten auf Projekten
     *         ausgeblendeter Kunden entfallen; Übersteuerung regelt der Aufrufer.
     * @return list<array{month: string, monthLabel: string, revenue: float, cost: float}>
     */
    public function timeByMonth(CarbonImmutable $from, CarbonImmutable $to, string $unit, ?int $customerId = null, ?int $projectId = null, array $excludedCustomerIds = []): array {
        /** @var Collection<int, TimeEntry> $entries */
        $entries = TimeEntry::query()
            ->whereBetween('date', DateRange::days($from, $to))
            ->when($projectId !== null, fn($q) => $q->where('project_id', $projectId))
            ->when($projectId === null && $customerId !== null, fn($q) => $q->whereIn(
                'project_id',
                Project::query()->where('customer_id', $customerId)->select('id'),
            ))
            // NOT IN würde Zeiten ohne Projekt mit verwerfen — sie bleiben sichtbar.
            ->when($projectId === null && $customerId === null && $excludedCustomerIds !== [], fn($q) => $q->where(
                fn($w) => $w->whereNull('project_id')->orWhereNotIn(
                    'project_id',
                    Project::query()->whereIn('customer_id', $excludedCustomerIds)->select('id'),
                ),
            ))
            ->get(['date', 'billable', 'rate', 'internal_rate']);

        $granularity = ChartBucket::granularity($unit, $from, $to);
        if ($granularity === 'hour') {
            $granularity = 'day';
        }

        /** @var array<string, array{revenue: float, cost: float}> $byKey */
        $byKey = [];
        foreach ($entries as $entry) {
            if ($entry->date === null) {
                continue;
            }
            $key = ChartBucket::keyLabel($granularity, CarbonImmutable::parse($entry->date->toDateString()))[0];
            $byKey[$key] ??= ['revenue' => 0.0, 'cost' => 0.0];
            if ($entry->billable) {
                $byKey[$key]['revenue'] += ($entry->rate?->toFloat() ?? 0.0);
            }
            $byKey[$key]['cost'] += ($entry->internal_rate?->toFloat() ?? 0.0);
        }

        /** @var array<string, true> $seen */
        $seen = [];
        $series = [];
        for ($cursor = $from->startOfDay(); $cursor->lte($to); $cursor = $cursor->addDay()) {
            [$key, $label] = ChartBucket::keyLabel($granularity, $cursor);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $series[] = [
                'month' => $key,
                'monthLabel' => $label,
                'revenue' => round($byKey[$key]['revenue'] ?? 0.0, 2),
                'cost' => round($byKey[$key]['cost'] ?? 0.0, 2),
            ];
        }

        return $series;
    }

    /**
     * LV-Dimension (MVP-332, Feature 014 × 049): Kosten/Erlöse je LV-Position
     * (Ordnungszahl) eines Projekts mit Leistungsverzeichnis.
     *
     * Erlös je Position = im Zeitraum aufgemessene Menge (BoqItemProgress) ×
     * Einheitspreis — die Projektion der Abrechnung nach Aufmaß (vgl.
     * {@see \App\Services\Gaeb\BoqCostingService}); nur mengen-/preisbasiert
     * abrechenbare Positionsarten mit gepflegtem EP tragen Erlös.
     *
     * Kosten je Position werden über die ECHTEN Verknüpfungen zugeordnet:
     *  - TimeEntry → Bautagebuch-Eintrag → Aufmaß-Meldung (diary_entry_id),
     *  - MaterialUsage → direkte Aufmaß-Verknüpfung (material_usage_id) bzw.
     *    Positions-Mapping des Materialstamms (BoqItemMapping).
     * Mehrdeutige Verknüpfungen (Quellposten zeigt auf mehrere Positionen)
     * werden NICHT still aufgeteilt, sondern als „ohne Zuordnung" geführt —
     * ebenso Quellposten ganz ohne LV-Bezug (u. a. alle Spesen, denen das
     * Datenmodell keinen LV-Anker gibt). Invariante: Positions-Kosten +
     * „ohne Zuordnung" = Projektkosten aus {@see byProject()} (keine stille
     * Lücke).
     *
     * @return array{
     *   hasBoq: bool,
     *   positions: list<array{
     *     boqItemId:int, billId:int, billName:string, referenceNo:string,
     *     shortText:string|null, isAddendum:bool, unit:string|null,
     *     unitPrice:float|null, measuredQuantity:float, revenue:float,
     *     timeMinutes:int, costTime:float, costMaterial:float, cost:float,
     *     contribution:float, calculated:float|null, calcDelta:float|null
     *   }>,
     *   unassigned: array{timeMinutes:int, costTime:float, costMaterial:float, costExpense:float, cost:float},
     *   hasCalculation: bool,
     *   calculationImported: bool
     * }
     */
}
