<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PerDiemTrip.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Travel;

use App\Enums\Expense\PerDiemTripStatus;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use Database\Factories\Travel\PerDiemTripFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property int $user_id
 * @property int|null $project_id
 * @property int|null $customer_id
 * @property int|null $travel_log_id
 * @property int|null $expense_id
 * @property string $country
 * @property string $purpose
 * @property string $location
 * @property string|null $workplace_key
 * @property Carbon $started_at
 * @property Carbon $ended_at
 * @property bool $accommodation_provided
 * @property bool|null $is_overnight
 * @property PerDiemTripStatus $status
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PerDiemDay> $days
 */
class PerDiemTrip extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<PerDiemTripFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'user_id',
        'project_id',
        'customer_id',
        'travel_log_id',
        'expense_id',
        'country',
        'purpose',
        'location',
        'workplace_key',
        'started_at',
        'ended_at',
        'accommodation_provided',
        'is_overnight',
        'status',
        'notes',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'accommodation_provided' => 'boolean',
        'is_overnight' => 'boolean',
        'status' => PerDiemTripStatus::class,
    ];

    protected static function booted(): void {
        static::saving(function (self $trip): void {
            $trip->country = strtoupper((string) $trip->country);
            // Ort ist varchar(255), der Schlüssel nur 100 (UI-Fuzz 2026-09-21: 1406); klein geschrieben, damit die Frist je Stätte zählt.
            $source = trim((string) ($trip->workplace_key ?: $trip->location));
            if ($source !== '') {
                $trip->workplace_key = StringHelper::truncate(mb_strtolower($source), 100, '', true);
            }
        });
    }

    /**
     * Zeitzone der Reisetage: die der reisenden Person, auch bei Auslandsreisen — An- und Abreise liegen zu Hause, die
     * Tage dazwischen sind überall voll. Wer die Reise gerade ansieht oder neu rechnet, ändert nichts (MVP-1960).
     */
    public function zone(): string {
        return $this->user instanceof User ? Tz::ofUser($this->user) : Tz::current();
    }

    /** Erster Reisetag als Kalenderdatum (Mitternacht UTC wie der Cast `date`). */
    public function startDay(): CarbonImmutable {
        return CarbonImmutable::parse($this->started_at->copy()->setTimezone($this->zone())->toDateString(), 'UTC');
    }

    /** Letzter Reisetag; wer genau um Mitternacht ankommt, war am neuen Tag nicht mehr unterwegs. */
    public function endDay(): CarbonImmutable {
        $last = $this->ended_at->greaterThan($this->started_at) ? $this->ended_at->copy()->subSecond() : $this->ended_at->copy();

        return CarbonImmutable::parse($last->setTimezone($this->zone())->toDateString(), 'UTC');
    }

    /** Nur dann zählt `is_overnight` (MVP-1962). */
    public function crossesMidnight(): bool {
        return ! $this->startDay()->equalTo($this->endDay());
    }

    /** Reise über Mitternacht ohne Angabe zur Übernachtung; gerechnet wird wie mit Übernachtung. */
    public function lacksOvernightAnswer(): bool {
        return $this->is_overnight === null && $this->crossesMidnight();
    }

    /** Summe aller Tagesbeträge (nach Kürzungen). */
    public function totalAmount(): string {
        return NumberHelper::toUSFormat((float) $this->days->sum(fn(PerDiemDay $d): float => $d->amount?->toFloat() ?? 0.0), 2);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<TravelLog, $this> */
    public function travelLog(): BelongsTo {
        return $this->belongsTo(TravelLog::class);
    }

    /** @return BelongsTo<Expense, $this> */
    public function expense(): BelongsTo {
        return $this->belongsTo(Expense::class);
    }

    /** @return HasMany<PerDiemDay, $this> */
    public function days(): HasMany {
        return $this->hasMany(PerDiemDay::class)->orderBy('date');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @param  Builder<PerDiemTrip>  $query
     * @return Builder<PerDiemTrip>
     */
    public function scopeForUser(Builder $query, int $userId): Builder {
        return $query->where('user_id', $userId);
    }

    /**
     * @param  Builder<PerDiemTrip>  $query
     * @return Builder<PerDiemTrip>
     */
    public function scopeWithStatus(Builder $query, PerDiemTripStatus|string $status): Builder {
        $value = $status instanceof PerDiemTripStatus ? $status->value : $status;

        return $query->where('status', $value);
    }
}
