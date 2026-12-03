<?php
/*
 * Created on   : Sun May 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BillingReportController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Reporting;

use App\Enums\Invoicing\InvoiceStatus;
use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reporting\Concerns\{RendersReportPdf, ResolvesReportScope, ResolvesStandardReportFilters, WritesReportCsv};
use App\Models\Customer\Customer;
use App\Models\Invoicing\Invoice;
use App\Models\Time\TimeEntry;
use App\Services\Billing\Contracts\ExternalRevenue;
use App\Services\Billing\Dto\{ExternalInvoice, ExternalInvoiceQuery};
use App\Services\Invoicing\DunningService;
use App\Services\Reporting\ReportFilters;
use App\Support\{ChartBucket, Tz};
use App\Support\Query\DateRange;
use Carbon\{Carbon, CarbonImmutable};
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\{Request, Response};
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Billing-/Rechnungs-Auswertung: Status, Aging, Top-Kunden, unbillte Zeiten.
 * Für Administratoren und Rollen mit timeEntry.viewAny (Buchhaltung, MVP-460).
 */
class BillingReportController extends Controller {
    use RendersReportPdf;
    use ResolvesGlobalDateRange;
    use ResolvesReportScope;
    use ResolvesStandardReportFilters;
    use WritesReportCsv;

    public function index(Request $request): View|SymfonyResponse {
        abort_unless($this->viewerSeesAllTimes(), 403);

        // Bewusst Datumsstrings: die Queries filtern teils DATETIME-Spalten
        // (created_at/issued_on) über Datumsgrenzen — Timestamps wären eine
        // Verhaltensänderung.
        [$fromDate, $toDate] = $this->resolveRange($request);
        $from = $fromDate->toDateString();
        $to = $toDate->toDateString();
        $today = Carbon::instance(Tz::today());

        // Standard-Set (Feature 002): Kunde/Projekt wirken auf Rechnungs- und
        // Angebotsaggregate, Mitarbeiter nur auf die Zeiten (Rechnungen kennen
        // keinen Bearbeiter). Der E-Rechnungs-Eingang bleibt org-weit —
        // IncomingEInvoice trägt keinen Kunden-/Projektanker. Status bewusst
        // NICHT im Set: der Rechnungsstatus ist hier Ausweis-Dimension
        // (Tabellen je Status), kein Filter. include_excluded blendet org-weit
        // ausgeblendete Kunden aus (Rechnungen/Angebote/Zeiten).
        $filterFields = ['customer', 'project', 'user', 'include_excluded'];
        $filters = $this->standardFilters($request, $filterFields, $fromDate, $toDate);

        $external = $this->externalInvoices($filters, $from, $to);
        $status = $this->aggregateByStatus($from, $to, $filters, $external);
        $aging = $this->aggregateAging($today, $filters);
        $perCustomer = $this->aggregatePerCustomer($from, $to, $filters);
        $unassigned = $this->aggregateUnassigned($external);
        $unbilled = $this->aggregateUnbilled($from, $to, $filters);
        $einvoicing = $this->aggregateEInvoicing($from, $to);
        // Vollaudit 2026-07 (N18): Angebots-/Belegketten-Kennzahlen.
        $documentChain = $this->aggregateDocumentChain($from, $to, $filters);

        $monthly = $this->monthlyBillableSeries($filters);

        if (in_array($request->query('export'), ['csv', 'xlsx'], true)) {
            return $this->exportCsv($status, $aging, $perCustomer, $unassigned, $unbilled, $einvoicing, $documentChain, $from, $to, $filters, $request);
        }
        if ($request->query('export') === 'pdf') {
            return $this->exportPdf($status, $aging, $perCustomer, $unassigned, $unbilled, $from, $to, $monthly, $filters, $request);
        }

        return view('reports.billing', [
            'from' => $from,
            'to' => $to,
            'status' => $status,
            'aging' => $aging,
            'perCustomer' => $perCustomer,
            'unassigned' => $unassigned,
            'unbilled' => $unbilled,
            'einvoicing' => $einvoicing,
            'documentChain' => $documentChain,
            'standardFilters' => $filters,
            'filterFields' => $filterFields,
            'monthlyBillableSeries' => $monthly['series'],
            'billableBands' => $monthly['bands'],
            'customerRevenueSeries' => $this->customerRevenueSeries($perCustomer, $filters),
            'periodPhrase' => $this->periodPhrase($this->bucketGranularity($filters->from, $filters->to)),
            'periodAxis' => $this->periodAxisLabel($this->bucketGranularity($filters->from, $filters->to)),
            ...$this->standardFilterOptions($filterFields, $filters),
        ]);
    }

