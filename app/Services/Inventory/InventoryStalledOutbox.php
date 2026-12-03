<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InventoryStalledOutbox.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\InventoryOutboxEntry;
use App\Models\Platform\Organization;
use App\Services\Integration\AbstractStalledOutbox;
use App\Services\Licensing\ModuleStatusResolver;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\LazyCollection;

/**
 * Hängende Übertragungen der Lager-Outbox (MVP-1929): Konflikt im Lager, mit Gegenbuchung oder „Lokal belassen“. Ist
 * „Lager“ für eine Organisation aus, warten ihre Einträge mit Absicht — sie hängen nicht.
 *
 * @extends AbstractStalledOutbox<InventoryOutboxEntry>
 */
final class InventoryStalledOutbox extends AbstractStalledOutbox {
    public function __construct(
        private readonly InventoryOutboxService $outbox,
        private readonly ModuleStatusResolver $modules,
    ) {}

    public function stalled(CarbonInterface $untouchedSince): iterable {
        /** @var array<int, bool> $active */
        $active = [];

        return LazyCollection::make(function () use ($untouchedSince, &$active): iterable {
            foreach (parent::stalled($untouchedSince) as $entry) {
                $organizationId = (int) $entry->organization_id;
                $active[$organizationId] ??= $this->moduleActive($organizationId);
                if ($active[$organizationId]) {
                    yield $entry;
                }
            }
        });
    }

    protected function entries(): Builder {
        return InventoryOutboxEntry::query();
    }

    protected function giveUp(Model $entry, CarbonInterface $untouchedSince, string $reason): bool {
        return $this->outbox->giveUpStalled($entry, $untouchedSince, $reason);
    }

    protected function openCase(Model $entry, string $reason, bool $neverSent): void {
        $this->outbox->openConflict($entry, $reason, $neverSent);
    }

    private function moduleActive(int $organizationId): bool {
        $organization = Organization::query()->find($organizationId);

        return $organization instanceof Organization && $this->modules->isActiveFor($organization, 'module.lager');
    }
}
