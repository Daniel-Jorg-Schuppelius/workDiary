<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerCircular.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Communication;

use App\Enums\Communication\CustomerCircularStatus;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasAttachments, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;

/**
 * Rundschreiben an einen gefilterten Kundenkreis (Feature 119, MVP-608).
 *
 * @property CustomerCircularStatus $status
 * @property Carbon|null $sent_at
 * @property Carbon|null $approved_at
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property array<string, mixed>|null $filters
 * @property int|null $circular_list_id
 * @property string|null $body_html bereinigtes HTML (MVP-2068); ohne HTML gilt `body`
 * @property-read CircularList|null $circularList
 */
class CustomerCircular extends Model {
    use Auditable;
    use BelongsToOrganization;
    use HasAttachments;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'subject',
        'body',
        'is_mandatory',
        'portal_notice',
        // Vorlage (MVP-1285): wird nie versendet, nur kopiert.
        'is_template',
        'filters',
        // Phase 206: Verteiler und formatierter Text (MVP-2068); `body` bleibt der Textteil.
        'circular_list_id',
        'body_html',
        'status',
        'sent_at',
        'created_by',
        'approved_by',
        'approved_at',
        'sent_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'is_mandatory' => 'boolean',
        'portal_notice' => 'boolean',
        'is_template' => 'boolean',
        'filters' => 'array',
        'sent_at' => 'datetime',
        'approved_at' => 'datetime',
        'status' => CustomerCircularStatus::class,
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'is_mandatory' => false, 'portal_notice' => false];

    /** @return HasMany<CustomerCircularRecipient, $this> */
    public function recipients(): HasMany {
        return $this->hasMany(CustomerCircularRecipient::class);
    }

    /** @return BelongsTo<CircularList, $this> Herkunft des Empfängerkreises; maßgeblich sind die Filter des Rundschreibens */
    public function circularList(): BelongsTo {
        return $this->belongsTo(CircularList::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool {
        return $this->status === CustomerCircularStatus::Draft;
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isApproved(): bool {
        return $this->approved_at !== null;
    }
}
