<?php
/*
 * Created on   : Sun Jul 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InventoryExpiringLotsCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Enums\Notification\NotificationEvent;
use App\Models\Platform\Organization;
use App\Modules\Attributes\BelongsToModule;
use App\Services\Inventory\LotService;
use App\Services\Notification\NotificationDispatcher;
use App\Support\Tz;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * MHD-Überwachung (Feature 048 E2; Vollaudit 2026-07, M19): meldet je
 * Organisation Chargen mit Bestand im Lagerbuch, deren Mindesthaltbarkeit
 * innerhalb des Vorlaufs fällt ({@see LotService::expiringUntil()}).
 * Dedupliziert je Charge über den NotificationDispatcher (Betreff enthält die
 * Lot-ID).
 */
#[BelongsToModule('inventory')]
class InventoryExpiringLotsCommand extends Command {
    use IteratesModuleOrganizations;

    protected $signature = 'inventory:expiring-lots {--days=30 : Vorlauf in Tagen} ' . self::ORGANIZATION_OPTION;

    protected $description = 'Meldet Chargen mit ablaufendem MHD (Feature 048 E2, MHD-Überwachung).';

    public function handle(NotificationDispatcher $dispatcher, LotService $lots): int {
        $days = max(1, (int) $this->option('days'));
        $sent = 0;

        foreach ($this->organizationsToProcess() as $organization) {
            $sent += (int) $this->withOrganizationContext($organization, function (Organization $organization) use ($dispatcher, $lots, $days): int {
                $count = 0;
                foreach ($lots->expiringUntil(Carbon::instance(Tz::today($organization))->addDays($days)) as ['lot' => $lot, 'qty' => $qty]) {
                    if ((int) $lot->organization_id !== (int) $organization->id) {
                        continue;
                    }
                    $date = $lot->best_before?->format('d.m.Y') ?? '';

                    $count += $dispatcher->notify(
                        NotificationEvent::InventoryLotExpiring,
                        $lot,
                        null,
                        [
                            'title' => (string) __('notification.message.inventory_lot_expiring_title', [
                                'lot' => (string) $lot->lot_no,
                                'date' => $date,
                            ]),
                            'title_key' => 'notification.message.inventory_lot_expiring_title',
                            'title_params' => [
                                'lot' => (string) $lot->lot_no,
                                'date' => $date,
                            ],
                            'message' => (string) __('Restbestand :qty — Vorlauf :days Tage.', [
                                'qty' => $qty,
                                'days' => $days,
                            ]),
                            'url' => route('inventory.lots'),
                        ],
                        dedup: true,
                    );
                }

                return $count;
            });
        }

        $this->info(sprintf('%d MHD-Meldung(en) versendet.', $sent));

        return self::SUCCESS;
    }
}
