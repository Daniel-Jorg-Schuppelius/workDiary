<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\WorkQueue\Questions;

use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Platform\{Organization, User};
use App\Models\WorkQueue\WorkQuestion;
use App\Services\Delegation\Contracts\DelegableWork;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * „Fragen an mich“ (Feature 179, MVP-2057): offene Fragen an den Betrachter,
 * die nicht auf später geschoben sind. Zugleich delegierbare Arbeit — Rückfragen
 * landen während einer Vertretung bei der Vertretung (Feature 202).
 */
final class WorkQuestionWorkItemSource implements DelegableWork, WorkItemSource {
    private const int EXCERPT = 80;

    public function key(): string {
        return 'work_question';
    }

    public function label(): string {
        return (string) __('work-queue.source.work_question');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Task;
    }

    public function available(User $viewer): bool {
        return true;
    }

    public function items(User $viewer, Organization $organization): iterable {
        $gate = Gate::forUser($viewer);
        $questions = $this->awaiting($viewer, (int) $organization->id)
            ->with(['asker:id,name', 'subject'])
            ->orderBy('created_at')
            ->get();

        foreach ($questions as $question) {
            // Antworten darf, wer die Frage bekommen hat und den Vorgang sieht — dieselbe Prüfung wie die Seite.
            if (! $gate->allows('answer', $question)) {
                continue;
            }
            yield new WorkItem(
                source: $this->key(),
                key: $question->getMorphClass() . ':' . $question->id,
                title: (string) __('work_questions.item_title', [
                    'name' => (string) $question->asker?->name,
                    'question' => Str::limit($question->question, self::EXCERPT),
                ]),
                url: route('work-questions.show', $question),
                detail: WorkQuestionService::subjectTitle($question->subject),
                personal: true,
                movedAt: $question->created_at !== null ? CarbonImmutable::instance($question->created_at) : null,
            );
        }
    }

    public function count(User $user): int {
        return $this->awaiting($user, (int) $user->organization_id)->count();
    }

    /** @return Builder<WorkQuestion> */
    private function awaiting(User $user, int $organizationId): Builder {
        return WorkQuestion::query()
            ->where('organization_id', $organizationId)
            ->where('addressee_user_id', $user->id)
            ->awaiting(now());
    }
}
