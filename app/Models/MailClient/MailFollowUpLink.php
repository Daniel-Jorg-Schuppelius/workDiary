<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFollowUpLink.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\Task\TaskStatus;
use App\Models\Communication\CommunicationNote;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Platform\User;
use App\Models\Project\Task;
use Database\Factories\MailClient\MailFollowUpLinkFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, MorphTo};

/**
 * Nachverfolgung einer Nachricht (Feature 209, MVP-2087): Aufgabe, Notiz oder
 * Termin, bewusst aus der Mail angelegt oder verknüpft. Hängt an Konto und
 * stabilem Schlüssel; der stabile Schlüssel ist nur je Konto eindeutig. Wer das
 * Objekt sieht, sieht damit nicht die Mail — gelesen wird nur von der Mail aus.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_account_id
 * @property string $stable_key
 * @property string $linkable_type
 * @property int $linkable_id
 * @property int|null $created_by
 */
class MailFollowUpLink extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<MailFollowUpLinkFactory> */
    use HasFactory;

    protected $table = 'mail_followup_links';

    protected $fillable = [
        'organization_id',
        'mail_account_id',
        'stable_key',
        'linkable_type',
        'linkable_id',
        'created_by',
    ];

    /** @return MorphTo<Model, $this> */
    public function linkable(): MorphTo {
        return $this->morphTo();
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Noch offene Nachverfolgung: Aufgabe nicht erledigt oder archiviert, Notiz mit
     * offener Wiedervorlage. Ohne Organisationsfilter, damit Läufe über alle
     * Mandanten (Zurückschneiden des Zwischenspeichers) sie finden.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder {
        return $query->where(static fn (Builder $q) => $q
            ->whereHasMorph('linkable', [Task::class], static fn (Builder $task) => $task->withoutGlobalScopes()
                ->where('status', '!=', TaskStatus::Done->value)
                ->whereNull('archived_at'))
            ->orWhereHasMorph('linkable', [CommunicationNote::class], static fn (Builder $note) => $note->withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->whereNotNull('next_action')
                ->whereNull('next_action_completed_at')));
    }
}
