<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquiryForm.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Sales;

use App\Casts\FieldSchemaCast;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Invoicing\TextBlock;
use App\Models\Platform\Team;
use App\Services\Fields\FieldSchema;
use Database\Factories\Sales\WebInquiryFormFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;

/**
 * Anfrageformular der Website (Feature 219, MVP-2074): erreichbar über den
 * nicht erratbaren `public_key`, einbettbar nur auf den eingetragenen
 * Domains, aktiv nur mit Datenschutzhinweis. Eine Einsendung wird ein Lead
 * mit eingefrorenem Schema und Werten.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $public_key
 * @property FieldSchema $fields
 * @property int|null $team_id
 * @property int|null $confirmation_text_block_id
 * @property int|null $decline_text_block_id
 * @property string|null $privacy_notice
 * @property string|null $embed_origins
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WebInquiryForm extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<WebInquiryFormFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'name',
        'public_key',
        'fields',
        'team_id',
        'confirmation_text_block_id',
        'decline_text_block_id',
        'privacy_notice',
        'embed_origins',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /** @var list<string> */
    protected $hidden = ['public_key'];

    /** @var array<string, string> */
    protected $casts = [
        'fields' => FieldSchemaCast::class,
        'is_active' => 'boolean',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => false,
    ];

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<TextBlock, $this> */
    public function confirmationTextBlock(): BelongsTo {
        return $this->belongsTo(TextBlock::class, 'confirmation_text_block_id');
    }

    /** @return BelongsTo<TextBlock, $this> */
    public function declineTextBlock(): BelongsTo {
        return $this->belongsTo(TextBlock::class, 'decline_text_block_id');
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany {
        return $this->hasMany(Lead::class);
    }
}
