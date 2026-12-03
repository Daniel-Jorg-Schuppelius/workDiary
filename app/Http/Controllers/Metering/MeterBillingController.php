<?php
/*
 * Created on   : Thu Aug 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MeterBillingController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Metering;

use App\Http\Controllers\Concerns\{AuthorizesOrganizationManagement, ResolvesCurrentOrganization};
use App\Http\Controllers\Controller;
use App\Http\Requests\Metering\SaveMeterBillingAgreementRequest;
use App\Models\Asset\Asset;
use App\Models\Customer\Customer;
use App\Models\Metering\{MeterBillingAgreement, MeterBillingRun};
use App\Models\Project\Project;
use App\Services\Metering\MeterBillingService;
use App\Support\Tz;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\View\View;

/**
 * Zählerstands-Faktura (Feature 116, MVP-605).
 *
 * Der Lauf erzeugt ausschließlich Entwürfe; die Oberfläche zeigt deshalb
 * neben den Vereinbarungen vor allem die **übersprungenen** Läufe — sie sind
 * die Arbeit, die wirklich anfällt.
 */
class MeterBillingController extends Controller {
    use AuthorizesOrganizationManagement;
    use ResolvesCurrentOrganization;

    public function __construct(private readonly MeterBillingService $billing) {}

    public function index(): View {
        $this->authorizeBilling();

        return view('metering.index', [
            'agreements' => MeterBillingAgreement::query()
                ->with(['customer:id,name,company', 'asset:id,name', 'project:id,name'])
                ->orderBy('next_run_on')
                ->paginate(50),
            // Übersprungene Läufe der letzten 12 Monate: fehlende Ablesungen
            // sind der Grund, warum eine Rechnung ausbleibt.
            'skipped' => MeterBillingRun::query()
                ->with(['agreement.customer:id,name,company', 'agreement.asset:id,name'])
                ->whereNotNull('skipped_reason')
                ->whereDate('period_end', '>=', Tz::today()->subYear()->toDateString())
                ->orderByDesc('period_end')
                ->limit(50)
                ->get(),
        ]);
    }

    public function form(?MeterBillingAgreement $agreement = null): View {
        $this->authorizeBilling();

        return view('metering._form_dialog', [
            'agreement' => $agreement,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'company']),
            'assets' => Asset::query()->orderBy('name')->get(['id', 'name']),
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'customer_id', 'foreign_customer_id']),
        ]);
    }

    public function store(SaveMeterBillingAgreementRequest $request): RedirectResponse {
        $this->authorizeBilling();

        MeterBillingAgreement::query()->create($request->agreementData() + [
            'organization_id' => $this->currentOrganization()->id,
            'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('metering.index')->with('status', __('metering.created'));
    }

    public function update(SaveMeterBillingAgreementRequest $request, MeterBillingAgreement $agreement): RedirectResponse {
        $this->authorizeBilling();
        $agreement->update($request->agreementData());

        return redirect()->route('metering.index')->with('status', __('metering.updated'));
    }

    /** Einzelne Vereinbarung sofort abrechnen (Nachlauf ohne auf den Scheduler zu warten). */
    public function run(Request $request, MeterBillingAgreement $agreement): RedirectResponse {
        $this->authorizeBilling();
        // Pausierte und beendete Vereinbarungen rechnet der Lauf nicht ab — das sagt die Aktion offen.
        if (! $agreement->isRunnable()) {
            return back()->with('error', __('metering.not_runnable', ['status' => $agreement->status->label()]));
        }
        $result = $this->billing->runAgreement($agreement);

        if ($result['blocked'] > 0) {
            return back()->with('error', __('metering.blocked_external'));
        }

        return back()->with('status', __('metering.run_done', [
            'created' => $result['created'],
            'skipped' => $result['skipped'],
        ]));
    }
}
