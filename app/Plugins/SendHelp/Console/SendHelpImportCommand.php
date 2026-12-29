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
use App\Plugins\SendHelp\SendHelpPlugin;
use App\Plugins\SendHelp\Services\SendHelpSyncService;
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

    /** Überschriften der Teile in der Ausgabe. */
    private const array PARTS = [
        SendHelpSyncService::CUSTOMERS => 'Kunden',
        SendHelpSyncService::TIMES => 'Zeiten',
        SendHelpSyncService::REPORTS => 'Meldungen',
        SendHelpSyncService::PUBLISHED => 'Termine',
        SendHelpSyncService::APPOINTMENTS => 'Termine aus SendHelp',
    ];

    protected $description = 'Gleicht Kundendaten mit SendHelp ab und bucht die dort erfassten Zeiten als Zeiteinträge (gematchtes Projekt) bzw. in die Zuordnungs-Inbox.';

    public function handle(SendHelpSyncService $sync): int {
        $this->forEachOrganization(function (Organization $org) use ($sync): void {
            if (! $this->pluginEnabledFor(SendHelpPlugin::ID, (int) $org->id)) {
                return;
            }
            if (! app(SendHelpClientFactory::class)->isConfigured((int) $org->id)) {
                return;
            }

            $this->info("SendHelp-Abgleich für Organisation #{$org->id} ({$org->name})...");
            foreach ($sync->run($org) as $part => $counters) {
                $error = $counters['error'] ?? null;
                unset($counters['error']);
                $this->line('  ' . self::PARTS[$part] . ' — ' . implode(', ', array_map(static fn (string $key, int|string $count): string => $key . ': ' . $count, array_keys($counters), $counters)));
                if ($error !== null) {
                    $this->error('  Fehler: ' . $error);
                }
            }
        });

        return self::SUCCESS;
    }
}
