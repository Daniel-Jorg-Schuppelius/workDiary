<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarShare.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Calendar;

use App\Enums\Calendar\CalendarShareLevel;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Database\Factories\Calendar\CalendarShareFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Freigabe des eigenen Kalenders an eine Person (Feature 209, MVP-2084). Nur
 * die Eigentümerin vergibt und entzieht sie; Rollen und Admin-Rechte ersetzen
 * sie nicht. Der Entzug wirkt sofort, weil jede Abfrage die Tabelle liest.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $owner_user_id
 * @property int $grantee_user_id
 * @property CalendarShareLevel $level
 * @property \Illuminate\Support\Carbon|null $valid_until Ende einer befristeten Vertretung (UTC)
 * @property int|null $created_by
 * @property int|null $updated_by
 */
class CalendarShare extends Model {
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<CalendarShareFactory> */
    use HasFactory;

    use HasSqid;

    protected $table = 'calendar_shares';

    protected $fillable = [
        'organization_id',
        'owner_user_id',
        'grantee_user_id',
        'level',
        'valid_until',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'level' => CalendarShareLevel::class,
        'valid_until' => 'datetime',
    ];

    protected static function booted(): void {
        static::saving(static function (self $share): void {
            if ((int) $share->owner_user_id === (int) $share->grantee_user_id) {
                throw new InvalidArgumentException('Ein Kalender wird nicht an die eigene Person freigegeben.');
            }
            $organizations = User::query()->withoutGlobalScopes()
                ->whereKey([$share->owner_user_id, $share->grantee_user_id])
                ->pluck('organization_id', 'id');
            $ownerOrganization = (int) ($organizations[$share->owner_user_id] ?? 0);
            if ($ownerOrganization === 0 || (int) ($organizations[$share->grantee_user_id] ?? 0) !== $ownerOrganization) {
                throw new InvalidArgumentException('Freigaben gelten nur innerhalb einer Organisation.');
            }
            $share->organization_id = $ownerOrganization;
        });
    }

    /**
     * Befristete Vertretung (MVP-2089) endet beim Zugriff, nicht erst beim Aufräumen.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inForce(Builder $query): void {
        $query->where(static function (Builder $until): void {
            $until->whereNull('calendar_shares.valid_until')
                ->orWhere('calendar_shares.valid_until', '>=', now()->utc()->format('Y-m-d H:i:s'));
        });
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function grantee(): BelongsTo {
        return $this->belongsTo(User::class, 'grantee_user_id');
    }
}
