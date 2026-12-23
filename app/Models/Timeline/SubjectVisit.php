<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SubjectVisit.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Timeline;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, MorphTo};
use Illuminate\Support\Carbon;

/**
 * Letzter Besuch einer Person an Kunde, Lieferant oder Auftrag (Feature 213,
 * MVP-2055). `visited_at` ist das jüngste Öffnen, `previous_visited_at` das
 * letzte Öffnen vor dem heutigen Ortstag — der Bezugspunkt für „Neu seit“,
 * der über den Tag stehen bleibt.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property string $subject_type
 * @property int $subject_id
 * @property Carbon $visited_at
 * @property Carbon|null $previous_visited_at
 */
class SubjectVisit extends Model {
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'user_id',
        'subject_type',
        'subject_id',
        'visited_at',
        'previous_visited_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'visited_at' => 'datetime',
        'previous_visited_at' => 'datetime',
    ];

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }
}
