<?php
/*
 * Created on   : Sat Aug 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AccountingReportController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\{BwaGroup, OpenItemDirection};
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reporting\Concerns\{RendersReportPdf, WritesReportCsv};
use App\Models\Accounting\{AccountingAccount, AccountingProfile};
use App\Models\Finance\CostCenter;
use App\Models\Platform\Organization;
use App\Services\Accounting\Filing\{RecapitulativeStatementService, VatFilingPeriodService, VatReturnPeriod, VatReturnService};
use App\Services\Accounting\{OpenItemService, TaxationMethodResolver, VatFilingProfileResolver};
use App\Services\Accounting\Reports\{AbstractAccountingReportBuilder, AccountLedgerBuilder, BwaBuilder, DataQualityBuilder, EuerPreviewBuilder, ExchangeDifferenceBuilder, ExportContextBuilder, FixedAssetScheduleBuilder, LiquidityBuilder, LiquidityForecastBuilder, ProfitAndLossBuilder, ReplacementForecastBuilder, TrialBalanceBuilder};
use App\Services\Calendar\Filing\FilingDeadlineCalculator;
use App\Services\UI\DateRangeContext;
use App\Support\{Setting, Sqid, Tz};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Finanzberichte der lokalen Buchhaltung (Feature 125, MVP-676).
 *
 * Alle Berichte teilen denselben Zeitraum (globaler Header) und dieselbe
 * Datenquelle (die Builder unter {@see \App\Services\Accounting\Reports}) —
 * Liste, Kennzahl und Export können deshalb nicht auseinanderlaufen.
 */
class AccountingReportController extends Controller {
    use RendersReportPdf;
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;
    use WritesReportCsv;

    public function __construct(
        private readonly TrialBalanceBuilder $trialBalances,
        private readonly AccountLedgerBuilder $accountLedgers,
        private readonly EuerPreviewBuilder $euerPreviews,
        private readonly ProfitAndLossBuilder $profitAndLosses,
        private readonly BwaBuilder $bwas,
        private readonly LiquidityBuilder $liquidities,
        private readonly LiquidityForecastBuilder $forecasts,
        private readonly DataQualityBuilder $qualities,
        private readonly ExportContextBuilder $exportContexts,
        private readonly OpenItemService $openItems,
        private readonly VatFilingPeriodService $periods,
        private readonly VatReturnService $returns,
        private readonly VatFilingProfileResolver $filing,
        private readonly TaxationMethodResolver $taxation,
        private readonly RecapitulativeStatementService $recapitulatives,
        private readonly FilingDeadlineCalculator $deadlines,
        private readonly FixedAssetScheduleBuilder $fixedAssetSchedules,
    ) {}

    public function index(): View {
        $this->authorizeView();
        [$from, $to] = $this->range();
        $organization = $this->currentOrganizationOrAbort();

        return view('reports.accounting.index', [
            'from' => $from,
            'to' => $to,
            'quality' => $this->qualities->build($organization, $from, $to),
            'liquidity' => $this->liquidities->build($organization, $to),
        ]);
    }

    /** Summen- und Saldenliste. */
    public function trialBalance(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        [$from, $to] = $this->range();
        $organization = $this->currentOrganizationOrAbort();
        $data = $this->trialBalances->build($organization, $from, $to);

        if ($this->wantsExport($request)) {
            return $this->export($request, 'accounting-trial-balance', 'accounting.trial_balance', $from, $to, array_merge(
                [[
                    (string) __('accounting.ledger.column.number'),
                    (string) __('accounting.ledger.column.name'),
                    (string) __('accounting.reports.column.opening'),
                    (string) __('accounting.ledger.column.debit'),
                    (string) __('accounting.ledger.column.credit'),
                    (string) __('accounting.reports.column.balance'),
                ]],
                array_map(static fn (array $row): array => [
                    (string) $row['account']->number,
                    (string) $row['account']->name,
                    (string) $row['opening'],
                    (string) $row['debit'],
                    (string) $row['credit'],
                    (string) $row['balance'],
                ], $data['rows']),
                NumberHelper::comparePrecise($data['carried_result'], '0.00', 2) === 0 ? [] : [[
                    '',
                    (string) __('accounting.reports.carried_result'),
                    $data['carried_result'],
                    '',
                    '',
                    $data['carried_result'],
                ]],
            ));
        }

        return view('reports.accounting.trial-balance', $data + ['from' => $from, 'to' => $to]);
    }

