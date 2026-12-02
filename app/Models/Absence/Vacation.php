<?php
/*
 * Created on   : Mon May 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Vacation.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Absence;

use App\Enums\Vacation\{VacationStatus, VacationType};
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use App\Services\Calendar\HolidayService;
use App\Support\Query\DateRange;
use Carbon\{Carbon, CarbonInterface};
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property VacationType $type
 * @property VacationStatus $status
 * @property string|null $note
 * @property string|null $reject_reason
 * @property string|null $revision_note
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Vacation extends Model {
    use Auditable;
    use BelongsToOrganization;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'user_id',
        'start_date',
        'end_date',
        'type',
        'status',
        'note',
        'reject_reason',
        'revision_note',
        'decided_by',
        'decided_at',
        // Zweistufige Genehmigung (MVP-523): erste Freigabe.
        'first_approved_by',
        'first_approved_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'decided_at' => 'datetime',
        'first_approved_at' => 'datetime',
        'type' => VacationType::class,
        'status' => VacationStatus::class,
    ];

    protected static function booted(): void {
        // Vertretung (Feature 202, MVP-1648): entfällt der Urlaub, endet die Vertretung aus ihm.
        static::updated(static function (self $vacation): void {
            if ($vacation->wasChanged('status') && in_array($vacation->status, [VacationStatus::Cancelled, VacationStatus::Rejected], true)) {
                $actor = auth()->user();
                app(\App\Services\Delegation\WorkDelegationService::class)->endForAbsence($vacation, $actor instanceof User ? $actor : null);
            }
        });
    }

    // ── Relations ──────────────────────────────────────────────────────────

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo {
        return $this->belongsTo(User::class, 'decided_by');
    }

    // ── Scopes ─────────────────────────────────────────────────────────────

    /** @param Builder<Vacation> $query */
    public function scopePending(Builder $query): void {
        $query->where('status', VacationStatus::Pending);
    }

    /** @param Builder<Vacation> $query */
    public function scopeApproved(Builder $query): void {
        $query->where('status', VacationStatus::Approved);
    }

    /**
     * MVP-536 (Q1 S. 43): Vorbehalts-Eintragung — ist die Org-Option
     * `vacation.provisional_booking` aktiv, wirken auch BEANTRAGTE
     * Fehlzeiten sofort (mit Kennzeichnung); eine Ablehnung nimmt sie
     * automatisch zurück (Status-Filter). Abgerechnet wird weiterhin nur
     * Genehmigtes — der Zeitexport bleibt bewusst bei approved.
     */
    public static function provisionalBookingEnabled(): bool {
        $org = app()->bound('currentOrganization') ? app('currentOrganization') : null;

        return (bool) data_get($org?->settings, 'vacation.provisional_booking', false);
    }

    /**
     * Planungswirksame Fehlzeiten: genehmigt — plus beantragt, wenn die
     * Vorbehalts-Eintragung (MVP-536) aktiv ist.
     *
     * @param  Builder<Vacation>  $query
     */
    public function scopeEffective(Builder $query): void {
        $statuses = [VacationStatus::Approved->value];
        if (self::provisionalBookingEnabled()) {
            $statuses[] = VacationStatus::Pending->value;
        }
        $query->whereIn('status', $statuses);
    }

    /**
     * Einträge, die sich mit dem Zeitraum überschneiden.
     *
     * @param  Builder<Vacation>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): void {
        $query->where('start_date', '<', DateRange::dayAfter($end))->where('end_date', '>=', $start);
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /** Erste von zwei Freigaben liegt vor: Die Stufe ist unveränderlich und gilt genau diesem Antrag. */
    public function isPartiallyApproved(): bool {
        return $this->status === VacationStatus::Pending && $this->first_approved_by !== null;
    }

    /** Anzahl Werktage (Mo–Fr, ohne Feiertage). */
    public function workingDays(HolidayService $holidayService): int {
        return $holidayService->workingDaysBetween($this->start_date, $this->end_date);
    }

    public function typeLabel(): string {
        return $this->type->label();
    }

    public function statusLabel(): string {
        return $this->status->label();
    }

    /** DaisyUI badge tone */
    public function statusTone(): string {
        return $this->status->tone();
    }
}
