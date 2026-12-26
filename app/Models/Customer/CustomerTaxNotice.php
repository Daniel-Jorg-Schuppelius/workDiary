<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerTaxNotice.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Customer;

use App\Casts\PeriodKeyCast;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Diary\DiaryEntry;
use App\Models\Document\Document;
use App\Models\Platform\User;
use App\Support\Period\PeriodKey;
use Database\Factories\Customer\CustomerTaxNoticeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasOne};
use Illuminate\Support\Carbon;

/**
 * Erfasster Bescheid eines Kunden (Feature 197, MVP-2070). Erfasst wird nur
 * von Hand, auch wenn die Mail-Ablage ihn vorschlägt. Die Einspruchsfrist
 * steht als Ereignisfrist im Register der Kundenfristen
 * ({@see CustomerDeadline::RULE_SET_TAX_NOTICE}); die Bekanntgabe ist hier
 * festgehalten, damit Frist und Rechenweg dieselbe Grundlage haben.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $customer_id
 * @property string $product_group_code
 * @property PeriodKey $period_key
 * @property Carbon $issued_on
 * @property Carbon $posted_on
 * @property Carbon $notified_on
 * @property string $holiday_region
 * @property bool $is_region_assumed
 * @property string|null $note
 * @property int|null $document_id
 * @property int|null $diary_entry_id
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CustomerTaxNotice extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<CustomerTaxNoticeFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'customer_id',
        'product_group_code',
        'period_key',
        'issued_on',
        'posted_on',
        'notified_on',
        'holiday_region',
        'is_region_assumed',
        'note',
        'document_id',
        'diary_entry_id',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'period_key' => PeriodKeyCast::class,
        'issued_on' => 'date',
        'posted_on' => 'date',
        'notified_on' => 'date',
        'is_region_assumed' => 'boolean',
    ];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasOne<CustomerDeadline, $this> */
    public function deadline(): HasOne {
        return $this->hasOne(CustomerDeadline::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<DiaryEntry, $this> */
    public function diaryEntry(): BelongsTo {
        return $this->belongsTo(DiaryEntry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }
}
