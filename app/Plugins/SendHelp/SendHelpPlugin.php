<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpPlugin.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\SendHelp;

use App\Enums\Integration\DataDomain;
use App\Models\Platform\Organization;
use App\Plugins\{AbstractPlugin, PluginHealth};
use App\Plugins\Contracts\{CalendarPublisher, PluginCapability, TimeImporter, WritesDataDomains};
use App\Plugins\SendHelp\Api\SendHelpClientFactory;
use App\Plugins\SendHelp\Services\{SendHelpCalendarPublishService, SendHelpImportService};
use App\Plugins\Support\{ApiHealthProbe, PluginOrgContext};
use App\Plugins\Support\Calendar\RemoteCalendarEvent;

/**
 * SendHelp-Plugin: holt die im Supportdienst SendHelpWeb erfassten Zeiten ab.
 *
 * SendHelpWeb baut nie selbst eine Verbindung auf — das Plugin fragt dessen
 * Schnittstelle `/api/v1/anbindung` mit einem eigenen, dort sperrbaren
 * Schlüssel ab und überträgt die Stammdaten verknüpfter Kunden dorthin, denn
 * die führt workDiary. Termine der Betreuer stehen in SendHelp zum Ansehen,
 * Termine von dort kommen als Vorschlag in den Integrations-Eingang, offene
 * Meldungen als Aufgaben — nur der Verweis, nie ihr Text.
 * Jede Antwort trägt einen Stand; der nächste Abruf liefert nur,
 * was sich seither geändert hat, gelöschte Zeiten eingeschlossen. Die Zeiten
 * laufen durch die gemeinsame Import-Strecke der Zeit-Plugins: Treffer werden
 * Zeiteinträge, alles andere steht im Integrations-Eingang.
 *
 * Plugin-Id ist "sendhelp". Pro Organisation konfigurierbar über plugin_settings.
 */
class SendHelpPlugin extends AbstractPlugin implements CalendarPublisher, TimeImporter, WritesDataDomains {
    public const string ID = 'sendhelp';

    /** Vom {@see \App\Providers\PluginServiceProvider} zur Provider-Registrierung ausgewertet. */
    public const string SERVICE_PROVIDER = SendHelpServiceProvider::class;

    public function name(): string {
        return 'SendHelp';
    }

    public function version(): string {
        return '0.1.0';
    }

    public function description(): string {
        return __('Holt die in SendHelp erfassten Supportzeiten ab und bucht sie als Zeiteinträge.');
    }

    public function capabilities(): array {
        return [
            PluginCapability::TimeImport,
            PluginCapability::CalendarPublish,
        ];
    }

    /** Einheitlicher Einstieg (CalendarPublisher): Termine der Betreuer als Fremdtermine nach SendHelp. */
    public function publishCalendar(Organization $organization): array {
        return app(SendHelpCalendarPublishService::class)->publish($organization);
    }

    public function publishCalendarItem(Organization $organization, RemoteCalendarEvent $item): array {
        return app(SendHelpCalendarPublishService::class)->publishItem($organization, $item);
    }

    /** Einheitlicher Sync-Einstieg (TimeImporter): alles seit dem letzten Stand. */
    public function importTimeEntries(Organization $organization): array {
        return app(SendHelpImportService::class)->importFromApi($organization, SendHelpConfig::resolve($organization->id));
    }

    /** Bereiche der Datenführerschaft, in die das Plugin schreibt: Aufgaben aus Meldungen. Termine prüft der gemeinsame Rückimport. */
    public function dataDomains(): array {
        return [DataDomain::Tasks, DataDomain::Calendar];
    }

    public function healthCheck(): PluginHealth {
        $client = app(SendHelpClientFactory::class)->for(PluginOrgContext::currentId());

        if (! $client->isConfigured()) {
            return PluginHealth::degraded(__('Adresse und Schlüssel von SendHelp fehlen noch.'));
        }

        return ApiHealthProbe::probe($this->name(), fn () => $client->probe());
    }

    public function adminPanel(): ?array {
        return [
            'route' => 'admin.sendhelp.index',
            'label' => __('SendHelp-Abgleich'),
            'icon' => 'support_agent',
        ];
    }

