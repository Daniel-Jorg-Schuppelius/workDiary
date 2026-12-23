<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCapabilityMissingException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Exceptions;

use Throwable;

/** Der Server kann eine Aktion nicht sicher ausführen (etwa Verschieben ohne MOVE/UIDPLUS); die Aktion wird abgelehnt, nicht behelfsweise nachgebaut. */
final class MailCapabilityMissingException extends MailProviderException {
    public function __construct(public readonly string $capability, ?Throwable $previous = null) {
        parent::__construct('Mail provider lacks capability: ' . $capability, 0, $previous);
    }

    public function errorCode(): string {
        return 'capability_missing';
    }
}
