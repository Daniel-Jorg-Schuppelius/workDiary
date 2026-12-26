<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFileRead.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Events\Attachments;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Eine abgelegte Mail-Datei (Feature 204) ist gelesen; ihre Anhänge liegen einzeln vor. Nach Commit. */
final class MailFileRead implements ShouldDispatchAfterCommit {
    use Dispatchable;

    public function __construct(
        public readonly int $attachmentId,
        public readonly ?int $organizationId,
    ) {}
}
