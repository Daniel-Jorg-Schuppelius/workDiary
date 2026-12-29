<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpApiException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Exceptions;

use App\Plugins\Support\PluginApiException;

/**
 * Fehlgeschlagener Aufruf der SendHelp-Schnittstelle (Nicht-2xx nach
 * ausgeschöpften Retries). Trägt den HTTP-Status für die Fehlerausgabe.
 */
class SendHelpApiException extends PluginApiException {
    public function __construct(string $message, int $status = 0) {
        parent::__construct($message, $status);
    }
}
