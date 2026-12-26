<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlock.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Invoicing;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid, Searchable};
use App\Models\Invoicing\Scopes\SharedTextBlockScope;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Textbaustein für Belege und Mails (Feature 186, MVP-2007): ein fester Text
 * je Position, in jeder Belegsprache, mit Platzhaltern aus dem Katalog
 * {@see \App\Services\Invoicing\TextBlocks\TextPlaceholders}. Änderungen gelten
 * ab dem nächsten Beleg — vorbelegte Texte sind Kopien.
 *
 * Persönliche Mailvorlagen (MVP-2090) tragen eine Eigentümerin; sie bleiben
 * über den globalen Scope {@see SharedTextBlockScope} aus Verwaltung, Export
 * und Belegen heraus.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $owner_user_id persönliche Mailvorlage; leer = gemeinsam
 * @property string $key
 * @property string $name
 * @property TextBlockSlot $slot
 * @property list<string> $document_kinds Werte aus {@see TextBlockDocument}
 * @property array<string, string> $texts Sprache → Text
 * @property int|null $dunning_level Mahnstufe; leer = alle Stufen
 * @property bool $is_default beim Anlegen des Belegs vorbelegen
 * @property bool $is_active
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TextBlock extends Model {
    use Auditable {
        auditRedact as private baseAuditRedact;
    }
    use BelongsToOrganization;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasSqid;
    use Searchable;

    protected $fillable = [
        'organization_id',
        'owner_user_id',
        'key',
        'name',
        'slot',
        'document_kinds',
        'texts',
        'dunning_level',
        'is_default',
        'is_active',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'slot' => TextBlockSlot::class,
        'document_kinds' => 'array',
        'texts' => 'array',
        'dunning_level' => 'integer',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_default' => false,
        'is_active' => true,
        'sort_order' => 0,
    ];

    protected static function booted(): void {
        static::addGlobalScope(new SharedTextBlockScope);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function isPersonal(): bool {
        return $this->owner_user_id !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return list<TextBlockDocument> */
    public function documents(): array {
        return array_values(array_filter(array_map(
            static fn (mixed $value): ?TextBlockDocument => TextBlockDocument::tryFrom((string) $value),
            (array) $this->document_kinds,
        )));
    }

    public function appliesTo(TextBlockDocument $document): bool {
        return in_array($document->value, (array) $this->document_kinds, true);
    }

    /** Text in der Belegsprache, sonst in der Sprache der Organisation; null ohne beide. */
    public function textFor(string $locale, ?string $fallback = null): ?string {
        foreach (array_filter([$locale, $fallback]) as $candidate) {
            $text = trim((string) ($this->texts[$candidate] ?? ''));
            if ($text !== '') {
                return $text;
            }
        }

        return null;
    }

    /**
     * Mailvorlagen sind Mailtext: Die Änderung wird protokolliert, der Inhalt nicht.
     *
     * @return array<int, string>
     */
    protected function auditRedact(): array {
        return $this->appliesTo(TextBlockDocument::Email) ? [...$this->baseAuditRedact(), 'texts'] : $this->baseAuditRedact();
    }

    /** @return list<string> */
    protected function searchableColumns(): array {
        return ['name', 'key'];
    }
}
