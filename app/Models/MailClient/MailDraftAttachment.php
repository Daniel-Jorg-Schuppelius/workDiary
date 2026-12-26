<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftAttachment.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\MailRight;
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Datei an einem Entwurf: ein Upload, privat auf der Platte `local` abgelegt,
 * oder ein Anhang der Ausgangsnachricht (Weiterleiten), der beim Anbieter
 * bleibt und erst beim Versand geladen wird — dann ohne `storage_path`.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_draft_id
 * @property string $filename
 * @property string|null $mime
 * @property int|null $size_bytes
 * @property string|null $storage_path
 * @property int|null $source_attachment_id
 */
class MailDraftAttachment extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_draft_attachments';

    protected $hidden = ['storage_path'];

    protected $fillable = [
        'organization_id',
        'mail_draft_id',
        'filename',
        'mime',
        'size_bytes',
        'storage_path',
        'source_attachment_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'size_bytes' => 'integer',
    ];

    /**
     * @param  Builder<MailDraftAttachment>  $query
     * @return Builder<MailDraftAttachment>
     */
    public function scopeAccessibleTo(Builder $query, User $user, MailRight $right): Builder {
        return $query->whereIn(
            $this->qualifyColumn('mail_draft_id'),
            MailDraft::query()->withoutGlobalScopes()->accessibleTo($user, $right)->select('mail_drafts.id'),
        );
    }

    /** @return BelongsTo<MailDraft, $this> */
    public function draft(): BelongsTo {
        return $this->belongsTo(MailDraft::class, 'mail_draft_id');
    }

    /** @return BelongsTo<MailAttachment, $this> */
    public function sourceAttachment(): BelongsTo {
        return $this->belongsTo(MailAttachment::class, 'source_attachment_id');
    }
}
