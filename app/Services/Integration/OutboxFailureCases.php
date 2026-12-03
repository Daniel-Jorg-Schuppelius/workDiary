<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OutboxFailureCases.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Integration;

use APIToolkit\Exceptions\ApiException;
use App\Contracts\Integration\NothingSent;
use App\Enums\Integration\{IntegrationInboxStatus, IntegrationOutboxStatus};
use App\Models\Audit\AuditLog;
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Models\Platform\User;
use App\Plugins\Contracts\InboxConflictActions;
use App\Plugins\PluginManager;
use App\Support\MorphMap;
use App\Support\Ui\UiAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{Cache, DB, Request};
use InvalidArgumentException;
use Throwable;

/**
 * „Erneut senden“ an Fällen des Integrations-Eingangs aus endgültig
 * gescheiterten Outbox-Zustellungen, für jedes Plugin (MVP-1892). Ein Plugin
 * mit eigener Konfliktlösung am Fall (orgaMAX, Ablage-Spiegel) behält seinen Weg.
 */
class OutboxFailureCases {
    public function __construct(
        private readonly IntegrationOutboxService $outbox,
        private readonly IntegrationOutboxDispatcherResolver $dispatchers,
        private readonly PluginManager $plugins,
    ) {}

    /** Das Fremdsystem hat den Aufruf sicher nicht ausgeführt: nichts gesendet oder mit 4xx abgelehnt. */
    public static function notExecuted(Throwable $e): bool {
        return $e instanceof InvalidArgumentException
            // Ziel von der Adressprüfung abgewiesen, auch in der Hülle des Plugins (MVP-1933).
            || $e instanceof NothingSent
            || $e->getPrevious() instanceof NothingSent
            || ($e instanceof ApiException && $e->getCode() >= 400 && $e->getCode() < 500 && $e->getCode() !== 408);
    }

    /** Ein früherer Versuch derselben Zustellung kann angekommen sein, auch wenn der letzte abgelehnt wird. */
    public static function rememberUnclearAttempt(Model $entry): void {
        Cache::put(self::unclearKey($entry), true, now()->addDays(7));
    }

    public static function forgetUnclearAttempt(Model $entry): void {
        Cache::forget(self::unclearKey($entry));
    }

    /** Ausgang der gescheiterten Zustellung: sicher nicht ausgeführt nur, wenn auch kein früherer Versuch unklar war. */
    public static function outcome(Model $entry, bool $notExecuted): string {
        return $notExecuted && Cache::get(self::unclearKey($entry)) !== true ? IntegrationInboxItem::OUTBOX_NOT_EXECUTED : IntegrationInboxItem::OUTBOX_UNCLEAR;
    }

    /** Je Outbox ein eigener Schlüsselraum: `integration-outbox-unclear:`, `inventory-outbox-unclear:`. */
    private static function unclearKey(Model $entry): string {
        return str_replace('_', '-', $entry->getTable()) . '-unclear:' . $entry->getKey();
    }

    /**
     * Sichtbarer Fall statt stillem Verlust: der lokale Stand gilt, die externe Seite ist veraltet. Ein Fall mit
     * unklarem Ausgang bleibt unklar, auch wenn ein späterer Versuch abgelehnt wird.
     */
    public function report(IntegrationOutboxEntry $entry, string $reason, bool $notExecuted): IntegrationInboxItem {
        $outcome = [IntegrationInboxItem::SNAPSHOT_OUTBOX_OUTCOME => self::outcome($entry, $notExecuted)];

        $case = IntegrationInboxItem::query()->withoutGlobalScopes()->firstOrCreate([
            'organization_id' => $entry->organization_id,
            'plugin_id' => $entry->plugin_id,
            'dedupe_key' => IntegrationInboxItem::DEDUPE_OUTBOX_FAILED . $entry->idempotency_key,
        ], [
            'source' => $entry->plugin_id,
            'target_type' => $entry->subject_type ?? $entry->operation,
            'external_type' => $entry->operation,
            'external_id' => (string) $entry->id,
            'case_type' => IntegrationInboxItem::CASE_CONFLICT,
            'status' => IntegrationInboxStatus::Open,
            'referenceable_type' => $entry->subject_type,
            'referenceable_id' => $entry->subject_id,
            'local_snapshot' => $entry->payload,
            'remote_snapshot' => $outcome,
            'display_title' => $entry->operation,
            'display_subtitle' => mb_substr($reason, 0, 120),
            'occurred_at' => now(),
        ]);

        // Erneut gesendet und wieder gescheitert: der offene Fall zeigt den neuen Grund und Ausgang.
        if (! $case->wasRecentlyCreated && $case->isOpen()) {
            if ($case->outboxOutcomeUnclear()) {
                $outcome = [IntegrationInboxItem::SNAPSHOT_OUTBOX_OUTCOME => IntegrationInboxItem::OUTBOX_UNCLEAR];
            }
            $case->forceFill([
                'remote_snapshot' => $outcome + (array) ($case->remote_snapshot ?? []),
                'display_subtitle' => mb_substr($reason, 0, 120),
            ])->save();
        }

        return $case;
    }

