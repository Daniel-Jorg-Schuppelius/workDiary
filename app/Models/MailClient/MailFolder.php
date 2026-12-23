<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFolder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\{MailFolderRole, MailRight};
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;

/**
 * Ordner im Cache (Feature 209). Eindeutig je Konto über die Kennung des
 * Anbieters. `sync_state` hält den Checkpoint des Adapters und die
 * Abgleichsrunde ({@see \App\Services\MailClient\MailSyncService}).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_account_id
 * @property int|null $parent_id
 * @property string $remote_id
 * @property string $name
 * @property string $path
 * @property MailFolderRole $role
 * @property int|null $uid_validity
 * @property array<string, mixed>|null $sync_state
 * @property Carbon|null $last_synced_at
 * @property bool $is_selectable
 */
class MailFolder extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_folders';

    /** Der Checkpoint ist Betriebszustand des Adapters. */
    protected $hidden = ['sync_state'];

    protected $fillable = [
        'organization_id',
        'mail_account_id',
        'parent_id',
        'remote_id',
        'name',
        'path',
        'role',
        'uid_validity',
        'sync_state',
        'last_synced_at',
        'is_selectable',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'role' => MailFolderRole::class,
        'uid_validity' => 'integer',
        'sync_state' => 'array',
        'last_synced_at' => 'datetime',
        'is_selectable' => 'boolean',
    ];

    /**
     * @param  Builder<MailFolder>  $query
     * @return Builder<MailFolder>
     */
    public function scopeAccessibleTo(Builder $query, User $user, MailRight $right): Builder {
        return $query->whereIn($this->qualifyColumn('mail_account_id'), MailAccount::contentAccountIds($user, $right));
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** @return BelongsTo<MailFolder, $this> */
    public function parent(): BelongsTo {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<MailFolder, $this> */
    public function children(): HasMany {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<MailMessage, $this> */
    public function messages(): HasMany {
        return $this->hasMany(MailMessage::class);
    }
}
