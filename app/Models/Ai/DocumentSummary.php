<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentSummary.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Ai;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Document\{Document, DocumentVersion};
use App\Models\Platform\User;
use Database\Factories\Ai\DocumentSummaryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * KI-Kurzfassung eines DMS-Dokuments (Feature 025, MVP-2076), gebunden an
 * die Dokumentversion und die Anweisungsfassung, mit der sie entstand. Eine
 * neue Version oder Fassung macht sie veraltet; sie bleibt mit Hinweis
 * sichtbar, bis jemand sie neu erzeugt. Wer das Dokument sieht, sieht sie.
 * Kein Auditable: die Erzeugung steht als `ai.invoked` im Protokoll.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $document_id
 * @property int $document_version_id
 * @property int|null $ai_instruction_version_id
 * @property string $summary
 * @property string|null $provider
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DocumentSummary extends Model {
    use BelongsToOrganization;

    /** @use HasFactory<DocumentSummaryFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'document_id',
        'document_version_id',
        'ai_instruction_version_id',
        'summary',
        'provider',
        'created_by',
    ];

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<DocumentVersion, $this> */
    public function documentVersion(): BelongsTo {
        return $this->belongsTo(DocumentVersion::class);
    }

    /** @return BelongsTo<AiInstructionVersion, $this> */
    public function instructionVersion(): BelongsTo {
        return $this->belongsTo(AiInstructionVersion::class, 'ai_instruction_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }
}
