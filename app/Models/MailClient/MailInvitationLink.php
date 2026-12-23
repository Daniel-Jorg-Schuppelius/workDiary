<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitationLink.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\MailInvitationResponse;
use App\Models\Calendar\Event;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Platform\User;
use CommonToolkit\Helper\Data\CryptoHelper;
use Database\Factories\MailClient\MailInvitationLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Beantwortete Einladung einer Person (MVP-2085): UID (als Hash), Instanz,
 * Organisator und zuletzt übernommene SEQUENCE. Nur ein Link, dessen
 * Organisator der Absender einer späteren Mail ist, erlaubt dieser Mail, den
 * Termin zu ändern; die UID allein findet nie einen eigenen Termin.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $attendee_user_id
 * @property int|null $event_id
 * @property int|null $mail_account_id
 * @property string $uid_hash
 * @property string $recurrence_key
 * @property string $organizer_address
 * @property int $sequence
 * @property MailInvitationResponse $response
 * @property Carbon|null $responded_at
 * @property Carbon|null $cancelled_at
 * @property array{organizer_name?: string|null, location?: string|null, online_url?: string|null, online_provider?: string|null}|null $details
 */
class MailInvitationLink extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<MailInvitationLinkFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'attendee_user_id',
        'event_id',
        'mail_account_id',
        'uid_hash',
        'recurrence_key',
        'organizer_address',
        'sequence',
        'response',
        'responded_at',
        'cancelled_at',
        'details',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'sequence' => 'integer',
        'response' => MailInvitationResponse::class,
        'responded_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'details' => 'encrypted:array',
    ];

    /** UID als Schlüssel: Groß- und Kleinschreibung zählen (RFC 5545), Leerraum nicht. */
    public static function uidHash(string $uid): string {
        return (string) CryptoHelper::hash(trim($uid));
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function attendee(): BelongsTo {
        return $this->belongsTo(User::class, 'attendee_user_id');
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }
}
