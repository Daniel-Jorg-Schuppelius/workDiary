<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpServiceProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\SendHelp;

use App\Modules\ModuleRegistry;
use App\Plugins\SendHelp\Console\SendHelpImportCommand;
use App\Plugins\SendHelp\Services\{SendHelpGroupBooker, SendHelpImportService, SendHelpReportImportService};
use App\Plugins\Support\PluginServiceProviderBase;
use App\Services\Integration\Contracts\OwnershipConflictReplay;
use App\Services\Integration\InboxGroupBookerRegistry;

/**
 * Plugin-eigener ServiceProvider (geladen vom Core-PluginServiceProvider, sobald
 * SendHelpPlugin in der Registry steht). Registriert den Import-Service, die
 * Auflösung der Import-Inbox und den geplanten Abruf.
 */
class SendHelpServiceProvider extends PluginServiceProviderBase {
    protected function pluginId(): string {
        return SendHelpPlugin::ID;
    }

    protected function registerPlugin(): void {
        $this->app->singleton(SendHelpImportService::class, fn (): SendHelpImportService => new SendHelpImportService);
    }

    protected function bootPlugin(): void {
        $this->app->make(InboxGroupBookerRegistry::class)->register(SendHelpPlugin::ID, SendHelpGroupBooker::class);

        // „Übernehmen“ eines Führerschaftskonflikts spielt den Schreibweg der Meldungen erneut ab.
        $this->app->make(ModuleRegistry::class)->contribute(OwnershipConflictReplay::class, SendHelpReportImportService::class);

        $this->commands([SendHelpImportCommand::class]);
    }
}
