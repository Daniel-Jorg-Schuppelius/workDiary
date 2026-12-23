<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustEvent.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Mail;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Journal\JournalEntry;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal der Echtheitsprüfung (Feature 214, MVP-2059/2060): gesperrter
 * Anhang freigegeben, Bankverbindung telefonisch geprüft, rotes Urteil an
 * einer Eingangsrechnung für die Zahlung freigegeben (MVP-2096). Die Nutzlast nennt
 * Anhangsschlüssel, Gründe, Absenderdomain und die letzten vier Stellen —
 * nie Betreff, Text, Dateiname oder IBAN. Bleibt stehen, wenn der Fall
 * gelöscht wird. Labels unter `journal.mail.<event>`.
 */
class MailTrustEvent extends JournalEntry {
    use BelongsToOrganization;

    public const string ATTACHMENT_RELEASED = 'attachment.released';

    public const string IBAN_VERIFIED = 'iban.verified';

    /** Rotes Urteil an einer Eingangsrechnung für die Zahlung freigegeben (MVP-2096); ohne Inbox-Fall, mit `incoming_einvoice_id`. */
    public const string INVOICE_RELEASED = 'invoice.released';

    public $timestamps = false;

    protected $table = 'mail_trust_events';

    protected $fillable = ['organization_id', 'integration_inbox_item_id', 'incoming_einvoice_id', 'event', 'actor_user_id', 'payload', 'occurred_at'];

    /** @var array<string, string> */
    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'datetime',
    ];

    /** @var array<string, string|null> */
    protected static array $journalColumns = ['occurred_at' => 'occurred_at'];

    /** @return BelongsTo<IntegrationInboxItem, $this> */
    public function subject(): BelongsTo {
        return $this->belongsTo(IntegrationInboxItem::class, 'integration_inbox_item_id');
    }
}
