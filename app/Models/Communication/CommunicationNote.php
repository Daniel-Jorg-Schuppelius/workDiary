<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CommunicationNote.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Communication;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType, CommunicationVisibility};
use App\Enums\User\Permission;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasAttachments, HasSqid, HasTags};
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Integration\ExternalReference;
use App\Models\Invoicing\InvoiceInquiry;
use App\Models\Platform\{Organization, User};
use App\Services\Communication\Mail\MailOrigin;
use App\Services\Mail\MailIntakeService;
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\StringHelper;
use Database\Factories\Communication\CommunicationNoteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\{Model, SoftDeletes};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, MorphTo};

/**
 * Kommunikationsnotiz (MVP-012): dokumentiertes Kommunikationsereignis
 * (Telefonat, E-Mail, Vor-Ort-Gespräch …) mit polymorphem Bezug auf
 * Auftrag, Kunde oder Projekt.
 *
 * @property int $id
 * @property int $organization_id
 * @property class-string $notable_type
 * @property int $notable_id
 * @property CommunicationNoteType $type
 * @property CommunicationDirection $direction
 * @property \Illuminate\Support\Carbon $occurred_at
 * @property string $subject
 * @property string $body
 * @property string|null $result
 * @property string|null $next_action
 * @property \Illuminate\Support\Carbon|null $next_action_due_at
 * @property int|null $next_action_user_id
 * @property \Illuminate\Support\Carbon|null $next_action_completed_at
 * @property int|null $next_action_completed_by_user_id
 * @property CommunicationVisibility $visibility
 * @property bool $confidential
 * @property int $created_by_user_id
 */
class CommunicationNote extends Model {
    use Auditable {
        auditRedact as private auditableRedact;
    }

