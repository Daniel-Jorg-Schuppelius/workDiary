<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderDistributionTeam.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Diary;

use App\Models\Classification\EntryType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Platform\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Team, das Aufträge einer Eintragsart aus dem Stapel „Zu vergeben“ nehmen
 * darf (Feature 212, MVP-2052). Ohne Zeile für die Eintragsart darf jede
 * Person mit dem Recht.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $entry_type_id
 * @property int $team_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OrderDistributionTeam extends Model {
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'entry_type_id',
        'team_id',
    ];

    /** @return BelongsTo<EntryType, $this> */
    public function entryType(): BelongsTo {
        return $this->belongsTo(EntryType::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo {
        return $this->belongsTo(Team::class);
    }
}