    /**
     * Abrechenbare vs. nicht abrechenbare Stunden je Monat (Feature 002) —
     * aus dem billable-Flag der Zeiten; leere Serie statt Null-Bändern.
     *
     * @return array{series: list<array{x: string, billable: float, non_billable: float}>, bands: list<array{key: string, label: string}>}
     */
    private function monthlyBillableSeries(ReportFilters $filters): array {
        $bands = [
            ['key' => 'billable', 'label' => (string) __('Abrechenbar')],
            // Kontrastband schraffiert (§Diagramm-UX, Phase-54-Nacharbeit):
            // „Nicht abrechenbar" darf nicht wie eine gleichwertige zweite
            // Themenfarbe wirken.
            ['key' => 'non_billable', 'label' => (string) __('Nicht abrechenbar'), 'hatch' => true],
        ];

        /** @var Collection<int, TimeEntry> $entries */
        $entries = $filters->applyToTimeEntryQuery(
            TimeEntry::query()->whereBetween('date', DateRange::days($filters->from, $filters->to))
        )->get(['date', 'minutes', 'billable']);

        if ($entries->isEmpty()) {
            return ['series' => [], 'bands' => $bands]; // Leerzustand (§Diagramm-UX).
        }

        /** @var array<string, array{billable: int, non_billable: int}> $byKey */
        $byKey = [];
        $granularity = $this->bucketGranularity($filters->from, $filters->to);
        foreach ($entries as $entry) {
            if ($entry->date === null) {
                continue;
            }
            $key = ChartBucket::keyLabel($granularity, CarbonImmutable::parse($entry->date->toDateString()))[0];
            $byKey[$key] ??= ['billable' => 0, 'non_billable' => 0];
            $byKey[$key][$entry->billable ? 'billable' : 'non_billable'] += (int) $entry->minutes;
        }

        $series = [];
        foreach ($this->buildBucketsInRange($filters->from, $filters->to) as $bucket) {
            $series[] = [
                'x' => $bucket['shortLabel'],
                'billable' => round(($byKey[$bucket['key']]['billable'] ?? 0) / 60, 1),
                'non_billable' => round(($byKey[$bucket['key']]['non_billable'] ?? 0) / 60, 1),
            ];
        }

        return ['series' => $series, 'bands' => $bands];
    }

    /**
     * Umsatz (Brutto, ausgestellt + bezahlt) je Kunde, Top 15 — der Report
     * weist keine OFFENEN Beträge je Kunde aus (Aging ist org-weit ohne
     * Kundendimension), daher Pareto über den bestehenden Umsatz-Ausweis.
     * Drilldown öffnet den Kunden im Kunden-&-Projekte-Report.
     *
     * @param  array<int, array{customer: Customer, count: int, total: float, external: float}>  $perCustomer
     * @return list<array{x: string, y: float, url: string}>
     */
    private function customerRevenueSeries(array $perCustomer, ReportFilters $filters): array {
        return array_values(collect($perCustomer)
            ->filter(static fn(array $row): bool => $row['total'] > 0.0)
            ->take(15)
            ->map(fn(array $row): array => [
                'x' => (string) $row['customer']->name,
                'y' => round($row['total'], 2),
                'url' => route('reports.customer-project', array_merge($filters->toQueryParams(), [
                    'customer' => (string) $row['customer']->sqid,
                ])),
            ])
            ->all());
    }

