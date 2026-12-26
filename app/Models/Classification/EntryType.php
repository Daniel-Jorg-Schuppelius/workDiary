<?php
/*
 * Created on   : Mon May 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EntryType.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Classification;

use App\Enums\Diary\{Priority, Status};
use App\Enums\Period\PeriodKind;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Diary\DiaryEntry;
use Database\Factories\Classification\EntryTypeFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property string $slug
 * @property string $label
 * @property string $icon
 * @property string $color
 * @property string|null $description
 * @property int $sort
 * @property bool $is_active
 * @property bool $requires_customer
 * @property bool $requires_address
 * @property bool $requires_schedule
 * @property bool $requires_tour
 * @property bool $allow_priority
 * @property bool $allow_tour
 * @property int $default_status
 * @property int|null $default_service_minutes
 * @property Priority|null $default_priority
 * @property array<int, mixed>|null $requires_period Periodenarten, von denen eine beim Anlegen Pflicht ist (Feature 198)
 * @property bool $requires_review Prüfpflicht vor dem Abschluss (Feature 198)
 * @property bool $is_portal_visible Aufträge erscheinen im Kundenportal als Stufenbalken (Feature 218)
 * @property array<int, mixed>|null $portal_stages Stufen aus dem Status: Liste aus `label` und `statuses` (Status-Slugs)
 * @property int|null $approval_next_status Status nach einer Kundenfreigabe (Feature 218)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class EntryType extends Model {
    use Auditable;

    use BelongsToOrganization;
    /** @use HasFactory<EntryTypeFactory> */
    use HasFactory;

    use HasSqid;

    public const string SLUG_GENERAL = 'general';

    public const string SLUG_SERVICE = 'service';

    public const string SLUG_CARE_VISIT = 'care_visit';

    public const string SLUG_IT_TICKET = 'it_ticket';

    public const string SLUG_HVAC_JOB = 'hvac_job';

    protected $fillable = [
        'organization_id',
        'slug',
        'label',
        'icon',
        'color',
        'description',
        'sort',
        'is_active',
        'requires_customer',
        'requires_address',
        'requires_schedule',
        'requires_tour',
        'allow_priority',
        'allow_tour',
        'default_status',
        'default_service_minutes',
        'default_priority',
        'requires_period',
        'requires_review',
        'is_portal_visible',
        'portal_stages',
        'approval_next_status',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'is_active' => 'boolean',
        'requires_customer' => 'boolean',
        'requires_address' => 'boolean',
        'requires_schedule' => 'boolean',
        'requires_tour' => 'boolean',
        'allow_priority' => 'boolean',
        'allow_tour' => 'boolean',
        'sort' => 'integer',
        'default_status' => 'integer',
        'default_service_minutes' => 'integer',
        'default_priority' => Priority::class,
        'requires_period' => 'array',
        'requires_review' => 'boolean',
        'is_portal_visible' => 'boolean',
        'portal_stages' => 'array',
        'approval_next_status' => 'integer',
    ];

    /** @return HasMany<DiaryEntry, $this> */
    public function diaryEntries(): HasMany {
        return $this->hasMany(DiaryEntry::class);
    }

    /**
     * @param  Builder<EntryType>  $query
     * @return Builder<EntryType>
     */
    public function scopeActive(Builder $query): Builder {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<EntryType>  $query
     * @return Builder<EntryType>
     */
    public function scopeOrdered(Builder $query): Builder {
        return $query->orderBy('sort')->orderBy('label');
    }

    /**
     * Periodenarten, von denen der Auftrag beim Anlegen eine tragen muss
     * (Feature 198); leer = keine Pflicht. Unbekannte Werte entfallen.
     *
     * @return list<PeriodKind>
     */
    public function requiredPeriodKinds(): array {
        $kinds = [];
        foreach ((array) ($this->requires_period ?? []) as $value) {
            $kind = is_string($value) ? PeriodKind::tryFrom($value) : null;
            if ($kind !== null && ! in_array($kind, $kinds, true)) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }

    /**
     * Stufen im Kundenportal (Feature 218): eingestellte Liste, sonst die
     * allgemeine Vorgabe. Unbekannte Status-Slugs und leere Stufen entfallen.
     *
     * @return list<array{label: string, statuses: list<string>}>
     */
    public function portalStages(): array {
        $known = array_map(static fn (Status $status): string => $status->slug(), Status::cases());
        $stages = [];
        foreach ((array) ($this->portal_stages ?? []) as $row) {
            $label = is_array($row) ? trim((string) ($row['label'] ?? '')) : '';
            $statuses = is_array($row) ? array_values(array_intersect(array_map('strval', (array) ($row['statuses'] ?? [])), $known)) : [];
            if ($label !== '' && $statuses !== []) {
                $stages[] = ['label' => mb_substr($label, 0, 60), 'statuses' => array_values(array_unique($statuses))];
            }
        }

        return $stages !== [] ? $stages : self::defaultPortalStages();
    }

    /** @return list<array{label: string, statuses: list<string>}> */
    public static function defaultPortalStages(): array {
        return [
            ['label' => (string) __('portal_flow.stages.default.received'), 'statuses' => ['planned', 'accepted']],
            ['label' => (string) __('portal_flow.stages.default.working'), 'statuses' => ['in_progress', 'waiting_customer', 'waiting_material', 'in_review', 'review_queried', 'review_approved']],
            ['label' => (string) __('portal_flow.stages.default.done'), 'statuses' => ['completed', 'accepted_final', 'invoiced']],
        ];
    }

    /** Hat die Eintragsart eigene Stufen statt der Vorgabe? */
    public function hasOwnPortalStages(): bool {
        return ! empty($this->portal_stages);
    }

    /** Status, auf den eine Kundenfreigabe den Auftrag setzt; null = bleibt. */
    public function approvalNextStatus(): ?Status {
        return $this->approval_next_status !== null ? Status::tryFrom((int) $this->approval_next_status) : null;
    }

    /** Flag-Sammlung als Array fürs Frontend (Alpine x-data). */
    /** @return array<string, bool|int|string|null> */
    public function flagsArray(): array {
        return [
            'requires_customer' => $this->requires_customer,
            'requires_address' => $this->requires_address,
            'requires_schedule' => $this->requires_schedule,
            'requires_tour' => $this->requires_tour,
            'allow_priority' => $this->allow_priority,
            'allow_tour' => $this->allow_tour || $this->requires_tour,
            'default_service_minutes' => $this->default_service_minutes,
            'default_priority' => $this->default_priority?->value,
            'default_status' => $this->default_status,
            'requires_period' => implode(',', array_map(static fn (PeriodKind $kind): string => $kind->value, $this->requiredPeriodKinds())),
            'requires_review' => (bool) $this->requires_review,
        ];
    }
}
