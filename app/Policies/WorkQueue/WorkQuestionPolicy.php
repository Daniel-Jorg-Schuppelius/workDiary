<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\WorkQueue;

use App\Enums\User\Permission;
use App\Models\Platform\User;
use App\Models\WorkQueue\WorkQuestion;
use App\Services\Delegation\ActsForResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Fragen an eine Person (Feature 179, MVP-2057). Eine Frage gehört den
 * Beteiligten: fragende und gefragte Person sowie, wer während einer
 * Vertretung für eine von ihnen handelt ({@see ActsForResolver}). Kein
 * Admin-Durchgriff — wie private Notizen. Jede Sicht setzt voraus, dass die
 * Person den Vorgang selbst öffnen darf; die Vertretung bekommt dadurch keine
 * zusätzlichen Rechte.
 */
class WorkQuestionPolicy {
    public function __construct(private readonly ActsForResolver $actsFor) {}

    public function create(User $user): bool {
        return $user->can(Permission::UserQuestionAsk->value);
    }

    public function view(User $user, WorkQuestion $question): bool {
        if (! $this->sameOrganization($user, $question)) {
            return false;
        }
        $involved = $question->involves((int) $user->id)
            || $this->actsFor->actsFor($user, (int) $question->addressee_user_id)
            || $this->actsFor->actsFor($user, (int) $question->created_by);

        return $involved && $this->seesSubject($user, $question);
    }

    /** Antworten, weitergeben, auf später schieben: die gefragte Person oder ihre Vertretung. */
    public function answer(User $user, WorkQuestion $question): bool {
        return $question->isOpen()
            && $this->sameOrganization($user, $question)
            && $this->actsFor->actsFor($user, (int) $question->addressee_user_id)
            && $this->seesSubject($user, $question);
    }

    public function withdraw(User $user, WorkQuestion $question): bool {
        return $question->isOpen()
            && $this->sameOrganization($user, $question)
            && (int) $question->created_by === (int) $user->id;
    }

    private function sameOrganization(User $user, WorkQuestion $question): bool {
        return (int) $question->organization_id === (int) $user->organization_id;
    }

    private function seesSubject(User $user, WorkQuestion $question): bool {
        $subject = $question->subject;

        return $subject instanceof Model && Gate::forUser($user)->allows('view', $subject);
    }
}
