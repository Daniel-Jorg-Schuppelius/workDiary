<?php
/*
 * Created on   : Fri Jun 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DayCloseService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\TimeApproval;

use App\Enums\TimeApproval\{DayClosureStatus, DayCorrectionStatus, MonthClosureStatus};
use App\Models\Diary\{DayClosure, DayCorrectionRequest};
use App\Models\Platform\User;
use App\Models\Time\{Attendance, TimeEntry};
use App\Models\Time\MonthClosure;
use App\Services\Concerns\ResolvesActorId;
use App\Services\Flextime\FlexCalculator;
use App\Services\Reporting\PlanIstReportBuilder;
use App\Services\TimeApproval\Concerns\GuardsApprovalWorkflow;
use App\Services\Timekeeping\BreakRuleEvaluator;
use App\Support\Query\DateRange;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Statusmaschine für Tagesabschlüsse (MVP-015, ../WorkDiary-Architecture/konzepte/tagesabschluss.md §3/§5).
 *
 * Übergänge: open → closed → correction → open; `locked` ist abgeleitet
 * (Monat submitted|approved|locked, MVP-016). Jede Methode kapselt die
 * Vorbedingungen (Status, Zukunftstag, Monats-Sperre, ⛔-Checks,
 * Begründungslänge), den Statuswechsel in einer DB-Transaktion und das
 * Audit-Event (§6) über den bestehenden audit()-Mechanismus.
 *
 * Fehler werden als {@see DayCloseWorkflowException} mit reasonCode
 * geworfen, damit Controller fachlich sprechende Antworten erzeugen.
 */
class DayCloseService {
    use GuardsApprovalWorkflow, ResolvesActorId;

    public const int REASON_MIN_LENGTH = 20;

    private const string WORKFLOW_EXCEPTION = DayCloseWorkflowException::class;

    public function __construct(
        private readonly FlexCalculator $flex,
        private readonly BreakRuleEvaluator $breakRules,
        private readonly MonthClosureService $monthClosures,
        private readonly \App\Services\Project\TimeTargets\ProjectTimeShortfallDetector $projectTargets,
    ) {}

    /** Validator mit den konfigurierten gesetzlichen Pausenregeln. */
    public function makeValidator(): DayClosureValidator {
        return new DayClosureValidator(array_values($this->breakRules->rules()));
    }

