<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachment.php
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
 * Anhang einer Nachricht; nur die Angaben, der Inhalt kommt auf Abruf mit
 * Größengrenze vom Anbieter.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_message_id
 * @property string|null $remote_id
 * @property string $filename
 * @property string|null $mime
 * @property int|null $size_bytes
 * @property string|null $content_id
 * @property bool $is_inline
 */
class MailAttachment extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_attachments';

    protected $fillable = [
        'organization_id',
        'mail_message_id',
        'remote_id',
        'filename',
        'mime',
        'size_bytes',
        'content_id',
        'is_inline',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'size_bytes' => 'integer',
        'is_inline' => 'boolean',
    ];

    /**
     * @param  Builder<MailAttachment>  $query
     * @return Builder<MailAttachment>
     */
    public function scopeAccessibleTo(Builder $query, User $user, MailRight $right): Builder {
        return $query->whereIn(
            $this->qualifyColumn('mail_message_id'),
            MailMessage::query()->withoutGlobalScopes()->accessibleTo($user, $right)->select('mail_messages.id'),
        );
    }

    /** @return BelongsTo<MailMessage, $this> */
    public function message(): BelongsTo {
        return $this->belongsTo(MailMessage::class, 'mail_message_id');
    }
}
