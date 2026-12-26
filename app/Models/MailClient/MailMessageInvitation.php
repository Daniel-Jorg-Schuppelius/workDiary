<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageInvitation.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\MailClient\MailMessageInvitationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kalenderteil einer Mail (MVP-2085), einmal beim Anbieter geholt. Gehört zum
 * Zwischenspeicher der Nachricht: verschlüsselt wie ihr Text und mit ihr
 * gelöscht. `calendar` null heißt geprüft, keine Einladung.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_message_id
 * @property string|null $calendar
 * @property string|null $method
 * @property Carbon $checked_at
 */
class MailMessageInvitation extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<MailMessageInvitationFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'mail_message_id',
        'calendar',
        'method',
        'checked_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'calendar' => 'encrypted',
        'checked_at' => 'datetime',
    ];

    /** @return BelongsTo<MailMessage, $this> */
    public function message(): BelongsTo {
        return $this->belongsTo(MailMessage::class, 'mail_message_id');
    }
}
