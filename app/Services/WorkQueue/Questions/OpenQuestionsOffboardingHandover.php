<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OpenQuestionsOffboardingHandover.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\WorkQueue\Questions;

use App\Models\Platform\User;
use App\Models\Scopes\OrganizationScope;
use App\Models\WorkQueue\WorkQuestion;
use App\Services\Org\Contracts\OffboardingHandover;

/**
 * Offene Fragen an die austretende Person (MVP-2106), beim Austritt und bei
 * der endgültigen Übergabe. Gezählt werden nur Fragen an die Person; ihre
 * eigenen Fragen bleiben offen am Vorgang. Was die Nachfolge nicht
 * beantworten kann, bleibt und wird nach der Übergabe genannt.
 */
final class OpenQuestionsOffboardingHandover implements OffboardingHandover {
    public function __construct(private readonly WorkQuestionService $questions) {}

    public function key(): string {
        return 'open_questions';
    }

    public function label(int $count): string {
        return trans_choice('work_questions.offboarding.label', $count, ['count' => $count]);
    }

    public function count(User $member): int {
        return WorkQuestion::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', (int) $member->organization_id)
            ->where('addressee_user_id', (int) $member->id)
            ->open()
            ->count();
    }

    public function handOver(User $member, User $successor, User $actor): int {
        return $this->questions->handOverAddressed($member, $successor, $actor);
    }
}
