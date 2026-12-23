<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AbstractStalledOutbox.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Integration;

use App\Enums\Integration\IntegrationOutboxStatus;
use App\Models\Integration\IntegrationOutboxEntry;
use App\Models\Inventory\InventoryOutboxEntry;
use App\Models\MailClient\MailDispatch;
use App\Services\Integration\Contracts\StalledOutbox;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\DB;

/**
 * Gemeinsamer Ablauf hängender Outbox-Einträge (MVP-1907, MVP-1929); je Stack bleiben Tabelle, Statuswechsel und Ziel
 * der Meldung. Die Statuswerte beider Outboxen sind gleich.
 *
 * @template TEntry of IntegrationOutboxEntry|InventoryOutboxEntry
 */
abstract class AbstractStalledOutbox implements StalledOutbox {
    /** @return Builder<TEntry> */
    abstract protected function entries(): Builder;

    /** @param TEntry $entry */
    abstract protected function giveUp(Model $entry, CarbonInterface $untouchedSince, string $reason): bool;

    /** @param TEntry $entry */
    abstract protected function openCase(Model $entry, string $reason, bool $neverSent): void;

    public function stalled(CarbonInterface $untouchedSince): iterable {
        return $this->entries()->withoutGlobalScopes()
            ->whereIn('status', [IntegrationOutboxStatus::Pending->value, IntegrationOutboxStatus::Processing->value, IntegrationOutboxStatus::Failed->value])
            ->where('updated_at', '<', $untouchedSince)
            ->lazyById(200);
    }

    /** @param TEntry $entry */
    public function report(IntegrationOutboxEntry|InventoryOutboxEntry|MailDispatch $entry, CarbonInterface $untouchedSince, string $reason, bool $neverSent): bool {
        // Versandaufträge meldet der Mailclient selbst (MailDispatchStalledOutbox).
        if ($entry instanceof MailDispatch) {
            return false;
        }

        return DB::transaction(function () use ($entry, $untouchedSince, $reason, $neverSent): bool {
            if (! $this->giveUp($entry, $untouchedSince, $reason)) {
                return false;
            }
            $this->openCase($entry, $reason, $neverSent);

            return true;
        });
    }
}
