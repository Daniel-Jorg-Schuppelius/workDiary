<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CircularList.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Communication;

use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use Database\Factories\Communication\CircularListFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Benannter Verteiler der Rundschreiben (Feature 119, MVP-2068): gespeicherter
 * Kundenfilter, von Hand ergänzte und ausgenommene Kunden, Bereich der
 * Ansprechpartner. Nur Kunden — eine freie Adresse gibt es hier nicht.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property array<string, mixed>|null $filters
 * @property list<int>|null $included_customer_ids
 * @property list<int>|null $excluded_customer_ids
 * @property string|null $contact_area_key
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CircularList extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<CircularListFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'name',
        'filters',
        'included_customer_ids',
        'excluded_customer_ids',
        'contact_area_key',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'filters' => 'array',
        'included_customer_ids' => 'array',
        'excluded_customer_ids' => 'array',
    ];

    /**
     * Kreis in der Form der Rundschreiben-Filter; ein Rundschreiben übernimmt
     * ihn beim Anlegen, damit eine spätere Änderung des Verteilers einen
     * freigegebenen Entwurf nicht still verändert.
     *
     * @return array<string, mixed>
     */
    public function audienceFilters(): array {
        return array_filter([
            ...(array) ($this->filters ?? []),
            'include' => array_map('intval', (array) ($this->included_customer_ids ?? [])),
            'exclude' => array_map('intval', (array) ($this->excluded_customer_ids ?? [])),
            'area' => $this->contact_area_key,
        ], static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [] && $value !== false);
    }
}
