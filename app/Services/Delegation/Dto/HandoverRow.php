<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HandoverRow.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Delegation\Dto;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** Zeile eines Übergabezettel-Abschnitts; `subject` trägt die Übergabenotiz. */
final readonly class HandoverRow {
    public function __construct(
        public string $title,
        public ?string $url = null,
        public ?Model $subject = null,
        public ?string $statusLabel = null,
        public string $statusTone = 'ghost',
        public ?string $detail = null,
        public ?string $context = null,
        public ?CarbonImmutable $due = null,
    ) {}
}
