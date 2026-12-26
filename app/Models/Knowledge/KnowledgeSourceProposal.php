<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSourceProposal.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceProposalStatus;
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Änderungsvorschlag des Wissens-Radars (Feature 191, MVP-2078): entsteht
 * erst bei offenen Treffern von drei verschiedenen Herausgebern zu einer
 * Seite, auf Wunsch mit KI formuliert. Er ändert die Seite nie selbst —
 * Übernehmen legt eine neue Fassung als Entwurf an (`accepted_version`).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $knowledge_page_id
 * @property int $base_version
 * @property string $body
 * @property bool $is_ai_generated
 * @property list<int> $hit_ids
 * @property KnowledgeSourceProposalStatus $status
 * @property int|null $accepted_version
 * @property int|null $created_by
 * @property int|null $decided_user_id
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 * @property-read KnowledgePage|null $page
 * @property-read User|null $creator
 */
class KnowledgeSourceProposal extends Model {
    use BelongsToOrganization;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'knowledge_page_id',
        'base_version',
        'body',
        'is_ai_generated',
        'hit_ids',
        'status',
        'accepted_version',
        'created_by',
        'decided_user_id',
        'decided_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'base_version' => 'integer',
        'is_ai_generated' => 'boolean',
        'hit_ids' => 'array',
        'status' => KnowledgeSourceProposalStatus::class,
        'accepted_version' => 'integer',
        'decided_at' => 'datetime',
    ];

    /** @return BelongsTo<KnowledgePage, $this> */
    public function page(): BelongsTo {
        return $this->belongsTo(KnowledgePage::class, 'knowledge_page_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return list<int> */
    public function hitIds(): array {
        return array_map('intval', $this->hit_ids);
    }
}
