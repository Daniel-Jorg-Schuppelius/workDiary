<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSourcePolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\Knowledge;

use App\Enums\User\Permission as P;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Platform\User;
use App\Policies\Concerns\HasAdminBypass;

/** Fachquellen des Wissens-Radars (Feature 191, MVP-2078): pflegt, wer `knowledge.sources.manage` trägt. */
class KnowledgeSourcePolicy {
    use HasAdminBypass;

    public function viewAny(User $user): bool {
        return $user->can(P::KnowledgeSourcesManage->value);
    }

    public function create(User $user): bool {
        return $this->viewAny($user);
    }

    public function update(User $user, KnowledgeSource $source): bool {
        return (int) $source->organization_id === (int) $user->organization_id && $this->viewAny($user);
    }

    public function delete(User $user, KnowledgeSource $source): bool {
        return $this->update($user, $source);
    }
}
