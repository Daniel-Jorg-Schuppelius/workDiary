<?php
/*
 * Created on   : Thu Nov 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerServiceController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\Period\PeriodKind;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Classification\EntryType;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerService};
use App\Services\Classification\ClassificationResolver;
use App\Services\Customer\Deadlines\CustomerServiceManager;
use App\Support\Sqid;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Leistungsumfang eines Kunden im Cockpit-Dialog (Feature 197, MVP-1630):
 * Leistungen (Eintragsart + Produktgruppe, Pflicht oder Wahl, Periodenart,
 * Gültigkeit) anlegen, ändern, beenden und — solange nichts daran hängt —
 * löschen. Gelesen von den Fristen-Regelsätzen und vom Leistungsplan
 * (Feature 199).
 */
class CustomerServiceController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly CustomerServiceManager $services,
        private readonly ClassificationResolver $classifications,
    ) {}

    public function index(Customer $customer): View {
        $this->assertSameOrganization($customer);
        Gate::authorize('manage', CustomerDeadline::class);
        $organization = $this->currentOrganization();

        return view('customer-deadlines._services_dialog', [
            'customer' => $customer,
            'services' => $this->services->forCustomer($customer),
            'entryTypes' => EntryType::query()->where('organization_id', $organization->id)->where('is_active', true)->orderBy('sort')->orderBy('label')->get(['id', 'slug', 'label']),
            'productGroups' => $this->classifications->list((int) $organization->id, ClassificationDomain::ProductGroup),
            'today' => CarbonImmutable::today(),
        ]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse {
        $this->assertSameOrganization($customer);
        Gate::authorize('manage', CustomerDeadline::class);
        $organization = $this->currentOrganization();
        $request->merge(['entry_type_id' => is_scalar($value = $request->input('entry_type_id')) && $value !== '' ? Sqid::decodeOrNumeric(EntryType::class, (string) $value) : null]);
        $data = $request->validate([
            'entry_type_id' => ['required', 'integer', Rule::exists('entry_types', 'id')->where('organization_id', $organization->id)],
            'product_group_code' => ['nullable', 'string', 'max:64'],
            'is_mandatory' => ['nullable', 'boolean'],
            'period_kind' => ['required', Rule::enum(PeriodKind::class)],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $productGroup = StringHelper::trimToNull($data['product_group_code'] ?? null);
        if ($productGroup !== null && $this->classifications->resolveCode((int) $organization->id, ClassificationDomain::ProductGroup, $productGroup) === null) {
            return back()->withErrors(['product_group_code' => __('validation.exists', ['attribute' => __('customer_deadline.service.product_group')])])->withInput();
        }

        $this->services->add(
            $customer,
            EntryType::query()->where('organization_id', $organization->id)->findOrFail((int) $data['entry_type_id']),
            $productGroup,
            $request->boolean('is_mandatory'),
            PeriodKind::from((string) $data['period_kind']),
            CarbonImmutable::parse((string) $data['valid_from'])->startOfDay(),
            isset($data['valid_until']) ? CarbonImmutable::parse((string) $data['valid_until'])->startOfDay() : null,
            StringHelper::trimToNull($data['note'] ?? null),
            $this->authUser(),
        );

        return back()->with('success', __('customer_deadline.flash.service_added'));
    }

    public function end(Request $request, Customer $customer, CustomerService $customerService): RedirectResponse {
        $this->authorizeService($customer, $customerService);
        $data = $request->validate(['end_on' => ['required', 'date_format:Y-m-d']]);

        $this->services->end($customerService, CarbonImmutable::parse((string) $data['end_on'])->startOfDay());

        return back()->with('success', __('customer_deadline.flash.service_ended'));
    }

    public function edit(Customer $customer, CustomerService $customerService): View {
        $this->authorizeService($customer, $customerService);
        $organization = $this->currentOrganization();

        return view('customer-deadlines._service_dialog', [
            'customer' => $customer,
            'service' => $customerService,
            'usage' => $this->services->usage($customerService),
            // Die gewählte Eintragsart bleibt wählbar, auch wenn sie inzwischen abgeschaltet ist.
            'entryTypes' => EntryType::query()->where('organization_id', $organization->id)
                ->where(static fn ($q) => $q->where('is_active', true)->orWhere('id', $customerService->entry_type_id))
                ->orderBy('sort')->orderBy('label')->get(['id', 'slug', 'label']),
            'productGroups' => $this->classifications->list((int) $organization->id, ClassificationDomain::ProductGroup),
        ]);
    }

    /** Ändert nur gesendete Felder; `valid_until` leer öffnet eine beendete Leistung wieder. */
    public function update(Request $request, Customer $customer, CustomerService $customerService): RedirectResponse {
        $this->authorizeService($customer, $customerService);
        $organization = $this->currentOrganization();
        if ($request->has('entry_type_id')) {
            $request->merge(['entry_type_id' => is_scalar($value = $request->input('entry_type_id')) && $value !== '' ? Sqid::decodeOrNumeric(EntryType::class, (string) $value) : null]);
        }
        $data = $request->validate([
            'entry_type_id' => ['sometimes', 'required', 'integer', Rule::exists('entry_types', 'id')->where('organization_id', $organization->id)],
            'product_group_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'is_mandatory' => ['sometimes', 'boolean'],
            'period_kind' => ['sometimes', 'required', Rule::enum(PeriodKind::class)],
            'valid_from' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'valid_until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $changes = [];
        if (array_key_exists('entry_type_id', $data)) {
            $changes['entry_type'] = EntryType::query()->where('organization_id', $organization->id)->findOrFail((int) $data['entry_type_id']);
        }
        if (array_key_exists('product_group_code', $data)) {
            $productGroup = StringHelper::trimToNull($data['product_group_code']);
            if ($productGroup !== null && $productGroup !== $customerService->product_group_code
                && $this->classifications->resolveCode((int) $organization->id, ClassificationDomain::ProductGroup, $productGroup) === null) {
                return back()->withErrors(['product_group_code' => __('validation.exists', ['attribute' => __('customer_deadline.service.product_group')])])->withInput();
            }
            $changes['product_group_code'] = $productGroup;
        }
        if ($request->has('is_mandatory')) {
            $changes['is_mandatory'] = $request->boolean('is_mandatory');
        }
        if (array_key_exists('period_kind', $data)) {
            $changes['period_kind'] = PeriodKind::from((string) $data['period_kind']);
        }
        if (array_key_exists('valid_from', $data)) {
            $changes['valid_from'] = CarbonImmutable::parse((string) $data['valid_from'])->startOfDay();
        }
        if (array_key_exists('valid_until', $data)) {
            $changes['valid_until'] = $data['valid_until'] !== null ? CarbonImmutable::parse((string) $data['valid_until'])->startOfDay() : null;
        }
        if (array_key_exists('note', $data)) {
            $changes['note'] = StringHelper::trimToNull($data['note']);
        }

        $this->services->update($customerService, $changes);

        return back()->with('success', __('customer_deadline.flash.service_updated'))->with('open_dialog', route('customers.services.index', $customer));
    }

    public function destroy(Customer $customer, CustomerService $customerService): RedirectResponse {
        $this->authorizeService($customer, $customerService);

        $this->services->delete($customerService);

        return back()->with('success', __('customer_deadline.flash.service_deleted'))->with('open_dialog', route('customers.services.index', $customer));
    }

    private function authorizeService(Customer $customer, CustomerService $service): void {
        $this->assertSameOrganization($customer);
        $this->assertSameOrganization($service);
        abort_unless((int) $service->customer_id === (int) $customer->id, 404);
        Gate::authorize('manage', CustomerDeadline::class);
    }
}
