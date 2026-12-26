<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageHandling.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\{MailHandlingStatus, MailRight};
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bearbeitung einer Nachricht im Team (Feature 209): Zuständigkeit, Stand,
 * letzte Antwort. Hängt am stabilen Schlüssel, damit Verschieben oder ein
 * Neuabgleich des Caches sie nicht verliert.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_account_id
 * @property string $stable_key
 * @property int|null $assigned_user_id
 * @property int|null $assigner_user_id
 * @property Carbon|null $assigned_at
 * @property MailHandlingStatus $handling_status
 * @property int|null $handled_by
 * @property Carbon|null $handled_at
 * @property Carbon|null $last_reply_at
 * @property int|null $last_reply_user_id
 */
class MailMessageHandling extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_message_handlings';

    protected $fillable = [
        'organization_id',
        'mail_account_id',
        'stable_key',
        'assigned_user_id',
        'assigner_user_id',
        'assigned_at',
        'handling_status',
        'handled_by',
        'handled_at',
        'last_reply_at',
        'last_reply_user_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'handling_status' => MailHandlingStatus::class,
        'assigned_at' => 'datetime',
        'handled_at' => 'datetime',
        'last_reply_at' => 'datetime',
    ];

    /**
     * @param  Builder<MailMessageHandling>  $query
     * @return Builder<MailMessageHandling>
     */
    public function scopeAccessibleTo(Builder $query, User $user, MailRight $right): Builder {
        return $query->whereIn($this->qualifyColumn('mail_account_id'), MailAccount::contentAccountIds($user, $right));
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assigner(): BelongsTo {
        return $this->belongsTo(User::class, 'assigner_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** @return BelongsTo<User, $this> */
    public function lastReplier(): BelongsTo {
        return $this->belongsTo(User::class, 'last_reply_user_id');
    }
}
