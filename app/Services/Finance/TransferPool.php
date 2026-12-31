<?php
/*
 * Created on   : Thu Dec 31 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TransferPool.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\Finance\{TransferChannel, TransferStatus};
use App\Models\Customer\Customer;
use App\Models\Finance\BillingTransfer;
use App\Models\Material\MaterialUsage;
use App\Models\Project\ProjectTimeShortfall;
use App\Models\Time\TimeEntry;
use App\Services\Invoicing\TargetTopUps;
use App\Support\MorphMap;
use App\Support\Query\DateRange;
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Übergabe-Vorrat (MVP-2123): was je Kunde und Kanal noch zu übergeben ist.
 * Die Abfragen sind dieselben, aus denen {@see BillingTransferService::createDraft()}
 * seine Quellen sammelt — der Vorrat zählt, was ein Entwurf bekäme.
 *
 * Reselling steht nicht im Vorrat: seine Perioden haben Stichtag, Serienvorlagen
 * und eine Sperre je Empfänger und laufen über den Rechnungsentwurf des Moduls.
 *
 * @phpstan-type Period array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}
 * @phpstan-type PoolRow array{customer_id: int, channel: TransferChannel, count: int, quantity: float, amount: float, oldest: CarbonImmutable|null}
 */
final class TransferPool {
    /** @var list<TransferChannel> */
    public const array CHANNELS = [TransferChannel::Time, TransferChannel::Material];

    public function __construct(private readonly TargetTopUps $topUps) {}

    /**
     * Übergabefähige Zeiten: abrechenbar, nicht abgerechnet, mit Kunde am Projekt,
     * im Zeitraum und von keiner bestätigten oder übergebenen Übergabe gehalten.
     * Zeiten saldo-geführter Kunden (Kundenkonto, Pauschale) werden nie
     * fakturiert, sie rechnet der Monatsabschluss der Kundenakte ab.
     *
     * @param  Period  $period
     * @return Builder<TimeEntry>
     */
    public function timeEntries(?Customer $customer, array $period = []): Builder {
        $query = TimeEntry::query()
            ->withoutLedgerManagedCustomers()
            ->where('time_entries.billable', true)
            ->where('time_entries.exported', false)
            ->whereHas('project', fn($q) => $customer !== null ? $q->where('customer_id', $customer->id) : $q->whereNotNull('customer_id'));

        if (! empty($period['from'])) {
            $query->where('time_entries.date', '>=', Carbon::parse($period['from'])->toDateString());
        }
        if (! empty($period['to'])) {
            $query->where('time_entries.date', '<', DateRange::dayAfter(Carbon::parse($period['to'])));
        }
        self::whereNotReserved($query, TimeEntry::class);

        return $query;
    }

    /**
     * Übergabefähiges Material: nicht abgerechnet, mit Kunde am Projekt des
     * Arbeitsnachweises, im Zeitraum (Arbeitstag) und nicht reserviert.
     *
     * @param  Period  $period
     * @return Builder<MaterialUsage>
     */
    public function materialUsages(?Customer $customer, array $period = []): Builder {
        $query = MaterialUsage::query()
            ->where('material_usages.billed', false)
            ->whereHas('timesheet', function ($q) use ($customer, $period): void {
                $q->whereHas('project', fn($p) => $customer !== null ? $p->where('customer_id', $customer->id) : $p->whereNotNull('customer_id'));
                if (! empty($period['from'])) {
                    $q->where('work_date', '>=', Carbon::parse($period['from'])->toDateString());
                }
                if (! empty($period['to'])) {
                    $q->where('work_date', '<', DateRange::dayAfter(Carbon::parse($period['to'])));
                }
            });
        self::whereNotReserved($query, MaterialUsage::class);

        return $query;
    }

    /**
     * Schließt Quellen aus, die eine andere bestätigte oder übergebene Übergabe hält.
     *
     * @param  Builder<TimeEntry>|Builder<MaterialUsage>  $query
     * @param  class-string  $sourceType
     */
    public static function whereNotReserved(Builder $query, string $sourceType): void {
        $query->whereNotExists(function ($sub) use ($sourceType, $query): void {
            $sub->from('billing_transfer_items')
                ->join('billing_transfers', 'billing_transfers.id', '=', 'billing_transfer_items.billing_transfer_id')
                ->whereColumn('billing_transfer_items.source_id', $query->getModel()->getTable() . '.id')
                ->where('billing_transfer_items.source_type', MorphMap::alias($sourceType))
                ->whereIn('billing_transfers.status', [TransferStatus::Confirmed->value, TransferStatus::Transferred->value])
                ->whereNull('billing_transfers.deleted_at');
        });
    }

    /**
     * Offene Positionen je Kunde und Kanal, ohne Reihenfolge.
     *
     * @param  list<TransferChannel>  $channels
     * @param  Period  $period
     * @return list<PoolRow>
     */
    public function rows(array $channels, array $period = []): array {
        $rows = [];
        if (in_array(TransferChannel::Time, $channels, true)) {
            $rows = $this->timeRows($period);
        }
        if (in_array(TransferChannel::Material, $channels, true)) {
            $rows = [...$rows, ...$this->materialRows($period)];
        }

        return $rows;
    }

