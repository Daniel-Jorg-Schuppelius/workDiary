<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PrivateNotesOffboardingStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Offboarding;

use App\Enums\Communication\CommunicationVisibility;
use App\Models\Communication\CommunicationNote;
use App\Models\Platform\User;
use App\Services\Org\Contracts\OffboardingStep;

/**
 * Private Notizen einer ausgetretenen Person (MVP-2087) endgültig löschen:
 * niemand sonst darf sie je öffnen, ein Aufbewahrungszweck fehlt (interne
 * Notiz, kein Handelsbrief) — also Speicherbegrenzung nach Art. 5 Abs. 1 lit. e
 * DSGVO. Das Audit behält nur die geschwärzte Löschzeile. Blockiert nie, idempotent.
 */
final class PrivateNotesOffboardingStep implements OffboardingStep {
    public function blockers(User $member): array {
        return [];
    }

    public function onExit(User $member): void {
        $notes = CommunicationNote::query()->withoutGlobalScopes()
            ->where('organization_id', (int) $member->organization_id)
            ->where('created_by_user_id', $member->id)
            ->where('visibility', CommunicationVisibility::Private->value)
            ->lazyById();
        foreach ($notes as $note) {
            $note->forceDelete();
        }
    }
}
