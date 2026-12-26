<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AttachmentFileText.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Attachments;

use App\Enums\Attachments\AttachmentTextFailure;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\Attachments\AttachmentFileTextFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Gelesener Dateitext eines Anhangs aus einer abgelegten Mail (MVP-2081):
 * die Datei an einer E-Mail-Notiz bzw. die Anhänge einer abgelegten
 * Mail-Datei (Feature 204). Abgeleitetes Material, fällt mit dem Anhang weg.
 *
 * Zustand: `extracted_at` leer und kein Grund = wird gelesen,
 * `failure_reason` gesetzt = kein eigener Text, sonst gelesen.
 *
 * @property int $id
 * @property int|null $organization_id
 * @property int $attachment_id
 * @property string|null $text
 * @property Carbon|null $extracted_at
 * @property AttachmentTextFailure|null $failure_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AttachmentFileText extends Model {
    use BelongsToOrganization;

    /** @use HasFactory<AttachmentFileTextFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'attachment_id',
        'text',
        'extracted_at',
        'failure_reason',
    ];

    protected $casts = [
        'extracted_at' => 'datetime',
        'failure_reason' => AttachmentTextFailure::class,
    ];

    /** @return BelongsTo<Attachment, $this> */
    public function attachment(): BelongsTo {
        return $this->belongsTo(Attachment::class);
    }

    public function isPending(): bool {
        return $this->extracted_at === null && $this->failure_reason === null;
    }
}
