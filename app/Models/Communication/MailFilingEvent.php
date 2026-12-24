<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingEvent.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Communication;

use App\Models\Journal\JournalEntry;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Protokoll „Automatisch abgelegt“ (Feature 215, MVP-2061): Probelauf,
 * Ablage, gesehen, zurückgenommen, eine gemerkte Regel Absender → Kunde und
 * das Verschieben auf dem Server.
 * Die Nutzlast nennt IDs, Grund und Urteile, nie den Mailtext. Labels unter
 * `journal.communication.<event>`.
 */
class MailFilingEvent extends JournalEntry {
    public const string SIMULATED = 'mail_filing.simulated';

    public const string FILED = 'mail_filing.filed';

    public const string ACKNOWLEDGED = 'mail_filing.acknowledged';

    public const string UNDONE = 'mail_filing.undone';

    public const string RULE_SAVED = 'mail_filing.rule_saved';

    /** Phase 209 (MVP-2110): auf dem Server in den Ordner der zuständigen Person verschoben bzw. beim Zurücknehmen zurück. */
    public const string MOVED = 'mail_filing.moved';

    public const string MOVE_FAILED = 'mail_filing.move_failed';

    public const string MOVED_BACK = 'mail_filing.moved_back';

    public $timestamps = false;

    protected $table = 'mail_filing_events';

    protected $fillable = ['mail_filing_id', 'event', 'actor_user_id', 'payload', 'occurred_at'];

    /** @var array<string, string> */
    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'datetime',
    ];

    /** @var array<string, string|null> */
    protected static array $journalColumns = ['occurred_at' => 'occurred_at'];

    /** @return BelongsTo<MailFiling, $this> */
    public function subject(): BelongsTo {
        return $this->belongsTo(MailFiling::class, 'mail_filing_id');
    }
}
