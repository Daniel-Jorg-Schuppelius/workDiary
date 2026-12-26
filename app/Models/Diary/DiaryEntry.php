<?php
/*
 * Created on   : Wed Apr 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DiaryEntry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Diary;

use App\Casts\PeriodKeyCast;
use App\Enums\Classification\ClassificationDomain;
use App\Enums\Diary\{DispatchStatus, LocationMode, Mode, OrderReadiness, Priority, Status};
use App\Models\Asset\Asset;
use App\Models\Classification\{Classification, EntryType};
use App\Models\Communication\Comment;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasAttachments, HasClassifications, HasCommunicationNotes, HasCustomFields, HasJournal, HasSqid, HasSubjectVisits, HasTags, Searchable};
use App\Models\Contracts\{CustomFieldSubject, PeriodicOccurrence};
use App\Models\Customer\Customer;
use App\Models\Hr\Qualification;
use App\Models\Platform\{Team, User};
use App\Models\Project\{Project, RecurrenceRule};
use App\Models\Protocol\Protocol;
use App\Models\ServiceTicket\ServiceTicket;
use App\Models\Time\TimeEntry;
use App\Support\Period\PeriodKey;
use App\Support\Query\DateRange;
use App\Support\Tz;
use CommonToolkit\ValueObjects\Duration;
use Database\Factories\Diary\DiaryEntryFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, MorphMany};
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int|null $entry_type_id
 * @property int|null $legacy_id
 * @property int $user_id
 * @property int|null $assigned_user_id
 * @property int|null $project_id
 * @property int|null $customer_id
 * @property int|null $asset_id
 * @property int|null $on_call_shift_id
 * @property int|null $emergency_assignment_id
 * @property string|null $title
 * @property string|null $content
 * @property string|null $response
 * @property Status $status
 * @property DispatchStatus|null $dispatch_status
 * @property Priority|null $priority
 * @property Carbon|null $start_at
 * @property Carbon|null $end_at
 * @property Carbon|null $scheduled_for
 * @property string|null $time_window_start
 * @property string|null $time_window_end
 * @property int|null $service_minutes
 * @property int|null $planned_minutes
 * @property Carbon|null $planned_at
 * @property int|null $planned_by_user_id
 * @property string|null $address_line
 * @property string|null $address_zip
 * @property string|null $address_city
 * @property string|null $address_country
 * @property string|null $address_lat
 * @property string|null $address_lng
 * @property int|null $tour_id
 * @property int|null $tour_position
 * @property Mode $mode
 * @property Carbon|null $due_date
 * @property Carbon|null $window_start_date
 * @property Carbon|null $window_end_date
 * @property LocationMode $location_mode
 * @property int|null $recurrence_rule_id
 * @property bool $is_archived
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $started_at
 * @property Carbon|null $paused_at
 * @property Carbon|null $resumed_at
 * @property int $wait_seconds_total
 * @property Carbon|null $completed_at
 * @property Carbon|null $accepted_final_at
 * @property string|null $accepted_final_by Name der abnehmenden Person beim Kunden
 * @property Carbon|null $invoiced_at
 * @property Carbon|null $cancelled_at
 * @property PeriodKey|null $period_key Periode des Auftrags (Feature 198)
 * @property bool $requires_review Prüfpflicht dieses Auftrags (Feature 198)
 * @property int|null $reviewer_user_id benannte prüfende Person
 * @property \Carbon\CarbonImmutable|null $review_submitted_at jüngste Vorlage zur Prüfung
 * @property int|null $review_submitter_user_id wer zuletzt vorgelegt hat
 * @property Carbon|null $parked_until Wiedervorlage (Feature 210); leer bei geparkt bis zum Eingang
 * @property \App\Enums\Diary\ParkReason|null $park_reason gesetzt = geparkt
 * @property string|null $park_note
 * @property \Carbon\CarbonImmutable|null $waiting_since wartet seit (Feature 211)
 * @property OrderReadiness|null $readiness Startklar-Ampel (Feature 210)
 */
class DiaryEntry extends Model implements CustomFieldSubject, PeriodicOccurrence {
    use Auditable;
    use BelongsToOrganization;
    use HasAttachments;
    use HasClassifications;
    use HasCommunicationNotes;
    use HasJournal;

