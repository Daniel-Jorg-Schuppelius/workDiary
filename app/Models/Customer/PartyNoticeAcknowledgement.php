<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNoticeAcknowledgement.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Customer;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * „Verstanden“ einer Person zu einem Stopp-Hinweis (Feature 213, MVP-2054):
 * je Tag eine Zeile, mit der Fassung des Hinweises, die sie gesehen hat.
 * Wird nur angelegt, nie geändert.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $party_notice_id
 * @property int $user_id
 * @property int $notice_version
 * @property Carbon $acknowledged_at
 */
class PartyNoticeAcknowledgement extends Model {
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'party_notice_id',
        'user_id',
        'notice_version',
        'acknowledged_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'notice_version' => 'integer',
        'acknowledged_at' => 'datetime',
    ];

    /** @return BelongsTo<PartyNotice, $this> */
    public function notice(): BelongsTo {
        return $this->belongsTo(PartyNotice::class, 'party_notice_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }
}
