<?php
/*
 * Created on   : Tue May 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimeCorrectionService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\TimeApproval;

use App\Enums\Attendance\{AttendanceSource, AttendanceStatus};
use App\Enums\TimeApproval\TimeCorrectionStatus;
use App\Models\Platform\User;
use App\Models\Time\{Attendance, TimeCorrectionItem, TimeCorrectionRequest, TimeEntry};
use App\Services\TimeApproval\Concerns\GuardsApprovalWorkflow;
use App\Support\{MorphMap, Tz};
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Support\Str;

/**
 * Statusmaschine für Zeit-Korrekturanträge (MVP-017, ../WorkDiary-Architecture/konzepte/zeit-korrekturen.md).
 *
 * Übergänge:
 *  draft → submitted → approved → applied
 *                   ↘ rejected
 *                   ↘ withdrawn (durch Antragsteller)
 *
 * `apply()` ist idempotent: ein bereits angewandter Antrag wird unverändert
 * zurückgegeben. Zudem prüft `apply()` über
 * {@see MonthClosureService::isPeriodLockedForUser()}, dass der Quell-Tag
 * nicht in einem `submitted|approved|locked` Monat liegt.
 */
class TimeCorrectionService {
    use GuardsApprovalWorkflow;

    public const int REASON_MIN_LENGTH = 20;

    private const string WORKFLOW_EXCEPTION = TimeCorrectionWorkflowException::class;

    /** @var list<string> Erlaubte Target-Typen für Items. */
    public const array ALLOWED_TARGETS = [TimeEntry::class, Attendance::class];

    /**
     * Felder, die eine Korrektur je Zieltyp setzen darf (Sicherheitsaudit
     * 2026-09-17, massassign-1). Mandant, Person, Sätze, Export- und
     * Portalstatus kommen nie aus dem Antrag.
     *
     * @var array<class-string, list<string>>
     */
    private const array EDITABLE_FIELDS = [
        TimeEntry::class => ['date', 'started_at', 'ended_at', 'break_minutes', 'minutes', 'description', 'project_id', 'task_id', 'diary_entry_id', 'activity_category_id', 'kind', 'activity_type', 'billable'],
        // `source` wird beim Anwenden ohnehin auf Manual gesetzt.
        Attendance::class => ['date', 'started_at', 'ended_at', 'break_minutes_manual', 'duration_minutes', 'status', 'note', 'source'],
    ];

    /** Verweise, die in der Organisation des Antrags liegen müssen. */
    private const array ORGANIZATION_REFERENCES = ['project_id' => 'projects', 'task_id' => 'tasks', 'diary_entry_id' => 'diary_entries', 'activity_category_id' => 'activity_categories'];

    public function __construct(
        private readonly MonthClosureService $monthClosures,
    ) {}

    /**
     * Legt einen neuen Draft-Antrag mit ≥1 Item an (atomar).
     *
     * @param  list<array{target_type:string, target_id:?int, action:string, before?:array<string,mixed>|null, after?:array<string,mixed>|null}>  $items
     */
    public function createDraft(
        User $owner,
        CarbonImmutable $scopeDate,
        string $reason,
        array $items,
        ?User $requestedBy = null,
    ): TimeCorrectionRequest {
        $this->assertReason($reason);
        if ($items === []) {
            throw new TimeCorrectionWorkflowException(
                'noItems',
                __('time-correction.error.no_items'),
            );
        }
        foreach ($items as $i => $item) {
            $this->assertItemShape($item, $i);
            $class = self::targetClass((string) $item['target_type']);
            if ($class === null) {
                throw new TimeCorrectionWorkflowException(
                    'unsupportedTarget',
                    __('Target-Typ :type wird nicht unterstützt.', ['type' => $item['target_type']]),
                    ['index' => $i, 'target_type' => $item['target_type']],
                );
            }
            // Gespeichert wird der Morph-Alias; auf der Leitung sind Alias und
            // Klassenname erlaubt (Formular, Offline-Sync, Alt-Clients).
            $items[$i]['target_type'] = MorphMap::alias($class);
            $items[$i]['after'] = $this->normalizeAfter($class, $item['after'] ?? null, $owner, $i);
        }

        $requestedById = $requestedBy instanceof User ? (int) $requestedBy->id : ((int) (Auth::id() ?? $owner->id));

        return DB::transaction(function () use ($owner, $scopeDate, $reason, $items, $requestedById): TimeCorrectionRequest {
            /** @var TimeCorrectionRequest $request */
            $request = TimeCorrectionRequest::query()->create([
                'organization_id' => $owner->organization_id,
                'user_id' => $owner->id,
                'requested_by_user_id' => $requestedById,
                'scope_date' => $scopeDate->toDateString(),
                'status' => TimeCorrectionStatus::Draft,
                'reason' => $reason,
            ]);

            foreach ($items as $item) {
                $request->items()->create([
                    'target_type' => $item['target_type'],
                    'target_id' => $item['target_id'] ?? null,
                    'action' => $item['action'],
                    'before' => $item['before'] ?? null,
                    'after' => $item['after'] ?? null,
                ]);
            }

            return $request->refresh()->load('items');
        });
    }

