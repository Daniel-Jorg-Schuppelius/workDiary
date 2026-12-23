<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountKind.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Persönliches Postfach (genau ein Eigentümer) oder gemeinsames Postfach mit ausdrücklichen Mitgliedern (Feature 209). */
enum MailAccountKind: string implements HasLabel {
    use HasOptions;

    case Personal = 'personal';
    case Shared = 'shared';

    public function label(): string {
        return (string) __('mailclient.enum.account_kind.' . $this->value);
    }
}