    /**
     * Anlagenspiegel eines Geschäftsjahres (Feature 133, MVP-890) — aus dem
     * AfA-Plan, daher für das Geschäftsjahr, in dem der Zeitraum beginnt.
     */
    public function fixedAssetSchedule(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        $organization = $this->currentOrganizationOrAbort();
        $profile = AccountingProfile::query()->where('organization_id', $organization->id)->first();
        $startMonth = $profile instanceof AccountingProfile ? max(1, (int) $profile->fiscal_year_start_month) : 1;
        $currency = $profile instanceof AccountingProfile ? $profile->base_currency : CurrencyCode::Euro;

        $year = $this->yearInRange($request, min(12, $startMonth));
        $data = $this->fixedAssetSchedules->build($organization, $year, $startMonth, $currency);

        if ($this->wantsExport($request)) {
            $columns = FixedAssetScheduleBuilder::COLUMNS;

            return $this->export($request, 'accounting-fixed-asset-schedule', 'accounting.fixed_asset_schedule', $data['starts_on'], $data['ends_on'], array_merge(
                [array_merge([(string) __('accounting.fixed_assets.column.no'), (string) __('accounting.fixed_assets.column.name')], array_map(static fn (string $c): string => (string) __('accounting.reports.fixed_asset_schedule.' . $c), $columns))],
                array_map(static fn (array $row): array => array_merge(
                    [(string) $row['asset']->asset_no, (string) $row['asset']->name],
                    array_map(static fn (string $c): string => $row['values'][$c]->getAmount(), $columns),
                ), $data['rows']),
                [array_merge([(string) __('accounting.ledger.entry.total'), ''], array_map(static fn (string $c): string => $data['totals'][$c]->getAmount(), $columns))],
            ));
        }

        return view('reports.accounting.fixed-asset-schedule', $data);
    }

    /** Restwert- und Ersatzprognose (Feature 133/074, MVP-908). */
    public function replacementForecast(Request $request, ReplacementForecastBuilder $builder): View|SymfonyResponse {
        $this->authorizeView();
        $organization = $this->currentOrganizationOrAbort();
        $profile = AccountingProfile::query()->where('organization_id', $organization->id)->first();
        $startMonth = $profile instanceof AccountingProfile ? max(1, (int) $profile->fiscal_year_start_month) : 1;
        $horizon = min(15, max(1, $request->integer('years', 5)));
        $inflation = (string) (Setting::get('finance.fixed_assets.replacement_inflation_pct', 0) ?? 0);
        $data = $builder->build($organization, Tz::today(), $horizon, is_numeric($inflation) ? $inflation : '0', $startMonth);

        if ($this->wantsExport($request)) {
            return $this->export($request, 'accounting-replacement-forecast', 'accounting.replacement_forecast', $data['asOf'], $data['until'], array_merge(
                [[(string) __('accounting.fixed_assets.column.no'), (string) __('accounting.fixed_assets.column.name'), (string) __('accounting.reports.replacement.ends_on'), (string) __('accounting.reports.replacement.book_value'), (string) __('accounting.reports.replacement.replacement')]],
                array_map(static fn (array $row): array => [(string) $row['asset']->asset_no, (string) $row['asset']->name, $row['ends_on']->toDateString(), $row['book_value'], $row['replacement']], $data['assets']),
            ));
        }

        return view('reports.accounting.replacement-forecast', $data + ['horizon' => $horizon, 'inflation' => $inflation]);
    }

