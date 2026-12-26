<?php
/*
 * Created on   : Tue May 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecurrenceGenerator.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Recurrence;

use App\Enums\Diary\{Mode, Status as DiaryStatus};
use App\Enums\Recurrence\RecurrenceFrequency;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\Procedure\ProcedureTemplate;
use App\Models\Project\RecurrenceRule;
use App\Models\Recurrence\RecurrenceRuleOccurrence;
use App\Services\Procedure\ProcedureExecutionService;
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use Carbon\Constants\UnitValue;
use Illuminate\Support\{Carbon, Collection};
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Erzeugt aus aktiven RecurrenceRules bis zu `lookaheadDays` in die Zukunft
 * DiaryEntry-Datensätze. Idempotent: existiert für eine Rule und ein Datum
 * bereits ein Eintrag (über `due_date`), wird nichts erzeugt. Routinen mit
 * Kundenauswahl (MVP-2048) legen je Kunde und Periode genau einen Auftrag
 * an; das sichert der eindeutige Schlüssel in `recurrence_rule_occurrences`.
 */
class RecurrenceGenerator {
    public function __construct(
        private readonly RoutineCustomerSelector $selector,
        private readonly ProcedureExecutionService $procedures,
        private readonly int $defaultLookaheadDays = 28,
    ) {}

    /**
     * Iteriert über alle aktiven Regeln und erzeugt fehlende Aufträge.
     *
     * @return int Anzahl erzeugter DiaryEntries
     */
    public function generateAll(?int $lookaheadDays = null, ?CarbonImmutable $now = null): int {
        $now = $now ?? CarbonImmutable::now();
        $lookahead = $lookaheadDays ?? $this->defaultLookaheadDays;

        $created = 0;

        RecurrenceRule::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->chunkById(100, function (Collection $rules) use ($now, $lookahead, &$created): void {
                /** @var RecurrenceRule $rule */
                foreach ($rules as $rule) {
                    $created += $this->generateForRule($rule, $now, $lookahead);
                }
            });

        return $created;
    }

    /**
     * Erzeugt für eine einzelne Regel die fehlenden DiaryEntries.
     */
    public function generateForRule(RecurrenceRule $rule, CarbonImmutable $now, int $lookaheadDays): int {
        $horizon = $now->copy()->addDays($lookaheadDays)->startOfDay();
        if ($rule->ends_on !== null) {
            $end = CarbonImmutable::parse($rule->ends_on)->startOfDay();
            if ($end->lessThan($horizon)) {
                $horizon = $end;
            }
        }

        $start = CarbonImmutable::parse($rule->starts_on)->startOfDay();
        if ($rule->last_generated_until !== null) {
            $lastGen = CarbonImmutable::parse($rule->last_generated_until)->addDay()->startOfDay();
            if ($lastGen->greaterThan($start)) {
                $start = $lastGen;
            }
        }
        // Eine Kundenauswahl holt keine vergangenen Termine nach: sonst legte
        // der erste Lauf je zurückliegender Periode einen Auftrag für jeden Kunden an.
        if ($rule->hasCustomerSelection() && $start->lessThan($now->startOfDay())) {
            $start = $now->startOfDay();
        }

        if ($start->greaterThan($horizon)) {
            return 0;
        }

        $occurrences = $this->occurrencesBetween($rule, $start, $horizon);
        if ($occurrences === []) {
            $this->markGeneratedUntil($rule, $horizon);

            return 0;
        }

        $createdCount = $rule->hasCustomerSelection()
            ? $this->generateForCustomers($rule, $occurrences)
            : $this->generateSingle($rule, $occurrences);

        $this->markGeneratedUntil($rule, $horizon);

        return $createdCount;
    }

    /**
     * Termine der Regel zwischen zwei Tagen (je einschließlich), begrenzt auf
     * Beginn und Ende der Regel — Vorschau und Kalender.
     *
     * @return list<CarbonImmutable>
     */
    public function occurrencesWithin(RecurrenceRule $rule, CarbonImmutable $from, CarbonImmutable $to): array {
        $start = CarbonImmutable::parse($rule->starts_on)->startOfDay();
        $from = $from->startOfDay()->greaterThan($start) ? $from->startOfDay() : $start;
        $to = $to->startOfDay();
        if ($rule->ends_on !== null && CarbonImmutable::parse($rule->ends_on)->startOfDay()->lessThan($to)) {
            $to = CarbonImmutable::parse($rule->ends_on)->startOfDay();
        }

        return $from->greaterThan($to) ? [] : $this->occurrencesBetween($rule, $from, $to);
    }

    /** Erster Termin ab $from; gesucht wird höchstens ein Turnus weit. */
    public function nextOccurrence(RecurrenceRule $rule, CarbonImmutable $from): ?CarbonImmutable {
        $near = $this->occurrencesWithin($rule, $from, $from->addDays(35));
        if ($near !== []) {
            return $near[0];
        }

        return $this->occurrencesWithin($rule, $from, $from->addDays(366 * max(1, (int) $rule->interval)))[0] ?? null;
    }

