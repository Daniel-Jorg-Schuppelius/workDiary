<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CircularListController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Communication;

use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Communication\CircularList;
use App\Models\Customer\Customer;
use App\Services\Contacts\ContactAreas;
use App\Support\Sqid;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Benannte Verteiler der Rundschreiben (Feature 119, MVP-2068). Rechte wie
 * die Rundschreiben selbst; ergänzt und ausgenommen werden nur Kunden der
 * eigenen Organisation.
 */
class CircularListController extends Controller {
    use ResolvesCurrentOrganization;

    public function create(ContactAreas $areas): View {
        Gate::authorize('create', Customer::class);

        return $this->dialog(new CircularList, $areas);
    }

    public function edit(CircularList $circularList, ContactAreas $areas): View {
        Gate::authorize('create', Customer::class);

        return $this->dialog($circularList, $areas);
    }

    public function store(Request $request, ContactAreas $areas): RedirectResponse {
        Gate::authorize('create', Customer::class);
        CircularList::query()->create($this->attributes($request, $areas) + [
            'organization_id' => $this->currentOrganization()->id,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        return redirect()->route('circulars.index')->with('status', __('circular.list.saved'));
    }

    public function update(Request $request, CircularList $circularList, ContactAreas $areas): RedirectResponse {
        Gate::authorize('create', Customer::class);
        $circularList->update($this->attributes($request, $areas) + ['updated_by' => Auth::id()]);

        return redirect()->route('circulars.index')->with('status', __('circular.list.saved'));
    }

    /** Rundschreiben behalten ihren übernommenen Kreis; nur die Verknüpfung fällt weg. */
    public function destroy(CircularList $circularList): RedirectResponse {
        Gate::authorize('create', Customer::class);
        $circularList->delete();

        return redirect()->route('circulars.index')->with('status', __('circular.list.deleted'));
    }

    private function dialog(CircularList $list, ContactAreas $areas): View {
        return view('circulars._list_dialog', [
            'list' => $list,
            'customers' => Customer::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'number']),
            'areas' => $areas->active($this->currentOrganization()->id),
        ]);
    }

    /** @return array<string, mixed> */
    private function attributes(Request $request, ContactAreas $areas): array {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'search' => ['nullable', 'string', 'max:191'],
            'city' => ['nullable', 'string', 'max:191'],
            'zip_prefix' => ['nullable', 'string', 'max:10'],
            'with_active_projects' => ['nullable', 'boolean'],
            'included' => ['nullable', 'array', 'max:2000'],
            'included.*' => ['string', 'max:64'],
            'excluded' => ['nullable', 'array', 'max:2000'],
            'excluded.*' => ['string', 'max:64'],
            'area' => ['nullable', 'string', 'max:64', Rule::in($areas->active($this->currentOrganization()->id)->pluck('key')->all())],
        ]);

        return [
            'name' => trim((string) $data['name']),
            'filters' => array_filter([
                'search' => $data['search'] ?? null,
                'city' => $data['city'] ?? null,
                'zip_prefix' => $data['zip_prefix'] ?? null,
                'with_active_projects' => ! empty($data['with_active_projects']),
            ], static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== false),
            'included_customer_ids' => $this->customerIds($data['included'] ?? []),
            'excluded_customer_ids' => $this->customerIds($data['excluded'] ?? []),
            'contact_area_key' => $data['area'] ?? null,
        ];
    }

    /**
     * Nur Kunden der eigenen Organisation; fremde oder unbekannte Kennungen fallen still heraus.
     *
     * @param array<int, string> $sqids
     * @return list<int>
     */
    private function customerIds(array $sqids): array {
        $ids = Sqid::decodeMany(Customer::class, $sqids);
        if ($ids === []) {
            return [];
        }

        return array_values(Customer::query()->whereIn('id', $ids)->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
    }
}
