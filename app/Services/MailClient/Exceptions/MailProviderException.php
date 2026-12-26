<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailProviderException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Exceptions;

use RuntimeException;

/**
 * Fehler eines Mail-Anbieters (Feature 209). Die Meldung nennt weder
 * Zugangsdaten noch Mailinhalt; {@see errorCode()} ist der stabile Code für
 * `last_sync_error` bzw. `error_code` und die Übersetzung in der Oberfläche.
 */
abstract class MailProviderException extends RuntimeException {
    abstract public function errorCode(): string;
}
