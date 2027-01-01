<?php
/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TrialBalanceBuilder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Models\Accounting\{AccountingAccount, AccountingFiscalYear};
use App\Models\Platform\Organization;
use App\Services\Accounting\FiscalCalendar;
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;

/**
 * Summen- und Saldenliste: Vortrag, Periodenbewegung und Saldo je Konto
 * (Feature 125, MVP-676).
 */
class TrialBalanceBuilder extends AbstractAccountingReportBuilder {
    /**
     * Erfolgskonten beginnen jedes Geschäftsjahr bei null; was sie davor
     * gesammelt haben, steht als `carried_result` in einer Summe — sonst
     * trüge die Liste die Erlöse aller Vorjahre als Vortrag.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, string>, carried_result: numeric-string}
     */
    public function build(Organization $organization, CarbonImmutable $from, CarbonImmutable $to, ?int $costCenterId = null): array {
        $opening = $this->sumsByAccount($organization, null, $from->subDay(), null, $costCenterId);
        $period = $this->sumsByAccount($organization, $from, $to, null, $costCenterId);
        $beforeYear = $this->sumsByAccount($organization, null, $this->fiscalYearStart($organization, $from)->subDay(), null, $costCenterId);

        $accountIds = array_unique([...array_keys($opening), ...array_keys($period)]);
        $accounts = AccountingAccount::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $accountIds)
            ->orderBy('number')
            ->get()
            ->keyBy('id');

        $rows = [];
        $totals = ['opening' => '0.00', 'debit' => '0.00', 'credit' => '0.00', 'balance' => '0.00'];

        $carried = '0.00';

        foreach ($accounts as $id => $account) {
            $openDebit = $opening[$id]['debit'] ?? '0.00';
            $openCredit = $opening[$id]['credit'] ?? '0.00';
            $debit = $period[$id]['debit'] ?? '0.00';
            $credit = $period[$id]['credit'] ?? '0.00';

            $openingBalance = NumberHelper::subtractPrecise($openDebit, $openCredit, 2);

            if (! $account->type->isBalanceSheet()) {
                $earlier = NumberHelper::subtractPrecise($beforeYear[$id]['debit'] ?? '0.00', $beforeYear[$id]['credit'] ?? '0.00', 2);
                $openingBalance = NumberHelper::subtractPrecise($openingBalance, $earlier, 2);
                $carried = NumberHelper::addPrecise($carried, $earlier, 2);

                if (! isset($period[$id]) && NumberHelper::comparePrecise($openingBalance, '0.00', 2) === 0) {
                    continue;
                }
            }

            $balance = NumberHelper::addPrecise($openingBalance, NumberHelper::subtractPrecise($debit, $credit, 2), 2);

            $rows[] = [
                'account' => $account,
                'opening' => $openingBalance,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
            ];

            $totals['opening'] = NumberHelper::addPrecise($totals['opening'], $openingBalance, 2);
            $totals['debit'] = NumberHelper::addPrecise($totals['debit'], $debit, 2);
            $totals['credit'] = NumberHelper::addPrecise($totals['credit'], $credit, 2);
            $totals['balance'] = NumberHelper::addPrecise($totals['balance'], $balance, 2);
        }

        $totals['opening'] = NumberHelper::addPrecise($totals['opening'], $carried, 2);
        $totals['balance'] = NumberHelper::addPrecise($totals['balance'], $carried, 2);

        return ['rows' => $rows, 'totals' => $totals, 'carried_result' => $carried];
    }

    /** Beginn des Geschäftsjahres, in dem der Zeitraum anfängt; ohne angelegtes Jahr aus dem Startmonat des Profils. */
    private function fiscalYearStart(Organization $organization, CarbonImmutable $from): CarbonImmutable {
        $year = AccountingFiscalYear::query()
            ->where('organization_id', $organization->id)
            ->where('starts_on', '<', DateRange::dayAfter($from))
            ->where('ends_on', '>=', DateRange::day($from))
            ->first();

        if ($year instanceof AccountingFiscalYear) {
            return CarbonImmutable::parse($year->starts_on)->startOfDay();
        }

        $calendar = app(FiscalCalendar::class);
        $month = $calendar->startMonth($organization);

        return $calendar->startOf($calendar->fiscalYearOf($from, $month), $month);
    }
}
