<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxOutboxCases.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\OrgaMax\Services;

use App\Enums\Integration\{IntegrationInboxStatus, IntegrationOutboxStatus};
use App\Enums\User\Permission;
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Models\Platform\User;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Services\Integration\{InboxActionService, IntegrationOutboxService};
use App\Support\Ui\UiAction;

/**
 * Fälle des Integrations-Eingangs aus gescheiterten orgaMAX-Schreibbefehlen
 * (MVP-1878): Ein Vorgang mit unklarem Ausgang lässt sich neu prüfen und von
 * Hand entscheiden; ein abgelehnter lässt sich erneut senden.
 */
class OrgaMaxOutboxCases {
    /** Recht je Operation: dasselbe wie für die auslösende Aktion. */
    private const array PERMISSIONS = [
        'invoice.convert' => Permission::OrgamaxInvoiceConvert,
        'invoice.send' => Permission::OrgamaxInvoiceSend,
        'payment.push' => Permission::OrgamaxPaymentRecord,
    ];

    public function __construct(
        private readonly OrgaMaxOutboxDispatcher $dispatcher,
        private readonly IntegrationOutboxService $outbox,
        private readonly InboxActionService $inbox,
    ) {}

    public static function isOutboxCase(IntegrationInboxItem $item): bool {
        return $item->plugin_id === OrgaMaxPlugin::ID
            && str_starts_with((string) $item->dedupe_key, IntegrationInboxItem::DEDUPE_OUTBOX_FAILED);
    }

    /** Outbox-Eintrag des Falls, sofern seine Operation eine Entscheidung zulässt. */
    public function entryFor(IntegrationInboxItem $item): ?IntegrationOutboxEntry {
        if (! self::isOutboxCase($item)) {
            return null;
        }

        $entry = IntegrationOutboxEntry::query()->withoutGlobalScopes()
            ->where('organization_id', $item->organization_id)
            ->where('plugin_id', OrgaMaxPlugin::ID)
            ->where('idempotency_key', substr((string) $item->dedupe_key, strlen(IntegrationInboxItem::DEDUPE_OUTBOX_FAILED)))
            ->first();

        return $entry instanceof IntegrationOutboxEntry && isset(self::PERMISSIONS[(string) $entry->operation]) ? $entry : null;
    }

    public static function permission(IntegrationOutboxEntry $entry): Permission {
        return self::PERMISSIONS[(string) $entry->operation];
    }

    public static function allowed(?User $user, IntegrationOutboxEntry $entry): bool {
        return $user instanceof User && ($user->isAdmin() || $user->can(self::permission($entry)->value));
    }

    /** Steht der Vorgang: gesendet, Antwort von orgaMAX nie eingetroffen. */
    public function isStanding(IntegrationOutboxEntry $entry): bool {
        return $this->dispatcher->standingMarker($entry) !== null;
    }

    /** @return list<UiAction> */
    public function actions(IntegrationInboxItem $item, ?User $user): array {
        $entry = $this->entryFor($item);
        if ($entry === null || ! $item->isOpen() || ! self::allowed($user, $entry)) {
            return [];
        }

        if (! $this->isStanding($entry)) {
            // Abgelehnt oder nie gesendet: nichts nachzufragen, nur erneut senden.
            return $entry->status === IntegrationOutboxStatus::CompensationRequired
                ? [new UiAction('send', (string) __('orgamax::orgamax.outbox_case.resend'), route('admin.orgamax.outbox-cases.resend', $item), post: true, tone: 'outline', confirm: (string) __('orgamax::orgamax.outbox_case.resend_confirm'))]
                : [];
        }

        return [
            new UiAction('sync', (string) __('orgamax::orgamax.outbox_case.recheck'), route('admin.orgamax.outbox-cases.recheck', $item), post: true, tone: 'primary'),
            new UiAction('task_alt', (string) __('orgamax::orgamax.outbox_case.executed'), route('admin.orgamax.outbox-cases.executed', $item), tone: 'outline', modal: true),
            new UiAction('send', (string) __('orgamax::orgamax.outbox_case.not_executed'), route('admin.orgamax.outbox-cases.resend', $item), post: true, tone: 'outline', confirm: (string) __('orgamax::orgamax.outbox_case.not_executed_confirm')),
        ];
    }

    /**
     * Fragt orgaMAX erneut und schließt den Fall, wenn der Vorgang ausgeführt ist.
     *
     * @return bool|null true: ausgeführt, Fall geschlossen; false: laut orgaMAX nicht ausgeführt; null: nichts steht mehr
     *
     * @throws \RuntimeException|\APIToolkit\Exceptions\ApiException solange orgaMAX es nicht entscheidet
     */
    public function recheck(IntegrationInboxItem $item, IntegrationOutboxEntry $entry): ?bool {
        if ($entry->status === IntegrationOutboxStatus::Confirmed) {
            $this->inbox->markResolved($item, IntegrationInboxStatus::ResolvedRemote);

            return true;
        }

        $outcome = $this->dispatcher->recheck($entry);
        if ($outcome === true) {
            $this->outbox->markConfirmed($entry);
            $this->inbox->markResolved($item, IntegrationInboxStatus::ResolvedRemote);
        }

        return $outcome;
    }

    /**
     * „Ausgeführt“ von Hand: Merker bestätigt, Eintrag bestätigt, Fall geschlossen.
     *
     * @param array<string, mixed> $result
     */
    public function markExecuted(IntegrationInboxItem $item, IntegrationOutboxEntry $entry, array $result): bool {
        if (! $this->dispatcher->settle($entry, $result + ['decided_manually' => true])) {
            return false;
        }
        $this->outbox->markConfirmed($entry);
        $this->inbox->markResolved($item, IntegrationInboxStatus::ResolvedLocal);

        return true;
    }

    /**
     * Erneut senden; ein stehender Vorgang gilt damit als nicht ausgeführt.
     * Der Fall bleibt offen, bis die Zustellung bestätigt ist.
     *
     * @return bool false, solange die Zustellung noch läuft oder bestätigt ist
     */
    public function resend(IntegrationOutboxEntry $entry): bool {
        if ($entry->status !== IntegrationOutboxStatus::CompensationRequired) {
            return false;
        }
        $this->dispatcher->settle($entry, null);
        $this->outbox->requeue($entry);

        return true;
    }
}
