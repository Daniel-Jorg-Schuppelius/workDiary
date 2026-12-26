<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleField.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Prüfbare Kopfangaben einer Mailregel (MVP-2089). Bewusst ohne Text und
 * Anhangsnamen: Regeln lesen nur, was die Liste ohnehin zeigt.
 */
enum MailRuleField: string implements HasLabel {
    use HasOptions;

    case From = 'from';
    case Recipients = 'recipients';
    case Subject = 'subject';
    case HasAttachments = 'has_attachments';

    public function label(): string {
        return (string) __('mailclient_rules.enum.field.' . $this->value);
    }

    /** @return list<MailRuleOperator> */
    public function operators(): array {
        return $this === self::HasAttachments
            ? [MailRuleOperator::IsTrue, MailRuleOperator::IsFalse]
            : [MailRuleOperator::Contains, MailRuleOperator::NotContains, MailRuleOperator::Equals, MailRuleOperator::StartsWith, MailRuleOperator::EndsWith];
    }
}
