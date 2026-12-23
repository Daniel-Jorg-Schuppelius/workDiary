<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Document.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Document;

use App\Enums\Document\{DocumentStatus, DocumentType};
use App\Enums\Hr\HrDocumentCategory;
use App\Models\Asset\Asset;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid, HasTags};
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Services\Support\Content\ContentSubjectResolver;
use App\Support\{MorphMap, Tz};
use Database\Factories\Document\DocumentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\{Model, SoftDeletes};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, MorphTo};
use Illuminate\Support\Carbon;

/**
 * Verwaltetes Dokument (MVP-031): typisierte Datei mit Metadaten,
 * Versionshistorie, Gültigkeit und optionalem polymorphem Bezug auf
 * Kunde, Projekt, Auftrag (DiaryEntry) oder Asset.
 *
 * @property int $id
 * @property int $organization_id
 * @property string|null $documentable_type
 * @property int|null $documentable_id
 * @property string $title
 * @property DocumentType $document_type
 * @property DocumentStatus $status
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_until
 * @property string|null $description
 * @property int $created_by_user_id
 * @property int|null $current_version_id
 * @property bool $customer_visible
 * @property Carbon|null $customer_released_at
 * @property int|null $customer_released_by
 * @property bool $confidential
 * @property HrDocumentCategory|null $hr_category
 * @property Carbon|null $retention_until
 * @property bool $is_ack_required
 */
class Document extends Model {
    use Auditable;

    use BelongsToOrganization;
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;
    use HasSqid;
    // Schlagwörter (MVP-819): bis dahin fiel das Dokument aus der
    // Schlagwortordnung — der Filter der Wissenszentrale übersprang den Typ.
    use HasTags;

    use SoftDeletes;

    /** Höchstzahl der Einträge im Dokumente-Panel einer Detailseite (MVP-817); darüber führt der Link in die Liste. */
    public const int PANEL_LIMIT = 25;

    protected $fillable = [
        'organization_id',
        'documentable_type',
        'documentable_id',
        'title',
        'document_type',
        'status',
        'valid_from',
        'valid_until',
        'description',
        'created_by_user_id',
        'current_version_id',
        'customer_visible',
        'customer_released_at',
        'customer_released_by',
        'confidential',
        'hr_category',
        'retention_until',
        'is_ack_required',
    ];

    protected $casts = [
        'document_type' => DocumentType::class,
        'status' => DocumentStatus::class,
        'valid_from' => 'date',
        'valid_until' => 'date',
        'customer_visible' => 'boolean',
        'customer_released_at' => 'datetime',
        'confidential' => 'boolean',
        'hr_category' => HrDocumentCategory::class,
        'retention_until' => 'date',
        'is_ack_required' => 'boolean',
    ];

    /** @return MorphTo<Model, $this> */
    public function documentable(): MorphTo {
        return $this->morphTo();
    }

    /** @return HasMany<DocumentMirrorDetachment, $this> */
    public function mirrorDetachments(): HasMany {
        return $this->hasMany(DocumentMirrorDetachment::class);
    }

    /** Spiegelung für dieses Ablage-Ziel getrennt (MVP-1029)? Nutzt die geladene Relation. */
    public function isMirrorDetached(string $target): bool {
        return $this->mirrorDetachments->contains('target', $target);
    }

    /** Trennt die Spiegelung für ein Ablage-Ziel; idempotent. */
    public function detachMirror(string $target, ?int $userId = null): void {
        $this->mirrorDetachments()->firstOrCreate(
            ['target' => $target],
            ['organization_id' => $this->organization_id, 'detached_at' => now(), 'detached_by_user_id' => $userId],
        );
        $this->unsetRelation('mirrorDetachments');
    }

    /** @return HasMany<DocumentVersion, $this> */
    public function versions(): HasMany {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_no');
    }

