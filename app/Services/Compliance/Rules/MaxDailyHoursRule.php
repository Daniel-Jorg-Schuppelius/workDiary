<?php
/*
 * Created on   : Thu May 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MaxDailyHoursRule.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Compliance\Rules;

use App\Enums\Shift\ScheduledShiftStatus;
use App\Models\Schedule\ScheduledShift;
use App\Services\Compliance\{ComplianceRule, ComplianceViolation, ResolvesShiftTiming};
use CommonToolkit\Helper\Data\NumberHelper;

/** ArbZG §3: max. Tagesarbeitszeit (Standard 10h, ggf. erweitert auf 8h Durchschnitt). */
final class MaxDailyHoursRule implements ComplianceRule {
    use ResolvesShiftTiming;

    public function key(): string {
        return 'max_daily_hours';
    }

    public function check(ScheduledShift $shift, array $settings): array {
        $maxH = (float) $settings['max_hours_day'];
        $iv = $this->resolveInterval($shift);
        if ($iv === null) {
            return [];
        }
        [$start, $end] = $iv;
        $dateStr = $shift->date->format('Y-m-d');

        // Gesamtstunden des Mitarbeiters an diesem Kalendertag (ohne abgesagte).
        $sameDay = app(\App\Services\Compliance\ShiftCheckWindow::class)->shifts($shift, $dateStr, $dateStr) ?? ScheduledShift::query()
            ->where('user_id', $shift->user_id)
            ->where('status', '!=', ScheduledShiftStatus::Cancelled->value)
            ->whereDate('date', $dateStr)
            ->when($shift->id, fn($q) => $q->where('id', '!=', $shift->id))
            ->with('shiftType')
            ->orderBy('id')
            ->get();

        $hours = $this->durationHours($shift);
        /** @var ScheduledShift $s */
        foreach ($sameDay as $s) {
            $hours += $this->durationHours($s);
        }

        if ($hours > $maxH) {
            return [
                new ComplianceViolation(
                    code: 'max_daily_hours',
                    severity: ComplianceViolation::SEVERITY_ERROR,
                    message: __('Tagesarbeitszeit :h h überschreitet Maximum :max h.', [
                        'h' => NumberHelper::toGermanFormat($hours, 1),
                        'max' => $maxH,
                    ]),
                    relatedShiftIds: $sameDay->pluck('id')->map(fn($id) => (int) $id)->all(),
                    context: ['hours' => $hours, 'max' => $maxH],
                ),
            ];
        }

        return [];
    }
}