    public function settingsSchema(): array {
        return [
            ['key' => 'base_url', 'label' => __('Adresse von SendHelp'), 'type' => 'text', 'help' => __('Adresse der Webübersicht, z. B. https://hilfe.example.org (ohne /api).')],
            ['key' => 'allow_private_network', 'label' => __('Private Adressen erlauben'), 'type' => 'boolean', 'default' => false, 'help' => __('Nur wenn SendHelp im eigenen Netz läuft: erlaubt eine Adresse mit privater oder interner IP. Wird protokolliert und wirkt nur, wenn der Betreiber diese Freigabe zulässt.')],
            ['key' => 'api_key', 'label' => __('Schlüssel der Anbindung'), 'type' => 'password', 'help' => __('In SendHelp unter Verwaltung, „Anbindungen“ anlegen. Er wird dort nur einmal angezeigt.')],
            ['key' => 'push_customers', 'label' => __('Kundendaten nach SendHelp übertragen'), 'type' => 'boolean', 'default' => true, 'help' => __('Name, Ansprechpartner, Telefon, E-Mail und Anschrift verknüpfter Kunden kommen von hier. Änderungen in SendHelp werden beim nächsten Lauf überschrieben; die Notiz dort bleibt. Was hier leer ist, löscht dort nichts.')],
            ['key' => 'publish_calendar', 'label' => __('Termine nach SendHelp übertragen'), 'type' => 'boolean', 'default' => true, 'help' => __('Termine, deren Verantwortlicher in SendHelp Betreuer ist (gleiche E-Mail-Adresse), stehen dort in der Wochenansicht und warnen vor Überschneidungen. Ändern lassen sie sich nur hier. Private Termine bleiben hier.')],
            ['key' => 'import_calendar', 'label' => __('Termine aus SendHelp vorschlagen'), 'type' => 'boolean', 'default' => true, 'help' => __('Termine aus SendHelp erscheinen im Integrations-Eingang als Vorschlag. Erst nach dem Annehmen stehen sie im Kalender. Ändern lassen sie sich weiter nur in SendHelp; weicht der Stand dort später ab, meldet der Eingang das.')],
            ['key' => 'calendar_import_days', 'label' => __('Termine vorschlagen bis (Tage voraus)'), 'type' => 'text', 'default' => '30', 'help' => __('Wiederkehrende Termine stehen in SendHelp gut ein Jahr im Voraus. Hier werden sie erst so viele Tage vorher zum Vorschlag.')],
            ['key' => 'import_reports', 'label' => __('Meldungen als Aufgaben anlegen'), 'type' => 'boolean', 'default' => true, 'help' => __('Je offene Meldung aus SendHelp entsteht eine Aufgabe im Projekt des Kunden, mit Eingang, Dringlichkeit und Verweis. Der Text der Meldung bleibt in SendHelp. Wird sie dort erledigt, ist es auch die Aufgabe.')],
            ['key' => 'default_billable', 'label' => __('Abrechenbar übernehmen'), 'type' => 'boolean', 'default' => true, 'help' => __('Wenn aus, werden importierte Zeiten nie als abrechenbar markiert.')],
            ['key' => 'default_start', 'label' => __('Beginn für Zeiten ohne Uhrzeit'), 'type' => 'text', 'default' => '08:00', 'help' => __('SendHelp kennt bei manchen Zeiten nur die Dauer. Sie beginnen hier zu dieser Uhrzeit (HH:MM).')],
            ['key' => 'default_user_id', 'label' => __('Zeiten buchen für Benutzer'), 'type' => 'user', 'help' => __('Optional. Leer = Organisations-Owner bzw. erster Benutzer. Greift nur im Einbenutzer-Modus oder bei ausdrücklicher Auswahl beim Buchen.')],
            ['key' => 'single_user_mode', 'label' => __('Einbenutzer-Modus'), 'type' => 'boolean', 'default' => false, 'help' => __('Nur für Einzelarbeitsplätze: Einträge ohne zuordenbaren Quell-Benutzer werden auf den Standard-Benutzer gebucht. Wenn aus (empfohlen), landen nicht zuordenbare Benutzer sichtbar in der Integrations-Inbox statt still beim Hauptbenutzer.')],
        ];
    }
}
