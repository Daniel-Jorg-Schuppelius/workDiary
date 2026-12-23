<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountEvent.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\MailAccountEventKind;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Journal\JournalEntry;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Journal eines Mailclient-Kontos (Feature 209): verbunden, getrennt,
 * Freigaben, Abgleichfehler. Nie Betreff, Adressen, Text oder Geheimnisse.
 */
class MailAccountEvent extends JournalEntry {
    use BelongsToOrganization;

    /** Schlüssel, die auf Mailinhalt oder Geheimnisse deuten — im Journal verboten. */
    private const array FORBIDDEN_KEYS = ['subject', 'body', 'body_text', 'body_html', 'snippet', 'from', 'to', 'cc', 'bcc', 'password', 'token', 'access_token', 'refresh_token'];

    public $timestamps = false;

    protected $table = 'mail_account_events';

    protected $fillable = ['organization_id', 'mail_account_id', 'event', 'actor_user_id', 'payload', 'occurred_at'];

    /** @var array<string, string> */
    protected $casts = [
        'event' => MailAccountEventKind::class,
        'payload' => 'array',
        'occurred_at' => 'datetime',
    ];

    /** @var array<string, string|null> */
    protected static array $journalColumns = ['occurred_at' => 'occurred_at'];

    /** @return BelongsTo<MailAccount, $this> */
    public function subject(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    protected static function validateEntry(string $event, array $payload): void {
        $forbidden = array_intersect(array_map('strtolower', array_keys($payload)), self::FORBIDDEN_KEYS);
        if ($forbidden !== []) {
            throw new InvalidArgumentException('Mailinhalt gehört nicht ins Kontojournal: ' . implode(', ', $forbidden));
        }
    }
}
