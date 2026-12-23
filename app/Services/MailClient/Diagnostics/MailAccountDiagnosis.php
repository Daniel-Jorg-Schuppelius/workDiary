<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountDiagnosis.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Diagnostics;

use App\Models\MailClient\MailAccount;
use Carbon\{CarbonImmutable, CarbonInterface};

/**
 * Betriebsstand eines Postfachs ohne Inhalt und ohne Geheimnisse
 * ({@see MailAccountDiagnostics}): keine Adresse, kein Benutzername, kein
 * Betreff, kein Anhangsname, kein Passwort, kein Token.
 */
final readonly class MailAccountDiagnosis {
    /**
     * @param  array{queued: int, sending: int, unknown: int, rejected: int, cancelled: int}  $dispatches  Versandaufträge je Status
     * @param  array{pending: int, failed: int}  $sentCopies  offene und fehlgeschlagene Ablage der Gesendet-Kopie
     * @param  array{folders: int, messages: int, removed: int, bodies: int, body_bytes: int, attachments: int, drafts: int, open_handlings: int}  $cache
     * @param  list<array{source: string, code: string, text: string, at: CarbonInterface|null}>  $recentErrors  neueste zuerst
     * @param  list<array{role: string, host: string, port: int, encryption: string, problem: string|null}>  $servers
     * @param  array<string, int>  $limits  Grenzen aus `config/mailclient.php` und dem Lesen
     */
    public function __construct(
        public MailAccount $account,
        public ?string $providerLabel,
        public ?string $ownerName,
        public ?CarbonImmutable $nextRunAt,
        public int $intervalMinutes,
        public ?string $lastErrorText,
        public array $dispatches,
        public array $sentCopies,
        public array $cache,
        public ?CarbonInterface $oldestMessageAt,
        public array $recentErrors,
        public array $servers,
        public bool $privateNetworkAllowed,
        public bool $privateNetworkPermitted,
        public ?CarbonInterface $tokenExpiresAt,
        public ?string $grantHolderName,
        public array $limits,
    ) {}
}
