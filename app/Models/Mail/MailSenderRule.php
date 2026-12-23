<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSenderRule.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Mail;

use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Regel Absender → Kunde im Mail-Eingang (Feature 215, MVP-2061): entsteht,
 * wenn jemand eine automatische Ablage zurücknimmt und den richtigen Kunden
 * nennt. Die Adresse ist normalisiert; der Eingang schlägt den Kunden danach
 * als Treffer über den Absender vor.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $sender_email
 * @property int $customer_id
 * @property int|null $created_by
 */
class MailSenderRule extends Model {
    use BelongsToOrganization;
    use HasSqid;

    /** Grund des Kandidaten im Mail-Eingang, neben `email` des Kundenprofils. */
    public const string REASON = 'sender_rule';

    protected $fillable = ['organization_id', 'sender_email', 'customer_id', 'created_by'];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }
}
