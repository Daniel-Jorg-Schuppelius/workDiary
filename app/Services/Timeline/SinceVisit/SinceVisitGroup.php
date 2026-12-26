<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SinceVisitGroup.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Timeline\SinceVisit;

use App\Services\Timeline\TimelineItem;

/** Ein Bereich in „Neu seit letztem Öffnen“ (Feature 213): Einträge einer Art, jüngste zuerst. */
final readonly class SinceVisitGroup {
    /** Ab dieser Zahl ist die Gruppe zugeklappt. */
    public const int COLLAPSE_FROM = 6;

    /**
     * @param  list<TimelineItem>  $items  höchstens das Limit der Quelle
     * @param  int  $total  alle Einträge seit dem Bezugspunkt
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public int $order,
        public array $items,
        public int $total,
    ) {}

    public function collapsed(): bool {
        return $this->total >= self::COLLAPSE_FROM;
    }

    public function hiddenCount(): int {
        return max(0, $this->total - count($this->items));
    }
}
