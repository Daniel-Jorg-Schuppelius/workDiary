<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestion.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\WorkQueue;

use App\Enums\WorkQueue\{WorkQuestionAnswer, WorkQuestionStatus};
use App\Models\Concerns\{BelongsToOrganization, HasJournal, HasSqid};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use Carbon\CarbonInterface;
use Database\Factories\WorkQueue\WorkQuestionFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, MorphTo};
use Illuminate\Support\Carbon;

/**
 * Interne Frage an eine Person am Vorgang (Feature 179, MVP-2057). Die
 * gefragte Person (`addressee_user_id`) antwortet mit Ja, Nein oder Notiz,
 * gibt weiter oder schiebt auf später. Sehen dürfen fragende und gefragte
 * Person sowie ihre Vertretung, solange sie den Vorgang selbst sehen
 * ({@see \App\Policies\WorkQueue\WorkQuestionPolicy}). Verlauf im Journal
 * `work_question_events`, ohne Fragetext.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $subject_type
 * @property int $subject_id
 * @property int $addressee_user_id
 * @property string $question
 * @property WorkQuestionStatus $status
 * @property WorkQuestionAnswer|null $answer_kind
 * @property string|null $answer
 * @property int|null $answerer_user_id
 * @property Carbon|null $answered_at
 * @property Carbon|null $snoozed_until
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WorkQuestion extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<WorkQuestionFactory> */
    use HasFactory;
    use HasJournal;
    use HasSqid;

    /** @var array<class-string<Model>, string> Vorgänge, an denen sich fragen lässt → Route ihrer Seite */
    public const array SUBJECTS = [DiaryEntry::class => 'diary.show'];

    protected static string $journalClass = WorkQuestionEvent::class;

    protected $fillable = [
        'organization_id',
        'subject_type',
        'subject_id',
        'addressee_user_id',
        'question',
        'status',
        'answer_kind',
        'answer',
        'answerer_user_id',
        'answered_at',
        'snoozed_until',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => WorkQuestionStatus::class,
        'answer_kind' => WorkQuestionAnswer::class,
        'answered_at' => 'datetime',
        'snoozed_until' => 'datetime',
    ];

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function addressee(): BelongsTo {
        return $this->belongsTo(User::class, 'addressee_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function answerer(): BelongsTo {
        return $this->belongsTo(User::class, 'answerer_user_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void {
        $query->where('status', WorkQuestionStatus::Open->value);
    }

    /**
     * Offen und nicht auf später geschoben — was im Arbeitsvorrat steht.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaiting(Builder $query, CarbonInterface $now): void {
        $query->where('status', WorkQuestionStatus::Open->value)
            ->where(static fn (Builder $q) => $q->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', $now));
    }

    public function isOpen(): bool {
        return $this->status === WorkQuestionStatus::Open;
    }

    public function isSnoozed(CarbonInterface $now): bool {
        return $this->isOpen() && $this->snoozed_until !== null && $this->snoozed_until->greaterThan($now);
    }

    /** Beteiligt ist, wer gefragt hat, gefragt ist oder geantwortet hat. */
    public function involves(int $userId): bool {
        return in_array($userId, array_filter([(int) $this->created_by, (int) $this->addressee_user_id, (int) $this->answerer_user_id]), true);
    }
}
