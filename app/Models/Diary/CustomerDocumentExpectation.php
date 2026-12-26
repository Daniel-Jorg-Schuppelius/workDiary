<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerDocumentExpectation.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Diary;

use App\Enums\Period\PeriodKind;
use App\Models\Classification\EntryType;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Customer\Customer;
use App\Services\ServicePlan\Dto\ServiceKey;
use Database\Factories\Diary\CustomerDocumentExpectationFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Erwartete Unterlage je Kunde und Leistung (Feature 211, MVP-2049) — das
 * Datenblatt, aus dem die Anforderungsliste eines Auftrags entsteht. Ohne
 * Kunde ist die Zeile eine Vorlage der Organisation (Branchenprofil,
 * Schlüssel `document_checklists`, Kennung in `code`). `period_kind` leer:
 * bei jedem Auftrag der Leistung; sonst einmal je Periode dieser Art.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $customer_id
 * @property int $entry_type_id
 * @property string|null $product_group_code
 * @property string|null $code
 * @property string $title
 * @property string|null $note
 * @property bool $is_important
 * @property PeriodKind|null $period_kind
 * @property int $sort_order
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CustomerDocumentExpectation extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<CustomerDocumentExpectationFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'customer_id',
        'entry_type_id',
        'product_group_code',
        'code',
        'title',
        'note',
        'is_important',
        'period_kind',
        'sort_order',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'is_important' => 'boolean',
        'period_kind' => PeriodKind::class,
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<EntryType, $this> */
    public function entryType(): BelongsTo {
        return $this->belongsTo(EntryType::class);
    }

    public function serviceKey(): ServiceKey {
        return new ServiceKey((int) $this->entry_type_id, $this->product_group_code);
    }

    public function isTemplate(): bool {
        return $this->customer_id === null;
    }

    /**
     * Zeilen genau einer Leistung (Eintragsart + Produktgruppe, leer = jede).
     *
     * @param Builder<CustomerDocumentExpectation> $query
     */
    public function scopeForService(Builder $query, ServiceKey $service): void {
        $query->where('entry_type_id', $service->entryTypeId)
            ->when(
                $service->productGroup === null,
                static fn (Builder $q) => $q->whereNull('product_group_code'),
                static fn (Builder $q) => $q->where('product_group_code', $service->productGroup),
            );
    }
}
