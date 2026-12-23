<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationRun.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\{MailMigrationDirection, MailMigrationItemState, MailMigrationKind, MailMigrationStatus};
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Database\Factories\MailClient\MailMigrationRunFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;

/**
 * Umstiegslauf einer Person (Feature 209, MVP-2091): Import in workDiary bzw.
 * zum Anbieter oder Export von Mails. Sichtbar nur für die Person selbst —
 * auch Org-Admins nicht, wie fremde Postfächer. Bewusst ohne Audit: Vorschau
 * und Dateien sind Inhalt; was entsteht, protokollieren die Zielobjekte.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $owner_user_id
 * @property MailMigrationKind $kind
 * @property MailMigrationDirection $direction
 * @property MailMigrationStatus $status
 * @property string|null $source_format
 * @property int|null $mail_account_id
 * @property int|null $mail_folder_id
 * @property array<string, mixed>|null $options
 * @property string|null $error_code
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MailMigrationRun extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<MailMigrationRunFactory> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_migration_runs';

    protected $fillable = [
        'organization_id',
        'owner_user_id',
        'kind',
        'direction',
        'status',
        'source_format',
        'mail_account_id',
        'mail_folder_id',
        'options',
        'error_code',
        'started_at',
        'finished_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => MailMigrationKind::class,
        'direction' => MailMigrationDirection::class,
        'status' => MailMigrationStatus::class,
        'options' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /**
     * Eigene Läufe; ohne Organisationsfilter für Läufe im Hintergrund.
     *
     * @param  Builder<MailMigrationRun>  $query
     * @return Builder<MailMigrationRun>
     */
    public function scopeOwnedBy(Builder $query, User $user): Builder {
        return $query->where($this->qualifyColumn('owner_user_id'), (int) $user->getKey())
            ->where($this->qualifyColumn('organization_id'), (int) $user->organization_id);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** @return BelongsTo<MailFolder, $this> */
    public function folder(): BelongsTo {
        return $this->belongsTo(MailFolder::class, 'mail_folder_id');
    }

    /** @return HasMany<MailMigrationItem, $this> */
    public function items(): HasMany {
        return $this->hasMany(MailMigrationItem::class, 'mail_migration_run_id');
    }

    public function option(string $key, mixed $default = null): mixed {
        return $this->options[$key] ?? $default;
    }

    /** @return array<string, int> Stand → Anzahl, über alle Einträge */
    public function counts(): array {
        $counts = array_fill_keys(MailMigrationItemState::values(), 0);
        $rows = MailMigrationItem::query()->withoutGlobalScopes()
            ->where('mail_migration_run_id', $this->getKey())
            ->selectRaw('state, COUNT(*) as aggregate')
            ->groupBy('state')
            ->pluck('aggregate', 'state');
        foreach ($rows as $state => $count) {
            $counts[(string) $state] = (int) $count;
        }

        return $counts;
    }
}
