<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StockMovement.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Inventory;

use App\Casts\{DecimalCast, MoneyCast, QuantityCast};
use App\Enums\Inventory\{OwnershipType, StockMovementType, StockState};
use App\Models\Article\ArticleVariant;
use App\Models\Concerns\{AppendOnly, BelongsToOrganization};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, MorphTo};

/**
 * Eine Zeile im append-only Lagerjournal (Feature 048, MVP-067). Bestätigte
 * Bewegungen sind UNVERÄNDERLICH: Updates und Deletes werden auf Modellebene
 * blockiert; Korrekturen erfolgen ausschließlich über eine referenzierte
 * Gegenbuchung (StockMovementType::Correction).
 *
 * @property int $id
 * @property int|null $organization_id
 * @property int $article_variant_id
 * @property int $warehouse_id
 * @property int|null $bin_id
 * @property StockState $stock_state
 * @property OwnershipType $ownership_type
 * @property string|null $owner_ref Eigentümer von Fremdbestand ({@see \App\Services\Inventory\StockOwner})
 * @property StockMovementType $movement_type
 * @property string $qty_base
 * @property \CommonToolkit\ValueObjects\Money|null $cost_unit
 * @property \CommonToolkit\ValueObjects\Money|null $cost_total
 * @property \CommonToolkit\ValueObjects\Quantity|null $original_qty
 * @property \CommonToolkit\ValueObjects\Money|null $foreign_unit_amount Einstand je Basiseinheit in Belegwährung (Zugang in Fremdwährung)
 * @property \CommonToolkit\Enums\CurrencyCode|null $foreign_currency
 * @property \CommonToolkit\ValueObjects\Decimal|null $exchange_rate Einheiten der Belegwährung je Einheit der Buchwährung
 * @property \CommonToolkit\ValueObjects\Money|null $valuation_difference_amount Ausgeglichene Unterdeckung × (Stückwert des Zugangs − Stückwert der früheren Abgänge)
 */
class StockMovement extends Model {
    // Korrekturen nur über referenzierte Gegenbuchung (StockMovementType::Correction).
    use AppendOnly;

    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'article_variant_id',
        'warehouse_id',
        'bin_id',
        'stock_lot_id',
        'stock_serial_id',
        'stock_state',
        'ownership_type',
        'owner_ref',
        'movement_type',
        'qty_base',
        'original_qty',
        'original_unit',
        'occurred_at',
        'actor_user_id',
        'source_type',
        'source_id',
        'idempotency_key',
        'cost_unit',
        'cost_total',
        'currency',
        'foreign_unit_amount',
        'foreign_currency',
        'exchange_rate',
        'valuation_difference_amount',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'currency' => \CommonToolkit\Enums\CurrencyCode::class,
        'stock_state' => StockState::class,
        'ownership_type' => OwnershipType::class,
        'movement_type' => StockMovementType::class,
        'qty_base' => 'decimal:4',
        'original_qty' => QuantityCast::class . ':original_unit,4',
        'cost_unit' => MoneyCast::class . ':currency,4',
        'cost_total' => MoneyCast::class . ':currency,4',
        'foreign_currency' => \CommonToolkit\Enums\CurrencyCode::class,
        'foreign_unit_amount' => MoneyCast::class . ':foreign_currency,4',
        'exchange_rate' => DecimalCast::class . ':6',
        'valuation_difference_amount' => MoneyCast::class . ':currency,4',
        'occurred_at' => 'datetime',
    ];

    /** @return BelongsTo<ArticleVariant, $this> */
    public function variant(): BelongsTo {
        return $this->belongsTo(ArticleVariant::class, 'article_variant_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<WarehouseBin, $this> */
    public function bin(): BelongsTo {
        return $this->belongsTo(WarehouseBin::class, 'bin_id');
    }

    /** @return BelongsTo<StockLot, $this> */
    public function lot(): BelongsTo {
        return $this->belongsTo(StockLot::class, 'stock_lot_id');
    }

    /** @return BelongsTo<StockSerial, $this> */
    public function serial(): BelongsTo {
        return $this->belongsTo(StockSerial::class, 'stock_serial_id');
    }

    /**
     * Nummern einer Bewegung über mehrere Stücke (MVP-1927); ein einzelnes Stück steht in `stock_serial_id`.
     *
     * @return BelongsToMany<StockSerial, $this>
     */
    public function serials(): BelongsToMany {
        return $this->belongsToMany(StockSerial::class, 'stock_movement_serials')->withTimestamps();
    }

    /**
     * Seriennummern der Bewegung für die Anzeige.
     *
     * @return list<string>
     */
    public function serialNumbers(): array {
        $numbers = $this->serials->pluck('serial_no');

        return array_values(($this->serial !== null ? $numbers->push($this->serial->serial_no) : $numbers)->unique()->all());
    }

    /** @return BelongsTo<\App\Models\Platform\User, $this> */
    public function actor(): BelongsTo {
        return $this->belongsTo(\App\Models\Platform\User::class, 'actor_user_id');
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo {
        return $this->morphTo();
    }
}
