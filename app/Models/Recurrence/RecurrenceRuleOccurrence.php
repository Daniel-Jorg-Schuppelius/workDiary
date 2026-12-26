<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecurrenceRuleOccurrence.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Recurrence;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Project\RecurrenceRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Schlüssel Regel × Kunde × Periode einer Routine mit Kundenauswahl
 * (Feature 210, MVP-2048). Die Zeile entsteht vor dem Auftrag; ein
 * gelöschter Auftrag kommt deshalb nicht wieder.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $recurrence_rule_id
 * @property int|null $customer_id
 * @property string $period_key Periode bei Monats- und Jahresregeln, sonst der Tag
 * @property Carbon $occurs_on
 * @property int|null $diary_entry_id
 * @property Carbon|null $created_at
 */
class RecurrenceRuleOccurrence extends Model {
    use BelongsToOrganization;

    public const ?string UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'recurrence_rule_id',
        'customer_id',
        'period_key',
        'occurs_on',
        'diary_entry_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'occurs_on' => 'date',
    ];

    /** @return BelongsTo<RecurrenceRule, $this> */
    public function rule(): BelongsTo {
        return $this->belongsTo(RecurrenceRule::class, 'recurrence_rule_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<DiaryEntry, $this> */
    public function diaryEntry(): BelongsTo {
        return $this->belongsTo(DiaryEntry::class);
    }
}
