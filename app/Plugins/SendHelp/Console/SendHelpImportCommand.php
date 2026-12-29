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
use App\Plugins\SendHelp\Services\SendHelpImportService;
use App\Plugins\Support\Console\ChecksPluginSwitch;
use Illuminate\Console\Command;

/**
 * Geplanter Abruf: holt je Organisation mit hinterlegtem Schlüssel, was sich in
 * SendHelp seit dem letzten Lauf an Zeiten geändert hat. Ohne Zugang wird die
 * Organisation still übersprungen.
 */
class SendHelpImportCommand extends Command {
    use ChecksPluginSwitch;
    use IteratesOrganizations;

    protected $signature = 'sendhelp:import ' . self::ORGANIZATION_OPTION;

    protected $description = 'Holt in SendHelp erfasste Zeiten ab und bucht sie als Zeiteinträge (gematchtes Projekt) bzw. in die Zuordnungs-Inbox.';

    public function handle(SendHelpImportService $service): int {
        $this->forEachOrganization(function (Organization $org) use ($service): void {
            if (! $this->pluginEnabledFor(SendHelpPlugin::ID, (int) $org->id)) {
                return;
            }
            if (! app(SendHelpClientFactory::class)->isConfigured((int) $org->id)) {
                return;
            }

            $this->info("SendHelp-Abruf für Organisation #{$org->id} ({$org->name})...");
            $result = $service->importFromApi($org, SendHelpConfig::resolve((int) $org->id));
            $this->line(sprintf(
                '  created: %d, skipped: %d, unmatched: %d, unresolved_users: %d, updated: %d, conflicts: %d, removed: %d',
                $result['created'], $result['skipped'], $result['unmatched'], $result['unresolved_users'],
                $result['updated'], $result['conflicts'], $result['removed'],
            ));
            if (isset($result['error'])) {
                $this->error('  Fehler: ' . $result['error']);
            }
        });

        return self::SUCCESS;
    }
}
