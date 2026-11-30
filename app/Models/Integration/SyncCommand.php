<?php
/*
 * Created on   : Tue Jul 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SyncCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Integration;

use App\Enums\Sync\{SyncCommandStatus, SyncConflictResolution};
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Idempotenz-Register der Offline-Sync-Befehle (Feature 035, Phase 1).
 * Eine Zeile = ein verarbeiteter Outbox-Befehl; das Unique (user_id,
 * client_uuid) macht Wiederholungen nach Verbindungsabbruch erkennbar
 * ({@see \App\Services\Sync\SyncCommandService}).
 *
 * @property int $id
 * @property int|null $organization_id
 * @property int $user_id
 * @property string $client_uuid
 * @property string $type
 * @property array<string, mixed>|null $payload
 * @property SyncCommandStatus $result_status
 * @property string|null $result_ref
 * @property array<string, mixed>|null $result_errors
 * @property array{server: array<string, mixed>, current_version: string}|null $result_conflict
 * @property Carbon|null $captured_at
 * @property SyncConflictResolution|null $resolution
 * @property Carbon|null $resolved_at
 * @property string|null $resent_client_uuid
 */
class SyncCommand extends Model {
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'user_id',
        'client_uuid',
        'type',
        'payload',
        'result_status',
        'result_ref',
        'result_errors',
        'result_conflict',
        'captured_at',
        'resolution',
        'resolved_at',
        'resent_client_uuid',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'payload' => 'array',
        'result_status' => SyncCommandStatus::class,
        'result_errors' => 'array',
        'result_conflict' => 'array',
        'captured_at' => 'datetime',
        'resolution' => SyncConflictResolution::class,
        'resolved_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }
}
