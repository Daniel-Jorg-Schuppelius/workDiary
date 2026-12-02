<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StockCountLine.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Inventory;

use App\Enums\Inventory\{OwnershipType, StockState};
use App\Models\Article\ArticleVariant;
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zählzeile einer Inventur (Feature 048, MVP-069). Mandantengrenze transitiv
 * über {@see StockCount}. Eine Zeile je Variante, Zustand, Eigentum, Charge und
 * Lagerplatz (MVP-1884); Zeilen ohne Charge und Platz sind der Bestand „ohne
 * Charge/ohne Platz“ — so auch alle Zeilen älterer Zählungen.
 *
 * @property int $id
 * @property int $stock_count_id
 * @property StockState $stock_state
 * @property OwnershipType $ownership_type
 * @property string|null $owner_ref
 * @property int|null $stock_lot_id
 * @property int|null $bin_id
 * @property numeric-string $book_qty
 * @property numeric-string|null $counted_qty
 * @property bool $applied
 * @property int|null $counted_by
 */
class StockCountLine extends Model {
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    protected $fillable = [
        'stock_count_id',
        'article_variant_id',
        'stock_lot_id',
        'bin_id',
        'stock_state',
        'ownership_type',
        'owner_ref',
        'book_qty',
        'counted_qty',
        'applied',
        'counted_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'stock_state' => StockState::class,
        'ownership_type' => OwnershipType::class,
        'book_qty' => 'decimal:4',
        'counted_qty' => 'decimal:4',
        'applied' => 'boolean',
    ];

    /**
     * Differenz counted − book; null solange nicht gezählt. `$correctedElsewhere`: was andere Inventuren seit dem
     * Einfrieren an diesem Bestand schon gebucht haben ({@see \App\Services\Inventory\StocktakeService::correctedElsewhere()}).
     *
     * @param numeric-string $correctedElsewhere
     * @return numeric-string|null
     */
    public function difference(string $correctedElsewhere = '0'): ?string {
        if ($this->counted_qty === null) {
            return null;
        }

        return bcsub(bcsub($this->counted_qty, $this->book_qty, 4), $correctedElsewhere, 4);
    }

    /** @return BelongsTo<StockCount, $this> */
    public function count(): BelongsTo {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    /** @return BelongsTo<ArticleVariant, $this> */
    public function variant(): BelongsTo {
        return $this->belongsTo(ArticleVariant::class, 'article_variant_id');
    }

    /** @return BelongsTo<StockLot, $this> */
    public function lot(): BelongsTo {
        return $this->belongsTo(StockLot::class, 'stock_lot_id');
    }

    /** @return BelongsTo<WarehouseBin, $this> */
    public function bin(): BelongsTo {
        return $this->belongsTo(WarehouseBin::class, 'bin_id');
    }
}
