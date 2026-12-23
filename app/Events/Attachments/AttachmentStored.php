<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AttachmentStored.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Events\Attachments;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Ein Anhang wurde angelegt, gleich auf welchem Weg (Upload, Mail-Eingang, Übernahme). Nach Commit. */
final class AttachmentStored implements ShouldDispatchAfterCommit {
    use Dispatchable;

    public function __construct(
        public readonly int $attachmentId,
        public readonly ?int $organizationId,
        /** Morph-Alias des Trägers. */
        public readonly string $attachableType,
        public readonly int $attachableId,
    ) {}
}
