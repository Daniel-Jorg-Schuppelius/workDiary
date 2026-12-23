<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingReason.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Communication;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Warum eine Mail als sicherer Treffer galt (Feature 215, MVP-2061): die
 * Kennung des Auftrags im Betreff oder der eindeutige Kunde über den
 * Absender mit genau einem passenden offenen Auftrag.
 */
enum MailFilingReason: string implements HasLabel {
    use HasOptions;

    case OrderTag = 'order_tag';
    case Sender = 'sender';

    public function label(): string {
        return (string) __('enums.communication.mail_filing_reason.' . $this->value);
    }
}
