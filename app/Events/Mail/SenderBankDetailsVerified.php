<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SenderBankDetailsVerified.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Events\Mail;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Eine Bankverbindung aus einem Mail-Fall ist telefonisch geprüft (Feature 214,
 * MVP-2099). Synchron in der Transaktion des Prüfvermerks: Der Rechnungseingang
 * hebt die Sperre der Rechnungen aus dieser Mail mit, oder beides bleibt aus.
 * Trägt den Fingerabdruck, nie die IBAN.
 */
final class SenderBankDetailsVerified {
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $inboxItemId,
        public readonly string $messageId,
        public readonly string $fingerprint,
        public readonly int $actorUserId,
    ) {}
}
