<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SenderBankFingerprint.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Mail;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bankverbindung, die ein Absender in einer Mail genannt hat (Feature 214,
 * MVP-2060) — nur als Fingerabdruck mit Schlüssel und die letzten vier
 * Stellen, nie die IBAN. Geschrieben wird nur über
 * {@see \App\Services\Mail\Trust\SenderBankFingerprints}.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $sender_email
 * @property string $sender_email_hash
 * @property string $fingerprint
 * @property string $key_id
 * @property string $iban_last4
 * @property bool $is_change
 * @property Carbon $first_seen_at
 * @property int|null $verified_user_id
 * @property Carbon|null $verified_at
 */
class SenderBankFingerprint extends Model {
    use BelongsToOrganization;

    protected $table = 'sender_bank_fingerprints';

    protected $fillable = [
        'organization_id',
        'sender_email',
        'sender_email_hash',
        'fingerprint',
        'key_id',
        'iban_last4',
        'is_change',
        'first_seen_at',
        'verified_user_id',
        'verified_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'sender_email' => 'encrypted',
        'is_change' => 'boolean',
        'first_seen_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function verifiedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'verified_user_id');
    }
}
