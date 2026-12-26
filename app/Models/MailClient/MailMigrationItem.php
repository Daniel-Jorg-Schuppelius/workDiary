<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationItem.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\MailMigrationItemState;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\MailClient\MailMigrationItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, MorphTo};
use Illuminate\Support\Carbon;

/**
 * Eintrag eines Umstiegslaufs (Feature 209, MVP-2091): eine Mail, ein Kontakt,
 * ein Termin, eine Aufgabe oder Notiz. `payload` ist die Vorschau (verschlüsselt),
 * `file_path` die verschlüsselte Rohdatei; `record` das entstandene Objekt.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_migration_run_id
 * @property int $position
 * @property string|null $identity_key
 * @property MailMigrationItemState $state
 * @property bool $is_selected
 * @property array<string, mixed>|null $payload
 * @property string|null $file_path
 * @property string|null $error_code
 * @property string|null $record_type
 * @property int|null $record_id
 * @property Carbon|null $processed_at
 */
class MailMigrationItem extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<MailMigrationItemFactory> */
    use HasFactory;

    protected $table = 'mail_migration_items';

    protected $hidden = ['payload', 'file_path'];

    protected $fillable = [
        'organization_id',
        'mail_migration_run_id',
        'position',
        'identity_key',
        'state',
        'is_selected',
        'payload',
        'file_path',
        'error_code',
        'record_type',
        'record_id',
        'processed_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'position' => 'integer',
        'state' => MailMigrationItemState::class,
        'is_selected' => 'boolean',
        'payload' => 'encrypted:array',
        'processed_at' => 'datetime',
    ];

    /** @return BelongsTo<MailMigrationRun, $this> */
    public function run(): BelongsTo {
        return $this->belongsTo(MailMigrationRun::class, 'mail_migration_run_id');
    }

    /** @return MorphTo<Model, $this> */
    public function record(): MorphTo {
        return $this->morphTo();
    }

    public function detail(string $key): mixed {
        return $this->payload[$key] ?? null;
    }
}
