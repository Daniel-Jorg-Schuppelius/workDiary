<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvitationAssessment.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations\Dto;

use App\Models\MailClient\MailInvitationLink;
use App\Services\MailClient\Invitations\InvitationState;

/**
 * Einordnung einer Einladungsmail für eine Person. `link` ist der Bezug, an
 * dem Organisator und Stand geprüft wurden: der Instanz-Link, sonst der der
 * ganzen Besprechung.
 */
final readonly class InvitationAssessment {
    public function __construct(
        public InvitationState $state,
        public MailInvitation $invitation,
        public string $sender,
        public ?MailInvitationLink $seriesLink = null,
        public ?MailInvitationLink $instanceLink = null,
        public bool $organizerChanged = false,
    ) {}

    public function link(): ?MailInvitationLink {
        return $this->instanceLink ?? $this->seriesLink;
    }

    /** Absender und ORGANIZER stimmen überein; sonst ist die Organisatorangabe ungeprüft. */
    public function senderIsOrganizer(): bool {
        return $this->invitation->organizer === '' || $this->invitation->organizer === $this->sender;
    }

    /** Wohin die Antwort geht: der Organisator, ohne Angabe der Absender. */
    public function replyTo(): string {
        return $this->invitation->organizer !== '' ? $this->invitation->organizer : $this->sender;
    }
}