    /**
     * Holt den Tagesabschluss für (User, Tag) oder legt ihn beim ersten
     * Öffnen an (idempotent; Audit `dayClose.opened` genau 1×/Tag).
     */
    public function getOrCreate(User $user, CarbonImmutable $day): DayClosure {
        $existing = $this->find($user, $day);
        if ($existing instanceof DayClosure) {
            return $existing;
        }

        try {
            /** @var DayClosure $closure */
            $closure = DayClosure::query()->create([
                'organization_id' => $user->organization_id,
                'user_id' => $user->id,
                'day' => $day->toDateString(),
                'status' => DayClosureStatus::Open,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // Nebenläufiger Request hat den Tagesabschluss zwischen find() und
            // create() angelegt → bestehenden Datensatz zurückgeben, kein 2. Audit.
            return $this->find($user, $day)
                ?? throw new RuntimeException('Day closure duplicate reported but row not found.', 0, $e);
        }

        $closure->audit('dayClose.opened', ['day' => $day->toDateString()]);

        return $closure;
    }

    public function find(User $user, CarbonImmutable $day): ?DayClosure {
        /** @var DayClosure|null $closure */
        $closure = DayClosure::query()
            ->when($user->organization_id !== null, static fn ($q) => $q->where('organization_id', $user->organization_id))
            ->where('user_id', $user->id)
            ->whereDate('day', $day->toDateString())
            ->first();

        return $closure;
    }

    /**
     * Offene Tagesabschlüsse der Organisation (MVP-884): Tage mit Stempeln oder
     * Buchungen vor heute, die weder abgeschlossen sind noch in einem
     * gesperrten Monat liegen. Neueste zuerst.
     *
     * @return list<array{user: User, day: CarbonImmutable}>
     */
    public function openDays(int $organizationId, CarbonImmutable $from, CarbonImmutable $to): array {
        $to = $to->min(Tz::today()->subDay());
        if ($to->lessThan($from)) {
            return [];
        }
        $range = static fn ($query) => $query->where('organization_id', $organizationId)
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', DateRange::dayAfter($to));

        $keys = [];
        foreach ([Attendance::query(), TimeEntry::query()] as $query) {
            foreach ($range($query)->distinct()->get(['user_id', 'date']) as $row) {
                $keys[(int) $row->user_id . '|' . CarbonImmutable::parse($row->date)->toDateString()] = true;
            }
        }
        if ($keys === []) {
            return [];
        }

        DayClosure::query()
            ->where('organization_id', $organizationId)
            ->where('status', DayClosureStatus::Closed->value)
            ->where('day', '>=', $from->toDateString())
            ->where('day', '<', DateRange::dayAfter($to))
            ->get(['user_id', 'day'])
            ->each(function (DayClosure $closure) use (&$keys): void {
                unset($keys[(int) $closure->user_id . '|' . $closure->day->toDateString()]);
            });

        $lockedMonths = MonthClosure::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', array_map(static fn (MonthClosureStatus $s): string => $s->value, MonthClosureStatus::lockedStates()))
            ->get(['user_id', 'period_year', 'period_month'])
            ->mapWithKeys(static fn (MonthClosure $m): array => [$m->user_id . '|' . sprintf('%04d-%02d', $m->period_year, $m->period_month) => true])
            ->all();

        $users = User::query()->where('organization_id', $organizationId)
            ->whereIn('id', array_unique(array_map(static fn (string $key): int => (int) explode('|', $key)[0], array_keys($keys))))
            ->get(['id', 'name'])->keyBy('id');

        $open = [];
        foreach (array_keys($keys) as $key) {
            [$userId, $date] = explode('|', $key);
            $user = $users->get((int) $userId);
            if ($user === null || isset($lockedMonths[$userId . '|' . substr($date, 0, 7)])) {
                continue;
            }
            $open[] = ['user' => $user, 'day' => CarbonImmutable::parse($date)];
        }
        usort($open, static fn (array $a, array $b): int => [$b['day'], $a['user']->name] <=> [$a['day'], $b['user']->name]);

        return $open;
    }

    /**
     * Tag liegt in einem fachlich gesperrten Monat (MVP-016:
     * submitted|approved|locked) → Anzeige-Status `locked` (§3).
     */
    public function isMonthLocked(User $user, CarbonImmutable $day): bool {
        return $this->monthClosures->isPeriodLockedForUser($user, $day);
    }

    /** Effektiver Anzeige-Status inkl. abgeleitetem `locked` (§3). */
    public function effectiveStatus(DayClosure $closure, bool $monthLocked): DayClosureStatus {
        return $monthLocked ? DayClosureStatus::Locked : $closure->status;
    }

    /**
     * Sammelt alle Anzeigedaten der Tagesabschluss-Seite (§2): Stempel,
     * Buchungen, Checks (§4) und Bilanz (§2.5) inkl. Monats-Saldo.
     *
     * @return array{
     *     attendances: Collection<int, Attendance>,
     *     entries: Collection<int, TimeEntry>,
     *     issues: list<array{code:string, severity:string, meta:array<string, int|string>}>,
     *     hasBlocking: bool,
     *     aggregates: array{target:int, gross:int, breaks:int, net:int, booked:int,
     *         required_break:int, diff:int, day_balance:int, month_balance:int},
     *     monthLocked: bool,
     *     planIst: array{plan_minutes:int, actual_minutes:int, plan_start:?string, actual_start:?string, actual_end:?string, warnings:list<string>, no_plan:bool}|null
     * }
     */
    public function context(User $user, CarbonImmutable $day): array {
        $attendances = Attendance::query()
            ->where('user_id', $user->id)
            ->whereDate('date', $day->toDateString())
            ->orderBy('started_at')
            ->get();

        $entries = TimeEntry::query()
            ->where('user_id', $user->id)
            ->whereDate('date', $day->toDateString())
            ->with(['project', 'activityCategory', 'tags:id,name,color'])
            ->orderBy('id')
            ->get();

        $attendanceData = $this->attendanceData($attendances);
        $entryData = $this->entryData($entries);
        $target = $this->flex->targetMinutes($user, $day);

        $validator = $this->makeValidator();
        $issues = $validator->validate($attendanceData, $entryData, $target);
        // Projekt-Sollzeiten (Feature 194): Unterschreitung je Projekt als weiche Warnung.
        foreach ($this->projectTargets->previewForUser($user, $day) as $shortfall) {
            $issues[] = [
                'code' => DayClosureValidator::CHECK_PROJECT_TARGET_SHORTFALL,
                'severity' => DayClosureValidator::SEVERITY_WARNING,
                'meta' => ['project' => (string) $shortfall['project']->name, 'target' => $shortfall['target'], 'booked' => $shortfall['booked'], 'missing' => $shortfall['missing']],
            ];
        }
        $agg = $validator->aggregate($attendanceData, $entryData);

        return [
            'attendances' => $attendances,
            'entries' => $entries,
            'issues' => $issues,
            'hasBlocking' => $validator->hasBlocking($issues),
            'aggregates' => [
                'target' => $target,
                'gross' => $agg['gross'],
                'breaks' => $agg['breaks'],
                'net' => $agg['net'],
                'booked' => $agg['booked'],
                'required_break' => $this->breakRules->requiredMinutes($agg['gross']),
                'diff' => $agg['net'] - $agg['booked'],
                'day_balance' => $agg['net'] - $target,
                'month_balance' => $this->monthBalanceToDate($user, $day),
            ],
            'monthLocked' => $this->isMonthLocked($user, $day),
            // Plan/Ist der Anwesenheit im Kopf des Tages (plan-ist-abgleich.md §4.1).
            'planIst' => app(PlanIstReportBuilder::class)->presenceFor($user, $day, $day)[0] ?? null,
        ];
    }

    /**
     * day.save — speichert keine eigenen Daten (Buchungen laufen über das
     * bestehende Buchungs-Modal), schreibt aber das Audit
     * `dayClose.entrySaved` (§6, kein Status-Wechsel).
     */
    public function save(DayClosure $closure, ?User $actor = null): DayClosure {
        $closure->audit('dayClose.entrySaved', [
            'day' => $closure->day->toDateString(),
            'actor_user_id' => $this->resolveActorId($actor),
        ]);

        return $closure;
    }

    /**
     * day.close: open → closed. Vorbedingungen: kein Zukunftstag, Monat
     * nicht gesperrt, keine ⛔-Warnung (§2.6/§4).
     */
    public function close(DayClosure $closure, ?User $actor = null): DayClosure {
        $this->assertWorkflowTransition($closure->status, DayClosureStatus::Closed);

        $day = CarbonImmutable::instance($closure->day);
        // "Zukunftstag" gegen den LOKALEN Kalendertag prüfen: um 00:30 lokal
        // (= 22:30 UTC des Vortags) ist der begonnene Tag kein Zukunftstag.
        if ($day->toDateString() > \App\Support\Tz::now()->toDateString()) {
            throw new DayCloseWorkflowException(
                'futureDay',
                __('day-close.errors.future_day'),
                ['day' => $day->toDateString()],
            );
        }

        $owner = $this->ownerOf($closure);
        $this->assertMonthOpen($owner, $day);

        $context = $this->context($owner, $day);
        if ($context['hasBlocking']) {
            throw new DayCloseWorkflowException(
                'blockingWarnings',
                __('day-close.errors.blocking_warnings'),
                ['issues' => $context['issues']],
            );
        }

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($closure, $actorId): DayClosure {
            $closure = $this->lockAndAssert($closure, DayClosureStatus::Closed);
            $closure->fill([
                'status' => DayClosureStatus::Closed,
                'closed_at' => CarbonImmutable::now(),
                'closed_by_user_id' => $actorId,
                'attendance_locked' => false,
            ])->save();

            $closure->audit('dayClose.closed', [
                'day' => $closure->day->toDateString(),
                'actor_user_id' => $actorId,
            ]);

            return $closure->refresh();
        });
    }

    /**
     * §5 Schritt 2/3: closed → correction. Pflicht-Begründung ≥ 20 Zeichen,
     * erzeugt einen day_correction_requests-Datensatz und das Audit
     * `dayClose.correctionRequested`. Tage in gesperrten Monaten (§3
     * `locked`) sind ausgenommen — dort zuerst Monats-Reopen (MVP-016).
     */
    public function requestCorrection(DayClosure $closure, string $reason, ?User $actor = null): DayCorrectionRequest {
        $this->assertWorkflowTransition($closure->status, DayClosureStatus::Correction);
        $this->assertReason($reason);

        $owner = $this->ownerOf($closure);
        $this->assertMonthOpen($owner, CarbonImmutable::instance($closure->day));

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($closure, $reason, $actorId): DayCorrectionRequest {
            /** @var DayCorrectionRequest $request */
            $request = DayCorrectionRequest::query()->create([
                'organization_id' => $closure->organization_id,
                'day_closure_id' => $closure->id,
                'requested_by_user_id' => $actorId ?? $closure->user_id,
                'reason' => $reason,
                'status' => DayCorrectionStatus::Pending,
            ]);

            $closure->fill(['status' => DayClosureStatus::Correction])->save();

            $closure->audit('dayClose.correctionRequested', [
                'day' => $closure->day->toDateString(),
                'request_id' => $request->id,
                'reason' => $reason,
            ]);

            return $request;
        });
    }

