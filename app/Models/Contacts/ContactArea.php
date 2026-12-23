<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactArea.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Contacts;

use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use Database\Factories\Contacts\ContactAreaFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;

/**
 * Bereich eines Ansprechpartners (Feature 217, MVP-2066), etwa Buchhaltung,
 * Lohn oder Rechnungen. Der Schlüssel steht in den Einträgen der
 * Ansprechpartner und bleibt nach dem Anlegen fest; abgeschaltete Bereiche
 * wählen keine Empfänger mehr.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $key
 * @property string $label
 * @property bool $is_active
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ContactArea extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<ContactAreaFactory> */
    use HasFactory;
    use HasSqid;

    /** Empfänger des Rechnungsversands und der Mahnungen. */
    public const string INVOICES = 'invoices';

    /** Vorauswahl beim Anfordern und Erinnern von Unterlagen. */
    public const string ACCOUNTING = 'accounting';

    protected $fillable = [
        'organization_id',
        'key',
        'label',
        'is_active',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrdered(Builder $query): Builder {
        return $query->orderBy('sort_order')->orderBy('label')->orderBy('id');
    }
}
