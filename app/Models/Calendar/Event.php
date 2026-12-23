<?php
/*
 * Created on   : Thu May 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Event.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Calendar;

use App\Enums\Calendar\CalendarShareLevel;
use App\Enums\Event\{EventStatus, EventType, EventVisibility, ParticipantStatus};
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasAttachments, HasSqid, Searchable};
use App\Models\Customer\Customer;
use App\Models\Facility\Room;
use App\Models\Platform\User;
use App\Services\Calendar\Sharing\CalendarAccess;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Database\Factories\Calendar\EventFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany, HasOne};
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $title
 * @property string|null $description
 * @property string|null $topic
 * @property EventType $event_type
 * @property int|null $category_id
 * @property Carbon $started_at
 * @property Carbon $ended_at
 * @property bool $is_all_day
 * @property string|null $timezone
 * @property EventStatus $status
 * @property EventVisibility $visibility
 * @property int|null $responsible_user_id
 * @property int|null $customer_id
 * @property string|null $external_contact_note
 * @property int|null $max_participants
 * @property bool $is_mandatory
 * @property int|null $certificate_valid_months
 * @property int|null $series_id
 * @property string|null $recurrence_rule
 * @property Carbon|null $series_until
 * @property Carbon|null $original_started_at
 * @property list<string>|null $recurrence_exceptions
 * @property Carbon|null $series_from
 * @property array<int, int>|null $reminder_overrides
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Event extends Model {
    use Auditable {
        auditRedact as private redactedByDefault;
    }
    use BelongsToOrganization;
    use HasAttachments;

    /** @use HasFactory<EventFactory> */
    use HasFactory;

    use HasSqid;
    use Searchable;

    /** Inhalt eines privaten Termins: nie im Audit, nie bei anderen. Zeiten bleiben, sie zeigen nur „belegt“. */
    private const array PRIVATE_CONTENT = ['title', 'description', 'topic', 'external_contact_note', 'cancel_reason', 'customer_id', 'category_id'];

    protected $fillable = [
        'organization_id',
        'title',
        'description',
        'topic',
        'event_type',
        'category_id',
        'started_at',
        'ended_at',
        'is_all_day',
        'timezone',
        'status',
        'visibility',
        'responsible_user_id',
        'customer_id',
        'external_contact_note',
        'max_participants',
        'is_mandatory',
        'certificate_valid_months',
        'series_id',
        'recurrence_rule',
        'series_until',
        'original_started_at',
        'recurrence_exceptions',
        'series_from',
        'reminder_overrides',
        'cancelled_at',
        'cancel_reason',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'event_type' => EventType::class,
        'status' => EventStatus::class,
        'visibility' => EventVisibility::class,
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'is_all_day' => 'boolean',
        'is_mandatory' => 'boolean',
        'series_until' => 'datetime',
        'original_started_at' => 'datetime',
        'recurrence_exceptions' => 'array',
        'series_from' => 'datetime',
        'reminder_overrides' => 'array',
        'cancelled_at' => 'datetime',
    ];

    /** @return BelongsTo<EventCategory, $this> */
    public function category(): BelongsTo {
        return $this->belongsTo(EventCategory::class, 'category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function responsibleUser(): BelongsTo {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    // ── Vereinstermine (Feature 159, MVP-843): Details, Zielgruppen und Mitgliedsteilnahmen ──

    /** @return HasOne<\App\Models\Club\ClubEventDetails, $this> */
    public function clubDetails(): HasOne {
        return $this->hasOne(\App\Models\Club\ClubEventDetails::class);
    }

    /** @return BelongsToMany<\App\Models\Club\ClubGroup, $this> */
    public function clubGroups(): BelongsToMany {
        return $this->belongsToMany(\App\Models\Club\ClubGroup::class, 'club_event_groups')->withPivot('organization_id')->withTimestamps();
    }

    /** @return HasOne<\App\Models\Club\ClubMatchDetails, $this> */
    public function clubMatch(): HasOne {
        return $this->hasOne(\App\Models\Club\ClubMatchDetails::class);
    }

    /** @return HasMany<\App\Models\Club\ClubLineupEntry, $this> */
    public function clubLineupEntries(): HasMany {
        return $this->hasMany(\App\Models\Club\ClubLineupEntry::class);
    }

    /** @return HasMany<\App\Models\Club\ClubEventRole, $this> */
    public function clubRoles(): HasMany {
        return $this->hasMany(\App\Models\Club\ClubEventRole::class);
    }

    /** @return HasOne<\App\Models\Club\ClubCompetitionDetails, $this> */
    public function clubCompetition(): HasOne {
        return $this->hasOne(\App\Models\Club\ClubCompetitionDetails::class);
    }

    /** @return HasMany<\App\Models\Club\ClubCompetitionEntry, $this> */
    public function clubCompetitionEntries(): HasMany {
        return $this->hasMany(\App\Models\Club\ClubCompetitionEntry::class);
    }

    /** @return HasMany<\App\Models\Club\ClubEventParticipation, $this> */
    public function clubParticipations(): HasMany {
        return $this->hasMany(\App\Models\Club\ClubEventParticipation::class);
    }

    /** @return HasOne<\App\Models\Club\ClubAttendanceSheet, $this> */
    public function attendanceSheet(): HasOne {
        return $this->hasOne(\App\Models\Club\ClubAttendanceSheet::class);
    }

    /** @return HasMany<\App\Models\Club\ClubNotification, $this> */
    public function clubNotifications(): HasMany {
        return $this->hasMany(\App\Models\Club\ClubNotification::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function series(): BelongsTo {
        return $this->belongsTo(self::class, 'series_id');
    }

    /** @return HasMany<Event, $this> */
    public function occurrences(): HasMany {
        return $this->hasMany(self::class, 'series_id');
    }

    /** @return BelongsToMany<Room, $this> */
    public function rooms(): BelongsToMany {
        return $this->belongsToMany(Room::class, 'event_room')
            ->withPivot(['started_at', 'ended_at', 'setup_minutes_before', 'teardown_minutes_after'])
            ->withTimestamps();
    }

    /** @return BelongsToMany<User, $this, EventParticipant, 'pivot'> */
    public function participants(): BelongsToMany {
        return $this->belongsToMany(User::class, 'event_user')
            ->using(EventParticipant::class)
            ->withPivot([
                'role',
                'status',
                'responded_at',
                'attended_at',
                'certificate_issued_at',
                'certificate_expires_at',
                'notes',
            ])
            ->withTimestamps();
    }

    /** @return HasMany<EventReminder, $this> */
    public function reminders(): HasMany {
        return $this->hasMany(EventReminder::class);
    }

    /**
     * Termine, die in die Ortstage von $from bis $to hineinreichen (Zeitraum der Kopfzeile).
     *
     * @param Builder<Event> $query
     */
    public function scopeOnDays(Builder $query, CarbonImmutable $from, CarbonImmutable $to): void {
        [$start, $end] = Tz::dayBounds($from, $to);
        $query->where('started_at', '<=', $end)->where('ended_at', '>=', $start);
    }

    /** @param Builder<Event> $query */
    public function scopeInRange(Builder $query, Carbon $from, Carbon $to): void {
        $query->where('started_at', '<', $to)
            ->where('ended_at', '>', $from);
    }

    /** @param Builder<Event> $query */
    public function scopeUpcoming(Builder $query): void {
        $query->where('started_at', '>=', now())
            ->whereNull('cancelled_at')
            ->orderBy('started_at');
    }

    /** @param Builder<Event> $query */
    public function scopeMandatory(Builder $query): void {
        $query->where('is_mandatory', true);
    }

    /** @param Builder<Event> $query */
    public function scopeForUser(Builder $query, User $user): void {
        $userId = $user->getKey();

        $query->where(function (Builder $q) use ($userId): void {
            $q->where('responsible_user_id', $userId)
                ->orWhereHas('participants', function (Builder $sub) use ($userId): void {
                    $sub->where('users.id', $userId);
                });
        });
    }

    /**
     * Termine, deren Details $user sehen darf ({@see CalendarAccess}). Listen, Zähler
     * und Kalender zeigen nur diese Menge; Vereinstermine zeigt das Vereinsmodul.
     *
     * @param Builder<Event> $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void {
        $access = app(CalendarAccess::class);
        $organizationWide = $access->readsOrganizationEvents($user);
        $shared = $organizationWide ? [] : $access->ownersSharedWith($user, CalendarShareLevel::Read);
        $userId = (int) $user->id;

        $query->where(function (Builder $q) use ($userId, $organizationWide, $shared): void {
            $q->where('responsible_user_id', $userId)
                ->orWhereHas('participants', fn (Builder $p) => $p->where('users.id', $userId));
            if ($organizationWide) {
                $q->orWhere('visibility', '!=', EventVisibility::Private->value);
            } elseif ($shared !== []) {
                $q->orWhere(fn (Builder $s) => $s->where('visibility', '!=', EventVisibility::Private->value)->inCalendarOf($shared));
            }
        });
    }

    /**
     * Termine, die in den Kalendern der Personen $userIds stehen: verantwortet oder nicht abgesagte Teilnahme.
     *
     * @param Builder<Event> $query
     * @param list<int> $userIds
     */
    public function scopeInCalendarOf(Builder $query, array $userIds): void {
        $query->where(function (Builder $q) use ($userIds): void {
            $q->whereIn('responsible_user_id', $userIds)
                ->orWhereHas('participants', fn (Builder $p) => $p->whereIn('users.id', $userIds)
                    ->where('event_user.status', '!=', ParticipantStatus::Declined->value));
        });
    }

    /**
     * Was die ganze Organisation betrifft: Feeds, Abgleiche, Vorschläge.
     *
     * @param Builder<Event> $query
     */
    public function scopeNotPrivate(Builder $query): void {
        $query->where('visibility', '!=', EventVisibility::Private->value);
    }

    public function isPrivate(): bool {
        return $this->visibility === EventVisibility::Private;
    }

    public function isCancelled(): bool {
        return $this->cancelled_at !== null;
    }

    /**
     * Stand des gelesenen Datensatzes für die Konfliktprüfung beim Speichern:
     * ändert jemand anderes den Termin zwischen Öffnen und Speichern, weicht er ab.
     * Nur an frisch gelesenen Modellen vergleichen.
     */
    public function version(): string {
        $raw = array_intersect_key($this->getRawOriginal(), array_flip([...$this->fillable, 'updated_at']));
        ksort($raw);

        return hash('xxh128', serialize(array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $raw)));
    }

    /** @return array<int, string> */
    protected function auditRedact(): array {
        $fields = $this->redactedByDefault();
        if ($this->isPrivate() || $this->getOriginal('visibility') === EventVisibility::Private) {
            $fields = [...$fields, ...self::PRIVATE_CONTENT];
        }

        return array_values(array_unique($fields));
    }

    /** @return list<string> */
    protected function searchableColumns(): array {
        return ['title', 'topic'];
    }

    /** Stabile UID für ICS-Feed, CalDAV und REST-Kalender — alle meinen denselben Termin. */
    public function icsUid(): string {
        return 'event-' . $this->getKey() . '@workdiary';
    }
}