    /**
     * §5 Schritt 4/5 (Freigabe): correction → open. Anwesenheits-Stempel
     * bleiben gesperrt (attendance_locked) bis zum erneuten close — nur
     * Buchungen sind änderbar.
     */
    public function approveCorrection(DayCorrectionRequest $request, ?User $actor = null, ?string $note = null): DayCorrectionRequest {
        $this->assertRequestPending($request);

        $closure = $this->closureOf($request);
        $this->assertWorkflowTransition($closure->status, DayClosureStatus::Open);

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($request, $closure, $actorId, $note): DayCorrectionRequest {
            $request->fill([
                'status' => DayCorrectionStatus::Approved,
                'decided_at' => CarbonImmutable::now(),
                'decided_by_user_id' => $actorId,
                'decision_note' => $note,
            ])->save();

            $closure->fill([
                'status' => DayClosureStatus::Open,
                'closed_at' => null,
                'closed_by_user_id' => null,
                'attendance_locked' => true,
            ])->save();

            $closure->audit('dayClose.correctionApproved', [
                'day' => $closure->day->toDateString(),
                'request_id' => $request->id,
                'note' => $note,
            ]);
            if ($actorId !== null && $actorId === (int) $closure->user_id) {
                // Selbstfreigabe der einzigen berechtigten Person (Entscheidung 2026-10-23).
                $closure->audit('dayClose.selfDecided', ['day' => $closure->day->toDateString(), 'decision' => 'approved']);
            }

            return $request->refresh();
        });
    }

    /** §5 Schritt 4 (Ablehnung): correction → closed (Antrag rejected). */
    public function rejectCorrection(DayCorrectionRequest $request, ?User $actor = null, ?string $note = null): DayCorrectionRequest {
        $this->assertRequestPending($request);

        $closure = $this->closureOf($request);
        $this->assertWorkflowTransition($closure->status, DayClosureStatus::Closed);

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($request, $closure, $actorId, $note): DayCorrectionRequest {
            $request->fill([
                'status' => DayCorrectionStatus::Rejected,
                'decided_at' => CarbonImmutable::now(),
                'decided_by_user_id' => $actorId,
                'decision_note' => $note,
            ])->save();

            $closure->fill(['status' => DayClosureStatus::Closed])->save();

            $closure->audit('dayClose.correctionRejected', [
                'day' => $closure->day->toDateString(),
                'request_id' => $request->id,
                'note' => $note,
            ]);
            if ($actorId !== null && $actorId === (int) $closure->user_id) {
                // Selbstfreigabe der einzigen berechtigten Person (Entscheidung 2026-10-23).
                $closure->audit('dayClose.selfDecided', ['day' => $closure->day->toDateString(), 'decision' => 'rejected']);
            }

            return $request->refresh();
        });
    }

    /**
     * day.reopen (Admin, ohne Antrag): closed → open mit Pflicht-Begründung
     * (§2.6/§6). Anders als die Korrektur-Freigabe hebt das Admin-Reopen
     * auch die Stempel-Sperre auf.
     */
    public function reopen(DayClosure $closure, string $reason, ?User $actor = null): DayClosure {
        $this->assertWorkflowTransition($closure->status, DayClosureStatus::Open);
        $this->assertReason($reason);

        $owner = $this->ownerOf($closure);
        $this->assertMonthOpen($owner, CarbonImmutable::instance($closure->day));

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($closure, $reason, $actorId): DayClosure {
            $closure = $this->lockAndAssert($closure, DayClosureStatus::Open);
            $closure->fill([
                'status' => DayClosureStatus::Open,
                'closed_at' => null,
                'closed_by_user_id' => null,
                'reopened_at' => CarbonImmutable::now(),
                'reopened_by_user_id' => $actorId,
                'reopen_reason' => $reason,
                'attendance_locked' => false,
            ])->save();

            $closure->audit('dayClose.reopened', [
                'day' => $closure->day->toDateString(),
                'reason' => $reason,
            ]);

            return $closure->refresh();
        });
    }

    /**
     * Stempel-Sperre für eine Anwesenheit (konsumiert von
     * {@see \App\Policies\Time\AttendancePolicy}): gesperrt, sobald der Tag
     * nicht mehr offen ist, nach Korrektur-Freigabe (attendance_locked)
     * oder wenn der Monat freigegeben/gesperrt ist.
     */
    public function attendanceEditLocked(Attendance $attendance): bool {
        $owner = $attendance->user;
        if (! $owner instanceof User || $attendance->date === null) {
            return false;
        }

        return $this->dayLockedFor($owner, CarbonImmutable::instance($attendance->date));
    }

    /**
     * Ist der Tag für Stempelungen dieses Mitarbeiters gesperrt?
     *
     * Wie {@see attendanceEditLocked()}, aber auf einem **Datum** statt auf
     * einer vorhandenen Stempelung — damit auch das **Anlegen** geprüft werden
     * kann. Genau das fehlte im Offline-Sync: dort entstanden neue
     * Stempelungen in längst freigegebenen Monaten (Sicherheitsscan
     * 2026-08-23, S-09).
     */
    public function dayLockedFor(User $user, CarbonImmutable $day): bool {
        $closure = $this->find($user, $day);

        if ($closure instanceof DayClosure && (! $closure->isOpen() || $closure->attendance_locked)) {
            return true;
        }

        return $this->isMonthLocked($user, $day);
    }

    /**
     * Sperre für Projektzeiten des Tages (MVP-1551): der freigegebene Monat
     * und der abgeschlossene oder in Korrektur stehende Tag. Nach einer
     * Korrektur-Freigabe ist der Tag wieder offen — dann sind nur die Stempel
     * gesperrt (attendance_locked), Buchungen bewusst nicht.
     *
     * @return 'month'|'day'|null
     */
    public function bookingLock(User $user, CarbonImmutable $day): ?string {
        if ($this->isMonthLocked($user, $day)) {
            return 'month';
        }
        $key = sprintf('day|%s|%d|%s', $user->organization_id ?? '', $user->id, $day->toDateString());
        $closed = app(ClosureLockMemo::class)->remember($key, function () use ($user, $day): bool {
            $closure = $this->find($user, $day);

            return $closure instanceof DayClosure && ! $closure->isOpen();
        });

        return $closed ? 'day' : null;
    }

    // ── intern ─────────────────────────────────────────────────────────

    /**
     * @param  Collection<int, Attendance>  $attendances
     * @return list<array{started_at: CarbonImmutable, ended_at: ?CarbonImmutable, break_minutes: int}>
     */
    private function attendanceData(Collection $attendances): array {
        $data = [];
        foreach ($attendances as $a) {
            if ($a->started_at === null) {
                continue;
            }
            $data[] = [
                'started_at' => CarbonImmutable::instance($a->started_at),
                'ended_at' => $a->ended_at !== null ? CarbonImmutable::instance($a->ended_at) : null,
                'break_minutes' => (int) $a->break_minutes_total,
            ];
        }

        return $data;
    }

    /**
     * @param  Collection<int, TimeEntry>  $entries
     * @return list<array{minutes:int, billable:bool, has_comment:bool, counted:bool}>
     */
    private function entryData(Collection $entries): array {
        $data = [];
        foreach ($entries as $entry) {
            $data[] = [
                'minutes' => (int) $entry->minutes,
                'billable' => (bool) $entry->billable,
                'has_comment' => filled($entry->description),
                'counted' => $entry->countsAsWork(),
            ];
        }

        return $data;
    }

    /** Gleitzeit-Saldo vom Monatsersten bis einschließlich des Tages (§2.5). */
    private function monthBalanceToDate(User $user, CarbonImmutable $day): int {
        return $this->flex->batched([(int) $user->id], $day->startOfMonth(), $day, function () use ($user, $day): int {
            $balance = 0;
            for ($d = $day->startOfMonth(); $d->lte($day); $d = $d->addDay()) {
                $b = $this->flex->dailyBalance($user, $d);
                $balance += (int) $b['balance'];
            }

            return $balance;
        }, withActuals: true);
    }

    /**
     * Sperrt die Tagesabschluss-Zeile in der Transaktion und prüft den Status
     * erneut gegen den frischen Wert (verhindert doppelte Übergänge/Events bei
     * parallelen close()/reopen()-Aufrufen).
     */
    private function lockAndAssert(DayClosure $closure, DayClosureStatus $target): DayClosure {
        /** @var DayClosure $fresh */
        $fresh = DayClosure::query()->whereKey($closure->getKey())->lockForUpdate()->firstOrFail();
        $this->assertWorkflowTransition($fresh->status, $target);

        return $fresh;
    }

    private function assertRequestPending(DayCorrectionRequest $request): void {
        if ($request->status !== DayCorrectionStatus::Pending) {
            throw new DayCloseWorkflowException(
                'illegalTransition',
                __('day-close.errors.illegal_request_status', ['status' => $request->status->value]),
                ['from' => $request->status->value],
            );
        }
    }

    private function assertMonthOpen(User $owner, CarbonImmutable $day): void {
        if ($this->isMonthLocked($owner, $day)) {
            throw new DayCloseWorkflowException(
                'monthLocked',
                __('day-close.errors.month_locked'),
                ['day' => $day->toDateString()],
            );
        }
    }

    private function ownerOf(DayClosure $closure): User {
        $owner = $closure->user;
        if (! $owner instanceof User) {
            throw new DayCloseWorkflowException(
                'ownerMissing',
                __('day-close.errors.owner_missing'),
                ['day_closure_id' => $closure->id],
            );
        }

        return $owner;
    }

    private function closureOf(DayCorrectionRequest $request): DayClosure {
        $closure = $request->dayClosure;
        if (! $closure instanceof DayClosure) {
            throw new DayCloseWorkflowException(
                'closureMissing',
                __('day-close.errors.closure_missing'),
                ['day_correction_request_id' => $request->id],
            );
        }

        return $closure;
    }

    private function illegalStatusMessage(string $status): string {
        return (string) __('day-close.errors.illegal_day_status', ['status' => $status]);
    }

    private function reasonTooShortMessage(int $minLength): string {
        return (string) __('day-close.errors.reason_too_short', ['n' => $minLength]);
    }
}
