<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailPriority.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Priorität einer ausgehenden Mail (MVP-2090); Kopfzeilen `Importance` und `X-Priority`. */
enum MailPriority: string implements HasLabel {
    use HasOptions;

    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';

    public function label(): string {
        return (string) __('mailclient_send.priority.' . $this->value);
    }

    /** Stufe der Kopfzeile `X-Priority` (1 = höchste, 5 = niedrigste). */
    public function xPriority(): int {
        return match ($this) {
            self::High => 1,
            self::Normal => 3,
            self::Low => 5,
        };
    }
}
