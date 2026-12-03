<?php
/*
 * Created on   : Thu May 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EventParticipant.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Calendar;

use App\Enums\Event\{ParticipantRole, ParticipantStatus};
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Platform\User;
use App\Support\Tz;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, Pivot};
use Illuminate\Support\Carbon;

/**
 * Pivot-Modell für event_user — bietet Convenience-Methoden
 * (markAttended, markDeclined, …) und sauberes Enum-Casting.
 *
 * @property int $event_id
 * @property int|null $organization_id
 * @property int $user_id
 * @property ParticipantRole $role
 * @property ParticipantStatus $status
 * @property Carbon|null $responded_at
 * @property Carbon|null $attended_at
 * @property Carbon|null $certificate_issued_at
 * @property Carbon|null $certificate_expires_at
 * @property string|null $notes
 */
class EventParticipant extends Pivot {
    use BelongsToOrganization;

    protected $table = 'event_user';

    public $incrementing = true;

    public $timestamps = true;

    /** @var array<string, string> */
    protected $casts = [
        'role' => ParticipantRole::class,
        'status' => ParticipantStatus::class,
        'responded_at' => 'datetime',
        'attended_at' => 'datetime',
        'certificate_issued_at' => 'date',
        'certificate_expires_at' => 'date',
    ];

    protected static function booted(): void {
        // Pivot-Inserts via attach()/sync() laufen ohne HTTP-Request-Kontext, der OrganizationScope-Hook würde
        // organization_id nicht setzen — hier explizit aus dem Event ableiten.
        static::creating(function (self $pivot): void {
            if (! empty($pivot->organization_id) || empty($pivot->event_id)) {
                return;
            }
            // TENANT-BYPASS: Pivot-Backfill aus Queue-/Admin-Kontexten ohne gebundene currentOrganization;
            // organization_id direkt vom Parent-Event ableiten (übernimmt dessen Mandantengrenze).
            $event = Event::query()->withoutGlobalScopes()->find($pivot->event_id);
            if ($event instanceof Event && ! empty($event->organization_id)) {
                $pivot->organization_id = $event->organization_id;
            }
        });
    }

    public function markAttended(?Carbon $at = null): void {
        $this->forceFill([
            'status' => ParticipantStatus::Attended,
            'attended_at' => $at ?? now(),
        ])->save();
    }

    public function markNoShow(): void {
        $this->forceFill([
            'status' => ParticipantStatus::NoShow,
        ])->save();
    }

    public function accept(): void {
        $this->forceFill([
            'status' => ParticipantStatus::Accepted,
            'responded_at' => now(),
        ])->save();
    }

    public function decline(): void {
        $this->forceFill([
            'status' => ParticipantStatus::Declined,
            'responded_at' => now(),
        ])->save();
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    public function hasValidCertificate(?Carbon $on = null): bool {
        if ($this->certificate_issued_at === null) {
            return false;
        }
        if ($this->certificate_expires_at === null) {
            return true;
        }

        return ($on ?? Tz::today())->toDateString() <= $this->certificate_expires_at->toDateString();
    }
}