    /** Periode eines Termins im Schlüssel der Routine: bei Monats- und Jahresregeln die Periode, sonst der Tag. */
    public function periodKeyFor(RecurrenceRule $rule, CarbonImmutable $date): string {
        return $rule->carryForwardPeriodAt($date)?->key() ?? $date->toDateString();
    }

    /** @param list<CarbonImmutable> $occurrences */
    private function generateSingle(RecurrenceRule $rule, array $occurrences): int {
        $createdCount = 0;
        DB::transaction(function () use ($rule, $occurrences, &$createdCount): void {
            foreach ($occurrences as $date) {
                $exists = DiaryEntry::query()
                    ->where('recurrence_rule_id', $rule->id)
                    ->whereBetween('due_date', DateRange::days($date, $date))
                    ->exists();
                if ($exists) {
                    continue;
                }

                $entry = $this->createFromRule($rule, $date);
                $this->startProcedure($rule, $entry);
                $createdCount++;
            }
        });

        return $createdCount;
    }

    /**
     * Je Termin und Kunde der Auswahl ein Auftrag; der Schlüssel entsteht in
     * derselben Transaktion vor dem Auftrag. Ein zweiter Lauf, auch ein
     * gleichzeitiger, findet ihn und legt nichts an.
     *
     * @param  list<CarbonImmutable>  $occurrences
     */
    private function generateForCustomers(RecurrenceRule $rule, array $occurrences): int {
        $createdCount = 0;
        foreach ($occurrences as $date) {
            $customers = $this->selector->customersFor($rule, $date);
            if ($customers->isEmpty()) {
                continue;
            }
            $assignees = $this->selector->assigneesFor($rule, $customers, $date);
            $periodKey = $this->periodKeyFor($rule, $date);

            foreach ($customers as $customer) {
                $created = DB::transaction(function () use ($rule, $date, $periodKey, $customer, $assignees): bool {
                    $claimed = RecurrenceRuleOccurrence::query()->insertOrIgnore([
                        'organization_id' => $rule->organization_id,
                        'recurrence_rule_id' => $rule->id,
                        'customer_id' => $customer->id,
                        'period_key' => $periodKey,
                        'occurs_on' => $date->toDateString(),
                        'created_at' => now(),
                    ]);
                    if ($claimed === 0) {
                        return false;
                    }

                    $entry = $this->createFromRule($rule, $date, $customer, $assignees[(int) $customer->id] ?? null);
                    RecurrenceRuleOccurrence::query()
                        ->where('recurrence_rule_id', $rule->id)
                        ->where('customer_id', $customer->id)
                        ->where('period_key', $periodKey)
                        ->update(['diary_entry_id' => $entry->id]);
                    $this->startProcedure($rule, $entry);

                    return true;
                });
                if ($created) {
                    $createdCount++;
                }
            }
        }

        return $createdCount;
    }

    /** Ablauf aus der Prozedurvorlage der Regel; ohne gültige Version entsteht der Auftrag trotzdem. */
    private function startProcedure(RecurrenceRule $rule, DiaryEntry $entry): void {
        if ($rule->procedure_template_id === null) {
            return;
        }
        $template = ProcedureTemplate::query()->withoutGlobalScopes()
            ->where('organization_id', $rule->organization_id)
            ->where('active', true)
            ->find($rule->procedure_template_id);
        $actor = User::query()->find($entry->user_id);
        if (! $template instanceof ProcedureTemplate || ! $actor instanceof User) {
            return;
        }
        $assignee = $entry->assigned_user_id !== null ? User::query()->find($entry->assigned_user_id) : null;
        try {
            $this->procedures->start($template, $entry, $actor, $assignee instanceof User ? $assignee : null);
        } catch (RuntimeException $e) {
            report($e);
        }
    }

