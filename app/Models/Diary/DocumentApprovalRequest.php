<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentApprovalRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Diary;

use App\Enums\Diary\{DocumentApprovalChannel, DocumentApprovalStatus};
use App\Models\Communication\CommunicationNote;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Customer\{Customer, CustomerQuery};
use App\Models\Document\{Document, DocumentVersion};
use App\Models\Platform\User;
use Database\Factories\Diary\DocumentApprovalRequestFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vorlage eines DMS-Dokuments zur Kundenfreigabe (Feature 218, MVP-2073):
 * genau eine Fassung mit Prüfsumme, Entscheidung mit Person und Zeit.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $diary_entry_id
 * @property int|null $customer_id
 * @property int|null $document_id
 * @property int|null $document_version_id
 * @property int $version_no
 * @property string $file_name
 * @property string $sha256
 * @property DocumentApprovalChannel $channel
 * @property DocumentApprovalStatus $status
 * @property string|null $note
 * @property string|null $question
 * @property int|null $customer_query_id
 * @property int|null $communication_note_id
 * @property int|null $reply_note_id
 * @property int|null $superseded_by_id
 * @property int|null $decider_user_id
 * @property Carbon|null $decided_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class DocumentApprovalRequest extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<DocumentApprovalRequestFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'diary_entry_id',
        'customer_id',
        'document_id',
        'document_version_id',
        'version_no',
        'file_name',
        'sha256',
        'channel',
        'status',
        'note',
        'question',
        'customer_query_id',
        'communication_note_id',
        'reply_note_id',
        'superseded_by_id',
        'decider_user_id',
        'decided_at',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'version_no' => 'integer',
        'channel' => DocumentApprovalChannel::class,
        'status' => DocumentApprovalStatus::class,
        'decided_at' => 'datetime',
    ];

    /** @return BelongsTo<DiaryEntry, $this> */
    public function diaryEntry(): BelongsTo {
        return $this->belongsTo(DiaryEntry::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<DocumentVersion, $this> */
    public function documentVersion(): BelongsTo {
        return $this->belongsTo(DocumentVersion::class);
    }

    /** @return BelongsTo<CustomerQuery, $this> */
    public function customerQuery(): BelongsTo {
        return $this->belongsTo(CustomerQuery::class);
    }

    /** @return BelongsTo<CommunicationNote, $this> */
    public function mailNote(): BelongsTo {
        return $this->belongsTo(CommunicationNote::class, 'communication_note_id');
    }

    /** @return BelongsTo<CommunicationNote, $this> */
    public function replyNote(): BelongsTo {
        return $this->belongsTo(CommunicationNote::class, 'reply_note_id');
    }

    /** @return BelongsTo<self, $this> */
    public function supersededBy(): BelongsTo {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo {
        return $this->belongsTo(User::class, 'decider_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Vorlagen, die ein Portalkonto sehen darf: Organisation und Kunde der
     * Vorlage, nur über das Portal vorgelegt, und der Auftrag gehört noch
     * diesem Kunden.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForPortalCustomer(Builder $query, int $organizationId, int $customerId): Builder {
        return $query->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->where('channel', DocumentApprovalChannel::Portal->value)
            ->whereIn('diary_entry_id', DiaryEntry::query()->withoutGlobalScopes()->select('id')
                ->where('organization_id', $organizationId)
                ->where('customer_id', $customerId));
    }

    public function isPending(): bool {
        return $this->status->isPending();
    }
}
