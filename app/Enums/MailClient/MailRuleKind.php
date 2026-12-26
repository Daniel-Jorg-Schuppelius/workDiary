<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleKind.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Art einer Mailregel (MVP-2089): eine Regel wirkt nach dem Abruf von selbst,
 * eine Schnellaktion nur auf Knopfdruck an einer Nachricht. Beide laufen nur
 * in workDiary, nie beim Anbieter.
 */
enum MailRuleKind: string implements HasLabel {
    use HasOptions;

    case Rule = 'rule';
    case QuickAction = 'quick_action';

    public function label(): string {
        return (string) __('mailclient_rules.enum.kind.' . $this->value);
    }

    public function icon(): string {
        return match ($this) {
            self::Rule => 'rule',
            self::QuickAction => 'bolt',
        };
    }
}
