<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCategoryRefusedException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Organize\Exceptions;

use RuntimeException;

/**
 * Eine Kategorie-Änderung wurde nicht ausgeführt. `reason` ist ein Code aus
 * `mailclient_organize.error` oder ein Fehlercode des Anbieters (Text über
 * {@see \App\Services\MailClient\MailErrorText::forSync()}); nie ein Name.
 */
final class MailCategoryRefusedException extends RuntimeException {
    /** Codes, die der Dienst selbst vergibt; alles andere stammt vom Anbieter. */
    public const array OWN_REASONS = ['name', 'duplicate', 'limit', 'provider_rename', 'provider_unsupported', 'in_use', 'inactive', 'provider_unavailable', 'gone'];

    public function __construct(public readonly string $reason) {
        parent::__construct('Kategorie-Änderung abgelehnt: ' . $reason);
    }

    public function isOwn(): bool {
        return in_array($this->reason, self::OWN_REASONS, true);
    }
}
