<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpImportCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Console;

use App\Console\Concerns\IteratesOrganizations;
use App\Models\Platform\Organization;
use App\Plugins\SendHelp\Api\SendHelpClientFactory;
use App\Plugins\SendHelp\{SendHelpConfig, SendHelpPlugin};
use App\Plugins\SendHelp\Services\{SendHelpCalendarImportService, SendHelpCalendarPublishService, SendHelpCustomerPushService, SendHelpImportService, SendHelpReportImportService};
use App\Plugins\Support\Console\ChecksPluginSwitch;
use Illuminate\Console\Command;

/**
 * Geplanter Abgleich: überträgt je Organisation mit hinterlegtem Schlüssel die
 * Stammdaten verknüpfter Kunden nach SendHelp und holt, was sich dort seit dem
 * letzten Lauf an Zeiten geändert hat. Die Kunden zuerst, damit eine Zeit
 * schon auf den frisch verknüpften Kunden trifft. Zum Schluss gehen die Termine
 * der Betreuer nach SendHelp, und die von dort kommen als Vorschlag in den
 * Integrations-Eingang. Ohne Zugang wird die
 * Organisation still übersprungen.
 */
class SendHelpImportCommand extends Command {
    use ChecksPluginSwitch;
    use IteratesOrganizations;

    protected $signature = 'sendhelp:import ' . self::ORGANIZATION_OPTION;

    protected $description = 'Gleicht Kundendaten mit SendHelp ab und bucht die dort erfassten Zeiten als Zeiteinträge (gematchtes Projekt) bzw. in die Zuordnungs-Inbox.';

    public function handle(SendHelpImportService $service, SendHelpCustomerPushService $customers, SendHelpCalendarPublishService $calendar, SendHelpCalendarImportService $appointments, SendHelpReportImportService $reports): int {
        $this->forEachOrganization(function (Organization $org) use ($service, $customers, $calendar, $appointments, $reports): void {
            if (! $this->pluginEnabledFor(SendHelpPlugin::ID, (int) $org->id)) {
                return;
            }
            if (! app(SendHelpClientFactory::class)->isConfigured((int) $org->id)) {
                return;
            }

            $config = SendHelpConfig::resolve((int) $org->id);
            $this->info("SendHelp-Abgleich für Organisation #{$org->id} ({$org->name})...");
            if ($config['push_customers']) {
                $pushed = $customers->push($org);
                $this->line(sprintf('  Kunden — pushed: %d, unchanged: %d, unlinked: %d, failed: %d', $pushed['pushed'], $pushed['unchanged'], $pushed['unlinked'], $pushed['failed']));
                if (isset($pushed['error'])) {
                    $this->error('  Fehler: ' . $pushed['error']);
                }
            }

            $result = $service->importFromApi($org, $config);
            $this->line(sprintf(
                '  Zeiten — created: %d, skipped: %d, unmatched: %d, unresolved_users: %d, updated: %d, conflicts: %d, removed: %d',
                $result['created'], $result['skipped'], $result['unmatched'], $result['unresolved_users'],
                $result['updated'], $result['conflicts'], $result['removed'],
            ));
            if (isset($result['error'])) {
                $this->error('  Fehler: ' . $result['error']);
            }

            if ($config['import_reports']) {
                $r = $reports->run($org);
                $this->line(sprintf('  Meldungen — created: %d, closed: %d, reopened: %d', $r['created'], $r['closed'], $r['reopened']));
                if (isset($r['error'])) {
                    $this->error('  Fehler: ' . $r['error']);
                }
            }

            if ($config['publish_calendar']) {
                $r = $calendar->publish($org);
                $this->line(sprintf('  Termine — published: %d, deleted: %d, unchanged: %d, failed: %d', $r['published'], $r['deleted'], $r['unchanged'], $r['failed']));
            }

            if ($config['import_calendar']) {
                $r = $appointments->run($org);
                $this->line(sprintf('  Termine aus SendHelp — proposals: %d, conflicts: %d, deleted: %d', $r['proposals'], $r['conflicts'], $r['deleted']));
                if (isset($r['error'])) {
                    $this->error('  Fehler: ' . $r['error']);
                }
            }
        });

        return self::SUCCESS;
    }
}
