<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Communication;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/**
 * Stand einer automatischen Ablage (Feature 215, MVP-2061). Ein Probelauf
 * legt nichts ab und bleibt, wie er ist; eine Ablage wird gesehen oder
 * zurückgenommen.
 */
enum MailFilingStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Simulated = 'simulated';
    case Filed = 'filed';
    case Acknowledged = 'acknowledged';
    case Undone = 'undone';

    public function label(): string {
        return (string) __('enums.communication.mail_filing_status.' . $this->value);
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Filed => [self::Acknowledged, self::Undone],
            self::Acknowledged => [self::Undone],
            self::Simulated, self::Undone => [],
        };
    }

    public function tone(): string {
        return match ($this) {
            self::Simulated => 'info',
            self::Filed => 'warning',
            self::Acknowledged => 'success',
            self::Undone => 'neutral',
        };
    }
}
