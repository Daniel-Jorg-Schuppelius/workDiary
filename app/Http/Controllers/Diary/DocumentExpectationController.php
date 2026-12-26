<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentExpectationController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Diary;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\Period\PeriodKind;
use App\Enums\User\Permission as P;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Diary\CustomerDocumentExpectation;
use App\Services\Classification\ClassificationResolver;
use App\Support\Sqid;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Datenblatt der erwarteten Unterlagen (Feature 211, MVP-2049): je Kunde und
 * Leistung, ohne Kunde als Vorlagen der Organisation. Lesen darf, wer den
 * Kunden sehen darf; pflegen nur mit `diary.documentChecklist.manage`.
 */
class DocumentExpectationController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(private readonly ClassificationResolver $classifications) {}

    public function index(Request $request): View {
        $customer = $this->customer($request->query('customer'));
        $canManage = Gate::allows(P::DiaryDocumentChecklistManage->value);
        abort_unless($customer !== null ? Gate::allows('view', $customer) : $canManage, 403);
        $organizationId = (int) $this->currentOrganization()->id;

        $rows = CustomerDocumentExpectation::query()
            ->where('customer_id', $customer?->id)
            ->with('entryType:id,label')
            ->orderBy('entry_type_id')->orderBy('product_group_code')->orderBy('sort_order')->orderBy('id')
            ->get();

        return view('diary.document-checklists', [
            'customer' => $customer,
            'rows' => $rows,
            'canManage' => $canManage,
            'entryTypes' => EntryType::query()->where('organization_id', $organizationId)->where('is_active', true)->orderBy('label')->get(['id', 'label']),
            'productGroups' => $this->classifications->list($organizationId, ClassificationDomain::ProductGroup),
            'templateCount' => $customer !== null ? CustomerDocumentExpectation::query()->whereNull('customer_id')->where('is_active', true)->count() : 0,
        ]);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize(P::DiaryDocumentChecklistManage->value);
        $customer = $this->customer($request->input('customer'));
        $data = $this->validated($request);
        CustomerDocumentExpectation::query()->create([
            ...$data,
            'organization_id' => $this->currentOrganization()->id,
            'customer_id' => $customer?->id,
            'sort_order' => (int) CustomerDocumentExpectation::query()->where('customer_id', $customer?->id)->max('sort_order') + 10,
            'created_by' => $this->authUser()->id,
            'updated_by' => $this->authUser()->id,
        ]);

        return back()->with('success', __('order_flow.flash.expectation_saved'));
    }

    public function update(Request $request, CustomerDocumentExpectation $expectation): RedirectResponse {
        Gate::authorize(P::DiaryDocumentChecklistManage->value);
        $this->assertSameOrganization($expectation);
        $expectation->forceFill([...$this->validated($request), 'updated_by' => $this->authUser()->id])->save();

        return back()->with('success', __('order_flow.flash.expectation_saved'));
    }

    public function destroy(CustomerDocumentExpectation $expectation): RedirectResponse {
        Gate::authorize(P::DiaryDocumentChecklistManage->value);
        $this->assertSameOrganization($expectation);
        $expectation->delete();

        return back()->with('success', __('order_flow.flash.expectation_removed'));
    }

    private function customer(mixed $value): ?Customer {
        if (! is_string($value) || $value === '') {
            return null;
        }
        $customer = Customer::query()->find(Sqid::decodeOrNumeric(Customer::class, $value, 0));
        abort_unless($customer instanceof Customer, 404);

        return $customer;
    }

    /** @return array{entry_type_id: int, product_group_code: string|null, title: string, note: string|null, is_important: bool, period_kind: PeriodKind|null, is_active: bool} */
    private function validated(Request $request): array {
        $organizationId = (int) $this->currentOrganization()->id;
        $data = $request->validate([
            'entry_type' => ['required', 'string', 'max:64'],
            'product_group_code' => ['nullable', 'string', 'max:64', Rule::in($this->classifications->list($organizationId, ClassificationDomain::ProductGroup)->pluck('code')->all())],
            'title' => ['required', 'string', 'max:160'],
            'note' => ['nullable', 'string', 'max:2000'],
            'is_important' => ['sometimes', 'boolean'],
            'period_kind' => ['nullable', Rule::enum(PeriodKind::class)],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $type = EntryType::query()->where('organization_id', $organizationId)->find(Sqid::decodeOrNumeric(EntryType::class, (string) $data['entry_type'], 0));
        abort_unless($type instanceof EntryType, 422);

        return [
            'entry_type_id' => (int) $type->id,
            'product_group_code' => StringHelper::trimToNull($data['product_group_code'] ?? null),
            'title' => trim((string) $data['title']),
            'note' => StringHelper::trimToNull($data['note'] ?? null),
            'is_important' => $request->boolean('is_important'),
            'period_kind' => ($data['period_kind'] ?? null) !== null ? PeriodKind::from((string) $data['period_kind']) : null,
            'is_active' => ! $request->has('is_active') || $request->boolean('is_active'),
        ];
    }
}
