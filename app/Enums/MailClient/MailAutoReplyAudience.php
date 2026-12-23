<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoReplyAudience.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Wer außerhalb der Organisation die Abwesenheitsnotiz erhält (Graph `externalAudience`, MVP-2089). */
enum MailAutoReplyAudience: string implements HasLabel {
    use HasOptions;

    case None = 'none';
    case ContactsOnly = 'contacts_only';
    case All = 'all';

    public function label(): string {
        return (string) __('mailclient_rules.enum.autoreply_audience.' . $this->value);
    }
}
