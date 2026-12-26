<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitationNotApplicableException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations\Exceptions;

use App\Services\MailClient\Invitations\InvitationState;
use RuntimeException;

/** Die Mail trägt keine Einladung oder ihr Stand erlaubt die Aktion nicht mehr (veraltet, ungeprüft, schon übernommen). */
final class MailInvitationNotApplicableException extends RuntimeException {
    public function __construct(public readonly ?InvitationState $state) {
        parent::__construct('Mail invitation not applicable: ' . ($state->value ?? 'none'));
    }
}
