<?php
/*
 * Created on   : Mon Oct 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContractObligationStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Contract;

use App\Enums\Concerns\HasTransitions;
use App\Enums\Contracts\HasStatusTransitions;

/**
 * Stand eines Vertragstermins (Welle D, CLM). Der Fristen-Scan markiert
 * offene Termine als versäumt; erledigen und schließen lässt sich ein Termin,
 * solange er offen oder versäumt ist. Eine versäumte Pflicht wird wieder offen,
 * wenn ihr Termin auf heute oder später verschoben wird (Nachfrist).
 * „Geschlossen“ beendet eine Pflicht ohne Erfüllung — bei wiederkehrenden
 * Pflichten endet damit die Serie, es entsteht keine Folgepflicht.
 */
enum ContractObligationStatus: string implements HasStatusTransitions {
    use HasTransitions;

    case Open = 'open';
    case Done = 'done';
    case Missed = 'missed';
    case Closed = 'closed';

    public function label(): string {
        return match ($this) {
            self::Open => (string) __('enums.contract.contract_obligation_status.open'),
            self::Done => (string) __('enums.contract.contract_obligation_status.done'),
            self::Missed => (string) __('enums.contract.contract_obligation_status.missed'),
            self::Closed => (string) __('enums.contract.contract_obligation_status.closed'),
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Open => [self::Done, self::Missed, self::Closed],
            // Zurück auf offen nur über das Verschieben auf einen Termin, der noch nicht verstrichen ist.
            self::Missed => [self::Done, self::Closed, self::Open],
            self::Done, self::Closed => [],
        };
    }

    /** Erledigt oder geschlossen — nichts mehr zu tun. */
    public function isSettled(): bool {
        return $this === self::Done || $this === self::Closed;
    }

    public function tone(): string {
        return match ($this) {
            self::Open => 'info',
            self::Done => 'success',
            self::Missed => 'error',
            self::Closed => 'neutral',
        };
    }
}
