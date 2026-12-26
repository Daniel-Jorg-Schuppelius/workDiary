<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Policies\Ai;

use App\Enums\User\Permission as P;
use App\Models\Platform\User;
use App\Policies\Concerns\HasAdminBypass;
use App\Policies\PermissionPolicy;

/**
 * Anweisungsbibliothek (Feature 025, MVP-2076): Anlegen und Bearbeiten wie
 * das KI-Gedächtnis mit `ai.manage`, Freigeben mit `ai.instructions.approve`.
 * Beide sehen die Bibliothek; zurückziehen, Entwürfe verwerfen und den
 * Standard setzen (`withdraw`) darf, wer eines der Rechte hat.
 * Dass niemand die eigene Fassung freigibt, prüft die Bibliothek selbst —
 * auch für Admins, die hier jede Fähigkeit haben.
 */
class AiInstructionPolicy extends PermissionPolicy {
    use HasAdminBypass;

    protected const array ABILITIES = [
        'viewAny' => P::AiManage,
        'view' => P::AiManage,
        'create' => P::AiManage,
        'update' => P::AiManage,
        'approve' => P::AiInstructionsApprove,
    ];

    public function viewAny(User $user): bool {
        return parent::viewAny($user) || $this->approve($user);
    }

    public function view(User $user, mixed $model = null): bool {
        return parent::view($user, $model) || $this->approve($user);
    }

    public function approve(User $user, mixed $model = null): bool {
        return $this->allows($user, 'approve');
    }

    public function withdraw(User $user, mixed $model = null): bool {
        return $this->update($user, $model) || $this->approve($user);
    }
}
