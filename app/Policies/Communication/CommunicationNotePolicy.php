<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CommunicationNotePolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Policies\Communication;

use App\Enums\User\Permission as P;
use App\Models\Communication\CommunicationNote;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Policies\Concerns\HasAdminBypass;
use App\Services\Delegation\ActsForResolver;
use App\Support\MorphMap;
use Illuminate\Auth\Access\Response;

/**
 * Zugriffsregeln für Kommunikationsnotizen (MVP-012, ../WorkDiary-Architecture/konzepte/kommunikationsnotizen.md §7):
 * - vertrauliche Notizen sehen nur Erfasser + Inhaber von communication.confidential.manage
 *   (Org-Admin via HasAdminBypass),
 * - bearbeiten darf der Erfasser < 24 h nach Anlage, danach nur der Org-Admin,
 * - private Notizen gehören allein der verfassenden Person, auch gegenüber dem
 *   Org-Admin (MVP-2087): für alle anderen gibt es sie nicht.
 */
class CommunicationNotePolicy {
    use HasAdminBypass {
        before as adminBypass;
    }

    public function before(User $user, string $ability, mixed ...$arguments): Response|bool|null {
        $note = $arguments[0] ?? null;
        if ($note instanceof CommunicationNote && $note->isPrivate() && (int) $note->created_by_user_id !== (int) $user->id) {
            return Response::denyAsNotFound();
        }

        return $this->adminBypass($user, $ability);
    }

    public function viewAny(User $user): bool {
        return $user->can(P::CommunicationViewAny->value);
    }

    public function view(User $user, CommunicationNote $note): bool {
        if (! $this->canSeeConfidential($user, $note)) {
            return false;
        }

        return $this->carrierVisible($user, $note)
            && ((int) $note->created_by_user_id === (int) $user->id || $user->can(P::CommunicationView->value));
    }

    /**
     * Die Notiz folgt ihrem Träger: an einem Auftrag, den der Benutzer nicht
     * öffnen darf, ist sie auch per Direktaufruf nicht lesbar — wie in Liste
     * und Suche (`CommunicationNote::scopeVisibleTo()`, Sicherheitsaudit
     * 2026-10-04, authz-b-6).
     */
    private function carrierVisible(User $user, CommunicationNote $note): bool {
        if (! MorphMap::is($note->notable_type, DiaryEntry::class) || $user->can(P::DiaryViewAny->value)) {
            return true;
        }
        $entry = $note->notable;

        return $entry instanceof DiaryEntry && $user->can('view', $entry);
    }

    public function create(User $user): bool {
        return $user->can(P::CommunicationCreate->value);
    }

    public function update(User $user, CommunicationNote $note): bool {
        if (! $this->canSeeConfidential($user, $note)) {
            return false;
        }

        // Erfasser darf nur innerhalb von 24 h nach Anlage bearbeiten;
        // danach bleibt das dem Org-Admin (before()-Bypass) vorbehalten.
        return $user->can(P::CommunicationUpdate->value)
            && (int) $note->created_by_user_id === (int) $user->id
            && $note->created_at !== null
            && $note->created_at->gt(now()->subDay());
    }

    public function delete(User $user, CommunicationNote $note): bool {
        return $this->canSeeConfidential($user, $note)
            && $user->can(P::CommunicationDelete->value);
    }

    public function publishToCustomer(User $user): bool {
        return $user->can(P::CommunicationPublishToCustomer->value);
    }

    public function manageConfidential(User $user): bool {
        return $user->can(P::CommunicationConfidentialManage->value);
    }

    /** Antwort per E-Mail: lesen und Notizen anlegen dürfen; ob eine Mail dahintersteht, prüft der Dienst. */
    public function reply(User $user, CommunicationNote $note): bool {
        return $this->view($user, $note) && $this->create($user);
    }

    /**
     * Folgeaktion erledigen: Erfasser oder Verantwortlicher der Folgeaktion,
     * auch wer die zuständige Person heute vertritt (MVP-2105; ohne Eintrag ist
     * der Erfasser zuständig). Private Notizen schließt before() aus,
     * vertrauliche brauchen weiter das Recht. Org-Admin via before()-Bypass.
     */
    public function completeFollowup(User $user, CommunicationNote $note): bool {
        if (! $this->canSeeConfidential($user, $note)) {
            return false;
        }
        if (! $user->can(P::CommunicationUpdate->value)) {
            return false;
        }

        return (int) $note->created_by_user_id === (int) $user->id
            || (int) $note->next_action_user_id === (int) $user->id
            || app(ActsForResolver::class)->actsFor($user, (int) ($note->next_action_user_id ?? $note->created_by_user_id));
    }

    private function canSeeConfidential(User $user, CommunicationNote $note): bool {
        // Privat (MVP-789): ausschließlich die verfassende Person.
        if ($note->isPrivate()) {
            return (int) $note->created_by_user_id === (int) $user->id;
        }

        if (! $note->confidential) {
            return true;
        }

        return (int) $note->created_by_user_id === (int) $user->id
            || $user->can(P::CommunicationConfidentialManage->value);
    }
}
