<?php
/*
 * Created on   : Mon Oct 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PluginTenantGate.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Support;

use App\Models\Platform\{Organization, PluginSetting};
use Illuminate\Http\JsonResponse;

/**
 * Mandantensperre für Anbindungen (Entscheidung 2026-10-05): ist eine
 * Organisation gesperrt oder abgelaufen, stehen ihre geplanten Plugin-Läufe
 * und ihre Webhooks — nach dem Entsperren holt der nächste Abgleich den Stand
 * nach. Dieselbe Regel wie an den übrigen sitzungslosen Wegen
 * ({@see Organization::publicSurfacesAvailable()}).
 */
final class PluginTenantGate {
    /**
     * Bewusst ohne Merker: Queue-Worker laufen lange, eine aufgehobene Sperre
     * soll sofort gelten. Ohne auflösbare Organisation gibt es nichts zu
     * sperren; die fachliche Prüfung greift ohnehin.
     */
    public static function blocks(int $organizationId): bool {
        $organization = Organization::query()->withoutGlobalScopes()->find($organizationId);

        return $organization instanceof Organization && ! $organization->publicSurfacesAvailable();
    }

    /**
     * Die Organisation hat das Plugin ausdrücklich abgeschaltet (MVP-1910): dann steht auch, was von außen angestoßen
     * wird. Ohne Zeile entscheidet die Verbindung. Ungemerkt gelesen wie {@see blocks()}.
     */
    public static function switchedOff(string $pluginId, int $organizationId): bool {
        return PluginSetting::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('plugin_id', $pluginId)
            ->where('enabled', false)
            ->exists();
    }

    /**
     * Wie {@see switchedOff()} für eine Liste von Anbindungen mit einer Abfrage.
     *
     * @param  iterable<string>  $pluginIds
     * @return list<string> die abgeschalteten davon
     */
    public static function switchedOffAmong(iterable $pluginIds, int $organizationId): array {
        return array_values(PluginSetting::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereIn('plugin_id', array_unique([...$pluginIds]))
            ->where('enabled', false)
            ->orderBy('plugin_id')
            ->get(['plugin_id'])
            ->map(static fn (PluginSetting $setting): string => (string) $setting->plugin_id)
            ->all());
    }

    /** Läufe und Zustellungen stehen: Mandant gesperrt oder Plugin ausdrücklich abgeschaltet (MVP-1931). */
    public static function stopped(string $pluginId, int $organizationId): bool {
        return self::blocks($organizationId) || self::switchedOff($pluginId, $organizationId);
    }

    /** Antwort eines Webhooks für einen gesperrten Mandanten — 423 wie an den Ingest-Endpunkten. */
    public static function refusal(): JsonResponse {
        return response()->json(['status' => 'tenant_blocked'], 423, ['Retry-After' => '3600']);
    }
}
