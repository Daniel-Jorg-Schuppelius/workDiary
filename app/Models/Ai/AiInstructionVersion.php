<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionVersion.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Ai;

use App\Enums\Ai\AiInstructionStatus;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Database\Factories\Ai\AiInstructionVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fassung einer Anweisung (Feature 025, MVP-2076): Text, Nummer, Stand und
 * wer sie verfasst, bearbeitet, freigegeben oder zurückgezogen hat. Freigeben
 * darf nur, wer sie weder verfasst noch bearbeitet hat (Vier-Augen-Prinzip).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $ai_instruction_id
 * @property int $version_no
 * @property string $body
 * @property AiInstructionStatus $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property int|null $withdrawn_by
 * @property Carbon|null $withdrawn_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiInstructionVersion extends Model {
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<AiInstructionVersionFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'ai_instruction_id',
        'version_no',
        'body',
        'status',
        'created_by',
        'updated_by',
        'approved_by',
        'approved_at',
        'withdrawn_by',
        'withdrawn_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => AiInstructionStatus::class,
        'version_no' => 'integer',
        'approved_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    /** @return BelongsTo<AiInstruction, $this> */
    public function instruction(): BelongsTo {
        return $this->belongsTo(AiInstruction::class, 'ai_instruction_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function withdrawer(): BelongsTo {
        return $this->belongsTo(User::class, 'withdrawn_by');
    }

    /**
     * Wer die Fassung geschrieben oder je geändert hat, gibt sie nicht frei.
     * `updated_by` hält nur die letzte Änderung; frühere stehen im Audit.
     */
    public function isWrittenBy(User $user): bool {
        if (in_array((int) $user->id, [(int) $this->created_by, (int) $this->updated_by], true)) {
            return true;
        }

        return $this->auditLogs()->where('user_id', $user->id)->whereIn('event', ['created', 'updated'])->exists();
    }

    /** „Zweck · Fassung n“ für Ergebnis und Protokoll. */
    public function label(): string {
        return (string) __('ai_instructions.version_label', [
            'purpose' => (string) $this->instruction?->purpose,
            'version' => $this->version_no,
        ]);
    }

    /** @param array<string, mixed> $changes */
    protected function resolveAuditEvent(string $event, array $changes): string {
        if ($event !== 'updated' || ! array_key_exists('status', $changes)) {
            return $event;
        }

        return match ($this->status) {
            AiInstructionStatus::Approved => 'ai.instruction_approved',
            AiInstructionStatus::Superseded => 'ai.instruction_superseded',
            AiInstructionStatus::Withdrawn => 'ai.instruction_withdrawn',
            AiInstructionStatus::Draft => $event,
        };
    }
}