    use BelongsToOrganization;
    use HasAttachments;
    /** @use HasFactory<CommunicationNoteFactory> */
    use HasFactory;
    use HasSqid;
    // Schlagwörter (MVP-810): Notizen waren das einzige Wissensmodell ohne.
    use HasTags;

    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'notable_type',
        'notable_id',
        'type',
        'direction',
        'occurred_at',
        'subject',
        'body',
        'result',
        'next_action',
        'next_action_due_at',
        'next_action_user_id',
        'next_action_completed_at',
        'next_action_completed_by_user_id',
        'visibility',
        'confidential',
        'created_by_user_id',
    ];

    protected $casts = [
        'type' => CommunicationNoteType::class,
        'direction' => CommunicationDirection::class,
        'visibility' => CommunicationVisibility::class,
        'confidential' => 'boolean',
        'occurred_at' => 'datetime',
        'next_action_due_at' => 'datetime',
        'next_action_completed_at' => 'datetime',
    ];

    /** Textfelder, die bei privaten Notizen nie in die Audit-Kette gehen (MVP-2087). */
    public const array PRIVATE_TEXT_FIELDS = ['subject', 'body', 'result', 'next_action'];

    /**
     * Die Audit-Kette steht zehn Jahre und ist Admins zugänglich; der Text einer
     * privaten Notiz gehört allein der Verfasserin. Auch der Wechsel weg von
     * „privat“ (Rohwert des Originals) schwärzt die Vorher-Werte.
     *
     * @return array<int, string>
     */
    protected function auditRedact(): array {
        if ($this->isPrivate() || $this->getRawOriginal('visibility') === CommunicationVisibility::Private->value) {
            return [...$this->auditableRedact(), ...self::PRIVATE_TEXT_FIELDS];
        }

        return $this->auditableRedact();
    }

    /** @return MorphTo<Model, $this> */
    public function notable(): MorphTo {
        return $this->morphTo();
    }

    /** @return HasMany<CommunicationNoteParticipant, $this> */
    public function participants(): HasMany {
        return $this->hasMany(CommunicationNoteParticipant::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function nextActionUser(): BelongsTo {
        return $this->belongsTo(User::class, 'next_action_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function nextActionCompletedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'next_action_completed_by_user_id');
    }

    /**
     * Blendet vertrauliche Notizen anderer Erfasser aus, sofern der Benutzer
     * keine `communication.confidential.manage`-Permission besitzt. Notizen an
     * einem Auftrag folgen außerdem der Sicht auf den Auftrag
     * ({@see DiaryEntry::scopeVisibleInBulkTo()}): wer ihn nicht öffnen darf,
     * bekommt seine Notizen nicht aufgelistet.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder {
        // Private Notizen (MVP-789) sieht nur die verfassende Person — das
        // gilt auch für Admins und Inhaber von confidential.manage.
        $query->where(function (Builder $q) use ($user): void {
            $q->where('visibility', '!=', CommunicationVisibility::Private->value)
                ->orWhere('created_by_user_id', $user->id);
        });

        // Nur für Eingeschränkte: mit `diary.viewAny` bleibt die Abfrage unverändert.
        if (! $user->can(Permission::DiaryViewAny->value)) {
            $query->where(function (Builder $q) use ($user): void {
                $q->where('notable_type', '!=', MorphMap::alias(DiaryEntry::class))
                    ->orWhereIn('notable_id', DiaryEntry::query()->visibleInBulkTo($user)->select('id'));
            });
        }

        if ($user->isAdmin() || $user->can(Permission::CommunicationConfidentialManage->value)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('confidential', false)
                ->orWhere('created_by_user_id', $user->id);
        });
    }

    public function isPrivate(): bool {
        return $this->visibility === CommunicationVisibility::Private;
    }

    /**
     * Offene Folgeaktionen (Folgeaktion erfasst, noch nicht erledigt).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpenFollowUps(Builder $query): Builder {
        return $query->whereNotNull('next_action')
            ->whereNull('next_action_completed_at');
    }

    public function hasOpenFollowUp(): bool {
        return $this->next_action !== null && $this->next_action_completed_at === null;
    }

    /**
     * Kurzfassung für Panel und Listen: Leerzeilen fallen weg, damit die
     * sichtbaren Zeilen Inhalt tragen; die Vollansicht zeigt den Text ungekürzt.
     */
    public function excerpt(int $limit = 400): string {
        $body = trim((string) $this->body);

        return StringHelper::truncate(preg_replace("/\n[ \t]*\n+/", "\n", $body) ?? $body, $limit);
    }

    /**
     * IDs der Notizen, hinter denen eine eingegangene E-Mail steht — für Panel
     * und Listen mit zwei Abfragen statt einer je Notiz.
     *
     * @param  iterable<int, self>  $notes
     * @return list<int>
     */
    public static function idsWithInboundMail(iterable $notes): array {
        $ids = [];
        foreach ($notes as $note) {
            if ($note->type === CommunicationNoteType::Email && $note->direction === CommunicationDirection::Inbound) {
                $ids[] = (int) $note->getKey();
            }
        }
        if ($ids === []) {
            return [];
        }
        $referenced = ExternalReference::query()->withoutGlobalScopes()
            ->where('plugin_id', MailIntakeService::PLUGIN_ID)
            ->where('external_type', MailIntakeService::EXTERNAL_TYPE)
            ->forReferenceableType(self::class)
            ->whereIn('referenceable_id', $ids)
            ->pluck('referenceable_id');
        $inquired = InvoiceInquiry::query()->withoutGlobalScopes()->whereIn('communication_note_id', $ids)->pluck('communication_note_id');

        return array_values(array_unique(array_map('intval', [...$referenced->all(), ...$inquired->all()])));
    }

    /** Die E-Mail hinter der Notiz — eingegangen (Mail-Eingang, Rechnungsnachfrage) oder aus WorkDiary gesendet; sonst null. */
    public function mailOrigin(): ?MailOrigin {
        if ($this->type !== CommunicationNoteType::Email) {
            return null;
        }
        $reference = ExternalReference::query()->withoutGlobalScopes()
            ->where('organization_id', $this->organization_id)
            ->where('plugin_id', MailIntakeService::PLUGIN_ID)
            ->where('external_type', MailIntakeService::EXTERNAL_TYPE)
            ->forReferenceable($this)
            ->first();
        $inquiry = InvoiceInquiry::query()->withoutGlobalScopes()
            ->where('organization_id', $this->organization_id)
            ->where('communication_note_id', $this->getKey())
            ->first();

        return MailOrigin::fromNote($this, $reference, $inquiry);
    }

    /** Interne Notiz ohne Fachbezug, abgelegt bei der Organisation selbst (Feature 154). */
    public function isOrganizationNote(): bool {
        return MorphMap::is($this->notable_type, Organization::class);
    }

    /** Art der Ablage für Listen: „Intern“, „Kunde“ oder der Typ der Akte. */
    public function notableKindLabel(): string {
        return match (true) {
            $this->isOrganizationNote() => (string) __('communication.storage.internal'),
            MorphMap::is($this->notable_type, Customer::class) => (string) __('communication.storage.customer'),
            default => (string) __('entity-types.' . class_basename(MorphMap::classFor($this->notable_type) ?? (string) $this->notable_type)),
        };
    }

    /** Name der Akte, an der die Notiz hängt; „—“, wenn es sie nicht mehr gibt. */
    public function notableLabel(): string {
        $notable = $this->notable;
        if (! $notable instanceof Model) {
            return '—';
        }

        $loaded = $notable->getAttributes();
        foreach (['name', 'title', 'company', 'contact_name'] as $attribute) {
            $value = array_key_exists($attribute, $loaded) ? $notable->getAttribute($attribute) : null;
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return '—';
    }
}
