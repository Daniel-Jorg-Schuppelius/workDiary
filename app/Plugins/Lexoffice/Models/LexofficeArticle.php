<?php
/*
 * Created on   : Fri May 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeArticle.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\Lexoffice\Models;

use App\Casts\{MoneyCast, PercentageCast};
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Carbon;

/**
 * Lokaler Cache eines Lexoffice-Artikels (Service oder Produkt).
 *
 * @property int $id
 * @property int $organization_id
 * @property string $external_id
 * @property int|null $external_version
 * @property string $name
 * @property ?string $article_number
 * @property ?string $description
 * @property string $type
 * @property ?string $unit_name
 * @property \CommonToolkit\ValueObjects\Money|null $net_unit_price
 * @property \CommonToolkit\Enums\CurrencyCode $currency
 * @property \CommonToolkit\ValueObjects\Percentage|null $vat_rate
 * @property ?Carbon $synced_at
 * @property ?Carbon $archived_at
 * @property \CommonToolkit\ValueObjects\Money|null $gross_unit_price
 * @property string|null $gtin
 */
class LexofficeArticle extends Model {
    use BelongsToOrganization;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'external_id',
        'external_version',
        'name',
        'article_number',
        'gtin',
        'description',
        'note',
        'type',
        'unit_name',
        'net_unit_price',
        'gross_unit_price',
        'currency',
        'vat_rate',
        'leading_price',
        'synced_at',
        'archived_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'currency' => \CommonToolkit\Enums\CurrencyCode::class,
        'external_version' => 'integer',
        'net_unit_price' => MoneyCast::class . ':currency,4',
        'gross_unit_price' => MoneyCast::class . ':currency,4',
        'vat_rate' => PercentageCast::class . ':2',
        'synced_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder {
        return $query->whereNull('archived_at');
    }

    /**
     * Lokale IDs zu Lexoffice-Artikel-IDs einer Organisation (leere IDs zählen nicht).
     *
     * @param  list<string>  $externalIds
     * @return array<string, int>
     */
    public static function idsByExternalId(int $organizationId, array $externalIds): array {
        $externalIds = array_values(array_unique(array_filter($externalIds, static fn (string $id): bool => $id !== '')));
        if ($externalIds === []) {
            return [];
        }

        return self::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereIn('external_id', $externalIds)
            ->pluck('id', 'external_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