    private function markGeneratedUntil(RecurrenceRule $rule, CarbonImmutable $horizon): void {
        $rule->forceFill(['last_generated_until' => $horizon->toDateString()])->save();
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function occurrencesBetween(RecurrenceRule $rule, CarbonImmutable $start, CarbonImmutable $end): array {
        $out = [];
        $interval = max(1, (int) $rule->interval);

        switch ($rule->frequency) {
            case RecurrenceFrequency::Daily:
                $cursor = CarbonImmutable::parse($rule->starts_on)->startOfDay();
                while ($cursor->lessThanOrEqualTo($end)) {
                    if ($cursor->greaterThanOrEqualTo($start)) {
                        $out[] = $cursor;
                    }
                    $cursor = $cursor->addDays($interval);
                }
                break;

            case RecurrenceFrequency::Weekly:
                $weekdays = $this->weekdayBitmap($rule);
                $cursor = CarbonImmutable::parse($rule->starts_on)->startOfWeek(UnitValue::MONDAY);
                while ($cursor->lessThanOrEqualTo($end)) {
                    for ($d = 0; $d < 7; $d++) {
                        $day = $cursor->addDays($d);
                        if ($day->lessThan($start) || $day->greaterThan($end)) {
                            continue;
                        }
                        $iso = ((int) $day->dayOfWeekIso) - 1; // 0=Mo .. 6=So
                        if (($weekdays & (1 << $iso)) === 0) {
                            continue;
                        }
                        $out[] = $day;
                    }
                    $cursor = $cursor->addWeeks($interval);
                }
                break;

            case RecurrenceFrequency::Monthly:
                $cursor = CarbonImmutable::parse($rule->starts_on)->startOfMonth();
                $day = $rule->bymonthday ?? (int) CarbonImmutable::parse($rule->starts_on)->day;
                while ($cursor->lessThanOrEqualTo($end)) {
                    $occ = $this->safeDayOfMonth($cursor, $day);
                    if ($occ->greaterThanOrEqualTo($start) && $occ->lessThanOrEqualTo($end)) {
                        $out[] = $occ;
                    }
                    $cursor = $cursor->addMonths($interval);
                }
                break;

            case RecurrenceFrequency::Yearly:
                $cursor = CarbonImmutable::parse($rule->starts_on)->startOfYear();
                $month = $rule->bymonth ?? (int) CarbonImmutable::parse($rule->starts_on)->month;
                $day = $rule->bymonthday ?? (int) CarbonImmutable::parse($rule->starts_on)->day;
                while ($cursor->lessThanOrEqualTo($end)) {
                    $occ = $this->safeDayOfMonth($cursor->setMonth($month), $day);
                    if ($occ->greaterThanOrEqualTo($start) && $occ->lessThanOrEqualTo($end)) {
                        $out[] = $occ;
                    }
                    $cursor = $cursor->addYears($interval);
                }
                break;
        }

        return $out;
    }

    /**
     * Wochentag-Bitmap (Bit 0 = Mo, Bit 6 = So). Wenn nichts gesetzt ist,
     * wird der Wochentag des Startdatums genommen, damit „wöchentlich" nicht
     * leer bleibt.
     */
    private function weekdayBitmap(RecurrenceRule $rule): int {
        $codes = $rule->weekdays();
        if ($codes === []) {
            $iso = ((int) CarbonImmutable::parse($rule->starts_on)->dayOfWeekIso) - 1;

            return 1 << $iso;
        }

        $map = ['MO' => 0, 'TU' => 1, 'WE' => 2, 'TH' => 3, 'FR' => 4, 'SA' => 5, 'SU' => 6];
        $bm = 0;
        foreach ($codes as $code) {
            $code = strtoupper((string) $code);
            if (! isset($map[$code])) {
                continue;
            }
            $bm |= 1 << $map[$code];
        }

        return $bm;
    }

    /**
     * Setzt den Tag im Monat, klemmt bei Monatsende (z.B. 31. im Februar → 28./29.).
     */
    private function safeDayOfMonth(CarbonImmutable $monthAnchor, int $day): CarbonImmutable {
        $monthAnchor = $monthAnchor->startOfMonth();
        $maxDay = (int) $monthAnchor->daysInMonth;
        $day = min($day, $maxDay);

        return $monthAnchor->setDay($day);
    }

    /**
     * Legt einen DiaryEntry aus der Regel und einem Stichdatum an. Modus ist
     * `recurring` mit `due_date` als Stichdatum; das macht die Aufträge im
     * Backlog/Tour-Vorschlag sichtbar.
     */
    private function createFromRule(RecurrenceRule $rule, CarbonImmutable $date, ?Customer $customer = null, ?int $assigneeId = null): DiaryEntry {
        $named = $customer ?? $rule->customer;
        $title = $this->renderTemplate($rule->title_template ?? '', $date, $named);
        $content = $this->renderTemplate($rule->content_template, $date, $named);

        $userId = $rule->created_by ?? $rule->assigned_user_id;
        if ($userId === null) {
            throw new \LogicException(sprintf(
                'RecurrenceRule #%d hat weder created_by noch assigned_user_id — kein Inhaber für den erzeugten Auftrag.',
                $rule->id
            ));
        }

        $entry = new DiaryEntry;
        $entry->organization_id = $rule->organization_id;
        $entry->entry_type_id = $rule->entry_type_id;
        $entry->user_id = $userId;
        $entry->assigned_user_id = $customer !== null ? $assigneeId : $rule->assigned_user_id;
        $entry->project_id = $rule->project_id;
        $entry->customer_id = $customer !== null ? (int) $customer->id : $rule->customer_id;
        $entry->title = $title !== '' ? $title : null;
        $entry->content = $content;
        $entry->status = DiaryStatus::Open;
        $entry->priority = $rule->default_priority;
        $entry->service_minutes = $rule->default_service_minutes;
        $entry->mode = Mode::Recurring;
        $entry->due_date = Carbon::instance($date->toDateTime());
        $entry->location_mode = $rule->default_location_mode;
        $entry->recurrence_rule_id = $rule->id;
        $entry->is_archived = false;
        $entry->save();

        return $entry;
    }

    private function renderTemplate(string $template, CarbonImmutable $date, ?Customer $customer = null): string {
        return strtr($template, [
            '{date}' => $date->format('d.m.Y'),
            '{iso_date}' => $date->toDateString(),
            '{year}' => $date->format('Y'),
            '{month}' => $date->format('m'),
            '{week}' => $date->format('W'),
            '{customer}' => (string) $customer?->name,
        ]);
    }
}
