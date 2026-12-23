<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SinceVisitReport.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Timeline\SinceVisit;

use Carbon\CarbonImmutable;

/**
 * „Neu seit letztem Öffnen“ für eine Person an Kunde oder Auftrag (Feature 213):
 * Bezugspunkt mit Herkunft und die Bereiche mit Neuem.
 */
final readonly class SinceVisitReport {
    /**
     * @param  string  $basis  Herkunft des Bezugspunkts: visit, order, default oder days
     * @param  string  $choice  gewählte Option (visit oder Tageszahl)
     * @param  list<SinceVisitGroup>  $groups
     */
    public function __construct(
        public CarbonImmutable $since,
        public string $basis,
        public string $choice,
        public array $groups,
    ) {}

    public function isEmpty(): bool {
        return $this->groups === [];
    }

    public function total(): int {
        return array_sum(array_map(static fn (SinceVisitGroup $group): int => $group->total, $this->groups));
    }
}
