<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionEvent.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\WorkQueue;

use App\Models\Journal\JournalEntry;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Lang;

/**
 * Verlauf einer Frage (Feature 179, MVP-2057): gestellt, beantwortet,
 * weitergegeben, auf später geschoben, zurückgezogen. Die Nutzlast nennt nur
 * Personen-IDs, die Antwortart und den Anlass einer Weitergabe (`cause`,
 * MVP-2106), nie Frage- oder Antworttext. Labels unter
 * `journal.work-queue.<event>`, eine Weitergabe mit Anlass unter
 * `journal.work-queue.question.forwarded_<cause>`.
 */
class WorkQuestionEvent extends JournalEntry {
    public const string ASKED = 'question.asked';

    public const string ANSWERED = 'question.answered';

    public const string FORWARDED = 'question.forwarded';

    public const string SNOOZED = 'question.snoozed';

    public const string WITHDRAWN = 'question.withdrawn';

    public $timestamps = false;

    protected $table = 'work_question_events';

    protected $fillable = ['work_question_id', 'event', 'actor_user_id', 'payload', 'occurred_at'];

    /** @var array<string, string> */
    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'datetime',
    ];

    /** @var array<string, string|null> */
    protected static array $journalColumns = ['occurred_at' => 'occurred_at'];

    public function label(): string {
        $cause = $this->payloadData()['cause'] ?? null;
        $key = 'journal.work-queue.question.forwarded_' . (is_string($cause) ? $cause : '');
        if ($this->getAttribute('event') === self::FORWARDED && is_string($cause) && Lang::has($key)) {
            return (string) __($key);
        }

        return parent::label();
    }

    /** @return BelongsTo<WorkQuestion, $this> */
    public function subject(): BelongsTo {
        return $this->belongsTo(WorkQuestion::class, 'work_question_id');
    }
}
