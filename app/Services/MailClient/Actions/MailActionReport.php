<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailActionReport.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Actions;

use App\Enums\MailClient\{MailActionOutcome, MailMessageAction};

/** Ergebnisse einer Aktion über eine oder mehrere Nachrichten, ohne Inhalt. */
final class MailActionReport {
    /** @var array<string, int> Ergebnis → Anzahl */
    private array $counts = [];

    private ?MailActionResult $failure = null;

    private int $skipped = 0;

    public function __construct(public readonly MailMessageAction $action) {}

    public function add(MailActionResult $result): void {
        $this->counts[$result->outcome->value] = ($this->counts[$result->outcome->value] ?? 0) + 1;
        if ($this->failure === null && ! $result->outcome->isSuccess() && ! $result->outcome->isOutdated()) {
            $this->failure = $result;
        }
    }

    /** Nach einem Abbruch nicht mehr versucht. */
    public function skip(int $count): void {
        $this->skipped += max(0, $count);
    }

    public function count(MailActionOutcome ...$outcomes): int {
        $sum = 0;
        foreach ($outcomes as $outcome) {
            $sum += $this->counts[$outcome->value] ?? 0;
        }

        return $sum;
    }

    public function succeeded(): int {
        return $this->count(MailActionOutcome::Applied, MailActionOutcome::AppliedAwaitingSync, MailActionOutcome::Unchanged);
    }

    /** Nicht übernommen: gescheitert oder nach einem Abbruch nicht mehr versucht. */
    public function failed(): int {
        return $this->count(...array_filter(MailActionOutcome::cases(), static fn (MailActionOutcome $o): bool => ! $o->isSuccess() && ! $o->isOutdated())) + $this->skipped;
    }

    /** Erstes Scheitern; nennt den Grund für die Meldung. */
    public function failure(): ?MailActionResult {
        return $this->failure;
    }
}