    /** @return BelongsTo<DocumentVersion, $this> */
    public function currentVersion(): BelongsTo {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function customerReleaser(): BelongsTo {
        return $this->belongsTo(User::class, 'customer_released_by');
    }

    /**
     * Kundenzuordnung des Dokuments: für kunden-/auftragsgebundene Dokumente
     * die zugehörige Kunden-ID, sonst null. Grundlage der Freigabe-Validierung
     * („nur kunden-/auftragsgebundene Dokumente sind freigebbar") und des
     * Portal-Scopes. Liest die geladene `documentable`-Relation.
     */
    public function customerId(): ?int {
        return match (MorphMap::classFor($this->documentable_type)) {
            Customer::class => $this->documentable_id !== null ? (int) $this->documentable_id : null,
            Project::class, DiaryEntry::class, Asset::class,
            \App\Models\Disposal\DisposalJob::class,
            \App\Models\Contract\Contract::class => ($cid = $this->documentable?->getAttribute('customer_id')) !== null ? (int) $cid : null,
            default => null,
        };
    }

    /**
     * Freigebbar ist ein Dokument nur, wenn es einem Kunden oder einem Auftrag
     * (direkt oder über Projekt/Asset) zugeordnet ist — ein freies oder rein
     * internes Dokument kann keinem Portal-Kunden zugeordnet werden.
     */
    public function isReleasableToCustomer(): bool {
        return $this->customerId() !== null;
    }

    /**
     * Harte Portal-Sichtbarkeitsgrenze: NUR freigegebene Dokumente der
     * eigenen Organisation, die dem Kunden direkt (Kundenkonto) oder über
     * einen seiner Aufträge/Projekte/Objekte zugeordnet sind. Interne oder
     * fremde Dokumente können hier prinzipiell nicht auftauchen.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleToCustomer(Builder $query, int $organizationId, int $customerId): Builder {
        $query->where('organization_id', $organizationId)->where('customer_visible', true);
        // Die Trägerkette (Kunde, Projekte, Aufträge, Anlagen, Entsorgungsaufträge)
        // steht seit MVP-818 nur noch im Resolver — dieselbe, die die internen
        // Listen für ihren Kundenfilter nutzen.
        app(ContentSubjectResolver::class)
            ->whereCarrierOfCustomer($query, 'documentable_type', 'documentable_id', $organizationId, $customerId);

        return $query;
    }

    /**
     * Dokumente einer Akte (MVP-818): beim Kunden die volle Kette — seine
     * eigenen Dokumente plus die an seinen Projekten, Aufträgen, Anlagen und
     * Entsorgungsaufträgen. Bis dahin zeigte die Kundenakte nur die direkte
     * Kante, während das Kundenportal die Kette längst kannte; der Kunde sah
     * also mehr als die eigene Mannschaft.
     *
     * Jede andere Akte bleibt bei ihrer direkten Kante — ein Projekt führt
     * nicht die Dokumente seiner Aufträge.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfCarrier(Builder $query, Model $carrier): Builder {
        if ($carrier instanceof Customer) {
            app(ContentSubjectResolver::class)->whereCarrierOfCustomer(
                $query,
                'documentable_type',
                'documentable_id',
                (int) $carrier->organization_id,
                (int) $carrier->getKey(),
            );

            return $query;
        }

        return $query
            ->where('documentable_type', $carrier->getMorphClass())
            ->where('documentable_id', $carrier->getKey());
    }

    /**
     * Personalakte (Feature 141): Dokument am Mitarbeiter — eigener
     * hrFile-Zugriffskreis, immer vertraulich, nie kundenfreigebbar.
     */
    public function isPersonnelFile(): bool {
        return MorphMap::is($this->documentable_type, User::class);
    }

    /** Vertrauliche Dokumente und Personalakten gehen an keine KI, auch nicht an eine lokale. */
    public function isExcludedFromAi(): bool {
        return (bool) $this->confidential || $this->isPersonnelFile();
    }

    /**
     * Fremdzugriff auf vertrauliche Dokumente auditieren (Vollaudit 2026-07,
     * N10): ein Verwalter öffnet das Dokument eines anderen Erfassers, lädt es
     * herunter oder sieht es in einer Vorschau.
     */
    public function auditConfidentialAccess(User $viewer): void {
        if (! $this->confidential || (int) $this->created_by_user_id === (int) $viewer->id) {
            return;
        }
        // Eigenauskunft der Personalakte (Feature 141) ist kein Fremdzugriff.
        if ($this->isPersonnelFile() && (int) $this->documentable_id === (int) $viewer->id) {
            return;
        }

        \App\Models\Audit\AuditLog::query()->create([
            'organization_id' => $this->organization_id,
            'user_id' => $viewer->id,
            'event' => 'document.confidentialAccessed',
            'auditable_type' => MorphMap::stableKey(self::class),
            'auditable_id' => $this->id,
            'changes' => ['title' => $this->title],
        ]);
    }

    /**
     * Akte eines Mitglieds (Feature 141).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePersonnelFilesOf(Builder $query, User $member): Builder {
        return $query
            ->where('documentable_type', MorphMap::alias(User::class))
            ->where('documentable_id', $member->id);
    }

    /**
     * Sichtbarkeit in Listen: Personalakten (Feature 141) sehen NUR Inhaber
     * von hrFile.viewAny — auch Admins nicht (die eigene Akte liest die
     * betroffene Person unter „Mein Konto", nicht in der Übersicht).
     * Allgemeine Dokumente: vertrauliche Dokumente anderer Erfasser werden
     * ohne `document.confidential.manage` ausgeblendet — Muster
     * Kommunikationsnotizen (Vollaudit 2026-07, N10).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder {
        $seesConfidential = $user->isAdmin() || $user->can(\App\Enums\User\Permission::DocumentConfidentialManage->value);
        $seesPersonnelFiles = $user->hasEffectivePermission(\App\Services\Hr\PersonnelFilePermissions::VIEW_ANY);

        return $query->where(function (Builder $outer) use ($user, $seesConfidential, $seesPersonnelFiles): void {
            $outer->where(function (Builder $general) use ($user, $seesConfidential): void {
                $general->where(function (Builder $q): void {
                    $q->whereNull('documentable_type')
                        ->orWhere('documentable_type', '!=', MorphMap::alias(User::class));
                });
                if (! $seesConfidential) {
                    $general->where(function (Builder $q) use ($user): void {
                        $q->where('confidential', false)
                            ->orWhere('created_by_user_id', $user->id);
                    });
                }
            });
            if ($seesPersonnelFiles) {
                $outer->orWhere('documentable_type', MorphMap::alias(User::class));
            }
        })->when(! $seesPersonnelFiles, fn (Builder $q) => $q->whereNot(fn (Builder $employment) => $employment
            // Arbeitsverträge (MVP-939) gehören zur Personalakte, nicht zu den vertraulichen Dokumenten.
            ->where('documentable_type', MorphMap::alias(\App\Models\Contract\Contract::class))
            ->whereIn('documentable_id', \App\Models\Contract\Contract::query()->withoutGlobalScopes()->where('kind', \App\Enums\Contract\ContractKind::Employment->value)->select('id'))));
    }

    /**
     * Gültigkeit läuft innerhalb der nächsten $days Tage ab
     * (heute eingeschlossen, bereits abgelaufene ausgenommen).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeExpiringWithin(Builder $query, int $days): Builder {
        return $query
            ->where('status', '!=', DocumentStatus::Archived->value)
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '>=', Tz::today())
            ->whereDate('valid_until', '<=', Tz::today()->addDays($days));
    }

    /**
     * Gültigkeit überschritten (Anzeige als „abgelaufen", kein Cron nötig).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeExpired(Builder $query): Builder {
        return $query
            ->where('status', '!=', DocumentStatus::Archived->value)
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', Tz::today());
    }

    /**
     * Aktive (nicht archivierte, nicht abgelaufene) Dokumente.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder {
        return $query
            ->where('status', DocumentStatus::Active->value)
            ->where(function (Builder $q): void {
                $q->whereNull('valid_until')
                    ->orWhereDate('valid_until', '>=', Tz::today());
            });
    }

    public function isExpired(): bool {
        return $this->status !== DocumentStatus::Archived
            && Tz::isDayOver($this->valid_until);
    }

    /**
     * Anzeigestatus: persistierter Status, außer die Gültigkeit ist
     * überschritten — dann „abgelaufen" (berechnet, nicht persistiert).
     */
    public function effectiveStatus(): DocumentStatus {
        if ($this->status === DocumentStatus::Archived) {
            return DocumentStatus::Archived;
        }
        if ($this->isExpired()) {
            return DocumentStatus::Expired;
        }

        return $this->status;
    }
}
