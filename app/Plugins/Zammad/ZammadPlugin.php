<?php
/*
 * Created on   : Sat Jul 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ZammadPlugin.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\Zammad;

use App\Plugins\{AbstractPlugin, PluginHealth};
use App\Plugins\Contracts\{Plugin, PluginCapability};
use App\Plugins\Support\ApiHealthProbe;
use App\Plugins\Zammad\Contracts\ZammadGatewayFactory;
use App\Plugins\Zammad\Models\ZammadConnection;
use App\Plugins\Zammad\Services\ZammadQueueOwnership;

/**
 * Helpdesk-/Ticketsystem-Anbindung Zammad (Feature 060, MVP-129).
 *
 * - Referenz-Provider der Anbindungs-Lückenanalyse: offene Tickets, die das
 *   API-Token sieht, kommen als WorkDiary-Aufgaben an (mit „Nur zugeordnete
 *   Gruppen“ nur die Gruppen mit Projektzuordnung), damit Zeiterfassung/
 *   Nachweise/Abrechnung dort laufen. Das Ticketsystem bleibt führend.
 * - Import ist **idempotent** über {@see \App\Models\Integration\ExternalReference}
 *   (Plugin `zammad`, Typ `ticket`); Replays erzeugen keine Dubletten.
 * - Polling ({@see Console\ZammadSyncCommand}) ist die verlässliche Quelle;
 *   Webhook ({@see Http\Controllers\ZammadWebhookController}) stößt nur an —
 *   ein Webhook-Ausfall führt nie zu Datenverlust.
 * - Pro Organisation konfiguriert ({@see ZammadConnection}: Basis-URL, Token
 *   verschlüsselt at-rest, Queue→Projekt-Zuordnung).
 *
 * Kündigt {@see PluginCapability::TaskSync} an (Aufgaben-Sync-Vertrag aus
 * Feature 055) — bewusst einbahnig (Import); Konflikt-/Inbox-Zähler bleiben 0.
 */
class ZammadPlugin extends AbstractPlugin implements \App\Plugins\Contracts\WritesDataDomains {
    public const string ID = 'zammad';

    public const string SERVICE_PROVIDER = ZammadServiceProvider::class;

    /** ExternalReference-Typ dieses Plugins. */
    public const string EXT_TYPE_TICKET = 'ticket';

    public function name(): string {
        return 'Zammad';
    }

    public function version(): string {
        return '0.1.0';
    }

    public function description(): string {
        return __('Importiert Zammad-Tickets als Aufgaben (idempotent, Queue→Projekt-Zuordnung): Zeiterfassung und Abrechnung in WorkDiary, das Ticketsystem bleibt führend. Polling mit Webhook-Anstoß.');
    }

    public function capabilities(): array {
        return [
            PluginCapability::TaskSync,
        ];
    }

    public function adminPanel(): ?array {
        return [
            'route' => 'admin.zammad.index',
            'label' => __('Zammad'),
            'icon' => 'confirmation_number',
        ];
    }

    /** Per-Org-Konfiguration liegt in `zammad_connections` (Admin-Panel), nicht in plugin_settings. */
    public function settingsSchema(): array {
        return [];
    }

    /**
     * Health-Check je Organisation: aktive Anbindung suchen und die Zammad-API
     * mit dem hinterlegten Token anpingen.
     */
    public function healthCheck(): PluginHealth {
        $org = $this->healthOrgContext();
        if ($org instanceof PluginHealth) {
            return $org;
        }

        $connection = ZammadConnection::query()->where('organization_id', $org->id)->first();
        if (! $connection instanceof ZammadConnection) {
            return PluginHealth::degraded(__('Keine Zammad-Anbindung hinterlegt.'));
        }
        if (! $connection->isActive()) {
            return PluginHealth::degraded(__('Zammad-Anbindung ist deaktiviert oder unvollständig.'));
        }

        return ApiHealthProbe::probe($this->name(), function () use ($connection): string {
            app(ZammadGatewayFactory::class)->for($connection)->probe();

            return (string) __('Verbunden mit :url.', ['url' => $connection->base_url]);
        });
    }

    public function onActivate(int $organizationId): void {
        app(ZammadQueueOwnership::class)->syncOrganization($organizationId);
    }

    /** Ohne Import führt Zammad die Ziel-Queue nicht mehr; ihre Tickets blieben sonst gesperrt. */
    public function onDeactivate(int $organizationId): void {
        app(ZammadQueueOwnership::class)->syncOrganization($organizationId);
    }

    /** Bereiche der Datenführerschaft, in die das Plugin schreibt (MVP-1592). */
    public function dataDomains(): array {
        return [\App\Enums\Integration\DataDomain::Tasks, \App\Enums\Integration\DataDomain::Tickets];
    }
}