    /** Kontenblatt eines einzelnen Kontos. */
    public function accountLedger(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        [$from, $to] = $this->range();
        $organization = $this->currentOrganizationOrAbort();

        $accounts = AccountingAccount::query()
            ->where('organization_id', $organization->id)
            ->orderBy('number')
            ->get();

        $selected = null;
        $requested = (string) $request->query('account', '');
        if ($requested !== '') {
            $selected = $accounts->firstWhere('id', (int) Sqid::decodeOrNumeric(AccountingAccount::class, $requested));
        }
        $selected ??= $accounts->first();

        if ($selected !== null && $this->wantsExport($request)) {
            // Der Export braucht alle Zeilen — eine Seite wäre ein anderer
            // Bericht als der auf dem Bildschirm.
            $lines = $this->accountLedgers->build($organization, $selected, $from, $to)['lines'];
            return $this->export($request, 'accounting-account-ledger', 'accounting.account_ledger', $from, $to, array_merge(
                [[
                    (string) __('accounting.ledger.column.booked_on'),
                    (string) __('accounting.ledger.column.journal_no'),
                    (string) __('accounting.ledger.column.memo'),
                    (string) __('accounting.ledger.column.debit'),
                    (string) __('accounting.ledger.column.credit'),
                ]],
                array_values(array_map(static fn ($line): array => [
                    (string) ($line->entry?->booked_on->toDateString() ?? ''),
                    (string) ($line->entry instanceof \App\Models\Accounting\AccountingEntry ? $line->entry->journal_no : ''),
                    (string) ($line->entry instanceof \App\Models\Accounting\AccountingEntry ? $line->entry->memo : ''),
                    (string) ($line->debit?->getAmount() ?? '0.00'),
                    (string) ($line->credit?->getAmount() ?? '0.00'),
                ], $lines instanceof Collection ? $lines->all() : [])),
            ));
        }

        // Die Ansicht blättert: Ein Sachkonto kann zehntausende Zeilen tragen.
        $data = $selected !== null
            ? $this->accountLedgers->build($organization, $selected, $from, $to, 100)
            : ['opening' => '0.00', 'lines' => collect(), 'closing' => '0.00'];

        return view('reports.accounting.account-ledger', $data + [
            'accounts' => $accounts,
            'selected' => $selected,
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * Umsatzsteuer-Vorschau je Voranmeldungszeitraum (MVP-676/685).
     *
     * Je Voranmeldungszeitraum, den die Kopfzeile berührt, ein Reiter: Eine
     * Auswertung über Periodengrenzen hinweg sähe aus wie eine Voranmeldung,
     * wäre aber keine.
     */
    public function vat(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        $organization = $this->currentOrganizationOrAbort();
        [$period, $periodTabs] = $this->returnPeriods($request, $organization);
        [$from, $to] = $this->range();

        if ($period === null) {
            // Kleinunternehmer: kein Voranmeldungszeitraum, keine Vorschau.
            return view('reports.accounting.vat', [
                'rows' => [], 'output' => '0.00', 'input' => '0.00', 'payable' => '0.00',
                'method' => $this->taxation->at($organization),
                'period' => null, 'periodTabs' => $periodTabs, 'interval' => $this->filing->at($organization),
                'has_extension' => false, 'special_prepayment' => '0.00', 'remaining' => '0.00', 'unclear' => [],
                'from' => $from, 'to' => $to,
            ]);
        }

        $data = $this->returns->preview($organization, $period);

        if ($this->wantsExport($request)) {
            $rows = [[
                (string) __('accounting.ledger.column.account'),
                (string) __('accounting.reports.column.direction'),
                (string) __('accounting.ledger.column.amount'),
            ]];
            foreach ($data['rows'] as $row) {
                $rows[] = [
                    (string) $row['account']->displayLabel(),
                    (string) __('enums.finance.tax-code-direction.' . $row['direction']),
                    (string) $row['amount'],
                ];
            }
            if ((float) $data['special_prepayment'] !== 0.0) {
                $rows[] = [(string) __('accounting.filing.field.special_prepayment'), '', '-' . $data['special_prepayment']];
            }
            // Kennziffern mit exportieren — sie sind der Abgleich mit der Erklärung.
            foreach ($data['fields'] as $field) {
                $rows[] = [
                    (string) __('accounting.filing.fields.column.field') . ' ' . $field['field'],
                    (string) $field['base'],
                    (string) $field['tax'],
                ];
            }
            foreach ($data['unclear'] as $item) {
                $rows[] = [__('accounting.reports.unclear.title') . ': ' . $item, '', ''];
            }

            return $this->export($request, 'accounting-vat', 'accounting.vat', $period->from, $period->to, $rows);
        }

        return view('reports.accounting.vat', $data + [
            'periodTabs' => $periodTabs,
            'from' => $period->from,
            'to' => $period->to,
        ]);
    }

    /**
     * Zusammenfassende Meldung (MVP-687) — je Empfänger-USt-IdNr.
     *
     * Die Frist steht daneben und verlängert sich **nicht** mit der
     * Dauerfristverlängerung (§ 18a Abs. 1 UStG).
     */
    public function recapitulative(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        $organization = $this->currentOrganizationOrAbort();
        [$period, $periodTabs] = $this->returnPeriods($request, $organization);
        [$from, $to] = $this->range();

        $rangeFrom = $period !== null ? $period->from : $from;
        $rangeTo = $period !== null ? $period->to : $to;
        $data = $this->recapitulatives->report($organization, $rangeFrom, $rangeTo);

        if ($this->wantsExport($request)) {
            $rows = [[
                (string) __('accounting.recapitulative.column.vat_id'),
                (string) __('accounting.ledger.column.name'),
                (string) __('accounting.recapitulative.column.kind'),
                (string) __('accounting.ledger.column.amount'),
            ]];
            foreach ($data['rows'] as $row) {
                $rows[] = [(string) $row['vat_id'], (string) $row['name'], (string) __('accounting.recapitulative.kind.' . $row['kind']), (string) $row['amount']];
            }

            return $this->export($request, 'accounting-recapitulative', 'accounting.recapitulative', $rangeFrom, $rangeTo, $rows);
        }

        return view('reports.accounting.recapitulative', $data + [
            'period' => $period,
            'periodTabs' => $periodTabs,
            'due_on' => $period !== null ? $this->deadlines->recapitulative($this->filing->filingProfile($organization, $period->to), $period->periodKey()) : null,
            'from' => $rangeFrom,
            'to' => $rangeTo,
        ]);
    }

    public function euer(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        [$from, $to] = $this->range();
        $data = $this->euerPreviews->build($this->currentOrganizationOrAbort(), $from, $to);

        if ($this->wantsExport($request)) {
            $rows = [[
                (string) __('accounting.reports.column.euer_category'),
                (string) __('accounting.reports.column.gross'),
                (string) __('accounting.reports.column.deductible'),
                (string) __('accounting.reports.column.not_deductible'),
            ]];
            foreach ($data['rows'] as $row) {
                $rows[] = [
                    (string) $row['category']->label(),
                    (string) $row['gross'],
                    (string) $row['deductible'],
                    (string) $row['not_deductible'],
                ];
            }
            foreach ($data['unclear'] as $item) {
                $rows[] = [__('accounting.reports.unclear.title') . ': ' . $item, '', '', ''];
            }

            return $this->export($request, 'accounting-euer', 'accounting.euer', $from, $to, $rows);
        }

        return view('reports.accounting.euer', $data + ['from' => $from, 'to' => $to]);
    }

    public function profitAndLoss(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        [$from, $to] = $this->range();
        $organization = $this->currentOrganizationOrAbort();
        $compare = $this->compareMode($request);
        $costCenters = $this->costCenters($organization);
        $costCenter = $this->costCenter($request, $costCenters);
        $data = $this->profitAndLosses->build($organization, $from, $to, $compare, $costCenter?->id);
        $hasCompare = $data['compare_totals'] !== null;

        if ($this->wantsExport($request)) {
            $header = [
                (string) __('accounting.ledger.column.account'),
                (string) __('accounting.reports.column.section'),
                (string) __('accounting.ledger.column.amount'),
            ];
            if ($hasCompare) {
                $header[] = (string) __('accounting.bwa.compare.' . $compare);
                $header[] = (string) __('accounting.bwa.column.delta');
                $header[] = (string) __('accounting.bwa.column.delta_pct');
            }
            $rows = [$header];
            foreach (['income', 'expense'] as $side) {
                foreach ($data[$side] as $row) {
                    $line = [(string) $row['account']->displayLabel(), (string) __('accounting.reports.section.' . $side), (string) $row['amount']];
                    if ($hasCompare) {
                        $line[] = (string) $row['compare'];
                        $line[] = (string) $row['delta'];
                        $line[] = (string) ($row['delta_pct'] ?? '');
                    }
                    $rows[] = $line;
                }
            }

            return $this->export($request, 'accounting-pnl', 'accounting.pnl', $from, $to, $rows);
        }

        return view('reports.accounting.profit-and-loss', $data + [
            'from' => $from,
            'to' => $to,
            'costCenters' => $costCenters,
            'costCenter' => $costCenter,
            'compareModes' => [
                AbstractAccountingReportBuilder::COMPARE_NONE,
                AbstractAccountingReportBuilder::COMPARE_PREVIOUS_YEAR,
                AbstractAccountingReportBuilder::COMPARE_PREVIOUS_MONTH,
                AbstractAccountingReportBuilder::COMPARE_BUDGET,
            ],
        ]);
    }

    /**
     * Betriebswirtschaftliche Auswertung (Feature 142, MVP-709) — eigener
     * Zeitraum in der Filterleiste (Vormonat/Monatsraster brauchen
     * Monatsgrenzen), Vergleichsmodus und Kostenstelle als Filter.
     */
    public function bwa(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        [$from, $to] = $this->resolveRange($request);
        [$from, $to] = [$from->startOfDay(), $to->startOfDay()];
        $organization = $this->currentOrganizationOrAbort();
        $compare = $this->compareMode($request);
        $costCenters = $this->costCenters($organization);
        $costCenter = $this->costCenter($request, $costCenters);
        $allocated = $costCenter !== null && $request->boolean('allocated');
        $data = $this->bwas->build($organization, $from, $to, $compare, $costCenter?->id, $allocated);
        $hasDelta = $compare !== AbstractAccountingReportBuilder::COMPARE_NONE && $compare !== AbstractAccountingReportBuilder::COMPARE_MONTHS;

        if ($this->wantsExport($request)) {
            $header = [(string) __('accounting.bwa.column.row')];
            foreach ($data['columns'] as $column) {
                $header[] = $column['label'];
            }
            if ($hasDelta) {
                $header[] = (string) __('accounting.bwa.column.delta');
                $header[] = (string) __('accounting.bwa.column.delta_pct');
            }
            $rows = [$header];
            foreach ($data['rows'] as $row) {
                $line = [str_repeat('  ', $row['depth']) . $row['label']];
                foreach ($data['columns'] as $column) {
                    $line[] = (string) ($row['values'][$column['key']] ?? '0.00');
                }
                if ($hasDelta) {
                    $line[] = (string) ($row['delta'] ?? '');
                    $line[] = (string) ($row['delta_pct'] ?? '');
                }
                $rows[] = $line;
            }

            return $this->export($request, 'accounting-bwa', 'accounting.bwa', $from, $to, $rows);
        }

        return view('reports.accounting.bwa', $data + [
            'from' => $from,
            'to' => $to,
            'costCenters' => $costCenters,
            'costCenter' => $costCenter,
            'allocated' => $allocated,
            'compareModes' => AbstractAccountingReportBuilder::COMPARE_MODES,
            'hasDelta' => $hasDelta,
            'chartSeries' => $this->bwaChartSeries($data, $compare),
            'chartSecondLabel' => $hasDelta ? (string) __('accounting.bwa.compare.' . $compare) : ($compare === AbstractAccountingReportBuilder::COMPARE_MONTHS ? (string) __('accounting.bwa.subtotal.total_costs') : null),
        ]);
    }

    /**
     * Balken je BWA-Gruppe (Ist, dazu Vergleich als Zweitserie); im
     * Monatsraster je Monat Umsatz gegen Gesamtkosten. Ohne Bewegung bleibt
     * die Serie leer (Leerzustand statt Null-Säulen); negative Gruppenwerte
     * kann die Komponente nicht zeichnen und werden auf null gekappt.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{x: string, y: float, y2?: float}>
     */
    private function bwaChartSeries(array $data, string $compare): array {
        $clamp = static fn (string $value): float => max(0.0, (float) $value);
        $series = [];

        if ($compare === AbstractAccountingReportBuilder::COMPARE_MONTHS) {
            foreach ($data['columns'] as $column) {
                if ($column['key'] === BwaBuilder::COL_TOTAL) {
                    continue;
                }
                $revenue = $data['groups'][BwaGroup::Revenue->value][$column['key']] ?? '0.00';
                $costs = $data['subtotals']['total_costs'][$column['key']] ?? '0.00';
                if ((float) $revenue !== 0.0 || (float) $costs !== 0.0) {
                    $series[] = ['x' => $column['label'], 'y' => $clamp($revenue), 'y2' => $clamp($costs)];
                }
            }

            return $series;
        }

        $hasCompare = count($data['columns']) > 1;
        foreach (BwaGroup::cases() as $group) {
            $actual = $data['groups'][$group->value][BwaBuilder::COL_ACTUAL] ?? '0.00';
            $second = $data['groups'][$group->value][BwaBuilder::COL_COMPARE] ?? '0.00';
            if ((float) $actual === 0.0 && (float) $second === 0.0) {
                continue;
            }
            $point = ['x' => $group->label(), 'y' => $clamp($actual)];
            if ($hasCompare) {
                $point['y2'] = $clamp($second);
            }
            $series[] = $point;
        }

        return $series;
    }

    private function compareMode(Request $request): string {
        $mode = (string) $request->query('compare', AbstractAccountingReportBuilder::COMPARE_NONE);

        return in_array($mode, AbstractAccountingReportBuilder::COMPARE_MODES, true) ? $mode : AbstractAccountingReportBuilder::COMPARE_NONE;
    }

    /** @return Collection<int, CostCenter> */
    private function costCenters(\App\Models\Platform\Organization $organization): Collection {
        return CostCenter::query()
            ->where('organization_id', $organization->id)
            ->orderBy('code')
            ->get();
    }

    /**
     * Kostenstellen-Filter aus dem Request — nur Stammsätze der eigenen
     * Organisation, fremde Sqids fallen still auf „alle".
     *
     * @param  Collection<int, CostCenter>  $costCenters
     */
    private function costCenter(Request $request, Collection $costCenters): ?CostCenter {
        $raw = (string) $request->query('cost_center', '');
        if ($raw === '') {
            return null;
        }
        $costCenter = $costCenters->firstWhere('id', (int) Sqid::decodeOrNumeric(CostCenter::class, $raw));

        return $costCenter instanceof CostCenter ? $costCenter : null;
    }

    public function liquidity(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        [$from, $to] = $this->range();
        $organization = $this->currentOrganizationOrAbort();
        $data = $this->liquidities->build($organization, $to);

        if ($this->wantsExport($request)) {
            $rows = [[
                (string) __('accounting.ledger.column.account'),
                (string) __('accounting.reports.column.balance'),
            ]];
            foreach ($data['accounts'] as $row) {
                $rows[] = [(string) $row['account']->displayLabel(), (string) $row['balance']];
            }
            $rows[] = [(string) __('accounting.reports.kpi.cash'), (string) $data['cash_total']];
            $rows[] = [(string) __('accounting.reports.kpi.receivable'), (string) $data['receivable']];
            $rows[] = [(string) __('accounting.reports.kpi.payable'), (string) $data['payable']];
            $rows[] = [(string) __('accounting.reports.kpi.forecast'), (string) $data['forecast']];

            return $this->export($request, 'accounting-liquidity', 'accounting.liquidity', $from, $to, $rows);
        }

        return view('reports.accounting.liquidity', $data + [
            'from' => $from,
            'to' => $to,
            'receivableAging' => $this->openItems->aging($organization, OpenItemDirection::Receivable, withItems: false)['buckets'],
            'payableAging' => $this->openItems->aging($organization, OpenItemDirection::Payable, withItems: false)['buckets'],
        ]);
    }

    /**
     * 13-Wochen-Liquiditätsvorschau (Feature 136, MVP-701) — ab heute, nicht
     * ab dem globalen Zeitraum: Eine Vorschau in die Vergangenheit gibt es nicht.
     */
    public function liquidityForecast(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        $organization = $this->currentOrganizationOrAbort();
        $weeks = (int) $request->query('weeks', (string) LiquidityForecastBuilder::DEFAULT_WEEKS);
        // Szenario (MVP-954): gerechnet neben der Basis, nicht statt ihr.
        $scenario = $request->filled('scenario')
            ? \App\Models\Finance\LiquidityScenario::query()->with('items')->find(\App\Support\Sqid::decodeOrNumeric(\App\Models\Finance\LiquidityScenario::class, $request->string('scenario')->toString()))
            : null;
        $data = $this->forecasts->build($organization, Tz::now(), $weeks, $scenario);
        $baseTotals = $scenario !== null ? $this->forecasts->build($organization, Tz::now(), $weeks)['totals'] : null;

        $rows = [[
            (string) __('accounting.reports.forecast.column.week'),
            (string) __('accounting.reports.forecast.column.period'),
            (string) __('accounting.reports.forecast.column.inflow'),
            (string) __('accounting.reports.forecast.column.outflow'),
            (string) __('accounting.reports.forecast.column.net'),
            (string) __('accounting.reports.forecast.column.closing'),
        ]];
        foreach ($data['buckets'] as $bucket) {
            $rows[] = [
                $bucket['label'],
                \App\Support\CarbonFmt::fdate($bucket['from']) . ' – ' . \App\Support\CarbonFmt::fdate($bucket['to']),
                $bucket['inflow'],
                $bucket['outflow'],
                $bucket['net'],
                $bucket['closing'],
            ];
        }

        if ($this->wantsExport($request)) {
            return $this->export($request, 'accounting-liquidity-forecast', 'accounting.liquidity_forecast', $data['from'], $data['to'], $rows);
        }

        // Dieselben Wochen für beide Diagramme; ohne einen einzigen Posten
        // bleibt die Fluss-Serie leer (Leerzustand statt Null-Säulen).
        $closingSeries = array_map(static fn (array $bucket): array => ['x' => $bucket['label'], 'y' => (float) $bucket['closing']], $data['buckets']);
        $flowSeries = $data['totals']['items'] > 0
            ? array_map(static fn (array $bucket): array => ['x' => $bucket['label'], 'y' => (float) $bucket['inflow'], 'y2' => (float) $bucket['outflow']], $data['buckets'])
            : [];

        return view('reports.accounting.liquidity-forecast', $data + [
            'closingSeries' => $closingSeries,
            'flowSeries' => $flowSeries,
            'horizons' => LiquidityForecastBuilder::HORIZONS,
            'scenario' => $scenario,
            'scenarios' => \App\Models\Finance\LiquidityScenario::query()->orderBy('name')->get(['id', 'name']),
            'baseTotals' => $baseTotals,
        ]);
    }

    /** Realisierte Kursdifferenzen je Währung (Feature 187, MVP-2020). */
    public function exchangeDifferences(Request $request, ExchangeDifferenceBuilder $builder): View|SymfonyResponse {
        $this->authorizeView();
        [$from, $to] = $this->range();
        $data = $builder->build($this->currentOrganizationOrAbort(), $from, $to, CurrencyCode::tryFrom(strtoupper($request->string('currency')->toString())));

        if ($this->wantsExport($request)) {
            $rows = [array_map(static fn (string $key): string => (string) __($key), [
                'accounting.ledger.column.booked_on',
                'accounting.ledger.column.document_reference',
                'accounting.open_items.column.counterparty',
                'accounting.open_items.column.kind',
                'accounting.exchange_rates.column.currency',
                'accounting.reports.exchange.document_amount',
                'accounting.reports.exchange.document_rate',
                'accounting.reports.exchange.payment_rate',
                'accounting.reports.exchange.book_amount',
                'accounting.reports.exchange.difference',
            ])];
            foreach ($data['rows'] as $row) {
                $rows[] = [
                    $row->booked_on->toDateString(),
                    (string) $row->openItem?->document_reference,
                    (string) ($row->openItem?->counterparty->name ?? ''),
                    $row->kind->label(),
                    (string) $row->openItem?->document_currency?->value,
                    (string) $row->document_amount,
                    (string) $row->openItem?->exchange_rate?->getValue(),
                    (string) $row->exchange_rate,
                    (string) $row->amount?->getAmount(),
                    (string) $row->exchange_difference?->getAmount(),
                ];
            }

            return $this->export($request, 'accounting-exchange-differences', 'accounting.exchange_differences', $from, $to, $rows);
        }

        return view('reports.accounting.exchange-differences', $data + ['from' => $from, 'to' => $to]);
    }

    public function quality(Request $request): View|SymfonyResponse {
        $this->authorizeView();
        [$from, $to] = $this->range();
        $data = $this->qualities->build($this->currentOrganizationOrAbort(), $from, $to);

        if ($this->wantsExport($request)) {
            $rows = [[(string) __('accounting.reports.kpi.findings')]];
            foreach ($data['findings'] as $finding) {
                $rows[] = [(string) $finding];
            }

            return $this->export($request, 'accounting-quality', 'accounting.quality', $from, $to, $rows);
        }

        return view('reports.accounting.quality', $data + ['from' => $from, 'to' => $to]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(): array {
        [$from, $to] = $this->globalDateRangeBounds();

        return [CarbonImmutable::parse($from)->startOfDay(), CarbonImmutable::parse($to)->startOfDay()];
    }

    /**
     * Voranmeldungszeiträume im Zeitraum der Kopfzeile als Reiter; aktiv ist der gewünschte, sonst der laufende,
     * sonst der letzte. Ein `?period=` außerhalb (Frist, Lesezeichen) steht danach selbst in der Kopfzeile.
     *
     * @return array{0: VatReturnPeriod|null, 1: array{tabs: list<array{key: string, label: string, hint: null}>, active: array{key: string, label: string, hint: null}|null, total: int}}
     */
    private function returnPeriods(Request $request, Organization $organization): array {
        $requested = $this->periods->parse((string) $request->query('period', ''));
        [$from, $to] = $this->range();
        if ($requested !== null && ($requested->to->lt($from) || $requested->from->gt($to))) {
            app(DateRangeContext::class)->show($requested->from, $requested->to);
            [$from, $to] = [$requested->from, $requested->to];
        }

        $periods = [];
        for ($year = $from->year; $year <= $to->year; $year++) {
            foreach ($this->periods->periodsFor($organization, $year) as $period) {
                if ($period->from->lte($to) && $period->to->gte($from)) {
                    $periods[$period->key] = $period;
                }
            }
        }

        $current = $this->periods->periodAt($organization, Tz::today());
        $active = $requested
            ?? $periods[$current->key ?? ''] ?? array_last($periods)
            ?? $this->periods->periodAt($organization, $to);
        if ($active !== null && ! isset($periods[$active->key])) {
            $periods = [$active->key => $active];
        }
        $tab = static fn (VatReturnPeriod $period): array => ['key' => $period->key, 'label' => $period->label(), 'hint' => null];

        return [$active, [
            'tabs' => array_map($tab, array_values($periods)),
            'active' => $active !== null ? $tab($active) : null,
            'total' => count($periods),
        ]];
    }

    private function authorizeView(): void {
        abort_unless(Gate::allows(Permission::AccountingLedgerView->value), 403);
    }

    private function wantsExport(Request $request): bool {
        return in_array((string) $request->query('export', ''), ['csv', 'xlsx', 'pdf'], true);
    }

    /**
     * Ein Ausgabepfad für CSV, XLSX und PDF (MVP-676/682).
     *
     * Alle drei Formate bekommen dieselben Zeilen und denselben Kopf — sonst
     * ließe sich mit demselben Filter dreimal etwas anderes behaupten.
     *
     * @param  list<list<string>>  $rows
     */
    private function export(Request $request, string $filename, string $code, CarbonImmutable $from, CarbonImmutable $to, array $rows): SymfonyResponse {
        $name = $filename . '-' . $from->toDateString() . '_' . $to->toDateString();
        $context = $this->exportContexts->build($this->currentOrganizationOrAbort(), $from, $to);

        if ((string) $request->query('export') === 'pdf') {
            return $this->pdfDownload('reports.pdf.accounting', [
                'title' => $this->reportTitle($code),
                'context' => $context,
                'rows' => $rows,
                'notice' => $this->reportNotice($code),
            ], $name . '.pdf', count($rows[0] ?? []) > 4 ? 'landscape' : 'portrait', $request, $code, $context);
        }

        return $this->csvWithMetadata($rows, $name, $code, $context, $request);
    }

    /** Titel des Berichts aus dem Exportcode — dieselbe Beschriftung wie in der Kachel. */
    private function reportTitle(string $code): string {
        return (string) __('accounting.reports.card.' . str_replace('accounting.', '', $code) . '.title');
    }

    /**
     * Vorbehalt, der auf das Blatt gehört.
     *
     * Ein ausgedruckter USt- oder EÜR-Bericht ohne diesen Satz sieht aus wie
     * eine abgegebene Erklärung — genau das ist er nicht.
     */
    private function reportNotice(string $code): ?string {
        return match ($code) {
            'accounting.vat' => (string) __('accounting.reports.vat_preview_hint'),
            'accounting.euer' => (string) __('accounting.reports.euer_preview_hint'),
            'accounting.pnl' => (string) __('accounting.reports.pnl_hint'),
            'accounting.bwa' => (string) __('accounting.bwa.hint'),
            'accounting.liquidity_forecast' => (string) __('accounting.reports.forecast.hint'),
            default => null,
        };
    }
}
