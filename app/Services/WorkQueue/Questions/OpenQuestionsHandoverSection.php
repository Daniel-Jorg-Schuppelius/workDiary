<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OpenQuestionsHandoverSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\WorkQueue\Questions;

use App\Models\WorkQueue\WorkQuestion;
use App\Services\Delegation\Contracts\HandoverSection;
use App\Services\Delegation\Dto\{HandoverRow, HandoverRows, HandoverScope};
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Übergabezettel (Feature 202, MVP-2056): offene Fragen an die vertretene Person (MVP-2057). */
final class OpenQuestionsHandoverSection implements HandoverSection {
    private const int LIMIT = 200;

    public function key(): string {
        return 'questions';
    }

    public function label(): string {
        return (string) __('handover.section.questions');
    }

    public function icon(): string {
        return 'contact_support';
    }

    public function order(): int {
        return 50;
    }

    public function rows(HandoverScope $scope): HandoverRows {
        $gate = Gate::forUser($scope->viewer);
        $questions = WorkQuestion::query()
            ->where('organization_id', $scope->organization->id)
            ->where('addressee_user_id', $scope->represented->id)
            ->open()
            ->with(['asker:id,name', 'subject'])
            ->orderBy('created_at')
            ->limit(self::LIMIT)
            ->get();

        $rows = [];
        $hidden = 0;
        foreach ($questions as $question) {
            if (! $gate->allows('view', $question)) {
                $hidden++;

                continue;
            }
            $rows[] = new HandoverRow(
                title: Str::limit($question->question, 120),
                url: route('work-questions.show', $question),
                statusLabel: (string) __('handover.questions.from', ['name' => (string) $question->asker?->name]),
                context: WorkQuestionService::subjectTitle($question->subject),
            );
        }

        return new HandoverRows($rows, $hidden);
    }
}
