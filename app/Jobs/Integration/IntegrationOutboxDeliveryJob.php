<?php
/*
 * Created on   : Sat Jul 04 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IntegrationOutboxDeliveryJob.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\Integration;

use App\Contracts\Integration\IntegrationOutboxDispatcher;
use App\Contracts\PluginDispatcher;
use App\Enums\Integration\IntegrationInboxStatus;
use App\Jobs\AbstractOutboxDeliveryJob;
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Plugins\Support\PluginTenantGate;
use App\Services\Integration\{InboxActionService, IntegrationOutboxDispatcherResolver, IntegrationOutboxService, OutboxFailureCases};
use Illuminate\Database\Eloquent\{Builder, Model};
use InvalidArgumentException;

/**
 * Stellt einen generischen Outbox-Eintrag an das externe System zu
 * (Feature 055, MVP-114). Ablauf im gemeinsamen Skelett (C14); hier nur die
 * Kompensation: sichtbarer Fall in der Integrations-Inbox.
 *
 * @extends AbstractOutboxDeliveryJob<IntegrationOutboxEntry, IntegrationOutboxDispatcher>
 */
class IntegrationOutboxDeliveryJob extends AbstractOutboxDeliveryJob {
    public function handle(IntegrationOutboxService $outbox, IntegrationOutboxDispatcherResolver $resolver): void {
        $this->deliver($outbox, $resolver);
    }

    protected function newEntryQuery(): Builder {
        return IntegrationOutboxEntry::query();
    }

    protected function outboxService(): IntegrationOutboxService {
        return app(IntegrationOutboxService::class);
    }

    /**
     * @param IntegrationOutboxDispatcher $dispatcher
     * @param IntegrationOutboxEntry $entry
     */
    protected function dispatchEntry(PluginDispatcher $dispatcher, Model $entry): bool {
        // Nach dem Einreihen abgeschaltet: nichts senden. Bleibt es dabei, meldet es der Fall „nicht ausgeführt“ (MVP-1931).
        if (PluginTenantGate::switchedOff((string) $entry->plugin_id, (int) $entry->organization_id)) {
            throw new InvalidArgumentException((string) __('integration.outbox.resend.no_dispatcher', ['plugin' => IntegrationInboxItem::sourceLabel((string) $entry->plugin_id)]));
        }
        $confirmed = $dispatcher->dispatch($entry);
        if ($confirmed) {
            $this->closeFailureCase($entry);
        }

        return $confirmed;
    }

    /** Ein erneut gesendeter Eintrag hat noch seinen offenen Fall (MVP-1878): mit der Bestätigung ist er erledigt. */
    private function closeFailureCase(IntegrationOutboxEntry $entry): void {
        $case = IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('organization_id', $entry->organization_id)
            ->where('plugin_id', $entry->plugin_id)
            ->where('dedupe_key', IntegrationInboxItem::DEDUPE_OUTBOX_FAILED . $entry->idempotency_key)
            ->where('status', IntegrationInboxStatus::Open)
            ->first();
        if ($case instanceof IntegrationInboxItem) {
            app(InboxActionService::class)->markResolved($case, IntegrationInboxStatus::ResolvedLocal);
        }
    }

    /** @param IntegrationOutboxEntry $entry */
    protected function compensateEntry(Model $entry, string $reason): void {
        app(OutboxFailureCases::class)->report($entry, $reason, $this->notExecuted);
    }
}
