<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkDelegationNote.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Delegation;

use App\Models\Concerns\{Auditable, BelongsToOrganization};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, MorphTo};
use Illuminate\Support\Carbon;

/**
 * Übergabenotiz zu einem Vorgang auf dem Übergabezettel einer Vertretung
 * (Feature 202, MVP-2056). Eine Notiz je Vertretung und Vorgang; lesen darf,
 * wer den Zettel sieht und den Vorgang öffnen kann. Im Audit steht nur, dass
 * die Notiz geändert wurde, nicht ihr Text.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $work_delegation_id
 * @property string $subject_type
 * @property int $subject_id
 * @property string $note
 * @property int $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WorkDelegationNote extends Model {
    use Auditable;
    use BelongsToOrganization;

    public const int MAX_NOTE = 2000;

    protected $fillable = [
        'organization_id',
        'work_delegation_id',
        'subject_type',
        'subject_id',
        'note',
        'created_by',
        'updated_by',
    ];

    /** @return BelongsTo<WorkDelegation, $this> */
    public function delegation(): BelongsTo {
        return $this->belongsTo(WorkDelegation::class, 'work_delegation_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<int, string> */
    protected function auditRedact(): array {
        return ['note'];
    }
}
