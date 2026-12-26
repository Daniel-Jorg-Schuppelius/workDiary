<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFollowUpResult.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\FollowUp;

use Illuminate\Database\Eloquent\Model;

/** Angelegtes Objekt; `flagged` ist null, wenn kein Merker gewünscht war, sonst ob der Anbieter ihn gesetzt hat. */
final readonly class MailFollowUpResult {
    public function __construct(
        public Model $object,
        public ?bool $flagged = null,
    ) {}
}
