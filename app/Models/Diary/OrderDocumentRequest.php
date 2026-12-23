<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderDocumentRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Diary;

use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus};
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Document\Document;
use Carbon\CarbonImmutable;
use Database\Factories\Diary\OrderDocumentRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Position der Anforderungsliste eines Auftrags (Feature 211, MVP-2049).
 * Geschrieben nur über {@see \App\Services\Diary\Documents\OrderDocumentChecklist},
 * damit Startklar, „Wartet auf Kunde“ und das Parken bis zum Eingang folgen.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $diary_entry_id
 * @property int|null $customer_document_expectation_id
 * @property string $title
 * @property string|null $note
 * @property bool $is_important
 * @property DocumentRequestStatus $status
 * @property int $sort_order
 * @property CarbonImmutable|null $requested_at
 * @property CarbonImmutable|null $reminded_at
 * @property int $reminder_count
 * @property CarbonImmutable|null $received_at
 * @property DocumentReceiptSource|null $received_via
 * @property int|null $document_id
 * @property bool $is_park_trigger
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OrderDocumentRequest extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<OrderDocumentRequestFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'diary_entry_id',
        'customer_document_expectation_id',
        'title',
        'note',
        'is_important',
        'status',
        'sort_order',
        'requested_at',
        'reminded_at',
        'reminder_count',
        'received_at',
        'received_via',
        'document_id',
        'is_park_trigger',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'is_important' => 'boolean',
        'status' => DocumentRequestStatus::class,
        'sort_order' => 'integer',
        'requested_at' => 'immutable_datetime',
        'reminded_at' => 'immutable_datetime',
        'reminder_count' => 'integer',
        'received_at' => 'immutable_datetime',
        'received_via' => DocumentReceiptSource::class,
        'is_park_trigger' => 'boolean',
    ];

    /** @return BelongsTo<DiaryEntry, $this> */
    public function diaryEntry(): BelongsTo {
        return $this->belongsTo(DiaryEntry::class);
    }

    /** @return BelongsTo<CustomerDocumentExpectation, $this> */
    public function expectation(): BelongsTo {
        return $this->belongsTo(CustomerDocumentExpectation::class, 'customer_document_expectation_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo {
        return $this->belongsTo(Document::class);
    }

    public function isOpen(): bool {
        return $this->status->isOpen();
    }

    /** Letzter Kontakt zum Kunden wegen dieser Position (Anforderung oder Erinnerung). */
    public function lastContactAt(): ?CarbonImmutable {
        return match (true) {
            $this->reminded_at !== null && ($this->requested_at === null || $this->reminded_at->greaterThan($this->requested_at)) => $this->reminded_at,
            default => $this->requested_at,
        };
    }
}
