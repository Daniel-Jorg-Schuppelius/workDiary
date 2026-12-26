<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraft.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\{MailDraftMode, MailPriority, MailRight};
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;

/**
 * Lokaler Entwurf (Feature 209). Er gehört dem Verfasser, auch im
 * gemeinsamen Postfach, und bleibt nur sichtbar, solange der Verfasser das
 * Postfach noch lesen darf. `version` erkennt Änderungen aus zwei Tabs.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_account_id
 * @property int $author_user_id
 * @property MailDraftMode $mode
 * @property int|null $source_message_id
 * @property string|null $in_reply_to
 * @property list<string>|null $reference_ids
 * @property list<array{address: string, name: string|null}>|null $to_addresses
 * @property list<array{address: string, name: string|null}>|null $cc_addresses
 * @property list<array{address: string, name: string|null}>|null $bcc_addresses
 * @property string|null $subject
 * @property string|null $body_text Text der Person; bei formatiertem Text aus `body_html` abgeleitet
 * @property string|null $body_html bereinigter formatierter Text (MVP-2090)
 * @property MailPriority $priority
 * @property bool $is_read_receipt_requested Lesebestätigung nur auf ausdrücklichen Wunsch
 * @property string|null $quoted_text Zitat bzw. weitergeleiteter Text, beim Anlegen festgehalten
 * @property int $version
 * @property Carbon|null $saved_at
 * @property string|null $handling_snapshot Bearbeitungsstand beim Öffnen der Antwort ({@see \App\Services\MailClient\Team\Dto\MailHandlingSnapshot}, MVP-2041)
 */
class MailDraft extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_drafts';

    protected $hidden = ['body_text', 'body_html', 'quoted_text'];

    protected $fillable = [
        'organization_id',
        'mail_account_id',
        'author_user_id',
        'mode',
        'source_message_id',
        'in_reply_to',
        'reference_ids',
        'to_addresses',
        'cc_addresses',
        'bcc_addresses',
        'subject',
        'body_text',
        'body_html',
        'priority',
        'is_read_receipt_requested',
        'quoted_text',
        'version',
        'saved_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'mode' => MailDraftMode::class,
        'reference_ids' => 'array',
        'to_addresses' => 'array',
        'cc_addresses' => 'array',
        'bcc_addresses' => 'array',
        'body_text' => 'encrypted',
        'body_html' => 'encrypted',
        'priority' => MailPriority::class,
        'is_read_receipt_requested' => 'boolean',
        'quoted_text' => 'encrypted',
        'version' => 'integer',
        'saved_at' => 'datetime',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'priority' => 'normal',
        'is_read_receipt_requested' => false,
    ];

    /**
     * Nur eigene Entwürfe, und nur mit aktuellem Recht am Postfach.
     *
     * @param  Builder<MailDraft>  $query
     * @return Builder<MailDraft>
     */
    public function scopeAccessibleTo(Builder $query, User $user, MailRight $right): Builder {
        return $query
            ->where($this->qualifyColumn('author_user_id'), (int) $user->id)
            ->whereIn($this->qualifyColumn('mail_account_id'), MailAccount::contentAccountIds($user, $right));
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /** @return BelongsTo<MailMessage, $this> */
    public function sourceMessage(): BelongsTo {
        return $this->belongsTo(MailMessage::class, 'source_message_id');
    }

    /** @return HasMany<MailDraftAttachment, $this> */
    public function attachments(): HasMany {
        return $this->hasMany(MailDraftAttachment::class);
    }
}
