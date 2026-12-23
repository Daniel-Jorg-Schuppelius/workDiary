<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SmtpEndpoint.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Smtp;

use App\Services\Mail\Security\MailServer;
use SensitiveParameter;

/** SMTP-Zugang eines Kontos für {@see SmtpMailerFactory}; ohne Benutzername keine Anmeldung. */
final readonly class SmtpEndpoint {
    public function __construct(
        public MailServer $server,
        public ?string $username = null,
        #[SensitiveParameter] public ?string $password = null,
    ) {}

    /** @return array<string, mixed> */
    public function __debugInfo(): array {
        return ['server' => $this->server, 'username' => $this->username, 'password' => $this->password === null ? null : '***'];
    }
}
