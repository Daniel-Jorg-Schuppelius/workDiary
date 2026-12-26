<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatch.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\{MailDispatchResolution, MailDispatchStatus, MailRight, MailSentCopyStatus};
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dauerhafter Versandauftrag (Feature 209). Die Zustellung läuft höchstens
 * einmal (`idempotency_key`); nur die Ablage der Gesendet-Kopie darf
 * wiederholt werden. Die Nutzlast ist der Mailinhalt und liegt verschlüsselt.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_account_id
 * @property int|null $mail_draft_id
 * @property int $user_id
 * @property string $idempotency_key
 * @property MailDispatchStatus $status
 * @property MailSentCopyStatus $sent_copy_status
 * @property string|null $internet_message_id
 * @property string|null $provider_message_id
 * @property array<string, mixed>|null $payload
 * @property int $attempts
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $cancelled_at
 * @property string|null $error_code
 * @property string|null $error_note
 * @property string|null $sent_mime_path verschlüsselte Mail bis zur Ablage der Gesendet-Kopie (MVP-2041)
 * @property int $sent_copy_attempts
 * @property string|null $sent_copy_error
 * @property MailDispatchResolution|null $resolution
 * @property Carbon|null $resolved_at
 */
class MailDispatch extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_dispatches';

    protected $hidden = ['payload'];

    protected $fillable = [
        'organization_id',
        'mail_account_id',
        'mail_draft_id',
        'user_id',
        'idempotency_key',
        'status',
        'sent_copy_status',
        'internet_message_id',
        'provider_message_id',
        'payload',
        'attempts',
        'scheduled_at',
        'accepted_at',
        'cancelled_at',
        'error_code',
        'error_note',
        'sent_mime_path',
        'sent_copy_attempts',
        'sent_copy_error',
        'resolution',
        'resolved_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => MailDispatchStatus::class,
        'sent_copy_status' => MailSentCopyStatus::class,
        'payload' => 'encrypted:array',
        'attempts' => 'integer',
        'scheduled_at' => 'datetime',
        'accepted_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'sent_copy_attempts' => 'integer',
        'resolution' => MailDispatchResolution::class,
        'resolved_at' => 'datetime',
    ];

    /**
     * Eigene Aufträge, solange das Recht am Postfach besteht.
     *
     * @param  Builder<MailDispatch>  $query
     * @return Builder<MailDispatch>
     */
    public function scopeAccessibleTo(Builder $query, User $user, MailRight $right): Builder {
        return $query
            ->where($this->qualifyColumn('user_id'), (int) $user->id)
            ->whereIn($this->qualifyColumn('mail_account_id'), MailAccount::contentAccountIds($user, $right));
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** @return BelongsTo<MailDraft, $this> */
    public function draft(): BelongsTo {
        return $this->belongsTo(MailDraft::class, 'mail_draft_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }
}
