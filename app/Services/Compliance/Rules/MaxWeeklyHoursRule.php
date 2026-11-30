<?php
/*
 * Created on   : Thu May 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MaxWeeklyHoursRule.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Compliance\Rules;

use App\Enums\Shift\ScheduledShiftStatus;
use App\Models\Schedule\ScheduledShift;
use App\Services\Compliance\{ComplianceRule, ComplianceViolation, ResolvesShiftTiming};
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;

/** Wochenarbeitszeit (default 48h, ISO-Woche). */
final class MaxWeeklyHoursRule implements ComplianceRule {
    use ResolvesShiftTiming;

    public function key(): string {
        return 'max_weekly_hours';
    }

    public function check(ScheduledShift $shift, array $settings): array {
        $maxH = (float) $settings['max_hours_week'];
        $iv = $this->resolveInterval($shift);
        if ($iv === null) {
            return [];
        }

        $date = CarbonImmutable::parse($shift->date->format('Y-m-d'));
        $weekStart = $date->startOfWeek();
        $weekEnd = $date->endOfWeek();

        $weekShifts = app(\App\Services\Compliance\ShiftCheckWindow::class)->shifts($shift, $weekStart->toDateString(), $weekEnd->toDateString()) ?? ScheduledShift::query()
            ->where('user_id', $shift->user_id)
            ->where('status', '!=', ScheduledShiftStatus::Cancelled->value)
            ->whereBetween('date', DateRange::days($weekStart, $weekEnd))
            ->when($shift->id, fn($q) => $q->where('id', '!=', $shift->id))
            ->with('shiftType')
            ->orderBy('id')
            ->get();

        $hours = $this->durationHours($shift);
        /** @var ScheduledShift $s */
        foreach ($weekShifts as $s) {
            $hours += $this->durationHours($s);
        }

        if ($hours > $maxH) {
            return [
                new ComplianceViolation(
                    code: 'max_weekly_hours',
                    severity: ComplianceViolation::SEVERITY_WARNING,
                    message: __('Wochenarbeitszeit :h h (KW :w) überschreitet Maximum :max h.', [
                        'h' => NumberHelper::toGermanFormat($hours, 1),
                        'w' => $weekStart->isoFormat('W'),
                        'max' => $maxH,
                    ]),
                    relatedShiftIds: $weekShifts->pluck('id')->map(fn($id) => (int) $id)->all(),
                    context: ['hours' => $hours, 'max' => $maxH],
                ),
            ];
        }

        return [];
    }
}
