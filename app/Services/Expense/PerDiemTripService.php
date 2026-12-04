<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PerDiemTripService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Expense;

use App\Enums\Expense\{ExpenseStatus, PaymentMethod, PerDiemTripStatus};
use App\Models\Travel\{Expense, ExpenseCategory, PerDiemDay, PerDiemTrip, TravelLog};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Persistenz und Lifecycle einer Per-Diem-Reise:
 *
 *  - create/update legen den Trip an und (re-)generieren die zugehörigen Tage.
 *  - Mahlzeitenflags werden tagesweise gepflegt (siehe updateDay()).
 *  - convertToExpense legt eine Expense mit Status Pending + Kategorie "Verpflegungsmehraufwand" an.
 */
class PerDiemTripService {
    public function __construct(
        private readonly PerDiemCalculator $calculator,
        private readonly ExpenseService $expenses,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PerDiemTrip {
        return DB::transaction(function () use ($attributes): PerDiemTrip {
            $attributes['status'] = PerDiemTripStatus::Draft->value;
            $trip = new PerDiemTrip($attributes);
            $this->dropUnusedOvernightAnswer($trip);
            $trip->save();
            $this->rebuildDays($trip);

            return $trip->refresh()->load('days');
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(PerDiemTrip $trip, array $attributes): PerDiemTrip {
        $this->assertDraft($trip);

        return DB::transaction(function () use ($trip, $attributes): PerDiemTrip {
            unset($attributes['status'], $attributes['expense_id']);
            $datesChanged = isset($attributes['started_at']) || isset($attributes['ended_at'])
                || isset($attributes['country']);
            $trip->fill($attributes);
            $this->dropUnusedOvernightAnswer($trip);
            $trip->save();
            if ($datesChanged || $trip->wasChanged('is_overnight')) {
                $this->rebuildDays($trip);
            }

            return $trip->refresh()->load('days');
        });
    }

    public function delete(PerDiemTrip $trip): void {
        DB::transaction(function () use ($trip): void {
            $trip->delete();
        });
    }

    /**
     * Aktualisiert die Mahlzeitenflags eines Tages und rechnet ihn neu.
     *
     * @param  array{meal_breakfast?: bool, meal_lunch?: bool, meal_dinner?: bool, notes?: string|null}  $attributes
     */
    public function updateDay(PerDiemDay $day, array $attributes): PerDiemDay {
        if ($day->trip instanceof PerDiemTrip) {
            $this->assertDraft($day->trip);
        }

        return DB::transaction(function () use ($day, $attributes): PerDiemDay {
            foreach (['meal_breakfast', 'meal_lunch', 'meal_dinner'] as $flag) {
                if (array_key_exists($flag, $attributes)) {
                    $day->{$flag} = (bool) $attributes[$flag];
                }
            }
            if (array_key_exists('notes', $attributes)) {
                $day->notes = $attributes['notes'];
            }
            $day->save();
            // Ohne Übernachtung kürzen die Mahlzeiten eines Tages ohne Satz den anderen Tag (MVP-1962).
            $all = $day->trip?->days()->get();
            if ($all !== null && $all->contains(static fn (PerDiemDay $d): bool => ! $d->kind->isPaid())) {
                $this->calculator->recalculateDays($all);
                foreach ($all as $each) {
                    $each->save();
                }
            } else {
                $this->calculator->recalculateDay($day);
                $day->save();
            }

            return $day->refresh();
        });
    }

    /** Gesperrt neu gelesen; die Beziehungen des alten Stands gelten danach nicht mehr. */
    private function lockAndRefresh(PerDiemTrip $trip): void {
        $trip->setRawAttributes(PerDiemTrip::query()->withoutGlobalScopes()->whereKey($trip->getKey())->lockForUpdate()->firstOrFail()->getAttributes())->syncOriginal();
        $trip->unsetRelation('expense')->unsetRelation('days');
    }

    /** Bleibt die Reise an einem Tag, gibt es nichts anzugeben; ein alter Wert gälte sonst still nach einer Verlängerung. */
    private function dropUnusedOvernightAnswer(PerDiemTrip $trip): void {
        if ($trip->is_overnight !== null && ! $trip->crossesMidnight()) {
            $trip->is_overnight = null;
        }
    }

    /** Eine eingereichte oder stornierte Reise behält Zeiten und Beträge, auch gegenüber Administratoren. */
    private function assertDraft(PerDiemTrip $trip): void {
        if ($trip->status !== PerDiemTripStatus::Draft) {
            throw ValidationException::withMessages(['status' => (string) __('Nur Entwürfe können bearbeitet werden.')]);
        }
    }

    /** Erzeugt alle Tage des Trips neu (z. B. nach Zeitraumänderung); Mahlzeiten und Notizen gleicher Tage bleiben. */
    public function rebuildDays(PerDiemTrip $trip): void {
        DB::transaction(function () use ($trip): void {
            // Gestellte Mahlzeiten und Notizen bleiben an ihrem Tag; ohne die Kürzung würde zu viel gezahlt (MVP-1961).
            $kept = $trip->days()->get()->keyBy(static fn (PerDiemDay $day): string => $day->date->toDateString());
            $trip->days()->delete();
            $days = $this->calculator->buildDays($trip);
            foreach ($days as $day) {
                $old = $kept->get($day->date->toDateString());
                if ($old instanceof PerDiemDay) {
                    $day->fill(['meal_breakfast' => $old->meal_breakfast, 'meal_lunch' => $old->meal_lunch, 'meal_dinner' => $old->meal_dinner, 'notes' => $old->notes]);
                }
            }
            $this->calculator->recalculateDays($days);
            foreach ($days as $day) {
                $day->per_diem_trip_id = $trip->id;
                $day->save();
            }
        });
    }

    /**
     * Erzeugt eine Expense aus dem Trip (Status Pending) und verlinkt sie.
     * Idempotent: liefert bestehende Expense, falls bereits konvertiert.
     */
    public function convertToExpense(PerDiemTrip $trip): Expense {
        return DB::transaction(function () use ($trip): Expense {
            // Gesperrt neu gelesen: Ein zweiter Klick legte sonst eine zweite Auslage an.
            $this->lockAndRefresh($trip);
            if ($trip->expense_id !== null && $trip->expense) {
                return $trip->expense;
            }
            $this->assertDraft($trip);
            $paid = $trip->days()->orderBy('date')->get()->first(static fn (PerDiemDay $day): bool => $day->kind->isPaid());
            if (! $paid instanceof PerDiemDay) {
                throw ValidationException::withMessages(['status' => (string) __('expenses.per_diem.nothing_due')]);
            }

            $category = ExpenseCategory::query()
                ->where('organization_id', $trip->organization_id)
                ->where('slug', ExpenseCategory::SLUG_MEALS)
                ->first();

            $total = (float) $trip->totalAmount();

            $expense = new Expense([
                'organization_id' => $trip->organization_id,
                'user_id' => $trip->user_id,
                'expense_category_id' => $category?->id,
                'project_id' => $trip->project_id,
                'customer_id' => $trip->customer_id,
                // Der Tag des ersten Satzes: Eine Nacht an Silvester ohne Übernachtung gehört ins neue Jahr (MVP-1971).
                'date' => $paid->date->toDateString(),
                'description' => sprintf('Verpflegungsmehraufwand %s (%s)', $trip->purpose, $trip->location),
                'payment_method' => PaymentMethod::PrivatePaid->value,
                'currency' => optional($trip->days->first())->currency ?? 'EUR',
                'amount_net' => NumberHelper::toUSFormat($total, 2),
                'tax_rate' => '0.00',
                'amount_gross' => NumberHelper::toUSFormat($total, 2),
                'billable' => false,
                'status' => ExpenseStatus::Pending->value,
            ]);
            $expense->save();

            $trip->expense_id = $expense->id;
            $trip->status = PerDiemTripStatus::Converted;
            $trip->save();

            return $expense->refresh();
        });
    }

    /**
     * Storniert die Reise samt ihrer offenen Auslage — sonst würde sie ausgezahlt und dieselbe Reise noch einmal eingereicht
     * (MVP-1972). Ist die Auslage genehmigt, erstattet, abgerechnet oder per Gegenbeleg korrigiert, bleibt die Reise.
     */
    public function cancel(PerDiemTrip $trip): PerDiemTrip {
        return DB::transaction(function () use ($trip): PerDiemTrip {
            $this->lockAndRefresh($trip);
            $expense = $trip->expense_id !== null ? Expense::query()->whereKey($trip->expense_id)->lockForUpdate()->first() : null;
            if ($expense instanceof Expense) {
                if (in_array($expense->status, [ExpenseStatus::Approved, ExpenseStatus::Reimbursed, ExpenseStatus::Invoiced], true)
                    || $expense->corrections()->where('status', '!=', ExpenseStatus::Cancelled->value)->exists()) {
                    throw ValidationException::withMessages(['status' => (string) __('expenses.per_diem.cancel_blocked')]);
                }
                if ($expense->status->canTransitionTo(ExpenseStatus::Cancelled)) {
                    $this->expenses->cancel($expense);
                }
            }
            $trip->status = PerDiemTripStatus::Cancelled;
            $trip->save();

            return $trip->refresh();
        });
    }

    /**
     * Erzeugt einen Per-Diem-Trip aus einer Fahrt (Vorbefüllung).
     */
    public function createFromTravelLog(TravelLog $log, ?string $purposeOverride = null): PerDiemTrip {
        // Das Fahrtenbuch führt Ortszeit, die Reise UTC (MVP-1960).
        $day = CarbonImmutable::parse(($log->date ?? Tz::today($log->organization))->toDateString(), $log->zone());
        $started = $log->startInstant() ?? $day->utc();
        $ended = $log->endInstant() ?? $day->endOfDay()->utc();

        return $this->create([
            'organization_id' => $log->organization_id ?? null,
            'user_id' => $log->user_id,
            'project_id' => $log->project_id,
            'customer_id' => $log->customer_id,
            'travel_log_id' => $log->id,
            'country' => 'DE',
            'purpose' => $purposeOverride ?? ($log->purpose ?? __('Dienstreise')),
            'location' => $log->to_address ?? $log->from_address ?? '',
            'started_at' => $started,
            'ended_at' => $ended,
            'accommodation_provided' => false,
            'notes' => null,
            'created_by' => $log->user_id,
            'updated_by' => $log->user_id,
        ]);
    }
}
