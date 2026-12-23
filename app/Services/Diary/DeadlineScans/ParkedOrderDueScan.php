<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ParkedOrderDueScan.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\DeadlineScans;

use App\Models\Diary\DiaryEntry;
use App\Services\Diary\Parking\OrderParking;
use App\Services\Notification\DeadlineScans\{AbstractDeadlineScan, DeadlineScanOptions};
use App\Services\Notification\NotificationDispatcher;

/**
 * Wiedervorlage fällig (Feature 210, MVP-2046): bis zu einem Tag geparkte
 * Aufträge, deren Tag heute nach Ortszeit erreicht ist. Der Lauf geht je
 * Zeitzone durch; gemeldet wird je Park-Eintrag einmal.
 */
final class ParkedOrderDueScan extends AbstractDeadlineScan {
    public function __construct(private readonly OrderParking $parking) {}

    public function key(): string {
        return 'parked_orders';
    }

    public function run(NotificationDispatcher $dispatcher, DeadlineScanOptions $options): int {
        $sent = 0;
        foreach (DiaryEntry::query()->withoutGlobalScopes()->parkDue()->lazyById(200) as $entry) {
            if ($this->moduleActiveFor($entry->organization_id)) {
                $sent += $this->parking->notifyDue($entry);
            }
        }

        return $sent;
    }
}
