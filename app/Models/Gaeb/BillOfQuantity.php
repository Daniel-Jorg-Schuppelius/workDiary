<?php
/*
 * Created on   : Sun Jun 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BillOfQuantity.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Gaeb;

use App\Enums\Gaeb\{BoqItemStatus, GaebPhase};
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Contracts\HasDocumentLines;
use App\Models\Diary\DiaryEntry;
use App\Models\Invoicing\Invoice;
use App\Models\Project\Project;
use App\Services\Billing\DocumentTotalsCalculator;
use App\Services\Billing\Dto\DocumentTotalsContext;
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Leistungsverzeichnis-Kopf (Feature 049, MVP-082). Bündelt Abschnitte und
 * Positionen eines GAEB-Imports und bindet sie optional an Projekt/Auftrag.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $project_id
 * @property int|null $diary_entry_id
 * @property string $name
 * @property string|null $external_id
 * @property string|null $gaeb_version
 * @property string|null $ordinal_mask Aufteilung der Ordnungszahl in der Herkunftsdatei (`1122PPPPI`); null = DA XML oder unbekannt
 * @property array<int, array{no: int, label: ?string, category: ?string}>|null $up_components
 * @property array<string, string|null>|null $totals
 * @property list<string>|null $preamble Vorbemerkungen, ein Text je Block (MVP-1303)
 * @property bool|null $is_bid_comment_permitted Bieterkommentare freigeschaltet (`BidCommPerm`, MVP-1298); null = nicht angegeben
 * @property GaebPhase|null $phase
 * @property \CommonToolkit\Enums\CurrencyCode $currency
 * @property BoqItemStatus $status
 * @property bool $is_framework
 */
class BillOfQuantity extends Model implements HasDocumentLines {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'source_format',
        'ordinal_mask',
        'organization_id',
        'project_id',
        'diary_entry_id',
        'name',
        'external_id',
        'gaeb_version',
        'up_components',
        'totals',
        'preamble',
        'is_bid_comment_permitted',
        'phase',
        'currency',
        'status',
        'is_framework',
        'created_by',
    ];

    /**
     * Die Datenbank kennt EUR als Voreinstellung; ohne diesen Default wäre die
     * Währung an einer frisch erzeugten Instanz `null`, obwohl die Spalte sie
     * nie leer speichert — und jeder Zugriff vor dem ersten Nachladen liefe
     * ins Leere.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'currency' => 'EUR',
    ];

    protected $casts = [
        'currency' => \CommonToolkit\Enums\CurrencyCode::class,
        'phase' => GaebPhase::class,
        'status' => BoqItemStatus::class,
        'up_components' => 'array',
        'totals' => 'array',
        'preamble' => 'array',
        'is_bid_comment_permitted' => 'boolean',
        'is_framework' => 'boolean',
    ];

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<DiaryEntry, $this> */
    public function diaryEntry(): BelongsTo {
        return $this->belongsTo(DiaryEntry::class);
    }

    /** @return HasMany<BoqSection, $this> */
    public function sections(): HasMany {
        return $this->hasMany(BoqSection::class);
    }

    /** @return HasMany<BoqItem, $this> */
    public function items(): HasMany {
        return $this->hasMany(BoqItem::class);
    }

    /** @return HasMany<BoqItem, $this> */
    public function lines(): HasMany {
        return $this->items()->orderBy('position');
    }

    public function documentCurrency(): CurrencyCode {
        return $this->currency ?? CurrencyCode::Euro;
    }

    /**
     * Rechnerische LV-Summe über abrechenbare Positionsarten. Der GAEB-
     * Summenblock (`totals`) bleibt Austauschdatum des Bieters und wird davon
     * nicht überschrieben (Klasse F, siehe Gate).
     */
    public function documentTotals(): array {
        $lines = $this->items->filter(fn (BoqItem $item): bool => $item->type->isBillable())->values();

        return app(DocumentTotalsCalculator::class)->totals($lines, new DocumentTotalsContext(currency: $this->documentCurrency()));
    }

    /** @return HasMany<GaebImport, $this> */
    public function imports(): HasMany {
        return $this->hasMany(GaebImport::class);
    }

    /** @return HasMany<BoqExport, $this> */
    public function exports(): HasMany {
        return $this->hasMany(BoqExport::class);
    }

    /** @return HasMany<BoqChangeOrder, $this> */
    public function changeOrders(): HasMany {
        return $this->hasMany(BoqChangeOrder::class);
    }

    /**
     * Kostenarten der Kalkulationsdaten (X52, MVP-647) — sie stehen im Kopf,
     * weil ein Betrieb nach Kostenart zuschlägt, nicht je Position.
     *
     * @return HasMany<BoqCostType, $this>
     */
    public function costTypes(): HasMany {
        return $this->hasMany(BoqCostType::class)->orderBy('position');
    }

    /** @return HasMany<BoqCatalog, $this> */
    public function catalogs(): HasMany {
        return $this->hasMany(BoqCatalog::class);
    }

    /** @return HasMany<BoqCatalogAssignment, $this> */
    public function catalogAssignments(): HasMany {
        return $this->hasMany(BoqCatalogAssignment::class);
    }

    /** @return HasMany<BoqCallOff, $this> */
    public function callOffs(): HasMany {
        return $this->hasMany(BoqCallOff::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany {
        return $this->hasMany(Invoice::class);
    }
}
