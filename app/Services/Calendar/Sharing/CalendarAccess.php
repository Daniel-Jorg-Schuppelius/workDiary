<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarAccess.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Calendar\Sharing;

use App\Enums\Calendar\CalendarShareLevel;
use App\Enums\Event\ParticipantStatus;
use App\Enums\User\UserRole;
use App\Models\Calendar\{CalendarShare, Event};
use App\Models\Platform\User;

/**
 * Wer welche Termine sieht (Feature 209, MVP-2084) — eine Quelle für Policy,
 * Listen, Zähler und Kalender.
 *
 * - Private Termine: Details nur für die verantwortliche Person und die
 *   Teilnehmenden. Kein Admin- oder Rollen-Durchgriff, keine Freigabe.
 * - Übrige Termine: Verantwortliche, Teilnehmende, Organisationsleser
 *   (Admin, Schulungsleitung) und Personen mit Freigabe „Details lesen“ oder
 *   „bearbeiten“ auf den Kalender der Verantwortlichen bzw. Teilnehmenden.
 * - Zum Kalender einer Person gehören Termine, die sie verantwortet oder an
 *   denen sie teilnimmt und nicht abgesagt hat.
 *
 * Kein Zwischenspeicher: ein Entzug wirkt mit der nächsten Abfrage.
 */
final class CalendarAccess {
    /** Admin und Schulungsleitung lesen alle nicht privaten Termine der Organisation (wie bisher). */
    public function readsOrganizationEvents(User $user): bool {
        return $user->isAdmin() || $user->hasRole(UserRole::TrainingManager->value);
    }

    /**
     * Freigaben an $grantee: Eigentümer-ID → Stufe.
     *
     * @return array<int, CalendarShareLevel>
     */
    public function sharesFor(User $grantee): array {
        $levels = [];
        foreach (CalendarShare::query()->withoutGlobalScopes()
            ->where('organization_id', $grantee->organization_id)
            ->where('grantee_user_id', $grantee->id)
            ->inForce()
            ->get(['owner_user_id', 'level']) as $share) {
            $levels[(int) $share->owner_user_id] = $share->level;
        }

        return $levels;
    }

    /**
     * Eigentümer, deren Kalender $grantee mindestens auf Stufe $min sieht.
     *
     * @return list<int>
     */
    public function ownersSharedWith(User $grantee, CalendarShareLevel $min): array {
        return array_keys(array_filter($this->sharesFor($grantee), static fn (CalendarShareLevel $level): bool => $level->covers($min)));
    }

    public function levelFrom(User $grantee, ?int $ownerId): ?CalendarShareLevel {
        if ($ownerId === null) {
            return null;
        }

        return $this->sharesFor($grantee)[$ownerId] ?? null;
    }

    public function isOwnerOrParticipant(User $user, Event $event): bool {
        if ((int) $event->responsible_user_id === (int) $user->id) {
            return true;
        }

        return $event->relationLoaded('participants')
            ? $event->participants->contains('id', $user->id)
            : $event->participants()->where('users.id', $user->id)->exists();
    }

    /** Darf $viewer Titel, Teilnehmende und Ort von $event sehen? (ohne Admin-Durchgriff; den gibt die Policy für nicht private Termine) */
    public function seesDetails(User $viewer, Event $event): bool {
        if ($this->isOwnerOrParticipant($viewer, $event)) {
            return true;
        }
        if ($event->isPrivate()) {
            return false;
        }
        $shared = $this->ownersSharedWith($viewer, CalendarShareLevel::Read);

        return $shared !== [] && $this->calendarOwners($event, $shared) !== [];
    }

    /** Darf $editor den nicht privaten Termin über eine Freigabe „bearbeiten“ ändern? Nur Termine, die die freigebende Person verantwortet. */
    public function editsThroughShare(User $editor, Event $event): bool {
        if ($event->isPrivate() || $event->responsible_user_id === null) {
            return false;
        }

        return $this->levelFrom($editor, (int) $event->responsible_user_id)?->covers(CalendarShareLevel::Edit) === true;
    }

    /**
     * Wer von $candidates hat $event in seinem Kalender?
     *
     * @param  list<int>  $candidates
     * @return list<int>
     */
    public function calendarOwners(Event $event, array $candidates): array {
        $owners = [];
        if ($event->responsible_user_id !== null && in_array((int) $event->responsible_user_id, $candidates, true)) {
            $owners[] = (int) $event->responsible_user_id;
        }
        $participants = $event->relationLoaded('participants')
            ? $event->participants
                ->filter(static fn (User $participant): bool => in_array((int) $participant->id, $candidates, true)
                    && $participant->getRelation('pivot')->getAttribute('status') !== ParticipantStatus::Declined)
                ->map(static fn (User $participant): int => (int) $participant->id)
                ->values()
                ->all()
            : $event->participants()
                ->whereIn('users.id', $candidates)
                ->wherePivot('status', '!=', ParticipantStatus::Declined->value)
                ->pluck('users.id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

        return array_values(array_unique([...$owners, ...$participants]));
    }
}