    /**
     * Kunden-/Projektfilter auf eine Rechnungs-Query anwenden (Feature 002),
     * inkl. Ausblendung org-weit ausgeblendeter Kunden (Übersteuerungsregel wie
     * ReportFilters::customerExclusionActive(): nur ohne explizite Wahl).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Invoice>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Invoice>
     */
    private function applyInvoiceFilters($query, ReportFilters $filters) {
        return $query
            ->when($filters->customerId !== null, fn($q) => $q->where('customer_id', $filters->customerId))
            ->when($filters->projectId !== null, fn($q) => $q->where('project_id', $filters->projectId))
            // NOT IN würde NULL-Kunden mit verwerfen — kundenlose Belege bleiben sichtbar.
            ->when($this->activeExcludedCustomerIds($filters) !== [], fn($q) => $q->where(
                fn($w) => $w->whereNull('customer_id')->orWhereNotIn('customer_id', $this->activeExcludedCustomerIds($filters)),
            ));
    }

    /**
     * Feature 002: Ausblendung greift nur ohne explizite Kunden-/Projektwahl.
     *
     * @return list<int>
     */
    private function activeExcludedCustomerIds(ReportFilters $filters): array {
        return $filters->customerId === null && $filters->projectId === null
            ? $filters->excludedCustomerIds
            : [];
    }

    /**
     * Eingangs-/Validierungs-/Übergabe-Kennzahlen (Feature 066, MVP-169):
     * Prüfbereich nach Status, Validierungsquote beim Empfang, Übergaben an
     * die Buchhaltung und Mahnstufen der offenen Ausgangsrechnungen.
     *
     * @return array{
     *   incoming: array<string, array{count:int, gross:float}>,
     *   incoming_transferred: int,
     *   validation: array{checked:int, passed:int, failed:int},
     *   dunning: array<int, int>
     * }
     */
    private function aggregateEInvoicing(string $from, string $to): array {
        $incoming = [];
        $validation = ['checked' => 0, 'passed' => 0, 'failed' => 0];
        $transferred = 0;

        /** @var Collection<int, \App\Models\Invoicing\IncomingEInvoice> $records */
        $records = \App\Models\Invoicing\IncomingEInvoice::query()
            // Aufgeteilte Sammel-PDF (Feature 208): gezählt werden ihre Teile.
            ->where('status', '!=', \App\Enums\Invoicing\IncomingEInvoiceStatus::Split->value)
            ->whereBetween('received_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->get(['status', 'summary', 'transferred_at']);

        foreach ($records as $record) {
            $st = $record->status->value;
            $incoming[$st] ??= ['count' => 0, 'gross' => 0.0];
            $incoming[$st]['count']++;
            $incoming[$st]['gross'] += (float) data_get($record->summary, 'gross', 0);
            if ($record->transferred_at !== null) {
                $transferred++;
            }

            $result = data_get($record->summary, 'validation');
            if (is_array($result)) {
                $validation['checked']++;
                $failed = ($result['schema_errors'] ?? []) !== []
                    || ($result['kosit_valid'] ?? null) === false;
                $failed ? $validation['failed']++ : $validation['passed']++;
            }
        }

        $dunning = [1 => 0, 2 => 0, 3 => 0];
        /** @var Collection<int, Invoice> $dunned */
        $dunned = Invoice::query()
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid])
            ->where('dunning_level', '>', 0)
            ->get(['dunning_level']);
        foreach ($dunned as $inv) {
            $level = min(3, max(1, (int) $inv->dunning_level));
            $dunning[$level]++;
        }

