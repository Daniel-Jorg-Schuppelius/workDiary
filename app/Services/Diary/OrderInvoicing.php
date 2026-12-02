<?php
/*
 * Created on   : Wed Nov 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderInvoicing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary;

use App\Enums\Diary\Status;
use App\Enums\Finance\TransferStatus;
use App\Models\Diary\DiaryEntry;
use App\Models\Finance\BillingTransfer;
use App\Models\Invoicing\Invoice;
use App\Models\Material\MaterialUsage;
use App\Models\Time\TimeEntry;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * „Berechnet“ durch den Beleg (MVP-1596): Eine Rechnung oder Übergabe, die Zeiten
 * oder Material (MVP-1624) eines abgenommenen Auftrags abrechnet, setzt ihn auf
 * „Berechnet“; ihr Storno nimmt das zurück, solange kein anderer Beleg Zeiten oder
 * Material des Auftrags hält. War der Beleg vor der Abnahme da, zieht die Abnahme
 * ihn nach ({@see markAcceptedIfBilled()}, MVP-1921). Material gehört über seinen Stundenzettel zu den
 * Aufträgen, deren Zeiten auf diesem Zettel stehen — dieselbe Zuordnung wie in
 * der Auftragsakte.
 */
class OrderInvoicing {
    /** Storno- und Gutschriftbelege tragen die Zeiten des Originals mit, rechnen aber nichts ab. */
    public const array NON_BILLING_TYPES = [Invoice::TYPE_CREDIT_NOTE, Invoice::TYPE_CANCELLATION, Invoice::TYPE_PROFORMA];

    public function __construct(private readonly OrderService $orders) {}

    public static function transferReference(BillingTransfer $transfer): string {
        $number = (string) ($transfer->externalReference->external_number ?? '');

        return $number !== '' ? $number : (string) __('diary.lifecycle.invoiced.transfer_reference', ['id' => $transfer->id]);
    }

    /**
     * Gerade abgenommen: Rechnet schon ein gültiger Beleg Zeiten oder Material ab,
     * wechselt der Auftrag gleich auf „Berechnet“ — mit dem jüngsten Beleg.
     */
    public function markAcceptedIfBilled(DiaryEntry $order): DiaryEntry {
        $times = TimeEntry::query()->where('organization_id', $order->organization_id)->where('diary_entry_id', $order->id);
        $timeIds = (clone $times)->pluck('id')->all();
        $materialIds = MaterialUsage::query()->whereIn('timesheet_id', (clone $times)->whereNotNull('timesheet_id')->select('timesheet_id'))->pluck('id')->all();
        if ($timeIds === []) {
            return $order;
        }

        $invoice = Invoice::query()
            ->where('organization_id', $order->organization_id)
            ->whereIn('status', Invoice::ISSUED_STATUSES)
            ->whereNotIn('type', self::NON_BILLING_TYPES)
            ->whereHas('items', fn (Builder $query) => $query->where(fn (Builder $items) => $items
                ->whereIn('time_entry_id', $timeIds)
                ->orWhereIn('material_usage_id', $materialIds)
                ->orWhereIn('id', DB::table('invoice_item_time_entries')->whereIn('time_entry_id', $timeIds)->select('invoice_item_id'))))
            ->orderByDesc('issued_on')
            ->orderByDesc('id')
            ->first();
        if ($invoice instanceof Invoice) {
            return $this->orders->markInvoiced($order, null, (string) $invoice->number, ['invoice_id' => (int) $invoice->id]);
        }

        $transfer = BillingTransfer::query()
            ->where('organization_id', $order->organization_id)
            ->where('status', TransferStatus::Transferred->value)
            ->whereHas('items', fn (Builder $query) => $query->where(fn (Builder $items) => $items
                ->where(fn (Builder $inner) => $inner->where('source_type', MorphMap::alias(TimeEntry::class))->whereIn('source_id', $timeIds))
                ->orWhere(fn (Builder $inner) => $inner->where('source_type', MorphMap::alias(MaterialUsage::class))->whereIn('source_id', $materialIds))))
            ->with('externalReference')
            ->orderByDesc('transferred_at')
            ->orderByDesc('id')
            ->first();

        return $transfer instanceof BillingTransfer
            ? $this->orders->markInvoiced($order, null, self::transferReference($transfer), ['billing_transfer_id' => (int) $transfer->id])
            : $order;
    }

    /**
     * @param  list<int>  $timeEntryIds  abgerechnete Zeiten
     * @param  array<string, mixed>  $origin  Herkunft für das Journal
     * @param  list<int>  $materialUsageIds  abgerechnetes Material
     * @return int Anzahl der Aufträge, die auf „Berechnet“ gewechselt sind
     */
    public function markBilled(int $organizationId, array $timeEntryIds, string $reference, array $origin, array $materialUsageIds = []): int {
        $changed = 0;
        foreach ($this->ordersOf($organizationId, $timeEntryIds, $materialUsageIds, Status::AcceptedFinal) as $order) {
            $this->orders->markInvoiced($order, null, $reference, $origin);
            $changed++;
        }

        return $changed;
    }

    /**
     * Nur Aufträge, die genau dieser Beleg berechnet hat — eine Referenz von Hand bleibt stehen.
     *
     * @param  list<int>  $timeEntryIds
     * @param  list<int>  $materialUsageIds
     */
    public function release(int $organizationId, array $timeEntryIds, string $reference, array $materialUsageIds = []): int {
        $changed = 0;
        foreach ($this->ordersOf($organizationId, $timeEntryIds, $materialUsageIds, Status::Invoiced) as $order) {
            if ($order->invoice_reference !== mb_substr($reference, 0, 120)) {
                continue;
            }
            // `exported` bzw. `billed` trägt, was noch ein Beleg hält; der Storno hat seines schon freigegeben.
            if (TimeEntry::query()->where('diary_entry_id', $order->id)->where('exported', true)->exists()
                || MaterialUsage::query()->where('billed', true)->whereIn('timesheet_id', TimeEntry::query()->where('diary_entry_id', $order->id)->whereNotNull('timesheet_id')->select('timesheet_id'))->exists()) {
                continue;
            }
            $this->orders->revertInvoiced($order, null, $reference);
            $changed++;
        }

        return $changed;
    }

    /**
     * @param  list<int>  $timeEntryIds
     * @param  list<int>  $materialUsageIds
     * @return \Illuminate\Database\Eloquent\Collection<int, DiaryEntry>
     */
    private function ordersOf(int $organizationId, array $timeEntryIds, array $materialUsageIds, Status $status): \Illuminate\Database\Eloquent\Collection {
        if ($timeEntryIds === [] && $materialUsageIds === []) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        return DiaryEntry::query()
            ->where('organization_id', $organizationId)
            ->where('status', $status->value)
            ->where(fn (Builder $query) => $query
                ->whereIn('id', TimeEntry::query()->whereKey($timeEntryIds)->whereNotNull('diary_entry_id')->select('diary_entry_id'))
                ->orWhereIn('id', TimeEntry::query()
                    ->whereNotNull('diary_entry_id')
                    ->whereIn('timesheet_id', MaterialUsage::query()->whereKey($materialUsageIds)->whereNotNull('timesheet_id')->select('timesheet_id'))
                    ->select('diary_entry_id')))
            ->get();
    }
}
