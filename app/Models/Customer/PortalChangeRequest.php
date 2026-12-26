<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Customer;

use App\Enums\Customer\{PortalChangeKind, PortalChangeRequestStatus};
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Database\Factories\Customer\PortalChangeRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Änderungsmeldung eines Kunden aus dem Portal (Feature 218, MVP-2071).
 * Vorher und Nachher sind at-rest verschlüsselt (sie tragen bei der
 * Bankverbindung die IBAN) und erscheinen im Audit nie als Wert. In den
 * Stamm gelangt die Meldung nur über {@see \App\Services\Customer\PortalChanges\PortalChangeReview}.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $customer_id
 * @property int|null $portal_user_id
 * @property PortalChangeKind $kind
 * @property PortalChangeRequestStatus $status
 * @property array<string, mixed> $previous_values
 * @property array<string, mixed> $proposed_values
 * @property string|null $iban_last4
 * @property string|null $note
 * @property int|null $confirmed_user_id
 * @property Carbon|null $confirmed_at
 * @property int|null $phone_verified_user_id
 * @property Carbon|null $phone_verified_at
 * @property int|null $decided_user_id
 * @property string|null $decision_reason
 * @property bool $is_drift_acknowledged
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PortalChangeRequest extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<PortalChangeRequestFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'customer_id',
        'portal_user_id',
        'kind',
        'status',
        'previous_values',
        'proposed_values',
        'iban_last4',
        'note',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'submitted', 'is_drift_acknowledged' => false];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => PortalChangeKind::class,
        'status' => PortalChangeRequestStatus::class,
        'previous_values' => 'encrypted:array',
        'proposed_values' => 'encrypted:array',
        'confirmed_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'is_drift_acknowledged' => 'boolean',
        'closed_at' => 'datetime',
    ];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function portalUser(): BelongsTo {
        return $this->belongsTo(User::class, 'portal_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo {
        return $this->belongsTo(User::class, 'confirmed_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo {
        return $this->belongsTo(User::class, 'decided_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function phoneVerifier(): BelongsTo {
        return $this->belongsTo(User::class, 'phone_verified_user_id');
    }
}