        return [
            'incoming' => $incoming,
            'incoming_transferred' => $transferred,
            'validation' => $validation,
            'dunning' => $dunning,
        ];
    }

    /**
     * Angebots-/Belegketten-Kennzahlen (Vollaudit 2026-07, N18): Quotes je
     * Status, Annahmequote, Median Versand→Entscheidung, Pro-forma→Rechnung-
     * Überführungen und Storno-/Korrekturquote nach Belegtyp.
     *
     * @return array{
     *     quotes: array<string, int>,
     *     acceptance_rate: float|null,
     *     decision_median_days: float|null,
     *     conversions: array{quote_to_invoice: int, proforma_to_invoice: int},
     *     correction: array{invoices: int, cancellations: int, credit_notes: int, rate: float|null}
     * }
     */
    private function aggregateDocumentChain(string $from, string $to, ReportFilters $filters): array {
        $quotes = \App\Models\Sales\Quote::query()
            ->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->when($filters->customerId !== null, fn($q) => $q->where('customer_id', $filters->customerId))
            ->when($filters->projectId !== null, fn($q) => $q->where('project_id', $filters->projectId))
            // Feature 002: Angebote org-weit ausgeblendeter Kunden entfallen (NULL-Kunden bleiben).
            ->when($this->activeExcludedCustomerIds($filters) !== [], fn($q) => $q->where(
                fn($w) => $w->whereNull('customer_id')->orWhereNotIn('customer_id', $this->activeExcludedCustomerIds($filters)),
            ))
            ->get(['status', 'decided_at', 'updated_at', 'decision_snapshot', 'created_at']);

        $byStatus = [];
        /** @var list<float> $decisionDays */
        $decisionDays = [];
        foreach ($quotes as $quote) {
            $byStatus[$quote->status->value] = ($byStatus[$quote->status->value] ?? 0) + 1;
            $decidedAt = $quote->decided_at ?? data_get($quote->decision_snapshot, 'decided_at');
            if ($decidedAt !== null) {
                $hours = Carbon::parse((string) $quote->created_at)->diffInHours(Carbon::parse((string) $decidedAt));
                $decisionDays[] = max(0.0, (float) $hours / 24);
            }
        }

        $accepted = ($byStatus['accepted'] ?? 0) + ($byStatus['partially_accepted'] ?? 0);
        $decided = $accepted + ($byStatus['rejected'] ?? 0) + ($byStatus['expired'] ?? 0);
        sort($decisionDays);
        $n = count($decisionDays);
        $median = $n === 0 ? null : round(
            $n % 2 === 1 ? $decisionDays[intdiv($n, 2)] : ($decisionDays[$n / 2 - 1] + $decisionDays[$n / 2]) / 2,
            1,
        );

        $invoices = $this->applyInvoiceFilters(
            Invoice::query()->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59']),
            $filters,
        )->get(['type', 'quote_id', 'parent_invoice_id']);
        $regular = $invoices->where('type', Invoice::TYPE_INVOICE);

        return [
            'quotes' => $byStatus,
            'acceptance_rate' => $decided > 0 ? round($accepted / $decided * 100, 1) : null,
            'decision_median_days' => $median,
            'conversions' => [
                'quote_to_invoice' => $regular->whereNotNull('quote_id')->count(),
                'proforma_to_invoice' => $regular->whereNotNull('parent_invoice_id')->count(),
            ],
            'correction' => [
                'invoices' => $regular->count(),
                'cancellations' => $invoices->where('type', Invoice::TYPE_CANCELLATION)->count(),
                'credit_notes' => $invoices->where('type', Invoice::TYPE_CREDIT_NOTE)->count(),
                'rate' => $regular->count() > 0
                    ? round(($invoices->where('type', Invoice::TYPE_CANCELLATION)->count() + $invoices->where('type', Invoice::TYPE_CREDIT_NOTE)->count()) / $regular->count() * 100, 1)
                    : null,
            ],
        ];
    }

    /**
     * Lokale Rechnungen plus die Belege des Buchhaltungsprogramms (MVP-1115);
     * deren Anteil steht in `external`. Ohne bekanntes Netto zählt ein
     * externer Beleg nur brutto.
     *
     * @param  list<ExternalInvoice>  $external
     * @return array<string, array{count:int, subtotal:float, tax:float, total:float, external?:float}>
     */
    private function aggregateByStatus(string $from, string $to, ReportFilters $filters, array $external): array {
        $statuses = InvoiceStatus::values();
        $result = [];
        foreach ($statuses as $st) {
            $result[$st] = ['count' => 0, 'subtotal' => 0.0, 'tax' => 0.0, 'total' => 0.0];
        }

        /** @var Collection<int, Invoice> $invoices */
        $invoices = $this->applyInvoiceFilters(
            Invoice::query()
                ->where(function ($w) use ($from, $to): void {
                    $w->whereBetween('issued_on', DateRange::days($from, $to))
                        ->orWhere(function ($w2) use ($from, $to): void {
                            // Zeitstempel halboffen: gegen den Tagestext fiele der letzte Tag des Zeitraums heraus (MVP-1865).
                            DateRange::whereTimestampBetween($w2->whereNull('issued_on'), 'created_at', $from, $to);
                        });
                }),
            $filters,
        )->get(['status', 'subtotal', 'tax_amount', 'total']);

        foreach ($invoices as $inv) {
            $st = $inv->status->value;
            if (! isset($result[$st])) {
                $result[$st] = ['count' => 0, 'subtotal' => 0.0, 'tax' => 0.0, 'total' => 0.0];
            }
            $result[$st]['count']++;
            $result[$st]['subtotal'] += ($inv->subtotal?->toFloat() ?? 0.0);
            $result[$st]['tax'] += ($inv->tax_amount?->toFloat() ?? 0.0);
            $result[$st]['total'] += ($inv->total?->toFloat() ?? 0.0);
        }

        foreach ($external as $invoice) {
            $st = $invoice->status->value;
            $result[$st] ??= ['count' => 0, 'subtotal' => 0.0, 'tax' => 0.0, 'total' => 0.0];
            $result[$st]['count']++;
            $result[$st]['subtotal'] += $invoice->net ?? 0.0;
            $result[$st]['tax'] += $invoice->net !== null ? $invoice->gross - $invoice->net : 0.0;
            $result[$st]['total'] += $invoice->gross;
            $result[$st]['external'] = ($result[$st]['external'] ?? 0.0) + $invoice->gross;
        }

        return $result;
    }

    /**
     * Belege des Buchhaltungsprogramms ohne Kundenzuordnung (MVP-1117): eigene
     * Zeile unter den Top-Kunden, nicht im Pareto. Bei Kundenfilter leer, weil
     * die Abfrage dann nur den Kunden liefert.
     *
     * @param  list<ExternalInvoice>  $external
     * @return array{count:int, total:float}
     */
    private function aggregateUnassigned(array $external): array {
        $result = ['count' => 0, 'total' => 0.0];
        foreach ($external as $invoice) {
            if ($invoice->customerId === null) {
                $result['count']++;
                $result['total'] += $invoice->gross;
            }
        }

        return $result;
    }

    /**
     * Belege des Buchhaltungsprogramms für die Kunden-/Ausblendfilter des
     * Berichts; bei Projektfilter leer, externe Belege tragen kein Projekt.
     *
     * @return list<ExternalInvoice>
     */
    private function externalInvoices(ReportFilters $filters, ?string $from = null, ?string $to = null, bool $openOnly = false): array {
        if ($filters->projectId !== null) {
            return [];
        }

        return app(ExternalRevenue::class)->invoices(new ExternalInvoiceQuery(
            issuedFrom: $from !== null ? CarbonImmutable::parse($from) : null,
            issuedTo: $to !== null ? CarbonImmutable::parse($to) : null,
            customerId: $filters->customerId,
            excludedCustomerIds: $this->activeExcludedCustomerIds($filters),
            withCreditNotes: ! $openOnly,
            openOnly: $openOnly,
        ));
    }

    /**
     * Offene Posten wie in Mahnwesen und Belegkette: gestellte und teilweise
     * bezahlte Rechnungen ohne Pro-forma, Gutschrift und Stornobeleg, mit dem
     * offenen Betrag ({@see DunningService::openAmount()}), in Aging-Buckets
     * relativ zu due_on (oder issued_on falls due_on null).
     *
     * Dazu offene Rechnungen und Abschläge des Buchhaltungsprogramms
     * (MVP-1115), ihr Anteil in `external_total`.
     *
     * @return array{
     *   buckets: array<string, array{count:int, total:float}>,
     *   open_total: float,
     *   external_total: float
     * }
     */
    private function aggregateAging(Carbon $today, ReportFilters $filters): array {
        $bands = \App\Support\Billing\AgingBuckets::billing();
        $buckets = $bands->emptyCounts();

        /** @var Collection<int, Invoice> $invoices */
        $invoices = $this->applyInvoiceFilters(
            Invoice::query()
                ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid])
                ->whereNotIn('type', [Invoice::TYPE_PROFORMA, Invoice::TYPE_CANCELLATION, Invoice::TYPE_CREDIT_NOTE]),
            $filters,
        )->get();

        $dunning = app(DunningService::class);
        $openTotal = 0.0;
        foreach ($invoices as $inv) {
            $total = $dunning->openAmount($inv)->toFloat();
            $openTotal += $total;
            $reference = $inv->due_on ?? $inv->issued_on;
            $key = $bands->bucketFor($reference === null
                ? null
                : (int) Carbon::parse($reference)->startOfDay()->diffInDays($today, false));
            $buckets[$key] = [
                'count' => $buckets[$key]['count'] + 1,
                'total' => $buckets[$key]['total'] + $total,
            ];
        }

        $externalTotal = 0.0;
        foreach ($this->externalInvoices($filters, openOnly: true) as $invoice) {
            $externalTotal += $invoice->open;
            $reference = $invoice->dueOn ?? $invoice->issuedOn;
            $key = $bands->bucketFor($reference === null ? null : (int) $reference->startOfDay()->diffInDays($today, false));
            $buckets[$key] = [
                'count' => $buckets[$key]['count'] + 1,
                'total' => $buckets[$key]['total'] + $invoice->open,
            ];
        }

        return ['buckets' => $buckets, 'open_total' => $openTotal + $externalTotal, 'external_total' => $externalTotal];
    }

    /**
     * @return array<int, array{customer: Customer, count:int, total:float, external:float}>
     */
    private function aggregatePerCustomer(string $from, string $to, ReportFilters $filters): array {
        /** @var Collection<int, Invoice> $invoices */
        $invoices = $this->applyInvoiceFilters(
            Invoice::query()
                ->whereBetween('issued_on', DateRange::days($from, $to))
                ->whereIn('status', Invoice::ISSUED_STATUSES)
                ->whereNotIn('type', Invoice::NON_REVENUE_TYPES),
            $filters,
        )->get(['customer_id', 'total']);

        /** @var array<int, array{count:int, total:float, external:float}> $agg */
        $agg = [];
        foreach ($invoices as $inv) {
            $cid = (int) $inv->customer_id;
            if (! isset($agg[$cid])) {
                $agg[$cid] = ['count' => 0, 'total' => 0.0, 'external' => 0.0];
            }
            $agg[$cid]['count']++;
            $agg[$cid]['total'] += ($inv->total?->toFloat() ?? 0.0);
        }

        // Bei externer Rechnungshoheit existieren die Rechnungen nur im
        // Buchhaltungsprogramm — dessen Umsatzquelle liefert sie nach (MVP-1034).
        // Bei aktivem Projektfilter ehrlich leer: externe Belege tragen keine
        // Projektzuordnung.
        $external = $filters->projectId === null
            ? app(ExternalRevenue::class)->perCustomer($from, $to, $filters->customerId, $this->activeExcludedCustomerIds($filters))
            : [];
        foreach ($external as $cid => $ext) {
            if (! isset($agg[$cid])) {
                $agg[$cid] = ['count' => 0, 'total' => 0.0, 'external' => 0.0];
            }
            $agg[$cid]['count'] += $ext['count'];
            $agg[$cid]['total'] += $ext['total'];
            $agg[$cid]['external'] += $ext['total'];
        }

        if ($agg === []) {
            return [];
        }

        /** @var Collection<int, Customer> $customers */
        $customers = Customer::query()->whereIn('id', array_keys($agg))->orderBy('name')->get();
        $rows = [];
        foreach ($customers as $c) {
            $cid = (int) $c->id;
            $rows[] = [
                'customer' => $c,
                'count' => $agg[$cid]['count'],
                'total' => $agg[$cid]['total'],
                'external' => $agg[$cid]['external'],
            ];
        }
        usort($rows, static fn($a, $b): int => $b['total'] <=> $a['total']);

        return $rows;
    }

    /**
     * Billable TimeEntries im Zeitraum, die noch kein Abrechnungspfad verbraucht hat.
     *
     * @return array{count:int, minutes:int, projected_revenue:float}
     */
    private function aggregateUnbilled(string $from, string $to, ReportFilters $filters): array {
        // MVP-460: exported ist der kanonische Verbraucht-Flag aller drei
        // Abrechnungspfade (Rechnung, Kontomodus, Faktura-Übergabe). Der
        // frühere Abgleich gegen invoice_items.time_entry_id übersah die per
        // Pivot gebündelten Nicht-Primär-Einträge — die KPI war überhöht.
        /** @var Collection<int, TimeEntry> $entries */
        $entries = $filters->applyToTimeEntryQuery(
            TimeEntry::query()
                ->where('billable', true)
                ->whereBetween('date', DateRange::days($from, $to))
                ->where('exported', false)
        )->get(['minutes', 'rate']);

        $minutes = 0;
        $revenue = 0.0;
        foreach ($entries as $e) {
            $minutes += (int) $e->minutes;
            // TimeEntry.rate (kanonischer Abrechnungs-Snapshot vom RateCalculator) summieren
            // statt neu zu rechnen — vermeidet Rundungs-/Tarif-Drift.
            $revenue += ($e->rate?->toFloat() ?? 0.0);
        }

        return [
            'count' => $entries->count(),
            'minutes' => $minutes,
            'projected_revenue' => $revenue,
        ];
    }

    /**
     * @param  array<string, mixed>  $status
     * @param  array<string, mixed>  $aging
     * @param  array<int, array<string, mixed>>  $perCustomer
     * @param  array{count:int, total:float}  $unassigned
     * @param  array<string, mixed>  $unbilled
     * @param  array<string, mixed>  $einvoicing
     * @param  array{quotes: array<string, int>, acceptance_rate: float|null, decision_median_days: float|null, conversions: array{quote_to_invoice: int, proforma_to_invoice: int}, correction: array{invoices: int, cancellations: int, credit_notes: int, rate: float|null}}  $documentChain
     */
    private function exportCsv(array $status, array $aging, array $perCustomer, array $unassigned, array $unbilled, array $einvoicing, array $documentChain, string $from, string $to, ReportFilters $filters, Request $request): Response {
        $filename = sprintf('billing_%s_%s.csv', $from, $to);
        $rows = [];
        $agingLabel = (string) __('reporting.csv.aging');
        $customerLabel = (string) __('reporting.csv.customer');
        $unbilledLabel = (string) __('reporting.csv.unbilled_time');
        $incomingLabel = (string) __('reporting.csv.incoming_invoices');
        $validationLabel = (string) __('reporting.csv.incoming_validation');
        $quotesLabel = (string) __('reporting.csv.quotes');
        $chainLabel = (string) __('reporting.csv.document_chain');
        $correctionLabel = (string) __('reporting.csv.correction');
        $rows[] = [(string) __('reporting.csv.area'), (string) __('reporting.csv.key'), (string) __('reporting.csv.count'), (string) __('reporting.csv.value_eur')];
        foreach ($status as $st => $s) {
            $rows[] = [(string) __('reporting.csv.status'), $st, $s['count'], NumberHelper::toUSFormat($s['total'], 2)];
            if (($s['external'] ?? 0.0) != 0.0) {
                $rows[] = [(string) __('reporting.csv.status'), $st . ' (' . __('reporting.external_share') . ')', '', NumberHelper::toUSFormat($s['external'], 2)];
            }
        }
        foreach ($aging['buckets'] as $k => $b) {
            $rows[] = [$agingLabel, $k, $b['count'], NumberHelper::toUSFormat($b['total'], 2)];
        }
        $rows[] = [$agingLabel, (string) __('reporting.csv.open_total'), '', NumberHelper::toUSFormat($aging['open_total'], 2)];
        if ($aging['external_total'] != 0.0) {
            $rows[] = [$agingLabel, (string) __('reporting.csv.open_total') . ' (' . __('reporting.external_share') . ')', '', NumberHelper::toUSFormat($aging['external_total'], 2)];
        }
        foreach ($perCustomer as $r) {
            $rows[] = [$customerLabel, $r['customer']->name, $r['count'], NumberHelper::toUSFormat($r['total'], 2)];
            if (($r['external'] ?? 0.0) != 0.0) {
                $rows[] = [$customerLabel, $r['customer']->name . ' (' . __('reporting.external_share') . ')', '', NumberHelper::toUSFormat($r['external'], 2)];
            }
        }
        if ($unassigned['count'] > 0) {
            $rows[] = [$customerLabel, (string) __('reporting.unassigned_customer'), $unassigned['count'], NumberHelper::toUSFormat($unassigned['total'], 2)];
        }
        $rows[] = [$unbilledLabel, (string) __('reporting.csv.entries'), $unbilled['count'], ''];
        $rows[] = [$unbilledLabel, (string) __('reporting.csv.minutes'), $unbilled['minutes'], ''];
        $rows[] = [$unbilledLabel, (string) __('reporting.csv.projected_eur'), '', NumberHelper::toUSFormat($unbilled['projected_revenue'], 2)];
        foreach ($einvoicing['incoming'] as $st => $s) {
            $rows[] = [$incomingLabel, $st, $s['count'], NumberHelper::toUSFormat($s['gross'], 2)];
        }
        $rows[] = [$incomingLabel, (string) __('reporting.csv.transferred'), $einvoicing['incoming_transferred'], ''];
        $rows[] = [$validationLabel, (string) __('reporting.csv.checked'), $einvoicing['validation']['checked'], ''];
        $rows[] = [$validationLabel, (string) __('reporting.csv.passed'), $einvoicing['validation']['passed'], ''];
        $rows[] = [$validationLabel, (string) __('reporting.csv.failed_lc'), $einvoicing['validation']['failed'], ''];
        foreach ($einvoicing['dunning'] as $level => $count) {
            $rows[] = [(string) __('reporting.csv.dunning_level'), (string) $level, $count, ''];
        }
        // Vollaudit 2026-07 (N18): Angebots-/Belegketten-Block.
        foreach ($documentChain['quotes'] as $st => $count) {
            $rows[] = [$quotesLabel, $st, $count, ''];
        }
        $rows[] = [$quotesLabel, (string) __('reporting.csv.acceptance_rate_percent'), '', $documentChain['acceptance_rate'] !== null ? NumberHelper::toUSFormat($documentChain['acceptance_rate'], 1) : ''];
        $rows[] = [$quotesLabel, (string) __('reporting.csv.median_decision_days'), '', $documentChain['decision_median_days'] !== null ? NumberHelper::toUSFormat($documentChain['decision_median_days'], 1) : ''];
        $rows[] = [$chainLabel, (string) __('reporting.csv.quote_to_invoice'), $documentChain['conversions']['quote_to_invoice'], ''];
        $rows[] = [$chainLabel, (string) __('reporting.csv.proforma_to_invoice'), $documentChain['conversions']['proforma_to_invoice'], ''];
        $rows[] = [$correctionLabel, (string) __('reporting.csv.cancellations'), $documentChain['correction']['cancellations'], ''];
        $rows[] = [$correctionLabel, (string) __('reporting.csv.credit_notes'), $documentChain['correction']['credit_notes'], ''];
        $rows[] = [$correctionLabel, (string) __('reporting.csv.rate_percent'), '', $documentChain['correction']['rate'] !== null ? NumberHelper::toUSFormat($documentChain['correction']['rate'], 1) : ''];

        return $this->csvWithMetadata($rows, $filename, 'billing', $filters->toAuditArray(), $request);
    }

    /**
     * @param  array<string, array{count:int, subtotal:float, tax:float, total:float, external?:float}>  $status
     * @param  array{buckets: array<string, array{count:int, total:float}>, open_total: float, external_total: float}  $aging
     * @param  array<int, array{customer: Customer, count:int, total:float, external:float}>  $perCustomer
     * @param  array{count:int, total:float}  $unassigned
     * @param  array{count:int, minutes:int, projected_revenue:float}  $unbilled
     * @param  array{series: list<array{x: string, billable: float, non_billable: float}>, bands: list<array{key: string, label: string}>}  $monthly
     */
    private function exportPdf(array $status, array $aging, array $perCustomer, array $unassigned, array $unbilled, string $from, string $to, array $monthly, ReportFilters $filters, Request $request): SymfonyResponse {
        $filename = sprintf('billing_%s_%s.pdf', $from, $to);
        return $this->pdfDownload('reports.pdf.billing', [
            'status' => $status,
            'aging' => $aging,
            'perCustomer' => $perCustomer,
            'unassigned' => $unassigned,
            'unbilled' => $unbilled,
            'from' => $from,
            'to' => $to,
            'chart' => [
                'type' => 'stacked-bar-h',
                'title' => __('Abrechenbare und nicht abrechenbare Stunden je Monat'),
                'unit' => 'h',
                'xLabel' => __('Monat'),
                'series' => $monthly['series'],
                'bands' => $monthly['bands'],
            ],
        ], $filename, request: $request, reportCode: 'billing', filters: $filters->toAuditArray());
    }
}
