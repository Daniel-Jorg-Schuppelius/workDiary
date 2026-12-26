<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleOutcome.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Ergebnis einer Regel an einer Nachricht (MVP-2089). Nur Code und Stand, nie
 * Inhalt; je Regel und Nachricht gibt es genau ein Ergebnis.
 */
enum MailRuleOutcome: string implements HasLabel {
    use HasOptions;

    case Applied = 'applied';
    case Partial = 'partial';
    case Failed = 'failed';

    public function label(): string {
        return (string) __('mailclient_rules.enum.outcome.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Applied => 'success',
            self::Partial => 'warning',
            self::Failed => 'error',
        };
    }
}
