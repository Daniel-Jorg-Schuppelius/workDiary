<?php
/*
 * Created on   : Thu May 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EventPolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Policies\Calendar;

use App\Enums\Calendar\CalendarShareLevel;
use App\Enums\User\{Permission, UserRole};
use App\Models\Calendar\Event;
use App\Models\Platform\User;
use App\Services\Calendar\Sharing\CalendarAccess;

/**
 * Sichtbarkeit nach {@see CalendarAccess}. Admins dürfen alles außer
 * privaten Terminen anderer (Feature 209, MVP-2084): die sehen und ändern nur
 * die verantwortliche Person und — lesend — die Teilnehmenden.
 */
class EventPolicy {
    public function __construct(private readonly CalendarAccess $access) {}

    /** In fremde Kalender schreibt auch ein Admin nur mit Freigabe. */
    public function before(User $user, string $ability, mixed $subject = null): ?bool {
        if (! $user->isAdmin() || $ability === 'createIn') {
            return null;
        }

        return $subject instanceof Event && $subject->isPrivate() ? null : true;
    }

    public function viewAny(User $user): bool {
        return true;
    }

    public function view(User $user, Event $event): bool {
        if ($this->access->isOwnerOrParticipant($user, $event)) {
            return true;
        }
        if ($event->isPrivate()) {
            return false;
        }
        // Vereinstermine (Feature 159, MVP-843): Register und Leitung der Zielgruppen sehen mit.
        $clubDetails = $event->clubDetails;
        if ($clubDetails !== null && $user->can('view', $clubDetails)) {
            return true;
        }

        return $this->access->readsOrganizationEvents($user) || $this->access->seesDetails($user, $event);
    }

    /** Veranstaltung mit Räumen, Teilnehmenden und Zertifikat. */
    public function create(User $user): bool {
        return $this->access->readsOrganizationEvents($user);
    }

    /** Termin im eigenen Kalender; in fremden nur mit Freigabe „bearbeiten“ ({@see createIn()}). */
    public function createAppointment(User $user): bool {
        return $this->access->readsOrganizationEvents($user) || $user->can(Permission::CalendarEventCreate->value);
    }

    public function createIn(User $user, User $owner): bool {
        if ((int) $owner->id === (int) $user->id) {
            return $this->createAppointment($user);
        }

        return (int) $owner->organization_id === (int) $user->organization_id
            && $this->access->levelFrom($user, (int) $owner->id)?->covers(CalendarShareLevel::Edit) === true;
    }

    public function update(User $user, Event $event): bool {
        if ($this->isResponsible($user, $event)) {
            return true;
        }
        if ($event->isPrivate()) {
            return false;
        }

        return $this->isTrainingManager($user) || $this->access->editsThroughShare($user, $event);
    }

    public function delete(User $user, Event $event): bool {
        return $this->update($user, $event);
    }

    public function cancel(User $user, Event $event): bool {
        return $this->update($user, $event);
    }

    /** Pflichtschulungs-Flag setzen ist eingeschränkt. */
    public function manageMandatory(User $user): bool {
        return $this->isTrainingManager($user);
    }

    public function manageParticipants(User $user, Event $event): bool {
        return $this->update($user, $event);
    }

    public function issueCertificate(User $user, Event $event): bool {
        return $this->update($user, $event);
    }

    private function isResponsible(User $user, Event $event): bool {
        return (int) $user->id === (int) $event->responsible_user_id;
    }

    private function isTrainingManager(User $user): bool {
        return $user->hasRole(UserRole::TrainingManager->value);
    }
}
