<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Knowledge;

use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use Database\Factories\Knowledge\KnowledgeSourceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Fachquelle des Wissens-Radars (Feature 191, MVP-2078): ein RSS- oder
 * Atom-Feed mit Herausgeber und optionalen Schlagworten. Ohne Schlagworte
 * zählt jeder Beitrag, sonst nur Beiträge, die eines davon nennen. Vorschläge
 * aus einem Branchenprofil tragen `profile_key` und kommen abgeschaltet an.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $publisher
 * @property string $feed_url
 * @property list<string>|null $keywords
 * @property bool $is_active
 * @property string|null $profile_key
 * @property Carbon|null $last_fetched_at
 * @property Carbon|null $last_success_at
 * @property string|null $last_error
 * @property int $failure_count
 * @property int|null $created_by
 * @property int|null $updated_by
 */
class KnowledgeSource extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<KnowledgeSourceFactory> */
    use HasFactory;
    use HasSqid;

    public const int MAX_KEYWORDS = 30;

    protected $fillable = [
        'organization_id',
        'publisher',
        'feed_url',
        'keywords',
        'is_active',
        'profile_key',
        'last_fetched_at',
        'last_success_at',
        'last_error',
        'failure_count',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'keywords' => 'array',
        'is_active' => 'boolean',
        'last_fetched_at' => 'datetime',
        'last_success_at' => 'datetime',
        'failure_count' => 'integer',
    ];

    /** @return HasMany<KnowledgeSourceHit, $this> */
    public function hits(): HasMany {
        return $this->hasMany(KnowledgeSourceHit::class);
    }

    /** @return list<string> */
    public function keywordList(): array {
        return array_values(array_filter(array_map(static fn (mixed $word): string => trim((string) $word), $this->keywords ?? []), static fn (string $word): bool => $word !== ''));
    }
}
