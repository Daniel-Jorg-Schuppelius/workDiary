<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNotice.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Customer;

use App\Enums\Customer\PartyNoticeLevel;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use App\Support\Query\DateRange;
use Carbon\CarbonInterface;
use Database\Factories\Customer\PartyNoticeFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, MorphTo};
use Illuminate\Support\Carbon;

/**
 * Hinweis an einem Kunden oder Lieferanten (Feature 213, MVP-2054): Stufe,
 * Text und optionales Ablaufdatum (einschließlich). Der Text ist at-rest
 * verschlüsselt und erscheint deshalb nie als Wert im Audit — Hinweise nennen
 * oft Personen und Umstände („erkrankt“). `version` zählt jede Änderung von
 * Stufe, Text oder Ablauf; eine Bestätigung gilt nur für ihre Fassung.
 * Nie im Kundenportal.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $party_type
 * @property int $party_id
 * @property PartyNoticeLevel $level
 * @property string $body
 * @property Carbon|null $valid_until
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PartyNotice extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<PartyNoticeFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'party_type',
        'party_id',
        'level',
        'body',
        'valid_until',
        'version',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'level' => PartyNoticeLevel::class,
        'body' => 'encrypted',
        'valid_until' => 'date',
        'version' => 'integer',
    ];

    /** @return MorphTo<Model, $this> */
    public function party(): MorphTo {
        return $this->morphTo();
    }

    /** @return HasMany<PartyNoticeAcknowledgement, $this> */
    public function acknowledgements(): HasMany {
        return $this->hasMany(PartyNoticeAcknowledgement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Noch gültig am Ortstag $today (Ablauf einschließlich).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActiveOn(Builder $query, CarbonInterface $today): Builder {
        return $query->where(static function (Builder $q) use ($today): void {
            $q->whereNull('valid_until')->orWhere('valid_until', '>=', DateRange::day($today));
        });
    }

    /**
     * Abgelaufen vor dem Ortstag $today.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeExpiredOn(Builder $query, CarbonInterface $today): Builder {
        return $query->whereNotNull('valid_until')->where('valid_until', '<', DateRange::day($today));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfParty(Builder $query, Model $party): Builder {
        return $query->where('party_type', $party->getMorphClass())->where('party_id', $party->getKey());
    }
}