    /** draft → submitted. */
    public function submit(TimeCorrectionRequest $request, ?User $actor = null): TimeCorrectionRequest {
        $this->assertWorkflowTransition($request->status, TimeCorrectionStatus::Submitted);
        if ($request->items()->count() === 0) {
            throw new TimeCorrectionWorkflowException(
                'noItems',
                __('Der Antrag enthält keine Änderungen und kann nicht eingereicht werden.'),
            );
        }

        $request->fill(['status' => TimeCorrectionStatus::Submitted])->save();
        unset($actor); // Audit erfolgt via Auditable-Trait.

        $request = $request->refresh();

        // Benachrichtigung (MVP-018): Entscheider informieren (Default-Regel Teamleitung, nicht der Antragsteller).
        // Selbstkorrektur-Orgs überspringen — dort greift direkt selfApply().
        if ($this->selfApplicable($request)) {
            return $request;
        }

        $owner = $request->user;
        app(\App\Services\Notification\NotificationDispatcher::class)->notify(
            \App\Enums\Notification\NotificationEvent::TimeCorrectionRequested,
            $request,
            $owner,
            [
                'title' => (string) __('notification.message.correction_requested_title', [
                    'user' => (string) ($owner->name ?? '–'),
                    'date' => $request->scope_date->format('d.m.Y'),
                ]),
                'title_key' => 'notification.message.correction_requested_title',
                'title_params' => [
                    'user' => (string) ($owner->name ?? '–'),
                    'date' => $request->scope_date->toDateString(),
                ],
                'message' => (string) $request->reason,
                'url' => route('admin.corrections.show', $request),
            ],
        );

        return $request;
    }

    /** submitted → withdrawn (nur durch Antragsteller). */
    public function withdraw(TimeCorrectionRequest $request, User $actor): TimeCorrectionRequest {
        $this->assertWorkflowTransition($request->status, TimeCorrectionStatus::Withdrawn);
        if ((int) $actor->id !== (int) $request->requested_by_user_id) {
            throw new TimeCorrectionWorkflowException(
                'notRequester',
                __('Nur der Antragsteller darf einen Antrag zurückziehen.'),
            );
        }

        $request->fill(['status' => TimeCorrectionStatus::Withdrawn])->save();

        return $request->refresh();
    }

    /** submitted → approved. */
    public function approve(TimeCorrectionRequest $request, User $actor, ?string $note = null): TimeCorrectionRequest {
        $this->assertWorkflowTransition($request->status, TimeCorrectionStatus::Approved);

        // MVP-531: konfigurierbare Stufen — Zwischenstufe lässt den Antrag
        // eingereicht (Vier-Augen erzwingt der ApprovalFlowService).
        // Selbstkorrektur (selfApply) bleibt bewusst außerhalb des Stufen-Flows.
        $flow = app(\App\Services\Approval\ApprovalFlowService::class);
        $progress = $flow->approveStage($request, \App\Services\Approval\ApprovalFlowService::TYPE_TIME_CORRECTION, $actor, $note);
        if (! $progress->isFinal()) {
            $request->audit('timeCorrection.stage_approved', [
                'actor_user_id' => (int) $actor->getKey(),
                'stage' => $progress->approved,
                'required' => $progress->required,
            ]);

            return $request->refresh();
        }

        $request->fill([
            'status' => TimeCorrectionStatus::Approved,
            'decided_at' => CarbonImmutable::now(),
            'decided_by_user_id' => $actor->id,
            'decision_note' => $note,
        ])->save();

        $request = $request->refresh();
        $this->notifyDecided($request);

        return $request;
    }

