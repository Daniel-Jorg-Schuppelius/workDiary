<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentDeleted.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Events\Document;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Ein DMS-Dokument ist gelöscht oder vernichtet (MVP-2108). Nach Commit. */
final class DocumentDeleted implements ShouldDispatchAfterCommit {
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $documentId,
    ) {}
}
