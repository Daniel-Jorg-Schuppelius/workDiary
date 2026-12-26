<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFiling.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Communication;

use App\Enums\Communication\{MailFilingReason, MailFilingStatus};
use App\Enums\Mail\{MailToneLevel, MailTrustLevel};
use App\Models\Concerns\{BelongsToOrganization, HasJournal, HasSqid};
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Automatisch abgelegte Mail (Feature 215, MVP-2061) — oder im Probelauf die
 * Ablage, die geschehen wäre. Nennt Kunde, Auftrag, die zuständige Person,
 * den Grund und die Urteile zu Echtheit und Ton; Notiz, Dokumente und
 * eingegangene Positionen braucht „Zurücknehmen“. Verlauf im Journal
 * `mail_filing_events`.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $integration_inbox_item_id
 * @property int|null $email_connection_id
 * @property int|null $customer_id
 * @property int|null $diary_entry_id
 * @property int|null $communication_note_id
 * @property int|null $recipient_user_id
 * @property MailFilingStatus $status
 * @property MailFilingReason $reason
 * @property int $score
 * @property MailTrustLevel|null $trust_level
 * @property MailToneLevel|null $tone_level
 * @property string|null $subject
 * @property list<int>|null $document_ids
 * @property list<int>|null $position_ids
 * @property string|null $remote_folder Phase 209 (MVP-2110): Ordner, in den die Ablage die Mail auf dem Server verschoben hat
 * @property string|null $remote_message_id Phase 209 (MVP-2110): Kennung der Mail dort (Graph vergibt beim Verschieben eine neue)
 * @property Carbon $filed_at
 * @property Carbon|null $acknowledged_at
 * @property Carbon|null $undone_at
 */
class MailFiling extends Model {
    use BelongsToOrganization;
    use HasJournal;
    use HasSqid;

    protected static string $journalClass = MailFilingEvent::class;

    protected $fillable = [
        'organization_id',
        'integration_inbox_item_id',
        'email_connection_id',
        'customer_id',
        'diary_entry_id',
        'communication_note_id',
        'recipient_user_id',
        'status',
        'reason',
        'score',
        'trust_level',
        'tone_level',
        'subject',
        'document_ids',
        'position_ids',
        // Phase 209: Ordner je Bearbeiter (Feature 215, MVP-2110)
        'remote_folder',
        'remote_message_id',
        'filed_at',
        'acknowledged_at',
        'undone_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => MailFilingStatus::class,
        'reason' => MailFilingReason::class,
        'trust_level' => MailTrustLevel::class,
        'tone_level' => MailToneLevel::class,
        'score' => 'integer',
        'document_ids' => 'array',
        'position_ids' => 'array',
        'filed_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'undone_at' => 'datetime',
    ];

    /** @return BelongsTo<IntegrationInboxItem, $this> */
    public function inboxItem(): BelongsTo {
        return $this->belongsTo(IntegrationInboxItem::class, 'integration_inbox_item_id');
    }

    /** @return BelongsTo<EmailConnection, $this> */
    public function connection(): BelongsTo {
        return $this->belongsTo(EmailConnection::class, 'email_connection_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<DiaryEntry, $this> */
    public function order(): BelongsTo {
        return $this->belongsTo(DiaryEntry::class, 'diary_entry_id');
    }

    /** @return BelongsTo<CommunicationNote, $this> */
    public function note(): BelongsTo {
        return $this->belongsTo(CommunicationNote::class, 'communication_note_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recipient(): BelongsTo {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    /**
     * Abgelegt und noch nicht gesehen — was im Arbeitsvorrat der zuständigen Person steht.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingReview(Builder $query): void {
        $query->where('status', MailFilingStatus::Filed->value);
    }

    public function canBeUndone(): bool {
        return $this->status->canTransitionTo(MailFilingStatus::Undone);
    }
}
