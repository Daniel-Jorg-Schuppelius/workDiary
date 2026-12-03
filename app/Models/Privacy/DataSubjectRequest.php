<?php
/*
 * Created on   : Tue Jun 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DataSubjectRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Privacy;

use App\Enums\Privacy\{DataSubjectRequestStatus, DataSubjectRequestType};
use App\Models\Concerns\{BelongsToOrganization, HasJournal, HasSqid};
use App\Models\Platform\User;
use App\Models\Privacy\Casts\RecordEncrypted;
use App\Models\Privacy\Concerns\ProvidesRecordDek;
use App\Services\Privacy\DataProtectionCryptoService;
use App\Support\Tz;
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, MorphMany};

/**
 * Betroffenenanfrage (DSGVO Art. 15–21). Identitaet/Anliegen sind per-Fall
 * verschluesselt (DEK in `dek_wrapped`, gewrappt mit DATAPROTECTION_KEY);
 * Crypto-Shredding macht den Fall nach Aufbewahrung unwiederbringlich. Der
 * pruefbare Verlauf liegt in der {@see RequestEvent}-Hash-Kette.
 *
 * @property string|null $subject_ciphertext  Klartext beim Lesen/Setzen
 * @property string|null $contact_email_ciphertext
 * @property string|null $content_ciphertext
 * @property string|null $decision_note_ciphertext
 * @property string|null $deadline_extension_reason_ciphertext
 */
class DataSubjectRequest extends Model implements ProvidesRecordDek {
    use BelongsToOrganization;
    use HasJournal;
    use HasSqid;

    /** @var class-string<RequestEvent> Journal des Trägers (MVP-864) */
    protected static string $journalClass = RequestEvent::class;

    /** Eingangskanal `channel` fuer Anfragen aus dem oeffentlichen Selbstmeldeportal (G11). */
    public const string CHANNEL_PORTAL = 'portal';

    protected $table = 'privacy_data_subject_requests';

    protected $fillable = [
        'organization_id',
        'request_number',
        'type',
        'status',
        'channel',
        'identity_verified_at',
        'contact_email_confirmed_at',
        'assigned_user_id',
        'received_at',
        'deadline_at',
        'original_deadline_at',
        'deadline_extended_at',
        'deadline_extension_reason_ciphertext',
        'subject_ciphertext',
        'contact_email_ciphertext',
        'content_ciphertext',
        'decision_note_ciphertext',
        'dek_wrapped',
        'decision',
        'decided_at',
        'closed_at',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'type' => DataSubjectRequestType::class,
        'status' => DataSubjectRequestStatus::class,
        'subject_ciphertext' => RecordEncrypted::class,
        'contact_email_ciphertext' => RecordEncrypted::class,
        'content_ciphertext' => RecordEncrypted::class,
        'decision_note_ciphertext' => RecordEncrypted::class,
        'deadline_extension_reason_ciphertext' => RecordEncrypted::class,
        'original_deadline_at' => 'datetime',
        'deadline_extended_at' => 'datetime',
        'identity_verified_at' => 'datetime',
        'contact_email_confirmed_at' => 'datetime',
        'received_at' => 'datetime',
        'deadline_at' => 'datetime',
        'decided_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    private ?string $plainDek = null;

    // ── DEK-Lifecycle ───────────────────────────────────────────────────────

    /** Erzeugt einen frischen DEK und legt ihn gewrappt in dek_wrapped ab. */
    public function initializeDek(): void {
        $crypto = app(DataProtectionCryptoService::class);
        $this->plainDek = $crypto->generateDek();
        $this->setAttribute('dek_wrapped', $crypto->wrapDek($this->plainDek));
    }

    public function recordDek(): ?string {
        if ($this->plainDek !== null) {
            return $this->plainDek;
        }
        $wrapped = $this->getAttribute('dek_wrapped');
        if (empty($wrapped)) {
            return null;
        }

        return $this->plainDek = app(DataProtectionCryptoService::class)->unwrapDek((string) $wrapped);
    }

    /** Crypto-Shredding: DEK vernichten → alle verschluesselten Inhalte verloren. */
    public function shredDek(): void {
        $this->plainDek = null;
        $this->forceFill(['dek_wrapped' => null])->save();
    }

    // ── Beziehungen / Helper ─────────────────────────────────────────────────

    /** @return BelongsTo<User, $this> */
    public function assignedUser(): BelongsTo {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** @return MorphMany<PrivacyAttachment, $this> */
    public function attachments(): MorphMany {
        return $this->morphMany(PrivacyAttachment::class, 'attachable')->latest('id');
    }

    /** Anfrage kam ueber das oeffentliche Selbstmeldeportal (ungeprueftes Gegenueber). */
    public function isFromPortal(): bool {
        return (string) $this->getAttribute('channel') === self::CHANNEL_PORTAL;
    }

    /** Schlüssel vernichtet: Die verschlüsselten Inhalte sind nicht mehr lesbar. */
    public function isShredded(): bool {
        return empty($this->getAttribute('dek_wrapped'));
    }

    /** Späteste Frist nach Art. 12 Abs. 3 DSGVO: zwei weitere Monate nach der ersten. */
    public function latestPossibleDeadline(): ?CarbonImmutable {
        return $this->deadlineDay($this->original_deadline_at ?? $this->deadline_at)?->addMonthsNoOverflow(2);
    }

    /** Kalendertag einer Frist dieser Anfrage. Früher verlängerte Fristen stehen auf 23:59:59 UTC ihres Tages (MVP-1951). */
    public function deadlineDay(?CarbonInterface $deadline): ?CarbonImmutable {
        if ($deadline === null) {
            return null;
        }

        return $deadline->format('H:i:s') === '23:59:59' ? CarbonImmutable::parse($deadline->toDateString()) : Tz::day($deadline, $this->organization);
    }

    public function isOverdue(): bool {
        $deadline = $this->getAttribute('deadline_at');

        return $this->status->isOpen()
            && $deadline !== null
            && $deadline->isPast();
    }
}
