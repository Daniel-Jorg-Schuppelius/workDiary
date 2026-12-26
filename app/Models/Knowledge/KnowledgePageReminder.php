<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgePageReminder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Knowledge;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Erinnerung an fällige Pflichtlektüre (Feature 191, MVP-2077): je Person,
 * Seite und freigegebener Fassung höchstens eine. Der eindeutige Schlüssel ist
 * zugleich die Sperre gegen einen parallelen Lauf; eine neue Fassung mit
 * neuer Frist erinnert wieder.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $knowledge_page_id
 * @property int $user_id
 * @property int $version
 * @property Carbon $due_on
 * @property Carbon $reminded_at
 */
class KnowledgePageReminder extends Model {
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'knowledge_page_id',
        'user_id',
        'version',
        'due_on',
        'reminded_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'version' => 'integer',
        'due_on' => 'date',
        'reminded_at' => 'datetime',
    ];
}
