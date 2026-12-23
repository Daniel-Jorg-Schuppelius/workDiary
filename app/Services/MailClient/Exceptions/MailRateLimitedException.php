<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRateLimitedException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Exceptions;

use Throwable;

/** Der Anbieter drosselt (429, Retry-After); nichts wurde ausgeführt, ein späterer Versuch ist sicher. */
final class MailRateLimitedException extends MailProviderException {
    public function __construct(public readonly ?int $retryAfterSeconds = null, string $message = 'Mail provider is throttling requests.', ?Throwable $previous = null) {
        parent::__construct($message, 0, $previous);
    }

    public function errorCode(): string {
        return 'rate_limited';
    }
}