    /**
     * Offene Anzahl je Kunde und Kanal für die Kundenauswahl des Anlage-Dialogs.
     *
     * @param  list<TransferChannel>  $channels
     * @return array<int, array<string, int>> Kunde → Kanal → Anzahl
     */
    public function counts(array $channels): array {
        $counts = [];
        foreach ($this->rows($channels) as $row) {
            $counts[$row['customer_id']][$row['channel']->value] = $row['count'];
        }

        return $counts;
    }

    /**
     * Entwürfe und bestätigte Übergaben, in denen offene Zeiten schon stehen —
     * je Zeiteintrag die jüngste, bestätigt vor Entwurf.
     *
     * @param  list<int>  $timeEntryIds
     * @return array<int, BillingTransfer>
     */
    public function transfersHolding(array $timeEntryIds): array {
        if ($timeEntryIds === []) {
            return [];
        }
        $links = BillingTransfer::query()
            ->join('billing_transfer_items', 'billing_transfer_items.billing_transfer_id', '=', 'billing_transfers.id')
            ->where('billing_transfer_items.source_type', MorphMap::alias(TimeEntry::class))
            ->whereIn('billing_transfer_items.source_id', $timeEntryIds)
            ->whereIn('billing_transfers.status', [TransferStatus::Draft->value, TransferStatus::Confirmed->value])
            ->orderBy('billing_transfers.id')
            ->get(['billing_transfers.*', 'billing_transfer_items.source_id as held_source_id']);

        $held = [];
        foreach ($links as $transfer) {
            $sourceId = (int) $transfer->getAttribute('held_source_id');
            $current = $held[$sourceId] ?? null;
            if ($current === null || $current->status !== TransferStatus::Confirmed) {
                $held[$sourceId] = $transfer;
            }
        }

        return $held;
    }

    /**
     * @param  Period  $period
     * @return list<PoolRow>
     */
    private function timeRows(array $period): array {
        /** @var array<int, PoolRow> $rows */
        $rows = [];
        $entries = $this->timeEntries(null, $period)
            ->join('projects', 'projects.id', '=', 'time_entries.project_id')
            ->toBase()
            ->selectRaw('projects.customer_id as customer_id, COUNT(*) as entries, COALESCE(SUM(time_entries.minutes), 0) as minutes, COALESCE(SUM(time_entries.rate), 0) as amount, MIN(time_entries.date) as oldest')
            ->groupBy('projects.customer_id')
            ->get();
        foreach ($entries as $row) {
            $customerId = (int) $row->customer_id;
            $rows[$customerId] = [
                'customer_id' => $customerId,
                'channel' => TransferChannel::Time,
                'count' => (int) $row->entries,
                'quantity' => round(((int) $row->minutes) / 60, 2),
                'amount' => round((float) $row->amount, 2),
                'oldest' => $row->oldest !== null ? CarbonImmutable::parse((string) $row->oldest) : null,
            ];
        }

        // Auffüllungen auf das Projekt-Soll (Feature 194) gehören zum Zeitkanal; ihr Preis entsteht erst in der Position.
        $shortfalls = $this->topUps->openQuery(null, $period)->with('project:id,customer_id')->get();
        foreach ($shortfalls as $shortfall) {
            /** @var ProjectTimeShortfall $shortfall */
            $customerId = (int) ($shortfall->project->customer_id ?? 0);
            if ($customerId === 0) {
                continue;
            }
            $row = $rows[$customerId] ?? ['customer_id' => $customerId, 'channel' => TransferChannel::Time, 'count' => 0, 'quantity' => 0.0, 'amount' => 0.0, 'oldest' => null];
            $date = CarbonImmutable::parse($shortfall->date->toDateString());
            $row['count']++;
            $row['quantity'] = round($row['quantity'] + ((int) $shortfall->shortfall_minutes) / 60, 2);
            $row['oldest'] = $row['oldest'] === null || $date->lessThan($row['oldest']) ? $date : $row['oldest'];
            $rows[$customerId] = $row;
        }

        return array_values($rows);
    }

    /**
     * @param  Period  $period
     * @return list<PoolRow>
     */
    private function materialRows(array $period): array {
        $usages = $this->materialUsages(null, $period)
            ->join('timesheets', 'timesheets.id', '=', 'material_usages.timesheet_id')
            ->join('projects', 'projects.id', '=', 'timesheets.project_id')
            ->toBase()
            ->selectRaw('projects.customer_id as customer_id, COUNT(*) as usages, COALESCE(SUM(material_usages.quantity), 0) as quantity, COALESCE(SUM(material_usages.line_total_net), 0) as amount, MIN(timesheets.work_date) as oldest')
            ->groupBy('projects.customer_id')
            ->get();

        $rows = [];
        foreach ($usages as $row) {
            $rows[] = [
                'customer_id' => (int) $row->customer_id,
                'channel' => TransferChannel::Material,
                'count' => (int) $row->usages,
                'quantity' => round((float) $row->quantity, 2),
                'amount' => round((float) $row->amount, 2),
                'oldest' => $row->oldest !== null ? CarbonImmutable::parse((string) $row->oldest) : null,
            ];
        }

        return $rows;
    }
}
