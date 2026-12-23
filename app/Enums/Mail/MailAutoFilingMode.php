<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoFilingMode.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Mail;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Stufe der automatischen Ablage im Mail-Eingang (Feature 215, MVP-2061):
 * aus (Vorgabe), Probelauf (zeigt nur, was abgelegt würde) oder an.
 */
enum MailAutoFilingMode: string implements HasLabel {
    use HasOptions;

    case Off = 'off';
    case DryRun = 'dry_run';
    case On = 'on';

    public function label(): string {
        return (string) __('enums.mail.auto_filing_mode.' . $this->value);
    }

    /**
     * Stufe eines Postfachs: „aus“ der Organisation schaltet alle Postfächer ab,
     * sonst gilt die Stufe des Postfachs und ohne sie die der Organisation.
     */
    public static function effective(self $organization, ?self $mailbox): self {
        return $organization === self::Off ? self::Off : ($mailbox ?? $organization);
    }
}
