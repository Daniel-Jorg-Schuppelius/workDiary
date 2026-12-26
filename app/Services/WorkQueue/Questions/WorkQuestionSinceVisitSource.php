<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionSinceVisitSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\WorkQueue\Questions;

use App\Models\Platform\User;
use App\Models\WorkQueue\WorkQuestion;
use App\Services\Timeline\Contracts\SinceVisitSource;
use App\Services\Timeline\SinceVisit\SinceVisitGroup;
use App\Services\Timeline\TimelineItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * „Neu seit“ und „Während Sie weg waren“: Fragen am Vorgang, die seit dem
 * Bezugspunkt gestellt oder beantwortet wurden (Feature 179/202). Nur Fragen,
 * die der Betrachter sehen darf; was er selbst zuletzt getan hat, fehlt.
 */
final class WorkQuestionSinceVisitSource implements SinceVisitSource {
    public function supports(Model $subject): bool {
        return array_key_exists($subject::class, WorkQuestion::SUBJECTS);
    }

    public function groups(Model $subject, User $viewer, CarbonImmutable $since, int $limit): array {
        $gate = Gate::forUser($viewer);
        $questions = WorkQuestion::query()
            ->where('organization_id', (int) $subject->getAttribute('organization_id'))
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', (int) $subject->getKey())
            ->where(static fn ($q) => $q->where('created_at', '>=', $since)->orWhere('answered_at', '>=', $since))
            ->with(['asker:id,name', 'addressee:id,name', 'answerer:id,name'])
            ->orderByDesc('id')
            ->get()
            ->each(static fn (WorkQuestion $q) => $q->setRelation('subject', $subject))
            ->filter(static function (WorkQuestion $q) use ($gate, $viewer, $since): bool {
                $answeredSince = $q->answered_at !== null && $q->answered_at->greaterThanOrEqualTo($since);
                $lastActor = $answeredSince ? (int) $q->answerer_user_id : (int) $q->created_by;

                return $lastActor !== (int) $viewer->id && $gate->allows('view', $q);
            })
            ->values();

        $items = [];
        foreach ($questions->take($limit) as $question) {
            $answered = $question->answer_kind !== null && $question->answered_at !== null && $question->answered_at->greaterThanOrEqualTo($since);
            $items[] = new TimelineItem(
                id: 'question:' . $question->id,
                type: 'question',
                icon: $answered ? 'mark_chat_read' : 'contact_support',
                occurredAt: $answered ? $question->answered_at : $question->created_at,
                actor: $answered ? $question->answerer?->name : $question->asker?->name,
                title: $answered
                    ? (string) __('work_questions.since.answered', ['name' => (string) $question->answerer?->name, 'answer' => (string) $question->answer_kind->label()])
                    : (string) __('work_questions.since.asked', ['asker' => (string) $question->asker?->name, 'addressee' => (string) $question->addressee?->name]),
                summary: Str::limit($question->question, 160),
                url: route('work-questions.show', $question),
                actorId: $answered ? (int) $question->answerer_user_id : (int) $question->created_by,
            );
        }

        return [new SinceVisitGroup('questions', (string) __('work_questions.panel.title'), 'contact_support', 60, $items, $questions->count())];
    }
}
