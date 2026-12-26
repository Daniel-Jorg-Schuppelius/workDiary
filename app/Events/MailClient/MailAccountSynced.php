<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountSynced.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Events\MailClient;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ein Postfach ist abgeglichen (Feature 209, MVP-2089): Regeln werten danach
 * die neuen Nachrichten im Posteingang aus. Nur Kennungen, kein Inhalt.
 */
final class MailAccountSynced implements ShouldDispatchAfterCommit {
    use Dispatchable;

    public function __construct(
        public readonly int $accountId,
        public readonly int $organizationId,
    ) {}
}