    /** Benachrichtigung „Korrekturantrag entschieden" an den Antragsteller (MVP-018, additiv). */
    private function notifyDecided(TimeCorrectionRequest $request): void {
        $owner = $request->user;
        if ($owner === null) {
            return;
        }

        $decisionKey = $request->status === TimeCorrectionStatus::Approved
            ? 'correction_approved'
            : 'correction_rejected';

        app(\App\Services\Notification\NotificationDispatcher::class)->notify(
            \App\Enums\Notification\NotificationEvent::TimeCorrectionDecided,
            $request,
            $owner,
            [
                'title' => (string) __('notification.message.correction_decided_title', [
                    'date' => $request->scope_date->format('d.m.Y'),
                ]),
                'title_key' => 'notification.message.correction_decided_title',
                'title_params' => ['date' => $request->scope_date->toDateString()],
                'message' => (string) __('notification.message.' . $decisionKey, [
                    'note' => (string) ($request->decision_note ?? ''),
                ]),
                'message_key' => 'notification.message.' . $decisionKey,
                'message_params' => ['note' => (string) ($request->decision_note ?? '')],
                'url' => route('corrections.show', $request),
            ],
        );
    }

    /**
     * Darf dieser Antrag per Selbstkorrektur direkt angewendet werden? Nur wenn
     * (a) die Organisation den 'self'-Modus aktiviert hat UND (b) es eine
     * Eigenkorrektur ist (Antragsteller == betroffener Nutzer). Anträge im Namen
     * anderer brauchen immer eine Genehmigung.
     */
    public function selfApplicable(TimeCorrectionRequest $request): bool {
        if ((int) $request->requested_by_user_id !== (int) $request->user_id) {
            return false;
        }
        $mode = data_get(
            $request->organization?->settings,
            'attendance.self_correction',
            (string) config('attendance.self_correction', 'request'),
        );

        return $mode === 'self';
    }

    /**
     * submitted → approved → applied in einem Schritt: der Mitarbeiter trägt eine
     * vergessene Stempelung selbst nach (Firmen-Einstellung). Markiert
     * self_applied; formale Genehmigung durch den Antragsteller selbst.
     */
    public function selfApply(TimeCorrectionRequest $request): TimeCorrectionRequest {
        $this->assertWorkflowTransition($request->status, TimeCorrectionStatus::Approved);

        $request->fill([
            'status' => TimeCorrectionStatus::Approved,
            'decided_at' => CarbonImmutable::now(),
            'decided_by_user_id' => $request->user_id,
            'decision_note' => __('Selbstkorrektur gemäß Organisations-Einstellung'),
            'self_applied' => true,
        ])->save();

        return $this->apply($request);
    }

