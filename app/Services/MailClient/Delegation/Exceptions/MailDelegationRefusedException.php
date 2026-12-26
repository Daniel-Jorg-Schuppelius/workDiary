<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDelegationRefusedException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Delegation\Exceptions;

use RuntimeException;

/** Vertretung abgewiesen (MVP-2089); `reason` unter `mailclient_rules.delegation.error.*`. */
final class MailDelegationRefusedException extends RuntimeException {
    public function __construct(public readonly string $reason, public readonly string $field = 'user') {
        parent::__construct('Vertretung abgewiesen: ' . $reason);
    }
}