    /** @var class-string<DiaryEntryEvent> Journal des Trägers (MVP-864) */
    protected static string $journalClass = DiaryEntryEvent::class;

    use HasCustomFields;

    /** @use HasFactory<DiaryEntryFactory> */
    use HasFactory;
    use HasSqid;
    // Phase 209: Besuche für „Neu seit letztem Öffnen“ (MVP-2104).
    use HasSubjectVisits;
    use HasTags;
    use Searchable;

    /** Spalten, aus denen {@see effectivePlannedMinutes()} die geplante Dauer liest. */
    public const array PLANNED_DURATION_COLUMNS = ['planned_minutes', 'service_minutes', 'time_window_start', 'time_window_end', 'start_at', 'end_at'];

    protected $fillable = [
        'organization_id',
        'entry_type_id',
        'legacy_id',
        'user_id',
        'assigned_user_id',
        'project_id',
        'customer_id',
        'asset_id',
        'on_call_shift_id',
        'emergency_assignment_id',
        'title',
        'content',
        'response',
        'status',
        'accepted_at',
        'accepted_by_user_id',
        'started_at',
        'paused_at',
        'pause_reason',
        'pause_note',
        'resumed_at',
        'parked_until',
        'park_reason',
        'park_note',
        'waiting_since',
        'readiness',
        'wait_seconds_total',
        'completed_at',
        'completed_by_user_id',
        'completion_summary',
        'accepted_final_at',
        'accepted_final_by',
        'signature_attachment_id',
        'protocol_id',
        'invoiced_at',
        'invoice_reference',
        'cancelled_at',
        'cancelled_by_user_id',
        'cancellation_reason',
        'priority',
        'start_at',
        'end_at',
        'scheduled_for',
        'time_window_start',
        'time_window_end',
        'service_minutes',
        'planned_minutes',
        'planned_at',
        'planned_by_user_id',
        'address_line',
        'address_zip',
        'address_city',
        'address_country',
        'address_lat',
        'address_lng',
        'tour_id',
        'tour_position',
        'mode',
        'due_date',
        'window_start_date',
        'window_end_date',
        'location_mode',
        'recurrence_rule_id',
        'is_archived',
        'archived_at',
        'period_key',
        'requires_review',
        'reviewer_user_id',
        'review_submitted_at',
        'review_submitter_user_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'archived_at' => 'datetime',
        'scheduled_for' => 'date',
        'due_date' => 'date',
        'window_start_date' => 'date',
        'window_end_date' => 'date',
        'status' => Status::class,
        'dispatch_status' => DispatchStatus::class,
        'accepted_at' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'paused_at' => 'immutable_datetime',
        'resumed_at' => 'immutable_datetime',
        'wait_seconds_total' => 'integer',
        'completed_at' => 'immutable_datetime',
        'accepted_final_at' => 'immutable_datetime',
        'invoiced_at' => 'immutable_datetime',
        'cancelled_at' => 'immutable_datetime',
        'is_archived' => 'boolean',
        'service_minutes' => 'integer',
        'planned_minutes' => 'integer',
        'planned_at' => 'datetime',
        'tour_position' => 'integer',
        'address_lat' => 'decimal:7',
        'address_lng' => 'decimal:7',
        'priority' => Priority::class,
        'location_mode' => LocationMode::class,
        'mode' => Mode::class,
        'period_key' => PeriodKeyCast::class,
        'requires_review' => 'boolean',
        'review_submitted_at' => 'immutable_datetime',
        'parked_until' => 'date',
        'waiting_since' => 'immutable_datetime',
        'readiness' => OrderReadiness::class,
        // Phase 206: Unterlagen/Parken (MVP-2046)
        'park_reason' => \App\Enums\Diary\ParkReason::class,
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignedUser(): BelongsTo {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewSubmitter(): BelongsTo {
        return $this->belongsTo(User::class, 'review_submitter_user_id');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo {
        return $this->belongsTo(Asset::class);
    }

    /** @return BelongsTo<EntryType, $this> */
    public function entryType(): BelongsTo {
        return $this->belongsTo(EntryType::class);
    }

    /** @return BelongsTo<Tour, $this> */
    public function tour(): BelongsTo {
        return $this->belongsTo(Tour::class);
    }

    /** @return HasMany<TimeEntry, $this> */
    public function timeEntries(): HasMany {
        return $this->hasMany(TimeEntry::class);
    }

    /**
     * Service-Tickets, die aus diesem Auftrag/Tagebucheintrag heraus angelegt
     * wurden (Feature 010 → Rang 42) — für SLA-Status in der Fallakte.
     *
     * @return HasMany<ServiceTicket, $this>
     */
    public function serviceTickets(): HasMany {
        return $this->hasMany(ServiceTicket::class)->latest('id');
    }

    /**
     * Qualifikations-Anforderungen des Auftrags (Feature 028, Rang 53) —
     * Grundlage der Auftrags-Qualifikationsmatrix in der Disposition.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Qualification, $this>
     */
    public function requiredQualifications(): \Illuminate\Database\Eloquent\Relations\BelongsToMany {
        return $this->belongsToMany(Qualification::class, 'diary_entry_qualifications')->withTimestamps();
    }

    /** @return MorphMany<Protocol, $this> */
    public function protocols(): MorphMany {
        return $this->morphMany(Protocol::class, 'subject')->latest('occurred_at');
    }

    /**
     * VOB/B-Schreiben, deren Anlass dieser Eintrag ist (Feature 062, MVP-728).
     *
     * @return HasMany<\App\Models\Construction\ConstructionNotice, $this>
     */
    public function constructionNotices(): HasMany {
        return $this->hasMany(\App\Models\Construction\ConstructionNotice::class, 'diary_entry_id');
    }

    /** @return BelongsTo<Protocol, $this> */
    public function acceptanceProtocol(): BelongsTo {
        return $this->belongsTo(Protocol::class, 'protocol_id');
    }

    /** @return BelongsTo<RecurrenceRule, $this> */
    public function recurrenceRule(): BelongsTo {
        return $this->belongsTo(RecurrenceRule::class);
    }

    public function hasCoordinates(): bool {
        return $this->address_lat !== null && $this->address_lng !== null;
    }

    /**
     * Planungskoordinaten: eigene Adresse, sonst die des Kunden (MVP-1170).
     *
     * @return array{lat: float, lng: float}|null
     */
    public function planningCoordinates(): ?array {
        if ($this->hasCoordinates()) {
            return ['lat' => (float) $this->address_lat, 'lng' => (float) $this->address_lng];
        }
        $customer = $this->customer;
        if ($customer !== null && $customer->address_lat !== null && $customer->address_lng !== null) {
            return ['lat' => (float) $customer->address_lat, 'lng' => (float) $customer->address_lng];
        }

        return null;
    }

    /** @return BelongsTo<OnCallShift, $this> */
    public function shift(): BelongsTo {
        return $this->belongsTo(OnCallShift::class, 'on_call_shift_id');
    }

    /** @return BelongsTo<EmergencyAssignment, $this> */
    public function emergency(): BelongsTo {
        return $this->belongsTo(EmergencyAssignment::class, 'emergency_assignment_id');
    }

    /** @return MorphMany<Comment, $this> */
    public function comments(): MorphMany {
        /** @var MorphMany<Comment, $this> $relation */
        $relation = $this->morphMany(Comment::class, 'commentable')->orderBy('created_at');

        return $relation;
    }

    /** @return MorphMany<OpenIssue, $this> */
    public function openIssues(): MorphMany {
        /** @var MorphMany<OpenIssue, $this> $relation */
        $relation = $this->morphMany(OpenIssue::class, 'subject')->latest('id');

        return $relation;
    }

    // Phase 206: Unterlagen/Parken (Features 210/211, MVP-2046–2051)

    /** @return HasMany<OrderDocumentRequest, $this> */
    public function documentRequests(): HasMany {
        return $this->hasMany(OrderDocumentRequest::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Geparkt, ob die Wiedervorlage schon fällig ist oder nicht. */
    public function isParked(): bool {
        return $this->park_reason !== null;
    }

    /** Geparkt und noch nicht zurück: bis zum Eingang oder bis nach dem Ortstag $today. */
    public function isParkedAway(?\Carbon\CarbonInterface $today = null): bool {
        return $this->park_reason !== null
            && ($this->parked_until === null || $this->parked_until->toDateString() > ($today ?? Tz::today())->toDateString());
    }

    /**
     * Ohne geparkte Aufträge, deren Wiedervorlage noch nicht erreicht ist
     * (Feature 210). Abgeschlossene bleiben sichtbar, wie sie sind.
     *
     * @param Builder<DiaryEntry> $query
     */
    public function scopeWithoutParkedAway(Builder $query, ?\Carbon\CarbonInterface $today = null): void {
        $after = DateRange::dayAfter($today ?? Tz::today());
        $query->where(static function (Builder $visible) use ($after): void {
            $model = $visible->getModel();
            $visible->whereNull($model->qualifyColumn('park_reason'))
                ->orWhere(static fn (Builder $due) => $due->whereNotNull($model->qualifyColumn('parked_until'))->where($model->qualifyColumn('parked_until'), '<', $after))
                ->orWhereNotIn($model->qualifyColumn('status'), self::openStatusValues());
        });
    }

    /**
     * Offene geparkte Aufträge, deren Wiedervorlage erreicht ist.
     *
     * @param Builder<DiaryEntry> $query
     */
    public function scopeParkDue(Builder $query, ?\Carbon\CarbonInterface $today = null): void {
        $query->whereNotNull($this->qualifyColumn('park_reason'))
            ->whereNotNull($this->qualifyColumn('parked_until'))
            ->where($this->qualifyColumn('parked_until'), '<', DateRange::dayAfter($today ?? Tz::today()))
            ->whereIn($this->qualifyColumn('status'), self::openStatusValues());
    }

    /** @return list<int> Status-Werte von {@see scopeOpen()} */
    public static function openStatusValues(): array {
        return array_map(static fn (Status $status): int => $status->value, [
            Status::Planned, Status::Accepted, Status::InProgress, Status::WaitingCustomer,
            Status::WaitingMaterial, Status::InReview, Status::ReviewQueried, Status::ReviewApproved,
        ]);
    }

    public function statusLabel(): string {
        return $this->status->label();
    }

    public function statusTone(): string {
        return $this->status->tone();
    }

    /** Fachliche Stufe für CSS-Klassen (Wochenraster, PDF-Export). */
    public function statusStage(): string {
        return $this->status->stage();
    }

    public function modeLabel(): string {
        return $this->mode->label();
    }

    public function locationLabel(): string {
        return $this->location_mode->label();
    }

    /**
     * Massenabzüge (CSV/PDF-Export, API-Liste) und Listen auf Detailseiten
     * folgen derselben Grenze wie DiaryEntryPolicy::view: ohne `diary.viewAny`
     * nur eigene und zugewiesene Aufträge (Sicherheitsaudit 2026-09-17,
     * authz-diary-1). Die Team-Sicht in Liste und Kanban bleibt bewusst offen
     * (KanbanTest) und verlinkt über `<x-order-link>`.
     *
     * @param  Builder<DiaryEntry>  $query
     */
    public function scopeVisibleInBulkTo(Builder $query, User $user): void {
        if (! $user->can(\App\Enums\User\Permission::DiaryViewAny->value)) {
            // Zugewiesen auch an Personen, die der Nutzer heute vertritt (Feature 202, MVP-1648).
            $assignees = app(\App\Services\Delegation\ActsForResolver::class)->assigneeIds($user);
            $query->where(static function (Builder $own) use ($user, $assignees): void {
                $own->where($own->getModel()->qualifyColumn('user_id'), $user->id)
                    ->orWhereIn($own->getModel()->qualifyColumn('assigned_user_id'), $assignees);
            });
        }
    }

    /**
     * Aufträge, an denen die Person beteiligt ist: eigene, zugewiesene (auch in
     * Vertretung) und die als benannter Prüfer — wie `DiaryEntryPolicy::view`
     * ohne `diary.viewAny`.
     *
     * @param Builder<DiaryEntry> $query
     */
    public function scopeWithParticipant(Builder $query, User $user): void {
        $assignees = app(\App\Services\Delegation\ActsForResolver::class)->assigneeIds($user);
        $query->where(static function (Builder $own) use ($user, $assignees): void {
            $own->where($own->getModel()->qualifyColumn('user_id'), $user->id)
                ->orWhereIn($own->getModel()->qualifyColumn('assigned_user_id'), $assignees)
                ->orWhere($own->getModel()->qualifyColumn('reviewer_user_id'), $user->id);
        });
    }

    /** @param Builder<DiaryEntry> $query */
    public function scopeNotArchived(Builder $query): void {
        $query->where('is_archived', false);
    }

    /** Noch nicht finalisierte Aufträge (die Prüfzustände aus Feature 198 eingeschlossen).
     *
     * @param  Builder<DiaryEntry>  $query
     */
    public function scopeOpen(Builder $query): void {
        $query->whereIn('status', [
            Status::Planned->value,
            Status::Accepted->value,
            Status::InProgress->value,
            Status::WaitingCustomer->value,
            Status::WaitingMaterial->value,
            Status::InReview->value,
            Status::ReviewQueried->value,
            Status::ReviewApproved->value,
        ]);
    }

    /**
     * Aktionen, die der Lebenszyklus aus dem aktuellen Status erlaubt — mit
     * Prüfpflicht über Vorlage und Freigabe (Feature 198).
     *
     * @return list<string>
     */
    public function lifecycleActions(): array {
        return $this->status->allowedActions((bool) $this->requires_review);
    }

    /** Code der Produktgruppe (Klassifikation `product_group`), null ohne. */
    public function productGroupCode(): ?string {
        $groups = $this->relationLoaded('classifications')
            ? $this->classifications
            : ($this->exists ? $this->classifications()->get() : null);
        $code = $groups?->first(static fn (Classification $c): bool => $c->domain === ClassificationDomain::ProductGroup)?->code;

        return is_string($code) && $code !== '' ? $code : null;
    }

    /** Produktgruppe setzen oder entfernen (null); unbekannte Codes der Organisation entfallen. */
    public function assignProductGroup(?string $code): void {
        $classification = $code !== null && $code !== ''
            ? app(\App\Services\Classification\ClassificationResolver::class)->resolveCode((int) $this->organization_id, ClassificationDomain::ProductGroup, $code)
            : null;
        $this->syncClassificationDomain(ClassificationDomain::ProductGroup, $classification !== null ? [(int) $classification->id] : []);
        $this->unsetRelation('classifications');
    }

    /**
     * Reihe der Merker (Feature 201): Kunde × Eintragsart × Produktgruppe;
     * ohne Periode, Kunde oder Eintragsart gehört der Auftrag zu keiner Reihe.
     */
    public function carryForwardSeries(): ?string {
        if ($this->period_key === null && $this->recurrence_rule_id !== null) {
            // Wiederkehrender Auftrag ohne Periode (MVP-1646): Reihe = Wiederholungsregel.
            // Phase 206: Routinen — Routinen mit Kundenauswahl führen die Reihe je Kunde, ohne Kunden keine.
            return $this->recurrenceRule?->carryForwardSeries($this->customer_id !== null ? (int) $this->customer_id : null);
        }
        if ($this->period_key === null || $this->customer_id === null || $this->entry_type_id === null) {
            return null;
        }

        return self::carryForwardOrderPrefix((int) $this->customer_id) . (int) $this->entry_type_id . ':' . ($this->productGroupCode() ?? '');
    }

    /**
     * Gemeinsamer Anfang der Merker-Reihen aller Periodenaufträge eines Kunden
     * (`order:<kunde>:`, danach `<eintragsart>:<produktgruppe>`) — das Cockpit
     * des Kunden findet darüber die Reihen mit offenen Merkern (MVP-1646).
     */
    public static function carryForwardOrderPrefix(int $customerId): string {
        return 'order:' . $customerId . ':';
    }

    public function carryForwardPeriod(): ?PeriodKey {
        if ($this->period_key === null && $this->recurrence_rule_id !== null) {
            // Wiederkehrender Auftrag (MVP-1646): Fälligkeit in der Art der Regel.
            $at = $this->due_date ?? $this->start_at;

            return $at !== null ? $this->recurrenceRule?->carryForwardPeriodAt($at) : null;
        }

        return $this->carryForwardSeries() !== null ? $this->period_key : null;
    }

    /** Bestätigte Einträge (Status 1 = In Bearbeitung).
     *
     * @param  Builder<DiaryEntry>  $query
     */
    public function scopeInProgress(Builder $query): void {
        $query->where('status', Status::InProgress->value);
    }

    /**
     * Modus-bewusste Datumsfilterung: ein Eintrag erscheint, wenn sich sein
     * Zeitraum mit [$from, $to] überschneidet.
     *  - fixed    → Overlap zwischen [start_at, end_at] (end_at fällt bei Altdaten auf start_at zurück)
     *  - deadline → due_date liegt im Range
     *  - window   → Overlap zwischen [window_start_date, window_end_date]
     *  - backlog/recurring → kein festes Datum ("irgendwann"), immer enthalten
     *
     * @param Builder<DiaryEntry> $query
     */
    public function scopeOverlappingDateRange(Builder $query, string $from, string $to): void {
        $query->where(function (Builder $q) use ($from, $to): void {
            $q->where(function (Builder $sub) use ($from, $to): void {
                // Bereichsvergleich statt DATE(start_at): sonst bleibt
                // diary_org_start_idx (organization_id, start_at) ungenutzt (A8).
                [$begin, $end] = Tz::dayBounds($from, $to);
                $sub->where('mode', Mode::Fixed->value)
                    ->where('start_at', '<=', $end)
                    ->whereRaw('COALESCE(end_at, start_at) >= ?', [$begin]);
            });
            $q->orWhere(function (Builder $sub) use ($from, $to): void {
                $sub->where('mode', Mode::Deadline->value);
                DateRange::whereDateBetween($sub, 'due_date', $from, $to);
            });
            $q->orWhere(function (Builder $sub) use ($from, $to): void {
                $sub->where('mode', Mode::Window->value)
                    ->where('window_end_date', '>=', DateRange::day($from))
                    ->where('window_start_date', '<', DateRange::dayAfter($to));
            });
            $q->orWhereIn('mode', [Mode::Backlog->value, Mode::Recurring->value]);
        });
    }

    /**
     * Gebuchte Personenzeit am Auftrag für die Kennzahl Plan/Ist (MVP-1552);
     * ohne das Recht auf fremde Zeiten zählen nur die eigenen.
     */
    public function bookedMinutesVisibleTo(User $viewer): int {
        return (int) $this->timeEntries()
            ->personTime()
            ->when(! $viewer->canViewAllTimeEntries(), static fn ($query) => $query->where('user_id', $viewer->id))
            ->sum('minutes');
    }

    /**
     * Geplante Dauer in Minuten (E13/E30, Phase 137): die erfasste „Geplante
     * Dauer“, sonst die Servicedauer der Disposition, sonst die Länge des
     * Zeitfensters, sonst die Termindauer (Von/Bis); null ohne jede Angabe.
     * Leser laden dafür PLANNED_DURATION_COLUMNS.
     */
    public function effectivePlannedMinutes(): ?int {
        if ($this->planned_minutes !== null) {
            return $this->planned_minutes;
        }
        if ($this->service_minutes !== null && $this->service_minutes > 0) {
            return $this->service_minutes;
        }
        if ($this->time_window_start !== null && $this->time_window_end !== null) {
            $minutes = Duration::fromClock((string) $this->time_window_end)
                ->minus(Duration::fromClock((string) $this->time_window_start))
                ->getTotalMinutes();
            if ($minutes > 0) {
                return $minutes;
            }
        }
        if ($this->start_at !== null && $this->end_at !== null && $this->end_at->greaterThan($this->start_at)) {
            return (int) $this->start_at->diffInMinutes($this->end_at);
        }

        return null;
    }

    /** @return list<string> */
    protected function searchableColumns(): array {
        return ['title', 'content', 'response', 'address_line', 'address_zip', 'address_city'];
    }

    /**
     * Was die globale Suche am Auftrag findet ({@see \App\Services\Diary\Search\DiaryEntrySource}, MVP-1953).
     *
     * @return array<string, list<string>>
     */
    protected function searchableRelations(): array {
        return [
            'customer' => ['name', 'number', 'company'],
            'project' => ['name', 'number'],
            'asset' => ['name', 'asset_no'],
            'entryType' => ['label'],
            'tags' => ['name'],
            'user' => ['name'],
            'assignedUser' => ['name'],
            'comments' => ['body'],
            'customFieldValue' => ['search_text'],
        ];
    }

    /** Die Seite nennt den Auftrag „#123“. */
    protected function searchableKey(string $term): ?int {
        return preg_match('/^#?(\d{1,18})$/', $term, $match) === 1 ? (int) $match[1] : null;
    }
}
