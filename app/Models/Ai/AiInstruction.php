<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstruction.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Ai;

use App\Enums\Ai\{AiInstructionCapability, AiInstructionStatus};
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Database\Factories\Ai\AiInstructionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, HasOne};
use Illuminate\Support\Carbon;

/**
 * Anweisung der Anweisungsbibliothek (Feature 025, MVP-2076): Zweck und
 * Fähigkeit; der Text steht in den Fassungen. In Gebrauch ist nur die eine
 * freigegebene Fassung, und je Fähigkeit nimmt der Aufruf die Standard-
 * Anweisung, wenn die Person keine andere freigegebene wählt.
 *
 * @property int $id
 * @property int $organization_id
 * @property AiInstructionCapability $capability
 * @property string $purpose
 * @property bool $is_default
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiInstruction extends Model {
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<AiInstructionFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'capability',
        'purpose',
        'is_default',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'capability' => AiInstructionCapability::class,
        'is_default' => 'boolean',
    ];

    /** @return HasMany<AiInstructionVersion, $this> */
    public function versions(): HasMany {
        return $this->hasMany(AiInstructionVersion::class)->orderByDesc('version_no');
    }

    /** @return HasOne<AiInstructionVersion, $this> */
    public function approvedVersion(): HasOne {
        return $this->hasOne(AiInstructionVersion::class)->where('status', AiInstructionStatus::Approved->value);
    }

    /** @return HasOne<AiInstructionVersion, $this> */
    public function draftVersion(): HasOne {
        return $this->hasOne(AiInstructionVersion::class)->where('status', AiInstructionStatus::Draft->value);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }
}