    /**
     * Eigene Stempelung korrigieren (MVP-1595, Dialog auf „Heute“ und
     * Offline-Befehl `attendance.correct`): Antrag anlegen und einreichen; bei
     * erlaubter Selbstkorrektur sofort angewendet. Kein Weg am Genehmigungsweg vorbei.
     *
     * @param  array{started_at?: string|null, ended_at?: string|null, break_minutes?: int|string|null}  $changes  UTC-Zeitstempel
     */
    public function correctAttendance(User $user, Attendance $attendance, array $changes, string $reason): TimeCorrectionRequest {
        $before = [
            'started_at' => $attendance->started_at?->toDateTimeString(),
            'ended_at' => $attendance->ended_at?->toDateTimeString(),
            'break_minutes_manual' => (int) ($attendance->break_minutes_manual ?? 0),
        ];
        $after = $before;
        foreach (['started_at', 'ended_at'] as $field) {
            if (($changes[$field] ?? null) !== null) {
                $after[$field] = CarbonImmutable::parse((string) $changes[$field], 'UTC')->toDateTimeString();
            }
        }
        if (($changes['break_minutes'] ?? null) !== null) {
            $after['break_minutes_manual'] = (int) $changes['break_minutes'];
        }

        if ($after === $before) {
            throw new TimeCorrectionWorkflowException('noChange', __('Die Korrektur enthält keine Änderung.'));
        }

        $request = $this->createDraft(
            $user,
            CarbonImmutable::instance($attendance->date ?? ($attendance->started_at !== null ? Tz::day($attendance->started_at) : Tz::today())),
            $reason,
            [[
                'target_type' => MorphMap::alias(Attendance::class),
                'target_id' => (int) $attendance->id,
                'action' => 'update',
                'before' => $before,
                'after' => $after,
            ]],
            $user,
        );

        $request = $this->submit($request, $user);

        return $this->selfApplicable($request) ? $this->selfApply($request) : $request;
    }

    /** submitted → rejected. Pflicht-Begründung. */
    public function reject(TimeCorrectionRequest $request, User $actor, string $reason): TimeCorrectionRequest {
        $this->assertWorkflowTransition($request->status, TimeCorrectionStatus::Rejected);
        $this->assertReason($reason);

        $request->fill([
            'status' => TimeCorrectionStatus::Rejected,
            'decided_at' => CarbonImmutable::now(),
            'decided_by_user_id' => $actor->id,
            'decision_note' => $reason,
        ])->save();

        $request = $request->refresh();
        $this->notifyDecided($request);

        return $request;
    }

    /**
     * approved → applied. Idempotent: bereits angewandte Anträge werden
     * unverändert zurückgegeben.
     *
     * Wirft `monthLocked`, wenn der scope_date in einem gesperrten Monat liegt.
     */
    public function apply(TimeCorrectionRequest $request, ?User $actor = null): TimeCorrectionRequest {
        if ($request->status === TimeCorrectionStatus::Applied) {
            return $request;
        }
        $this->assertWorkflowTransition($request->status, TimeCorrectionStatus::Applied);

        $owner = $request->user;
        if (! $owner instanceof User) {
            throw new TimeCorrectionWorkflowException(
                'ownerMissing',
                __('Antrag ohne gültigen Betroffenen.'),
                ['request_id' => $request->id],
            );
        }

        $scope = CarbonImmutable::parse($request->scope_date->toDateString());
        if ($this->monthClosures->isPeriodLockedForUser($owner, $scope)) {
            throw new TimeCorrectionWorkflowException(
                'monthLocked',
                __('Der Quell-Tag liegt in einem gesperrten Monat — bitte erst :action.', ['action' => __('Monat wieder öffnen')]),
                ['scope_date' => $scope->toDateString()],
            );
        }

        unset($actor); // Akteur kommt im Audit über Auditable::resolveAuditUserId.

        try {
            return DB::transaction(function () use ($request, $owner): TimeCorrectionRequest {
                foreach ($request->items()->get() as $item) {
                    /** @var TimeCorrectionItem $item */
                    $this->applyItem($item, $owner);
                }

                $request->fill([
                    'status' => TimeCorrectionStatus::Applied,
                    'applied_at' => CarbonImmutable::now(),
                ])->save();

                return $request->refresh();
            });
        } catch (\Throwable $e) {
            // Vollaudit 2026-07 (M2): Fehlschlag auditieren (zeit-korrekturen.md §6).
            $request->audit('correction.applyFailed', [
                'error' => $e->getMessage(),
                'reason_code' => $e instanceof TimeCorrectionWorkflowException ? $e->reasonCode : null,
            ]);

            throw $e;
        }
    }

    // ── intern ─────────────────────────────────────────────────────────

