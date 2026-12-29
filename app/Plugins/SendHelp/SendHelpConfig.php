<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpConfig.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\SendHelp;

use App\Models\Platform\PluginSetting;
use App\Plugins\Support\PluginSettingsResolver;

/**
 * Effektive SendHelp-Konfiguration: plugin_settings der gebundenen Organisation
 * vor `config('plugins.sendhelp.*')` — Lookup/Cast im {@see PluginSettingsResolver}.
 */
class SendHelpConfig {
    public const string DEFAULT_START = '08:00';

    /** Schlüssel des Abrufstands in den Einstellungen der Organisation. Die Einstellungsseite lässt ihn unberührt. */
    private const string STATE_KEY = 'sync_state';

    public const string CURSOR_TIMES = 'times';

    public const string CURSOR_REPORTS = 'reports';

    /**
     * @return array{enabled: bool, base_url: ?string, allow_private_network: bool, api_key: ?string, default_billable: bool, default_start: string, default_user_id: ?int, single_user_mode: bool, push_customers: bool, publish_calendar: bool, import_calendar: bool, calendar_import_days: int, import_reports: bool}
     */
    public static function resolve(?int $organizationId = null): array {
        $r = PluginSettingsResolver::for(SendHelpPlugin::ID, $organizationId);
        $start = (string) $r->string('default_start', self::DEFAULT_START, trim: true);

        return [
            'enabled' => $r->enabled(),
            'base_url' => $r->string('base_url', trim: true),
            'allow_private_network' => $r->bool('allow_private_network', false),
            'api_key' => $r->string('api_key', trim: true),
            'default_billable' => $r->bool('default_billable', true),
            // Eine Tippfehler-Uhrzeit darf den Abruf nicht anhalten.
            'default_start' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) === 1 ? $start : self::DEFAULT_START,
            'default_user_id' => $r->intOrNull('default_user_id'),
            'single_user_mode' => $r->bool('single_user_mode', false),
            'push_customers' => $r->bool('push_customers', true),
            'publish_calendar' => $r->bool('publish_calendar', true),
            'import_calendar' => $r->bool('import_calendar', true),
            'calendar_import_days' => max(1, min(400, $r->int('calendar_import_days', 30))),
            'import_reports' => $r->bool('import_reports', true),
        ];
    }

    /**
     * Bis zu welchem Stand die Organisation bei SendHelp schon Zeiten abgeholt
     * hat. Er steht neben den Einstellungen, weil er nur zu der Adresse passt,
     * an der er entstand: Zeigt die Adresse auf einen anderen Dienst, beginnt
     * der Abruf von vorn.
     */
    public static function timesCursor(int $organizationId): int {
        return self::cursor($organizationId, self::CURSOR_TIMES);
    }

    public static function rememberTimesCursor(int $organizationId, int $cursor): void {
        self::rememberCursor($organizationId, self::CURSOR_TIMES, $cursor);
    }

    /** Zeiten und Meldungen zählt SendHelp getrennt, also auch hier je ein Stand. */
    public static function cursor(int $organizationId, string $kind): int {
        return max(0, (int) (self::state($organizationId)[$kind] ?? 0));
    }

    public static function rememberCursor(int $organizationId, string $kind, int $cursor): void {
        $config = self::resolve($organizationId);
        // Ohne eigene Zeile (Einzelplatz über ENV) eine anlegen, die den Schalter so lässt, wie er ist.
        $row = self::row($organizationId) ?? new PluginSetting(['organization_id' => $organizationId, 'plugin_id' => SendHelpPlugin::ID, 'enabled' => $config['enabled']]);
        $state = [$kind => $cursor, 'base_url' => $config['base_url']] + self::state($organizationId);
        $row->settings = array_merge($row->settings ?? [], [self::STATE_KEY => $state]);
        $row->save();
    }

    /**
     * Die Stände dieser Organisation — leer, wenn sie an einer anderen Adresse entstanden.
     *
     * @return array<string, mixed>
     */
    private static function state(int $organizationId): array {
        $state = self::row($organizationId)?->settings[self::STATE_KEY] ?? null;

        return is_array($state) && ($state['base_url'] ?? null) === self::resolve($organizationId)['base_url'] ? $state : [];
    }

    private static function row(int $organizationId): ?PluginSetting {
        return PluginSetting::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('plugin_id', SendHelpPlugin::ID)
            ->first();
    }
}
