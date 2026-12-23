<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageBody.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Text einer Nachricht, erst beim Öffnen geladen und verschlüsselt abgelegt.
 * Zugriff nur über die Nachricht ({@see MailMessage::scopeAccessibleTo()}).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_message_id
 * @property string|null $body_text
 * @property string|null $body_html
 * @property int $size_bytes Klartextgröße von Text und HTML, für die Grenze des Zwischenspeichers je Konto
 * @property bool $is_text_truncated
 * @property bool $is_html_omitted HTML war zu groß für die Darstellung und wurde nicht abgelegt
 * @property Carbon|null $fetched_at
 */
class MailMessageBody extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_message_bodies';

    protected $hidden = ['body_text', 'body_html'];

    protected $fillable = [
        'organization_id',
        'mail_message_id',
        'body_text',
        'body_html',
        'size_bytes',
        'is_text_truncated',
        'is_html_omitted',
        'fetched_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'body_text' => 'encrypted',
        'body_html' => 'encrypted',
        'size_bytes' => 'integer',
        'is_text_truncated' => 'boolean',
        'is_html_omitted' => 'boolean',
        'fetched_at' => 'datetime',
    ];

    /** @return BelongsTo<MailMessage, $this> */
    public function message(): BelongsTo {
        return $this->belongsTo(MailMessage::class, 'mail_message_id');
    }
}
