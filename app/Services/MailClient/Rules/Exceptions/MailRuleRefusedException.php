<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleRefusedException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Rules\Exceptions;

use RuntimeException;

/**
 * Regel oder Schnellaktion abgewiesen (MVP-2089). `reason` ist ein Schlüssel
 * unter `mailclient_rules.error.*`, `field` das Eingabefeld der Meldung,
 * `action` die betroffene Wirkung.
 */
final class MailRuleRefusedException extends RuntimeException {
    public function __construct(public readonly string $reason, public readonly string $field = 'name', public readonly ?string $action = null) {
        parent::__construct('Mailregel abgewiesen: ' . $reason);
    }
}
