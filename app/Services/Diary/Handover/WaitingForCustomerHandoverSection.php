<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WaitingForCustomerHandoverSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Handover;

use App\Models\Diary\DiaryEntry;
use App\Services\Delegation\Contracts\HandoverSection;
use App\Services\Delegation\Dto\{HandoverRow, HandoverRows, HandoverScope};
use App\Services\Diary\Documents\WaitingForCustomer;
use Illuminate\Support\Facades\Gate;

/**
 * Übergabezettel (Feature 202, MVP-2056): Zeilen aus „Wartet auf Kunde“ der
 * vertretenen Person — seit wann, was fehlt, ob der Kunde geantwortet hat.
 */
final class WaitingForCustomerHandoverSection implements HandoverSection {
    private const int LIMIT = 200;

    public function __construct(private readonly WaitingForCustomer $waiting) {}

    public function key(): string {
        return 'waiting_for_customer';
    }

    public function label(): string {
        return (string) __('handover.section.waiting_for_customer');
    }

    public function icon(): string {
        return 'hourglass_top';
    }

    public function order(): int {
        return 20;
    }

    public function rows(HandoverScope $scope): HandoverRows {
        $gate = Gate::forUser($scope->viewer);
        $orders = $this->waiting->query((int) $scope->organization->id, (int) $scope->represented->id)
            ->with('customer:id,name')
            ->limit(self::LIMIT)
            ->get();

        $visible = [];
        $hidden = 0;
        foreach ($orders as $order) {
            if ($gate->allows('view', $order)) {
                $visible[] = $order;
            } else {
                $hidden++;
            }
        }

        $rows = [];
        foreach ($this->waiting->rows($visible, $scope->organization) as $row) {
            /** @var DiaryEntry $entry */
            $entry = $row['entry'];
            $status = $row['answered']
                ? (string) __('handover.waiting.answered')
                : ($row['days'] !== null ? trans_choice('handover.waiting.days', $row['days'], ['count' => $row['days']]) : null);
            $rows[] = new HandoverRow(
                title: $entry->title !== null && $entry->title !== '' ? $entry->title : (string) __('work-queue.item.entry_untitled'),
                url: route('diary.show', $entry),
                subject: $entry,
                statusLabel: $status,
                statusTone: $row['answered'] ? 'success' : 'warning',
                detail: $row['missing'] !== [] ? (string) __('handover.waiting.missing', ['items' => implode(', ', $row['missing'])]) : null,
                context: $entry->customer?->name,
            );
        }

        return new HandoverRows($rows, $hidden);
    }
}
