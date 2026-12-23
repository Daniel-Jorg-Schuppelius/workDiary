<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailServerRule.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\AutoReply;

/** Regel, die beim Anbieter läuft (MVP-2089); workDiary zeigt sie nur an. */
final readonly class MailServerRule {
    public function __construct(
        public string $name,
        public int $sequence,
        public bool $isEnabled,
        public bool $hasError,
    ) {}
}
