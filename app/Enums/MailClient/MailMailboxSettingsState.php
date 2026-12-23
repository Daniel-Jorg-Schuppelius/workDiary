<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMailboxSettingsState.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Ob ein Postfach Einstellungen beim Anbieter (Abwesenheit, Serverregeln,
 * Kategorienfarben) aus workDiary zulässt (MVP-2089). Ohne Fähigkeit des
 * Anbieters heißt es „nicht verfügbar“, nie „aktiv“.
 */
enum MailMailboxSettingsState: string implements HasLabel {
    use HasOptions;

    case Available = 'available';
    case ConsentRequired = 'consent_required';
    case Unsupported = 'unsupported';

    public function label(): string {
        return (string) __('mailclient_rules.enum.settings_state.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Available => 'success',
            self::ConsentRequired => 'warning',
            self::Unsupported => 'neutral',
        };
    }
}
