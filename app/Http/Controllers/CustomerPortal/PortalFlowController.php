<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalFlowController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Concerns\ResolvesPortalUser;
use App\Http\Controllers\Controller;
use App\Models\Platform\Organization;
use App\Services\CustomerPortal\{PortalAgenda, PortalCallbacks, PortalOrderProgress};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\View\View;

/**
 * Kundenportal (Feature 218, MVP-2072): „Was steht an“, „Wo steht meine
 * Sache?“ und die Rückrufbitte. Jede Fläche hängt an ihrer Bereichsfreigabe
 * (Routen-Middleware), alle Daten nur des eigenen Kunden.
 */
class PortalFlowController extends Controller {
    use ResolvesPortalUser;

    public function agenda(PortalAgenda $agenda): View {
        return view('customer.flow.agenda', $agenda->forCustomer($this->portalCustomer()));
    }

    public function progress(PortalOrderProgress $progress): View {
        return view('customer.flow.progress', ['rows' => $progress->forCustomer($this->portalCustomer())]);
    }

    public function callback(): View {
        $user = $this->portalUser();
        $customer = $this->portalCustomer();

        return view('customer.flow.callback', [
            'phone' => $user->phone ?: $customer->phone,
            'minWish' => CarbonImmutable::now(Tz::ofOrganization($this->organization((int) $customer->organization_id)))->addMinutes(30)->format('Y-m-d\TH:i'),
        ]);
    }

    public function storeCallback(Request $request, PortalCallbacks $callbacks): RedirectResponse {
        $user = $this->portalUser();
        $customer = $this->portalCustomer();
        $data = $request->validate([
            'topic' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\/\-. ]{5,40}$/'],
            'wish_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);
        // Die Wunschzeit ist Ortszeit der Organisation; das Portal hat keine Organisation im Kontext.
        $wish = isset($data['wish_at'])
            ? Tz::within(Tz::ofOrganization($this->organization((int) $customer->organization_id)), static fn (): CarbonImmutable => Tz::parse((string) $data['wish_at'], 'Y-m-d\TH:i'))
            : null;
        if ($wish !== null && $wish->lessThan(CarbonImmutable::now())) {
            return back()->withInput()->withErrors(['wish_at' => __('portal_flow.callback.wish_past')]);
        }

        $callbacks->request($user, $customer, (string) $data['topic'], (string) $data['phone'], $wish, $data['message'] ?? null);

        return redirect()->route('customer.callback.create')->with('status', __('portal_flow.callback.flash'));
    }

    private function organization(int $id): Organization {
        return Organization::query()->findOrFail($id);
    }
}
