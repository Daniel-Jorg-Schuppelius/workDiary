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
use App\Contracts\{OutboxTransitionService, PluginDispatcher};
use App\Enums\Integration\IntegrationInboxStatus;
use App\Jobs\AbstractOutboxDeliveryJob;
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Services\Integration\{InboxActionService, IntegrationOutboxDispatcherResolver, IntegrationOutboxService, OutboxFailureCases};
use Illuminate\Database\Eloquent\{Builder, Model};
use Throwable;

/**
 * Stellt einen generischen Outbox-Eintrag an das externe System zu
 * (Feature 055, MVP-114). Ablauf im gemeinsamen Skelett (C14); hier nur die
 * Kompensation: sichtbarer Fall in der Integrations-Inbox.
 *
 * @extends AbstractOutboxDeliveryJob<IntegrationOutboxEntry, IntegrationOutboxDispatcher>
 */
class IntegrationOutboxDeliveryJob extends AbstractOutboxDeliveryJob {
    /** Der letzte Versuch hat das Fremdsystem sicher nicht erreicht oder wurde abgelehnt (MVP-1892). */
    private bool $notExecuted = false;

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
        $this->notExecuted = false;

        try {
            $confirmed = $dispatcher->dispatch($entry);
        } catch (Throwable $e) {
            $this->notExecuted = OutboxFailureCases::notExecuted($e);
            if (! $this->notExecuted) {
                OutboxFailureCases::rememberUnclearAttempt($entry);
            }

            throw $e;
        }
        if ($confirmed) {
            OutboxFailureCases::forgetUnclearAttempt($entry);
            $this->closeFailureCase($entry);
        } else {
            OutboxFailureCases::rememberUnclearAttempt($entry);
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

    /**
     * Ohne Dispatcher bliebe der Eintrag unsichtbar liegen: als Fall melden, gesendet wurde nichts.
     *
     * @param IntegrationOutboxEntry $entry
     */
    protected function undeliverable(Model $entry, OutboxTransitionService $outbox, string $reason): void {
        $this->notExecuted = true;
        $outbox->markCompensationRequired($entry, $reason);
        $this->compensateEntry($entry, $reason);
    }

    public function failed(?Throwable $e): void {
        // Abbruch durch die Queue (Zeitüberschreitung, Worker beendet): der Aufruf kann draußen angekommen sein.
        $this->notExecuted = $e !== null && OutboxFailureCases::notExecuted($e);

        parent::failed($e);
    }

    /** @param IntegrationOutboxEntry $entry */
    protected function compensateEntry(Model $entry, string $reason): void {
        app(OutboxFailureCases::class)->report($entry, $reason, $this->notExecuted);
    }
}
