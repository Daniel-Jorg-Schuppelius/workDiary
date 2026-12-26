<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleInput.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Rules;

use App\Enums\MailClient\MailRuleKind;

/**
 * Eingaben einer Regel oder Schnellaktion (MVP-2089). `conditions` ist schon
 * die DSL ({@see MailRuleConditions::fromRows()}), `actions` die gesendeten
 * Wirkungen mit Parametern; geprüft werden sie im Dienst gegen Rechte und Ziele.
 */
final readonly class MailRuleInput {
    /**
     * @param  array<string, mixed>|null  $conditions
     * @param  list<array<string, mixed>>  $actions
     */
    public function __construct(
        public MailRuleKind $kind,
        public string $name,
        public int $priority,
        public bool $isActive,
        public bool $isFinal,
        public ?array $conditions,
        public array $actions,
    ) {}
}
