<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Article.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Article;

use App\Casts\{DecimalCast, GtinCast, MoneyCast};
use App\Enums\Article\{ArticleStatus, ArticleType};
use App\Enums\Invoicing\PlaceOfSupplyKind;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasClassifications, HasCustomFields, HasSqid, HasTags, MatchesIdentifiers, Searchable};
use App\Models\Contracts\CustomFieldSubject;
use App\Models\Integration\ExternalArticleMapping;
use App\Models\Procedure\ProcedureTemplateVersion;
use App\Models\Sales\SalesDiscountGroup;
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Kanonischer Artikelstamm (Feature 048, MVP-060). Der Hauptartikel beschreibt
 * die Produktfamilie und liefert vererbbare Standarddaten; bestands- und
 * fertigungsführend ist die {@see ArticleVariant}. Ein Artikel ohne Varianten
 * ist selbst die führende Einheit (Default-Variante).
 *
 * @property int $id
 * @property int|null $organization_id
 * @property string|null $number
 * @property string|null $gtin
 * @property string|null $customs_tariff_number
 * @property string|null $origin_country
 * @property \CommonToolkit\ValueObjects\Decimal|null $net_weight_kg
 * @property int|null $product_id
 * @property string $name
 * @property ArticleType $type
 * @property string $base_unit
 * @property ArticleStatus $status
 * @property \CommonToolkit\ValueObjects\Money|null $default_purchase_price
 * @property numeric-string|null $pcf_factor_kg
 * @property numeric-string|null $pcf_process_kg
 * @property string|null $pcf_source
 * @property \CommonToolkit\ValueObjects\Money|null $default_sale_price
 * @property \App\Enums\Invoicing\PlaceOfSupplyKind|null $place_of_supply_kind Leistungsort einer Leistung (§ 3a UStG, MVP-1688); leer = Vorgabe der Organisation
 */
class Article extends Model implements CustomFieldSubject {
    use Auditable;
    use BelongsToOrganization;
    // Allergen-Klassifikationen der Zutaten (MVP-455, Domäne `allergen`).
    use HasClassifications;
    use HasCustomFields;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;
    use HasTags;
    use MatchesIdentifiers;
    use Searchable;

    protected $fillable = [
        'organization_id',
        'number',
        'gtin',
        'customs_tariff_number',
        'origin_country',
        'net_weight_kg',
        'product_id',
        'name',
        'description',
        'type',
        'base_unit',
        'category',
        'subcategory',
        'sales_discount_group_id',
        'assembly_minutes',
        'copper_weight',
        'copper_base_price',
        'tax_class',
        'place_of_supply_kind',
        'stockable',
        'purchasable',
        'sellable',
        'manufacturable',
        'batch_required',
        'serial_required',
        'shelf_life_required',
        'valuation_method',
        'serial_scheme',
        'status',
        'default_procedure_template_version_id',
        'default_purchase_price',
        'pcf_factor_kg',
        'pcf_process_kg',
        'pcf_source',
        'default_sale_price',
        'currency',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'currency' => \CommonToolkit\Enums\CurrencyCode::class,
        'assembly_minutes' => 'decimal:2',
        'copper_weight' => 'decimal:4',
        'copper_base_price' => 'decimal:4',
        'net_weight_kg' => DecimalCast::class . ':4',
        'type' => ArticleType::class,
        'status' => ArticleStatus::class,
        'stockable' => 'boolean',
        'purchasable' => 'boolean',
        'sellable' => 'boolean',
        'manufacturable' => 'boolean',
        'batch_required' => 'boolean',
        'serial_required' => 'boolean',
        'shelf_life_required' => 'boolean',
        'serial_scheme' => 'array',
        'default_purchase_price' => MoneyCast::class . ':currency,4',
        'pcf_factor_kg' => 'decimal:4',
        'pcf_process_kg' => 'decimal:4',
        'default_sale_price' => MoneyCast::class . ':currency,4',
        'gtin' => GtinCast::class,
        'place_of_supply_kind' => PlaceOfSupplyKind::class,
    ];

    /** @return HasMany<ArticleVariant, $this> */
    public function variants(): HasMany {
        return $this->hasMany(ArticleVariant::class);
    }

    /** @return HasMany<ArticleOptionDefinition, $this> */
    public function optionDefinitions(): HasMany {
        return $this->hasMany(ArticleOptionDefinition::class)->orderBy('position');
    }

    /** @return HasMany<ArticleUnit, $this> */
    public function units(): HasMany {
        return $this->hasMany(ArticleUnit::class);
    }

    /** @return HasMany<ExternalArticleMapping, $this> */
    public function externalMappings(): HasMany {
        return $this->hasMany(ExternalArticleMapping::class);
    }

    /**
     * Bezugsquellen je Lieferant (Feature 048/050): Vergleich Preis/Lieferzeit/MOQ.
     *
     * @return HasMany<ArticleSupply, $this>
     */
    public function supplies(): HasMany {
        return $this->hasMany(ArticleSupply::class);
    }

    /** @return BelongsTo<ProcedureTemplateVersion, $this> */
    public function defaultProcedureVersion(): BelongsTo {
        return $this->belongsTo(ProcedureTemplateVersion::class, 'default_procedure_template_version_id');
    }

    /**
     * Verkaufs-Staffelpreise (Feature 107, MVP-605), sortiert nach Von-Menge.
     *
     * @return HasMany<ArticlePriceTier, $this>
     */
    /**
     * Kennwerte aus Baukostenkatalogen, die auf diesen Artikel zeigen
     * (Feature 109, MVP-645).
     *
     * Sie sagen, was das Bauteil **üblicherweise** kostet — der eigene Preis
     * bleibt davon unberührt. Der Vergleich ist der Zweck, nicht die
     * Übernahme.
     *
     * @return HasMany<\App\Models\Costing\CostElement, $this>
     */
    public function costBenchmarks(): HasMany {
        return $this->hasMany(\App\Models\Costing\CostElement::class, 'article_id');
    }

    /** @return HasMany<ArticlePriceTier, $this> */
    public function priceTiers(): HasMany {
        return $this->hasMany(ArticlePriceTier::class)->orderBy('min_qty');
    }

    /** @return HasMany<ArticleCostApproach, $this> Kostenansätze einer Leistung (MVP-1055) */
    public function costApproaches(): HasMany {
        return $this->hasMany(ArticleCostApproach::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Typ-Ebene Hersteller-Modell (produktmodell-konzept.md, MVP-369).
     *
     * @return BelongsTo<SalesDiscountGroup, $this>
     */
    public function salesDiscountGroup(): BelongsTo {
        return $this->belongsTo(SalesDiscountGroup::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo {
        return $this->belongsTo(Product::class);
    }

    /** Der Artikel führt nur dann selbst Bestand, wenn er keine Varianten hat. */
    public function isStockBearingItself(): bool {
        return $this->variants()->count() === 0;
    }

    /** @return list<string> */
    protected function searchableColumns(): array {
        return ['name', 'number', 'gtin'];
    }

    /** @return array<string, list<string>> */
    protected function searchableRelations(): array {
        return ['variants' => ['sku', 'gtin']];
    }
}
