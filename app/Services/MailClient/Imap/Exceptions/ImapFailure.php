<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapFailure.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Exceptions;

use App\Services\MailClient\Exceptions\{MailAuthException, MailCapabilityMissingException, MailContentTooLargeException, MailMessageNotFoundException, MailProviderException, MailProviderUnavailableException, MailRateLimitedException};
use RuntimeException;

/**
 * Fehler der IMAP-Sitzung, nur innerhalb des Adapters. Der Grund ist ein
 * fester Code, nie der Text des Servers; die Meldung nennt weder Zugangsdaten
 * noch Inhalt. {@see toProviderException()} übersetzt in den Vertrag.
 */
final class ImapFailure extends RuntimeException {
    public const string CONNECT = 'connect';
    public const string TLS = 'tls';
    /** Der Server bietet STARTTLS nicht an. */
    public const string TLS_UNSUPPORTED = 'tls_unsupported';
    public const string TIMEOUT = 'timeout';
    public const string CLOSED = 'closed';
    public const string PROTOCOL = 'protocol';
    public const string AUTH = 'auth';
    public const string LOGIN_DISABLED = 'login_disabled';
    public const string TOO_LARGE = 'too_large';
    /** Der Server hat einen Befehl mit NO oder BAD beantwortet. */
    public const string COMMAND = 'command';

    private const array AUTH_CODES = ['AUTHENTICATIONFAILED', 'AUTHORIZATIONFAILED', 'EXPIRED'];
    private const array THROTTLE_CODES = ['LIMIT', 'INUSE'];
    private const array MISSING_CODES = ['NONEXISTENT', 'TRYCREATE'];

    public function __construct(
        public readonly string $reason,
        public readonly ?string $status = null,
        public readonly ?string $responseCode = null,
    ) {
        parent::__construct('IMAP ' . $reason . ($status !== null ? ' ' . $status : '') . ($responseCode !== null ? ' [' . $responseCode . ']' : ''));
    }

    /** Danach ist der Stand des Datenstroms unklar; die Sitzung wird verworfen. */
    public function breaksSession(): bool {
        return $this->reason !== self::COMMAND;
    }

    public function toProviderException(): MailProviderException {
        $code = $this->responseCode;

        return match (true) {
            $this->reason === self::AUTH || in_array($code, self::AUTH_CODES, true) => new MailAuthException($this->getMessage()),
            $this->reason === self::LOGIN_DISABLED => new MailCapabilityMissingException('login'),
            $this->reason === self::TLS_UNSUPPORTED => new MailCapabilityMissingException('starttls'),
            $this->reason === self::TOO_LARGE => new MailContentTooLargeException($this->getMessage()),
            in_array($code, self::THROTTLE_CODES, true) => new MailRateLimitedException(),
            in_array($code, self::MISSING_CODES, true) => new MailMessageNotFoundException($this->getMessage()),
            default => new MailProviderUnavailableException($this->getMessage()),
        };
    }
}