    /** Endgültig gescheiterter Eintrag eines offenen Falls, den dieser Weg erneut senden darf. */
    public function resendable(IntegrationInboxItem $item): ?IntegrationOutboxEntry {
        return $this->resendableAmong([$item])[(int) $item->getKey()] ?? null;
    }

    /**
     * @param iterable<IntegrationInboxItem> $items
     * @return array<int, IntegrationOutboxEntry> Fall-ID → Eintrag
     */
    public function resendableAmong(iterable $items): array {
        $keys = [];
        foreach ($items as $item) {
            if ($item->isOpen() && $item->isOutboxFailure() && ! $this->pluginDecides($item)) {
                $keys[(int) $item->getKey()] = [
                    (int) $item->organization_id,
                    (string) $item->plugin_id,
                    substr((string) $item->dedupe_key, strlen(IntegrationInboxItem::DEDUPE_OUTBOX_FAILED)),
                ];
            }
        }
        if ($keys === []) {
            return [];
        }

        $entries = IntegrationOutboxEntry::query()->withoutGlobalScopes()
            ->whereIn('organization_id', array_unique(array_column($keys, 0)))
            ->whereIn('idempotency_key', array_unique(array_column($keys, 2)))
            ->where('status', IntegrationOutboxStatus::CompensationRequired->value)
            ->orderBy('id')
            ->get();

        $found = [];
        foreach ($keys as $itemId => [$organizationId, $pluginId, $idempotencyKey]) {
            $entry = $entries->first(static fn (IntegrationOutboxEntry $entry): bool => (int) $entry->organization_id === $organizationId
                && (string) $entry->plugin_id === $pluginId
                && (string) $entry->idempotency_key === $idempotencyKey);
            if ($entry instanceof IntegrationOutboxEntry) {
                $found[$itemId] = $entry;
            }
        }

        return $found;
    }

    /** Bei unklarem Ausgang öffnet die Aktion den Dialog mit Warnung und Bestätigung. */
    public function action(IntegrationInboxItem $item): UiAction {
        $label = (string) __('integration.outbox.resend.action');

        return $item->outboxOutcomeUnclear()
            ? new UiAction('send', $label, route('admin.integration.inbox.resend-outbox.confirm', $item), tone: 'outline', modal: true)
            : new UiAction('send', $label, route('admin.integration.inbox.resend-outbox', $item), post: true, tone: 'outline', confirm: (string) __('integration.outbox.resend.confirm', ['plugin' => IntegrationInboxItem::sourceLabel((string) $item->plugin_id)]));
    }

    /**
     * Stößt die Zustellung neu an; der Fall bleibt offen, bis sie bestätigt ist.
     *
     * @return string|null Grund der Ablehnung, null wenn angestoßen
     */
    public function resend(IntegrationInboxItem $item, IntegrationOutboxEntry $entry, ?User $actor): ?string {
        if ($this->dispatchers->for((string) $entry->plugin_id) === null) {
            return (string) __('integration.outbox.resend.no_dispatcher', ['plugin' => IntegrationInboxItem::sourceLabel((string) $entry->plugin_id)]);
        }

        // Die Zustellung startet erst nach dem Commit: der Audit-Eintrag steht vor ihrem Ergebnis.
        $requeued = DB::transaction(function () use ($item, $entry, $actor): bool {
            if (! $this->outbox->requeue($entry)) {
                return false;
            }

            AuditLog::create([
                'organization_id' => $item->organization_id,
                'user_id' => $actor?->getKey(),
                'event' => 'integration.outbox_resent',
                'auditable_type' => MorphMap::stableKey($item::class),
                'auditable_id' => $item->getKey(),
                'changes' => [
                    'plugin_id' => $entry->plugin_id,
                    'operation' => $entry->operation,
                    'outbox_entry' => (int) $entry->getKey(),
                    'outcome' => $item->outboxOutcomeUnclear() ? IntegrationInboxItem::OUTBOX_UNCLEAR : IntegrationInboxItem::OUTBOX_NOT_EXECUTED,
                ],
                'ip' => Request::ip(),
                'user_agent' => substr((string) Request::userAgent(), 0, 255),
            ]);

            return true;
        });

        return $requeued ? null : (string) __('integration.outbox.resend.refused');
    }

    /** Ersetzt das Plugin die Standardaktionen am Fall, entscheidet es auch über das erneute Senden. */
    private function pluginDecides(IntegrationInboxItem $item): bool {
        $plugin = $this->plugins->find((string) $item->plugin_id);

        return $item->case_type === IntegrationInboxItem::CASE_CONFLICT
            && $plugin instanceof InboxConflictActions
            && $plugin->replacesDefaultConflictActions($item);
    }
}
