<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkDigestDelivery.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\WorkQueue;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tageskurzfassung je Person und Ortstag (Feature 179, MVP-2057). Der
 * eindeutige Schlüssel (Person, Tag) verhindert den zweiten Versand am selben
 * Ortstag; `sent_at` bleibt leer, wenn der Arbeitsvorrat leer war.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property Carbon $digest_day
 * @property int $item_count
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WorkDigestDelivery extends Model {
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'user_id',
        'digest_day',
        'item_count',
        'sent_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'digest_day' => 'date',
        'item_count' => 'integer',
        'sent_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }
}
