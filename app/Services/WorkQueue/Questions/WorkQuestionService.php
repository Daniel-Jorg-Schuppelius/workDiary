<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\WorkQueue\Questions;

use App\Enums\Notification\NotificationEvent;
use App\Enums\WorkQueue\{WorkQuestionAnswer, WorkQuestionStatus};
use App\Models\Platform\User;
use App\Models\Scopes\OrganizationScope;
use App\Models\WorkQueue\{WorkQuestion, WorkQuestionEvent};
use App\Services\Concerns\AssertsValidatedTransition;
use App\Services\Notification\NotificationDispatcher;
use App\Support\{MorphMap, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;

/**
 * Fragen an eine Person am Vorgang (Feature 179, MVP-2057): stellen,
 * beantworten (Ja, Nein, Notiz), weitergeben, auf später schieben,
 * zurückziehen. Benachrichtigt wird über den Dispatcher; der Text nennt nur
 * die fragende bzw. antwortende Person, nie Frage, Antwort oder Kundendaten.
 */
final class WorkQuestionService {
    use AssertsValidatedTransition;

    /** Anlass im Journal einer Weitergabe beim Austritt bzw. bei der endgültigen Übergabe (MVP-2106). */
    public const string CAUSE_OFFBOARDING = 'offboarding';

    public const string CAUSE_HANDOVER = 'handover';

    public function __construct(private readonly NotificationDispatcher $notifier) {}

    /** Verweis `alias:sqid` auf einen Vorgang, wie ihn Formular und Adresse tragen. */
    public static function reference(Model $subject): string {
        return $subject->getMorphClass() . ':' . $subject->getRouteKey();
    }

    /** Vorgang hinter einem Verweis — nur zugelassene Arten, nur in der Organisation und nur, was der Betrachter sieht. */
    public function resolveSubject(string $reference, User $viewer, int $organizationId): ?Model {
        [$alias, $key] = array_pad(explode(':', $reference, 2), 2, '');
        $class = MorphMap::classFor($alias);
        if ($class === null || ! array_key_exists($class, WorkQuestion::SUBJECTS) || $key === '') {
            return null;
        }
        $prototype = new $class;
        $subject = $prototype->resolveRouteBinding($key);
        if (! $subject instanceof Model || (int) $subject->getAttribute('organization_id') !== $organizationId) {
            return null;
        }

        return Gate::forUser($viewer)->allows('view', $subject) ? $subject : null;
    }

    public static function subjectUrl(Model $subject): ?string {
        $route = WorkQuestion::SUBJECTS[$subject::class] ?? null;

        return $route !== null ? route($route, $subject) : null;
    }

    public static function subjectTitle(?Model $subject): string {
        $title = $subject?->getAttribute('title') ?? $subject?->getAttribute('name');

        return is_string($title) && trim($title) !== '' ? $title : (string) __('work_questions.subject_untitled');
    }

    /**
     * @throws ValidationException wenn die gefragte Person den Vorgang nicht öffnen kann
     */
    public function ask(Model $subject, User $asker, User $addressee, string $question): WorkQuestion {
        $this->assertCanBeAsked($subject, $asker, $addressee, 'addressee');

        $created = DB::transaction(function () use ($subject, $asker, $addressee, $question): WorkQuestion {
            $created = WorkQuestion::query()->create([
                'organization_id' => (int) $subject->getAttribute('organization_id'),
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => (int) $subject->getKey(),
                'addressee_user_id' => (int) $addressee->id,
                'question' => trim($question),
                'status' => WorkQuestionStatus::Open,
                'created_by' => (int) $asker->id,
            ]);
            $created->record(WorkQuestionEvent::ASKED, ['addressee_user_id' => (int) $addressee->id], $asker);

            return $created;
        });

        DB::afterCommit(fn () => $this->notifyAsked($created, $asker, $addressee));

        return $created;
    }

    public function answer(WorkQuestion $question, User $actor, WorkQuestionAnswer $kind, ?string $text): WorkQuestion {
        $text = $text !== null && trim($text) !== '' ? trim($text) : null;
        if ($kind->requiresText() && $text === null) {
            throw ValidationException::withMessages(['answer' => (string) __('work_questions.error.note_required')]);
        }

        $answered = DB::transaction(function () use ($question, $actor, $kind, $text): WorkQuestion {
            $locked = WorkQuestion::query()->whereKey($question->getKey())->lockForUpdate()->firstOrFail();
            $this->assertValidatedTransition($locked->status, WorkQuestionStatus::Answered, 'work_questions.error.not_open');
            $locked->update([
                'status' => WorkQuestionStatus::Answered,
                'answer_kind' => $kind,
                'answer' => $text,
                'answerer_user_id' => (int) $actor->id,
                'answered_at' => now(),
                'snoozed_until' => null,
            ]);
            $payload = ['answer_kind' => $kind->value];
            if ((int) $actor->id !== (int) $locked->addressee_user_id) {
                $payload['on_behalf_of_user_id'] = (int) $locked->addressee_user_id;
            }
            $locked->record(WorkQuestionEvent::ANSWERED, $payload, $actor);

            return $locked;
        });

        DB::afterCommit(fn () => $this->notifyAnswered($answered, $actor));

        return $answered;
    }

    /**
     * @throws ValidationException wenn die neue Person schon gefragt ist oder den Vorgang nicht öffnen kann
     */
    public function forward(WorkQuestion $question, User $actor, User $to): WorkQuestion {
        $subject = $question->subject;
        if (! $subject instanceof Model) {
            throw ValidationException::withMessages(['forward_to' => (string) __('work_questions.error.subject_missing')]);
        }
        if ((int) $to->id === (int) $question->addressee_user_id) {
            throw ValidationException::withMessages(['forward_to' => (string) __('work_questions.error.same_person')]);
        }
        $this->assertCanBeAsked($subject, $actor, $to, 'forward_to');

        $forwarded = DB::transaction(function () use ($question, $actor, $to): WorkQuestion {
            $locked = WorkQuestion::query()->whereKey($question->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['status' => (string) __('work_questions.error.not_open')]);
            }
            $from = (int) $locked->addressee_user_id;
            $locked->update(['addressee_user_id' => (int) $to->id, 'snoozed_until' => null]);
            $locked->record(WorkQuestionEvent::FORWARDED, ['from_user_id' => $from, 'to_user_id' => (int) $to->id], $actor);

            return $locked;
        });

        DB::afterCommit(fn () => $this->notifyAsked($forwarded, $actor, $to));

        return $forwarded;
    }

    /**
     * Offene Fragen an $member gehen an die Nachfolge — beim Austritt und bei der
     * endgültigen Übergabe (MVP-2106). Weitergegeben wird nur, was die Nachfolge
     * beantworten kann: Sie sieht den Vorgang und hat die Frage nicht selbst
     * gestellt. Der Rest bleibt bei $member und zählt weiter mit. Anders als
     * {@see forward()} darf die handelnde Person selbst die Nachfolge sein.
     *
     * @return int weitergegebene Fragen
     */
    public function handOverAddressed(User $member, User $successor, User $actor): int {
        $cause = $member->left_at !== null ? self::CAUSE_OFFBOARDING : self::CAUSE_HANDOVER;
        $ids = WorkQuestion::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', (int) $member->organization_id)
            ->where('addressee_user_id', (int) $member->id)
            ->open()
            ->orderBy('id')
            ->pluck('id');

        $moved = 0;
        foreach ($ids as $id) {
            $question = DB::transaction(function () use ($id, $member, $successor, $actor, $cause): ?WorkQuestion {
                $locked = WorkQuestion::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($id)->lockForUpdate()->first();
                if ($locked === null || ! $locked->isOpen() || (int) $locked->addressee_user_id !== (int) $member->id
                    || (int) $locked->created_by === (int) $successor->id) {
                    return null;
                }
                $subject = $locked->subject;
                if (! $subject instanceof Model || $this->cannotAnswer($subject, $successor) !== null) {
                    return null;
                }
                $locked->update(['addressee_user_id' => (int) $successor->id, 'snoozed_until' => null]);
                $locked->record(WorkQuestionEvent::FORWARDED, ['from_user_id' => (int) $member->id, 'to_user_id' => (int) $successor->id, 'cause' => $cause], $actor);

                return $locked;
            });
            if ($question === null) {
                continue;
            }
            $moved++;
            if ((int) $successor->id !== (int) $actor->id) {
                DB::afterCommit(function () use ($question, $successor): void {
                    $asker = User::query()->find((int) $question->created_by);
                    if ($asker instanceof User) {
                        $this->notifyAsked($question, $asker, $successor);
                    }
                });
            }
        }

        return $moved;
    }

    /** „Später“: bis zum Beginn des nächsten Ortstags der handelnden Person aus dem Arbeitsvorrat. */
    public function snooze(WorkQuestion $question, User $actor): WorkQuestion {
        $until = CarbonImmutable::now(Tz::ofUser($actor))->addDay()->startOfDay()->utc();

        return DB::transaction(function () use ($question, $actor, $until): WorkQuestion {
            $locked = WorkQuestion::query()->whereKey($question->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['status' => (string) __('work_questions.error.not_open')]);
            }
            $locked->update(['snoozed_until' => $until]);
            $locked->record(WorkQuestionEvent::SNOOZED, ['until' => $until->toIso8601String()], $actor);

            return $locked;
        });
    }

    public function withdraw(WorkQuestion $question, User $actor): WorkQuestion {
        return DB::transaction(function () use ($question, $actor): WorkQuestion {
            $locked = WorkQuestion::query()->whereKey($question->getKey())->lockForUpdate()->firstOrFail();
            $this->assertValidatedTransition($locked->status, WorkQuestionStatus::Withdrawn, 'work_questions.error.not_open');
            $locked->update(['status' => WorkQuestionStatus::Withdrawn, 'snoozed_until' => null]);
            $locked->record(WorkQuestionEvent::WITHDRAWN, [], $actor);

            return $locked;
        });
    }

    /**
     * Fragen am Vorgang, die der Betrachter sehen darf — offene zuerst.
     *
     * @return Collection<int, WorkQuestion>
     */
    public function visibleFor(Model $subject, User $viewer): Collection {
        $gate = Gate::forUser($viewer);

        return WorkQuestion::query()
            ->where('organization_id', (int) $subject->getAttribute('organization_id'))
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', (int) $subject->getKey())
            ->with(['addressee:id,name', 'asker:id,name', 'answerer:id,name'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [WorkQuestionStatus::Open->value])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->each(static fn (WorkQuestion $q) => $q->setRelation('subject', $subject))
            ->filter(static fn (WorkQuestion $q): bool => $gate->allows('view', $q))
            ->values();
    }

    private function assertCanBeAsked(Model $subject, User $actor, User $person, string $field): void {
        if ((int) $person->id === (int) $actor->id) {
            throw ValidationException::withMessages([$field => (string) __('work_questions.error.self')]);
        }
        $reason = $this->cannotAnswer($subject, $person);
        if ($reason !== null) {
            throw ValidationException::withMessages([$field => $reason]);
        }
    }

    /** Warum $person eine Frage zu $subject nicht bekommen kann; null, wenn sie es kann. */
    private function cannotAnswer(Model $subject, User $person): ?string {
        if ((int) $person->organization_id !== (int) $subject->getAttribute('organization_id') || $person->isDeactivated() || $person->isCustomer()) {
            return (string) __('work_questions.error.not_member');
        }
        if (! Gate::forUser($person)->allows('view', $subject)) {
            return (string) __('work_questions.error.cannot_see', ['name' => (string) $person->name]);
        }

        return null;
    }

    private function notifyAsked(WorkQuestion $question, User $from, User $addressee): void {
        $this->notifier->notify(NotificationEvent::WorkQuestionAsked, $question, $addressee, [
            'title' => (string) __('work_questions.notification.asked_title', ['name' => (string) $from->name]),
            'title_key' => 'work_questions.notification.asked_title',
            'title_params' => ['name' => (string) $from->name],
            'message' => (string) __('work_questions.notification.asked_message'),
            'message_key' => 'work_questions.notification.asked_message',
            'url' => route('work-questions.show', $question),
        ]);
    }

    private function notifyAnswered(WorkQuestion $question, User $actor): void {
        $asker = User::query()->find((int) $question->created_by);
        if (! $asker instanceof User || (int) $asker->id === (int) $actor->id) {
            return;
        }
        $this->notifier->notify(NotificationEvent::WorkQuestionAnswered, $question, $asker, [
            'title' => (string) __('work_questions.notification.answered_title', ['name' => (string) $actor->name]),
            'title_key' => 'work_questions.notification.answered_title',
            'title_params' => ['name' => (string) $actor->name],
            'message' => (string) __('work_questions.notification.answered_message'),
            'message_key' => 'work_questions.notification.answered_message',
            'url' => route('work-questions.show', $question),
        ]);
    }
}