    private function applyItem(TimeCorrectionItem $item, User $owner): void {
        $targetType = self::targetClass((string) $item->target_type);
        if ($targetType === null) {
            throw new TimeCorrectionWorkflowException(
                'unsupportedTarget',
                __('Target-Typ :type wird nicht unterstützt.', ['type' => $item->target_type]),
                ['target_type' => $item->target_type],
            );
        }

        // Übergabe-Guard (Feature 045): bereits an die Fakturierung übergebene Zeiteinträge (exported) dürfen nicht
        // mehr still korrigiert werden — Korrekturen erfordern eine Storno-/Differenzübergabe im führenden System.
        if (
            $targetType === TimeEntry::class
            && in_array($item->action, ['update', 'delete'], true)
            && $item->target_id !== null
        ) {
            $existing = $this->ownedTarget(TimeEntry::class, (int) $item->target_id, $owner);
            if ($existing !== null && $existing->exported) {
                throw new TimeCorrectionWorkflowException(
                    'sourceTransferred',
                    __('finance.error.entry_already_transferred'),
                    ['target_id' => (int) $item->target_id],
                );
            }
        }

        // Auch Altanträge von vor der Allowlist laufen hier durch.
        $after = $this->normalizeAfter($targetType, $item->after, $owner, (int) $item->id) ?? [];

        // Jede aus einer Korrektur geschriebene Stempelung ist per Definition
        // manuell (kein echter Stempel) → Quelle erzwingen (Nachvollziehbarkeit).
        if (MorphMap::is($item->target_type, Attendance::class) && in_array($item->action, ['create', 'update'], true)) {
            $after['source'] = AttendanceSource::Manual->value;
        }

        match ($item->action) {
            'create' => $this->applyCreate($targetType, [...$after, 'organization_id' => $owner->organization_id, 'user_id' => $owner->id], $item, $owner),
            'update' => $this->applyUpdate($targetType, (int) $item->target_id, $after, $item, $owner),
            'delete' => $this->applyDelete($targetType, (int) $item->target_id, $item, $owner),
            default => throw new TimeCorrectionWorkflowException(
                'unsupportedAction',
                __('Aktion :action wird nicht unterstützt.', ['action' => $item->action]),
                ['action' => $item->action],
            ),
        };
    }

