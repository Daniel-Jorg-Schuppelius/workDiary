<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSourceHit.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceHitStatus;
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Database\Factories\Knowledge\KnowledgeSourceHitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Treffer des Wissens-Radars (Feature 191, MVP-2078): ein Beitrag einer
 * Fachquelle nennt ein Schlagwort einer Wissensseite. Offene Treffer machen
 * die Prüfung der Seite fällig. Titel, Zusammenfassung und Herausgeber sind
 * zum Zeitpunkt des Abrufs eingefroren (Klartext aus dem Feed, nie Markup);
 * der Link ist nur gesetzt, wenn er ein öffentliches http(s)-Ziel ist.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $knowledge_source_id
 * @property int $knowledge_page_id
 * @property string $item_hash
 * @property string $title
 * @property string|null $url
 * @property string $publisher
 * @property string|null $summary
 * @property list<string>|null $matched_keywords
 * @property Carbon|null $published_at
 * @property KnowledgeSourceHitStatus $status
 * @property int|null $decided_user_id
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 * @property-read KnowledgeSource|null $source
 * @property-read KnowledgePage|null $page
 */
class KnowledgeSourceHit extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<KnowledgeSourceHitFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'knowledge_source_id',
        'knowledge_page_id',
        'item_hash',
        'title',
        'url',
        'publisher',
        'summary',
        'matched_keywords',
        'published_at',
        'status',
        'decided_user_id',
        'decided_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'matched_keywords' => 'array',
        'published_at' => 'datetime',
        'status' => KnowledgeSourceHitStatus::class,
        'decided_at' => 'datetime',
    ];

    /** @return BelongsTo<KnowledgeSource, $this> */
    public function source(): BelongsTo {
        return $this->belongsTo(KnowledgeSource::class, 'knowledge_source_id');
    }

    /** @return BelongsTo<KnowledgePage, $this> */
    public function page(): BelongsTo {
        return $this->belongsTo(KnowledgePage::class, 'knowledge_page_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo {
        return $this->belongsTo(User::class, 'decided_user_id');
    }

    public function isOpen(): bool {
        return $this->status === KnowledgeSourceHitStatus::Open;
    }
}
