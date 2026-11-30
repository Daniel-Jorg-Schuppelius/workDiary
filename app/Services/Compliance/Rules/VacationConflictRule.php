<?php
/*
 * Created on   : Thu May 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : VacationConflictRule.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Compliance\Rules;

use App\Enums\Vacation\VacationStatus;
use App\Models\Absence\Vacation;
use App\Models\Schedule\ScheduledShift;
use App\Services\Compliance\{ComplianceRule, ComplianceViolation};
use App\Support\Query\DateRange;

/** Schicht fällt in genehmigten Urlaub des Mitarbeiters. */
final class VacationConflictRule implements ComplianceRule {
    public function key(): string {
        return 'vacation_conflict';
    }

    public function check(ScheduledShift $shift, array $settings): array {
        $dateStr = $shift->date->format('Y-m-d');

        $vacation = app(\App\Services\Compliance\ShiftCheckWindow::class)->vacation($shift);
        if ($vacation === false) {
            $vacation = Vacation::query()
                ->where('user_id', $shift->user_id)
                ->whereIn('status', [VacationStatus::Approved, VacationStatus::Pending])
                // Halboffen: der date-Cast speichert „Y-m-d 00:00:00“, SQLite vergleicht Zeichenketten.
                ->where('start_date', '<', DateRange::dayAfter($dateStr))
                ->where('end_date', '>=', $dateStr)
                ->orderBy('id')
                ->first();
        }

        if (! $vacation) {
            return [];
        }

        return [
            new ComplianceViolation(
                code: 'vacation_conflict',
                severity: $vacation->status === VacationStatus::Approved
                    ? ComplianceViolation::SEVERITY_ERROR
                    : ComplianceViolation::SEVERITY_WARNING,
                message: __('Mitarbeiter hat am :date :status Urlaub (:from – :to).', [
                    'date' => $shift->date->format('d.m.Y'),
                    'status' => $vacation->status === VacationStatus::Approved ? __('genehmigten') : __('beantragten'),
                    'from' => $vacation->start_date->format('d.m.Y'),
                    'to' => $vacation->end_date->format('d.m.Y'),
                ]),
                relatedShiftIds: [],
                context: ['vacation_id' => $vacation->id, 'status' => $vacation->status->value],
            ),
        ];
    }
}