    /**
     * Explizites Audit-Event je angewandtem Item (Vollaudit 2026-07, M2):
     * "<target>.correctedByApproval" mit Antragsreferenz — damit bleibt eine
     * per Antrag angewandte Änderung von einer Direktbearbeitung
     * unterscheidbar (zeit-korrekturen.md §3.3).
     */
    private function auditApplied(\Illuminate\Database\Eloquent\Model $model, TimeCorrectionItem $item): void {
        if (! method_exists($model, 'audit')) {
            return;
        }
        $model->audit(Str::camel(class_basename($model)) . '.correctedByApproval', [
            'correction_request_id' => (int) $item->time_correction_request_id,
            'correction_item_id' => (int) $item->id,
            'action' => (string) $item->action,
        ]);
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     * @param  array<string, mixed>  $attrs
     */
    private function applyCreate(string $modelClass, array $attrs, TimeCorrectionItem $item, User $owner): void {
        $model = new $modelClass($attrs);
        $this->settleDay($model, $attrs, $owner);
        $model->save();
        $this->auditApplied($model, $item);
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     * @param  array<string, mixed>  $attrs
     */
    private function applyUpdate(string $modelClass, int $id, array $attrs, TimeCorrectionItem $item, User $owner): void {
        $model = $this->ownedTarget($modelClass, $id, $owner);
        if ($model === null) {
            throw new TimeCorrectionWorkflowException(
                'targetMissing',
                __('Quell-Datensatz :id existiert nicht mehr.', ['id' => $id]),
                ['target_id' => $id, 'target_type' => $modelClass],
            );
        }
        $this->assertDayUnlocked($owner, $model->getAttribute('date'));
        $model->fill($attrs);
        $this->settleDay($model, $attrs, $owner);
        // Eine korrigierte, abgeschlossene Stempelung heißt „angepasst“ (MVP-1620); eine laufende bleibt offen zum Ausstempeln.
        if ($model instanceof Attendance && $model->ended_at !== null && $model->status !== AttendanceStatus::Cancelled) {
            $model->status = AttendanceStatus::Adjusted;
        }
        $model->save();
        $this->auditApplied($model, $item);
    }

    /** @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass */
    private function applyDelete(string $modelClass, int $id, TimeCorrectionItem $item, User $owner): void {
        $model = $this->ownedTarget($modelClass, $id, $owner);
        if ($model === null) {
            // Vollaudit 2026-07 (M2): kein stiller No-op mehr — Existenzprüfung
            // wie bei applyUpdate (zeit-korrekturen.md §4).
            throw new TimeCorrectionWorkflowException(
                'targetMissing',
                __('Quell-Datensatz :id existiert nicht mehr.', ['id' => $id]),
                ['target_id' => $id, 'target_type' => $modelClass],
            );
        }
        $this->assertDayUnlocked($owner, $model->getAttribute('date'));
        $this->auditApplied($model, $item);
        $model->delete();
    }

    /**
     * Ziel nur, wenn es der betroffenen Person im Mandanten des Antrags gehört —
     * fremde Einträge gelten als nicht vorhanden.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return TModel|null
     */
    public function ownedTarget(string $modelClass, int $id, User $owner): ?\Illuminate\Database\Eloquent\Model {
        return $modelClass::query()
            ->where('organization_id', $owner->organization_id)
            ->where('user_id', $owner->id)
            ->find($id);
    }

    /**
     * Nur erlaubte Felder; `organization_id`/`user_id` dürfen nur den
     * Betroffenen nennen und werden beim Anwenden ohnehin gesetzt, Verweise
     * müssen in dessen Organisation liegen.
     *
     * @param  array<string, mixed>|null  $after
     * @return array<string, mixed>|null
     */
    private function normalizeAfter(string $targetType, ?array $after, User $owner, int $index): ?array {
        if ($after === null) {
            return null;
        }

        foreach (['organization_id' => (int) $owner->organization_id, 'user_id' => (int) $owner->id] as $key => $expected) {
            if (array_key_exists($key, $after)) {
                if ((int) $after[$key] !== $expected) {
                    throw new TimeCorrectionWorkflowException(
                        'itemForeignOwner',
                        __('time-correction.error.foreign_owner'),
                        ['index' => $index, 'field' => $key],
                    );
                }
                unset($after[$key]);
            }
        }

        $disallowed = array_values(array_diff(array_keys($after), self::EDITABLE_FIELDS[$targetType] ?? []));
        if ($disallowed !== []) {
            throw new TimeCorrectionWorkflowException(
                'itemFieldNotAllowed',
                __('time-correction.error.field_not_allowed', ['field' => implode(', ', $disallowed)]),
                ['index' => $index, 'fields' => $disallowed],
            );
        }

        foreach (self::ORGANIZATION_REFERENCES as $field => $table) {
            if (isset($after[$field]) && ! DB::table($table)->where('id', (int) $after[$field])->where('organization_id', $owner->organization_id)->exists()) {
                throw new TimeCorrectionWorkflowException(
                    'itemForeignReference',
                    __('time-correction.error.foreign_reference', ['field' => TimeCorrectionItemRows::label($field)]),
                    ['index' => $index, 'field' => $field],
                );
            }
        }

        return $after;
    }

    /**
     * Ein neuer Beginn legt den Tag fest: Ortstag der betroffenen Person, nicht der UTC-Tag und nicht der Tag des Prüfers.
     * Ein im Antrag genannter Tag bleibt; gesperrt sein darf keiner von beiden.
     *
     * @param  array<string, mixed>  $attrs
     */
    private function settleDay(\Illuminate\Database\Eloquent\Model $model, array $attrs, User $owner): void {
        $start = $model->isDirty('started_at') ? $model->getAttribute('started_at') : null;
        if ($start instanceof CarbonInterface) {
            $day = Tz::within(Tz::ofUser($owner), static fn (): CarbonImmutable => Tz::day($start));
            $this->assertDayUnlocked($owner, $day);
            if (($attrs['date'] ?? null) === null) {
                $model->setAttribute('date', $day);
            }
        }
        $this->assertDayUnlocked($owner, $model->getAttribute('date'));
    }

    /**
     * Tage des Antrags, die heute in einem gesperrten Monat liegen: Antragstag, Tag des Eintrags und neuer Tag.
     * Der Antrag darf trotzdem gestellt werden; anwenden lässt er sich erst nach dem Öffnen des Monats.
     *
     * @return list<string>
     */
    public function lockedDays(TimeCorrectionRequest $request): array {
        $owner = $request->user;
        if (! $owner instanceof User) {
            return [];
        }
        $days = [$request->scope_date->toDateString()];
        foreach ($request->items as $item) {
            $class = self::targetClass((string) $item->target_type);
            if ($class !== null && $item->target_id !== null) {
                $date = $this->ownedTarget($class, (int) $item->target_id, $owner)?->getAttribute('date');
                $days[] = $date instanceof CarbonInterface ? $date->toDateString() : null;
            }
            $after = (array) $item->after;
            if (is_string($after['date'] ?? null)) {
                $days[] = substr($after['date'], 0, 10);
            } elseif (is_string($after['started_at'] ?? null)) {
                $start = CarbonImmutable::parse($after['started_at']);
                $days[] = Tz::within(Tz::ofUser($owner), static fn (): string => Tz::day($start)->toDateString());
            }
        }
        $days = array_values(array_unique(array_filter($days)));
        sort($days);

        return array_values(array_filter($days, fn (string $day): bool => $this->monthClosures->isPeriodLockedForUser($owner, CarbonImmutable::parse($day))));
    }

    /** Die Monatssperre gilt auch für den Tag des Ziels, nicht nur für den Antragstag. */
    private function assertDayUnlocked(User $owner, mixed $day): void {
        if ($day === null || $day === '') {
            return;
        }
        $date = $day instanceof \DateTimeInterface ? CarbonImmutable::instance($day) : CarbonImmutable::parse((string) $day);
        if ($this->monthClosures->isPeriodLockedForUser($owner, $date->startOfDay())) {
            throw new TimeCorrectionWorkflowException(
                'monthLocked',
                __('Der Quell-Tag liegt in einem gesperrten Monat — bitte erst :action.', ['action' => __('Monat wieder öffnen')]),
                ['scope_date' => $date->toDateString()],
            );
        }
    }

    /**
     * Zielklasse zu einem Typwert (Alias, alter oder aktueller Klassenname);
     * null, wenn der Typ nicht korrigierbar ist.
     *
     * @return class-string<\Illuminate\Database\Eloquent\Model>|null
     */
    public static function targetClass(string $type): ?string {
        $class = MorphMap::classFor($type);

        return $class !== null && in_array($class, self::ALLOWED_TARGETS, true) ? $class : null;
    }

    /** @param  array<string, mixed>  $item */
    private function assertItemShape(array $item, int $index): void {
        foreach (['target_type', 'action'] as $required) {
            if (! isset($item[$required]) || ! is_string($item[$required]) || $item[$required] === '') {
                throw new TimeCorrectionWorkflowException(
                    'itemShape',
                    __('time-correction.error.field_missing', ['field' => $required]),
                    ['index' => $index, 'field' => $required],
                );
            }
        }
        if (! in_array($item['action'], ['create', 'update', 'delete'], true)) {
            throw new TimeCorrectionWorkflowException(
                'itemShape',
                __('time-correction.error.invalid_action', ['action' => $item['action']]),
                ['index' => $index, 'action' => $item['action']],
            );
        }
    }

    private function illegalStatusMessage(string $status): string {
        return (string) __('Aktion nicht erlaubt: Antragsstatus ist :status.', ['status' => $status]);
    }

    private function reasonTooShortMessage(int $minLength): string {
        return (string) __('Eine Begründung von mindestens :n Zeichen ist erforderlich.', ['n' => $minLength]);
    }
}
