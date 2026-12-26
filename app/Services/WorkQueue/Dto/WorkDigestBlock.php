<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkDigestBlock.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\WorkQueue\Dto;

/** Abschnitt der Tageskurzfassung aus einem Modul ({@see \App\Services\WorkQueue\Contracts\WorkDigestSection}). */
final readonly class WorkDigestBlock {
    /** @param  list<string>  $lines  Klartextzeilen, ohne Markdown */
    public function __construct(
        public string $title,
        public array $lines,
        public ?string $url = null,
    ) {}
}
