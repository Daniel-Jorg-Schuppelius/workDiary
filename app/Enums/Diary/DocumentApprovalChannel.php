<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentApprovalChannel.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Diary;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Weg einer Vorlage zur Kundenfreigabe (Feature 218): im Portal entscheidet
 * der Kunde selbst, per Mail erfasst das Team eine Antwort als Freigabe.
 */
enum DocumentApprovalChannel: string implements HasLabel {
    use HasOptions;

    case Portal = 'portal';
    case Mail = 'mail';

    public function label(): string {
        return (string) __('portal_flow.approval_channel.' . $this->value);
    }
}
