<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ConnectionTestResult.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

/**
 * Ergebnis von `testConnection()`. Erwartbare Fehler (Anmeldung, Netzziel,
 * Zertifikat, Zeitüberschreitung) kommen als `ok = false` mit Code, nicht als
 * Ausnahme; der Code wird übersetzt angezeigt und nennt nie Zugangsdaten.
 */
final readonly class ConnectionTestResult {
    public function __construct(
        public bool $ok,
        public ?string $errorCode = null,
        public ?MailCapabilities $capabilities = null,
    ) {}
}
