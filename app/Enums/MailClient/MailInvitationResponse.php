<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitationResponse.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;
use App\Enums\Event\{EventStatus, ParticipantStatus};
use Spatie\IcalendarGenerator\Enums\ParticipationStatus;

/** Antwort auf eine Einladung (MVP-2085), zugleich PARTSTAT der iTIP-Antwort. */
enum MailInvitationResponse: string implements HasLabel {
    use HasOptions;

    case Accepted = 'accepted';
    case Tentative = 'tentative';
    case Declined = 'declined';

    public function label(): string {
        return (string) __('mailclient_invitations.response.' . $this->value);
    }

    public function participationStatus(): ParticipationStatus {
        return match ($this) {
            self::Accepted => ParticipationStatus::Accepted,
            self::Tentative => ParticipationStatus::Tentative,
            self::Declined => ParticipationStatus::Declined,
        };
    }

    public function participantStatus(): ParticipantStatus {
        return match ($this) {
            self::Accepted => ParticipantStatus::Accepted,
            self::Tentative => ParticipantStatus::Tentative,
            self::Declined => ParticipantStatus::Declined,
        };
    }

    /** Vorläufig zugesagt bleibt der Termin geplant, nicht bestätigt. */
    public function eventStatus(): EventStatus {
        return $this === self::Accepted ? EventStatus::Confirmed : EventStatus::Planned;
    }

    public function keepsEvent(): bool {
        return $this !== self::Declined;
    }
}
