<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Plugins\SendHelp\Api\SendHelpClientFactory;
use App\Plugins\SendHelp\{SendHelpConfig, SendHelpPlugin};
use App\Plugins\SendHelp\Services\{SendHelpImportService, SendHelpSyncService};
use App\Plugins\Support\Concerns\ResolvesPluginOrgContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Verwaltungsseite des SendHelp-Plugins: zeigt, was der Abgleich tut und wie
 * weit er ist, und stößt ihn sofort an, statt auf den nächsten geplanten Lauf
 * zu warten.
 */
class SendHelpController extends Controller {
    use ResolvesPluginOrgContext;

    /** Schlüssel, unter dem das Ergebnis des letzten Laufs für die nächste Anzeige liegt. */
    private const string RESULT = 'sendhelp_result';

    public function index(): View {
        $admin = $this->admin();
        $organization = $this->organization($admin);
        $orgId = (int) $organization->id;
        $config = SendHelpConfig::resolve($orgId);

        return view('sendhelp::admin.index', [
            'configured' => app(SendHelpClientFactory::class)->isConfigured($orgId),
            'parts' => [
                SendHelpSyncService::CUSTOMERS => $config['push_customers'],
                SendHelpSyncService::TIMES => true,
                SendHelpSyncService::REPORTS => $config['import_reports'],
                SendHelpSyncService::PUBLISHED => $config['publish_calendar'],
                SendHelpSyncService::APPOINTMENTS => $config['import_calendar'],
            ],
            'linkedCustomers' => ExternalReference::query()
                ->forPlugin($organization, SendHelpPlugin::ID, SendHelpImportService::EXT_TYPE_CLIENT_ID)
                ->count(),
            'inboxOpenCount' => IntegrationInboxItem::openCount($orgId, SendHelpPlugin::ID),
            'result' => session(self::RESULT),
        ]);
    }

    public function sync(SendHelpSyncService $service): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);
        if (! app(SendHelpClientFactory::class)->isConfigured((int) $organization->id)) {
            return back()->withErrors(['api' => (string) __('SendHelp ist nicht eingerichtet (Adresse und Schlüssel in den Plugin-Einstellungen hinterlegen).')]);
        }

        $result = $service->run($organization);
        $response = back()->with(self::RESULT, $result);
        $error = SendHelpSyncService::firstError($result);

        // Auch mit Fehler steht das Ergebnis da: Die übrigen Teile sind gelaufen.
        return $error !== null
            ? $response->withErrors(['api' => $error])
            : $response->with('status', (string) __('Der Abgleich mit SendHelp ist durchgelaufen.'));
    }
}
