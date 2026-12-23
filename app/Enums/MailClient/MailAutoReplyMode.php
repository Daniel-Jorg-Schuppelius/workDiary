<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoReplyMode.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Stand der Abwesenheitsnotiz beim Anbieter (MVP-2089), Graph
 * `automaticRepliesSetting.status`. workDiary schaltet sie nur mit Zeitraum
 * ein; „ohne Ende“ zeigt es an, wenn ein anderes Programm sie so gesetzt hat.
 */
enum MailAutoReplyMode: string implements HasLabel {
    use HasOptions;

    case Off = 'off';
    case Scheduled = 'scheduled';
    case Always = 'always';

    public function label(): string {
        return (string) __('mailclient_rules.enum.autoreply_mode.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Off => 'neutral',
            self::Scheduled => 'info',
            self::Always => 'warning',
        };
    }
}
