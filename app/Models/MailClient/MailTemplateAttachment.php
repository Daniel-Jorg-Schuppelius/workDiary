<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTemplateAttachment.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Invoicing\Scopes\SharedTextBlockScope;
use App\Models\Invoicing\TextBlock;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Datei an einer Mailvorlage (MVP-2090), privat auf der Platte `local`
 * abgelegt. Beim Einfügen der Vorlage entsteht eine Kopie am Entwurf; die
 * Vorlage selbst wird nie versendet.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $text_block_id
 * @property string $filename
 * @property string|null $mime
 * @property int|null $size_bytes
 * @property string $storage_path
 * @property int|null $created_by
 */
class MailTemplateAttachment extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_template_attachments';

    protected $hidden = ['storage_path'];

    protected $fillable = [
        'organization_id',
        'text_block_id',
        'filename',
        'mime',
        'size_bytes',
        'storage_path',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'size_bytes' => 'integer',
    ];

    /** @return BelongsTo<TextBlock, $this> */
    public function template(): BelongsTo {
        return $this->belongsTo(TextBlock::class, 'text_block_id')->withoutGlobalScope(SharedTextBlockScope::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }
}
