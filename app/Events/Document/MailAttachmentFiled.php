<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentFiled.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Events\Document;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Ein Mail-Anhang liegt jetzt als Dokument im DMS (Mail-Eingang, Mailclient, Verteilen). Nach Commit. */
final class MailAttachmentFiled implements ShouldDispatchAfterCommit {
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        /** Verweis des Dokuments: `<Mail>#<Anhang>`. */
        public readonly string $externalId,
        public readonly string $originalName,
    ) {}
}
