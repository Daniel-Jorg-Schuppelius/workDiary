<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OpenOrdersHandoverSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Handover;

use App\Models\Diary\DiaryEntry;
use App\Services\Delegation\Contracts\HandoverSection;
use App\Services\Delegation\Dto\{HandoverRow, HandoverRows, HandoverScope};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Facades\Gate;

/**
 * Übergabezettel (Feature 202, MVP-2056): offene Aufträge der vertretenen
 * Person mit Status und Arbeitsnotiz (Rückmeldung am Auftrag).
 */
final class OpenOrdersHandoverSection implements HandoverSection {
    private const int LIMIT = 200;

    private const int NOTE_LENGTH = 300;

    public function key(): string {
        return 'open_orders';
    }

    public function label(): string {
        return (string) __('handover.section.open_orders');
    }

    public function icon(): string {
        return 'assignment';
    }

    public function order(): int {
        return 10;
    }

    public function rows(HandoverScope $scope): HandoverRows {
        $gate = Gate::forUser($scope->viewer);
        $entries = DiaryEntry::query()
            ->where('organization_id', $scope->organization->id)
            ->where('assigned_user_id', $scope->represented->id)
            ->notArchived()
            ->open()
            ->with('customer:id,name')
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();

        $rows = [];
        $hidden = 0;
        foreach ($entries as $entry) {
            if (! $gate->allows('view', $entry)) {
                $hidden++;

                continue;
            }
            $due = $entry->due_date ?? Tz::toLocal($entry->planned_at);
            $note = trim((string) $entry->response);
            $rows[] = new HandoverRow(
                title: $entry->title !== null && $entry->title !== '' ? $entry->title : (string) __('work-queue.item.entry_untitled'),
                url: route('diary.show', $entry),
                subject: $entry,
                statusLabel: $entry->status->label(),
                statusTone: $entry->status->tone(),
                detail: $note !== '' ? StringHelper::truncate($note, self::NOTE_LENGTH, '…') : null,
                context: $entry->customer?->name,
                due: $due !== null ? CarbonImmutable::instance($due) : null,
            );
        }

        return new HandoverRows($rows, $hidden);
    }
}
