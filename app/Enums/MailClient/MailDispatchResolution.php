<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchResolution.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Wie ein Klärfall des Versands erledigt wurde (MVP-2041). Ein Auftrag ohne
 * Erledigung, der ungeklärt oder abgewiesen ist, steht im Postausgang offen.
 */
enum MailDispatchResolution: string implements HasLabel {
    use HasOptions;

    /** Der Abgleich fand die Message-ID im Gesendet-Ordner. */
    case SentFolder = 'sent_folder';
    /** Die Person bestätigt, dass die Mail hinausging. */
    case Confirmed = 'confirmed';
    /** Die Person hat mit neuem Auftrag erneut gesendet. */
    case Resent = 'resent';
    case Dismissed = 'dismissed';
    /** Ein späterer Versand desselben Entwurfs wurde angenommen. */
    case Superseded = 'superseded';

    public function label(): string {
        return (string) __('mailclient_send.resolution.' . $this->value);
    }
}
