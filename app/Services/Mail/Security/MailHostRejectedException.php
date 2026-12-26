<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHostRejectedException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Security;

use App\Contracts\Integration\NothingSent;
use RuntimeException;

/**
 * {@see MailHostGuard} hat den Server abgewiesen, bevor eine Verbindung entstand.
 * `$field` nennt das Formularfeld (`host`, `port`, `encryption`), an dem die
 * Meldung im Dialog erscheint.
 */
final class MailHostRejectedException extends RuntimeException implements NothingSent {
    public const string FIELD_HOST = 'host';

    public const string FIELD_PORT = 'port';

    public const string FIELD_ENCRYPTION = 'encryption';

    private function __construct(string $message, public readonly string $field) {
        parent::__construct($message);
    }

    public static function invalidHost(string $host): self {
        return new self((string) __('mail.host_guard.invalid_host', ['host' => $host]), self::FIELD_HOST);
    }

    public static function internal(string $host): self {
        return new self(self::withOptInHint((string) __('mail.host_guard.internal', ['host' => $host])), self::FIELD_HOST);
    }

    public static function unresolved(string $host): self {
        return new self((string) __('mail.host_guard.unresolved', ['host' => $host]), self::FIELD_HOST);
    }

    public static function plaintext(): self {
        return new self(self::withOptInHint((string) __('mail.host_guard.plaintext')), self::FIELD_ENCRYPTION);
    }

    public static function port(): self {
        return new self((string) __('mail.host_guard.port'), self::FIELD_PORT);
    }

    public static function encryption(): self {
        return new self((string) __('mail.host_guard.encryption'), self::FIELD_ENCRYPTION);
    }

    /** Den Weg zur Freigabe nur nennen, wenn der Betreiber sie zulässt. */
    private static function withOptInHint(string $message): string {
        return (bool) config('plugins.allow_private_network_opt_in', true)
            ? $message . ' ' . __('mail.host_guard.opt_in_hint', ['option' => __('mail.field.private_network')])
            : $message;
    }
}
