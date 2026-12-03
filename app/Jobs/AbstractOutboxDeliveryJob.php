<?php
/*
 * Created on   : Sat Jul 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AbstractOutboxDeliveryJob.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\{OutboxTransitionService, PluginDispatcher};
use App\Models\Integration\IntegrationOutboxEntry;
use App\Models\Inventory\InventoryOutboxEntry;
use App\Services\Integration\{AbstractPluginDispatcherResolver, OutboxFailureCases};
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, MaxAttemptsExceededException, SerializesModels, TimeoutExceededException};
use Illuminate\Queue\Jobs\SyncJob;
use RuntimeException;
use Throwable;

/**
 * Gemeinsames Zustell-Skelett der Outbox-Delivery-Jobs (C14): Entry-Refetch
 * mit Terminal-Guard, Dispatcher-Auflösung, Retry/Backoff über die Queue und
 * die mark*-Übergänge. Idempotent über den `idempotency_key`; nach Aufbrauchen
 * aller Versuche kompensationspflichtig — der lokale Stand bleibt bestehen,
 * der Ausgleich erfolgt fachlich (kein Rollback). Je Stack bleiben Vorprüfung
 * (Modul-Gate) und Kompensationsziel.
 *
 * @template TEntry of IntegrationOutboxEntry|InventoryOutboxEntry
 * @template TDispatcher of PluginDispatcher
 */
abstract class AbstractOutboxDeliveryJob implements ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Über dem Worker-Standard von 60 s: ein einzelner api-toolkit-Aufruf
     * braucht im Fehlerfall bis zu 3 × 20 s plus Backoff. Erst innerhalb des
     * Budgets kommt der Transportfehler bei den Dispatchern an (Create-Pfad:
     * Log statt Inbox-Fall); unter retry_after 630 s der DB-Queue.
     */
    public int $timeout = 180;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    /** Der letzte Versuch hat das Fremdsystem sicher nicht erreicht oder wurde abgelehnt (MVP-1892). */
    protected bool $notExecuted = false;

    public function __construct(public readonly int $entryId) {}

    /**
     * Frische Query auf die konkrete Outbox-Tabelle (class-string<TEntry>::query()
     * würde den Template-Typ bei Larastan zu Model kollabieren).
     *
     * @return Builder<TEntry>
     */
    abstract protected function newEntryQuery(): Builder;

    /**
     * Service für den failed()-Pfad (handle() bekommt ihn injiziert).
     *
     * @return OutboxTransitionService<TEntry>
     */
    abstract protected function outboxService(): OutboxTransitionService;

    /**
     * Externe Zustellung über den aufgelösten Dispatcher; true = bestätigt.
     *
     * @param TDispatcher $dispatcher
     * @param TEntry $entry
     */
    abstract protected function dispatchEntry(PluginDispatcher $dispatcher, Model $entry): bool;

    /**
     * Fachliche Kompensation nach Aufbrauchen aller Versuche — Ziel bleibt je
     * Stack (Inbox-Fall bzw. PendingExternalConflict).
     *
     * @param TEntry $entry
     */
    abstract protected function compensateEntry(Model $entry, string $reason): void;

    /**
     * Gemeinsamer Zustellablauf — die konkreten handle()-Methoden reichen ihre
     * typisiert injizierten Abhängigkeiten hierher durch.
     *
     * @param OutboxTransitionService<TEntry> $outbox
     * @param AbstractPluginDispatcherResolver<TDispatcher> $resolver
     */
    protected function deliver(OutboxTransitionService $outbox, AbstractPluginDispatcherResolver $resolver): void {
        $entry = $this->findEntry();
        if ($entry === null) {
            return;
        }

        $dispatcher = $resolver->for($entry->plugin_id);
        if ($dispatcher === null) {
            $this->undeliverable($entry, $outbox, 'kein Dispatcher für Plugin: ' . ($entry->plugin_id ?? '—'));

            return;
        }

        if (! $outbox->markProcessing($entry)) {
            return;
        }

        try {
            $this->notExecuted = false;
            if ($this->dispatchEntry($dispatcher, $entry)) {
                OutboxFailureCases::forgetUnclearAttempt($entry);
                $outbox->markConfirmed($entry);

                return;
            }

            throw new RuntimeException('extern nicht bestätigt');
        } catch (Throwable $e) {
            $this->notExecuted = OutboxFailureCases::notExecuted($e);
            if (! $this->notExecuted) {
                OutboxFailureCases::rememberUnclearAttempt($entry);
            }
            // QUEUE_CONNECTION=sync kennt keine Wiederholung: der Wurf landete
            // als 500 in der auslösenden Nutzeraktion — gleich kompensieren.
            if ($this->attempts() < $this->tries && ! $this->job instanceof SyncJob) {
                $outbox->markFailed($entry, $e->getMessage());

                throw $e; // Queue-Wiederholung auslösen
            }

            $this->compensate($entry, $outbox, $e->getMessage());
        }
    }

    /**
     * Ohne Dispatcher bliebe der Eintrag unsichtbar liegen: melden, gesendet wurde nichts.
     *
     * @param TEntry $entry
     * @param OutboxTransitionService<TEntry> $outbox
     */
    private function undeliverable(Model $entry, OutboxTransitionService $outbox, string $reason): void {
        $this->notExecuted = true;
        $this->compensate($entry, $outbox, $reason);
    }

    /** Sicherheitsnetz der Queue nach Aufbrauchen aller Versuche. */
    public function failed(?Throwable $e): void {
        $entry = $this->findEntry();
        if ($entry === null) {
            return;
        }
        // Abbruch durch die Queue (Zeitüberschreitung, Worker beendet): der Aufruf kann draußen angekommen sein.
        $this->notExecuted = $e !== null && OutboxFailureCases::notExecuted($e);

        // Die Queue-Ausnahmen nennen nur den Job-Klassennamen („… has timed out.")
        // — der Grund landet als Untertitel in der Inbox.
        $reason = match (true) {
            $e instanceof TimeoutExceededException => 'Zeitüberschreitung bei der Zustellung',
            $e instanceof MaxAttemptsExceededException => 'Zustellung nach zu vielen Versuchen abgebrochen',
            default => $e?->getMessage() ?? 'Zustellung fehlgeschlagen',
        };

        $this->compensate($entry, $this->outboxService(), $reason);
    }

    /**
     * @param TEntry $entry
     * @param OutboxTransitionService<TEntry> $outbox
     */
    private function compensate(Model $entry, OutboxTransitionService $outbox, string $reason): void {
        $outbox->markCompensationRequired($entry, $reason);
        $this->compensateEntry($entry, $reason);
    }

    /**
     * Entry-Refetch ohne globale Scopes; terminale Einträge sind erledigt.
     *
     * @return TEntry|null
     */
    private function findEntry(): ?Model {
        $entry = $this->newEntryQuery()->withoutGlobalScopes()->find($this->entryId);

        return $entry === null || $entry->status->isTerminal() ? null : $entry;
    }
}
