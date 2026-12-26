<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFileVerdict.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Mail;

use App\Enums\Mail\MailTrustLevel;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Invoicing\IncomingEInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Echtheitsurteil der Mail, mit der eine Datei kam, je Datei-Hash (Feature
 * 214, MVP-2100). Enthält nur Hash, Stufe und Gründe als Schlüssel; ein
 * schlechteres Urteil ersetzt ein besseres, nie umgekehrt. Geschrieben nur
 * über {@see \App\Services\Mail\Trust\MailFileVerdicts}.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $sha256
 * @property MailTrustLevel $level
 * @property list<string>|null $reasons
 * @property Carbon $checked_at
 * @property int|null $incoming_einvoice_id
 * @property int|null $integration_inbox_item_id
 */
class MailFileVerdict extends Model {
    use BelongsToOrganization;

    protected $table = 'mail_file_verdicts';

    protected $fillable = [
        'organization_id',
        'sha256',
        'level',
        'reasons',
        'checked_at',
        'incoming_einvoice_id',
        'integration_inbox_item_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'level' => MailTrustLevel::class,
        'reasons' => 'array',
        'checked_at' => 'datetime',
    ];

    /** @return BelongsTo<IncomingEInvoice, $this> */
    public function incoming(): BelongsTo {
        return $this->belongsTo(IncomingEInvoice::class, 'incoming_einvoice_id');
    }

    /** @return BelongsTo<IntegrationInboxItem, $this> */
    public function inboxItem(): BelongsTo {
        return $this->belongsTo(IntegrationInboxItem::class, 'integration_inbox_item_id');
    }
}
