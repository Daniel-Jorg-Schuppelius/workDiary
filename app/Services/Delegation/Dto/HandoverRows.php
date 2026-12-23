<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HandoverRows.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Delegation\Dto;

/** Sichtbare Zeilen eines Abschnitts und wie viele der Betrachter nicht öffnen darf. */
final readonly class HandoverRows {
    /** @param  list<HandoverRow>  $rows */
    public function __construct(
        public array $rows,
        public int $hidden = 0,
    ) {}
}
