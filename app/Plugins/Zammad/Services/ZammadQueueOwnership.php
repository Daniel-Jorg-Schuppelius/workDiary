<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ZammadQueueOwnership.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Zammad\Services;

use App\Models\ServiceTicket\ServiceQueue;
use App\Plugins\Support\PluginTenantGate;
use App\Plugins\Zammad\Models\ZammadConnection;
use App\Plugins\Zammad\ZammadPlugin;
use Illuminate\Support\Facades\DB;

/**
 * Datenführerschaft der Ziel-Queues: Zammad führt eine Queue genau dann, wenn
 * eine betriebsbereite Verbindung Service-Tickets in sie importiert. Sonst
 * blieben ihre Tickets gesperrt, obwohl kein Fremdsystem mehr führt.
 */
final class ZammadQueueOwnership {
    /** Alle Queues, die eine Verbindung der Organisation nennt. */
    public function syncOrganization(int $organizationId): void {
        $this->sync($organizationId, ...ZammadConnection::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereNotNull('service_queue_id')
            ->orderBy('id')
            ->get(['service_queue_id'])
            ->map(static fn (ZammadConnection $connection): ?int => $connection->service_queue_id)
            ->all());
    }

    public function sync(int $organizationId, ?int ...$queueIds): void {
        $queueIds = array_values(array_unique(array_filter($queueIds)));
        sort($queueIds);

        foreach ($queueIds as $queueId) {
            DB::transaction(function () use ($organizationId, $queueId): void {
                $queue = ServiceQueue::query()
                    ->withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->whereKey($queueId)
                    ->lockForUpdate()
                    ->first();
                $ownership = $this->isImportedInto($organizationId, $queueId) ? ServiceQueue::OWNERSHIP_EXTERNAL : ServiceQueue::OWNERSHIP_NATIVE;
                if ($queue instanceof ServiceQueue && $queue->data_ownership !== $ownership) {
                    $queue->forceFill(['data_ownership' => $ownership])->save();
                }
            });
        }
    }

    private function isImportedInto(int $organizationId, int $queueId): bool {
        // Der Org-Schalter hält jeden geplanten Import an; ohne Zeile entscheidet allein die Verbindung.
        return ! PluginTenantGate::switchedOff(ZammadPlugin::ID, $organizationId) && ZammadConnection::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('active', true)
            ->where('ticket_target', ZammadConnection::TARGET_SERVICE_TICKET)
            ->where('service_queue_id', $queueId)
            ->get()
            ->contains(static fn (ZammadConnection $connection): bool => $connection->isActive());
    }
}
