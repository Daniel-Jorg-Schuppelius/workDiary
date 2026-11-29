<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ServiceTemplateController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\ServicePlan;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\Period\PeriodKind;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Classification\EntryType;
use App\Models\Scopes\OrganizationScope;
use App\Models\ServicePlan\{CustomerServiceWaiver, ServiceTemplate};
use App\Services\Classification\ClassificationResolver;
use App\Services\ServicePlan\ServiceTemplates;
use App\Support\Sqid;
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Leistungsvorlagen der Organisation pflegen (Feature 199): anlegen, ändern,
 * abschalten, löschen. Recht wie die übrige Pflege des Leistungsplans
 * (`diary.servicePlan.manage`). Das Branchenprofil ergänzt weiter nur
 * Leistungen, die noch keine Vorlage haben.
 */
class ServiceTemplateController extends Controller {
    use ResolvesCurrentOrganization;

    private const int PER_PAGE = 50;

    public function __construct(
        private readonly ServiceTemplates $templates,
        private readonly ClassificationResolver $classifications,
    ) {}

    public function index(): View {
        Gate::authorize('manage', CustomerServiceWaiver::class);
        $organizationId = (int) $this->currentOrganization()->id;
        $templates = ServiceTemplate::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)
            ->with('entryType:id,slug,label,is_active')
            ->orderBy('sort')->orderBy('label')->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('service-plan.templates.index', [
            'templates' => $templates,
            'usage' => $this->templates->usageByTemplate($templates->getCollection()),
            'productGroups' => $this->classifications->list($organizationId, ClassificationDomain::ProductGroup)->keyBy('code'),
        ]);
    }

    public function create(): View {
        Gate::authorize('manage', CustomerServiceWaiver::class);

        return $this->dialog(null);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('manage', CustomerServiceWaiver::class);
        $organization = $this->currentOrganization();
        $data = $this->validated($request, false);

        $this->templates->create($organization, [
            'entry_type' => EntryType::query()->where('organization_id', $organization->id)->findOrFail((int) $data['entry_type_id']),
            'product_group_code' => StringHelper::trimToNull($data['product_group_code'] ?? null),
            'period_kind' => PeriodKind::from((string) $data['period_kind']),
            'is_mandatory' => $request->boolean('is_mandatory'),
            'label' => trim((string) $data['label']),
            'label_i18n' => $data['label_i18n'] ?? null,
            'sort' => NumberHelper::toIntOrNull($data['sort'] ?? null),
            'is_active' => ! $request->has('is_active') || $request->boolean('is_active'),
        ], $this->authUser());

        return back()->with('success', __('service_plan.templates.flash.created'));
    }

    public function edit(ServiceTemplate $serviceTemplate): View {
        Gate::authorize('manage', CustomerServiceWaiver::class);
        $this->assertSameOrganization($serviceTemplate);

        return $this->dialog($serviceTemplate);
    }

    /** Ändert nur gesendete Felder. */
    public function update(Request $request, ServiceTemplate $serviceTemplate): RedirectResponse {
        Gate::authorize('manage', CustomerServiceWaiver::class);
        $this->assertSameOrganization($serviceTemplate);
        $organization = $this->currentOrganization();
        $data = $this->validated($request, true);

        $changes = [];
        if (array_key_exists('entry_type_id', $data)) {
            $changes['entry_type'] = EntryType::query()->where('organization_id', $organization->id)->findOrFail((int) $data['entry_type_id']);
        }
        if (array_key_exists('product_group_code', $data)) {
            $changes['product_group_code'] = StringHelper::trimToNull($data['product_group_code']);
        }
        if (array_key_exists('period_kind', $data)) {
            $changes['period_kind'] = PeriodKind::from((string) $data['period_kind']);
        }
        if (array_key_exists('label', $data)) {
            $changes['label'] = trim((string) $data['label']);
        }
        if ($request->has('label_i18n')) {
            $changes['label_i18n'] = $data['label_i18n'] ?? null;
        }
        if (array_key_exists('sort', $data) && $data['sort'] !== null) {
            $changes['sort'] = (int) $data['sort'];
        }
        foreach (['is_mandatory', 'is_active'] as $flag) {
            if ($request->has($flag)) {
                $changes[$flag] = $request->boolean($flag);
            }
        }

        $this->templates->update($serviceTemplate, $changes);

        return back()->with('success', __('service_plan.templates.flash.updated'));
    }

    public function destroy(ServiceTemplate $serviceTemplate): RedirectResponse {
        Gate::authorize('manage', CustomerServiceWaiver::class);
        $this->assertSameOrganization($serviceTemplate);

        $this->templates->delete($serviceTemplate);

        return back()->with('success', __('service_plan.templates.flash.deleted'));
    }

    private function dialog(?ServiceTemplate $template): View {
        $organizationId = (int) $this->currentOrganization()->id;

        return view('service-plan.templates._dialog', [
            'template' => $template,
            'usage' => $template !== null ? $this->templates->usage($template) : 0,
            // Die gewählte Eintragsart bleibt wählbar, auch wenn sie inzwischen abgeschaltet ist.
            'entryTypes' => EntryType::query()->where('organization_id', $organizationId)
                ->where(static fn ($q) => $q->where('is_active', true)->when($template !== null, static fn ($q) => $q->orWhere('id', $template?->entry_type_id)))
                ->orderBy('sort')->orderBy('label')->get(['id', 'slug', 'label']),
            'productGroups' => $this->classifications->list($organizationId, ClassificationDomain::ProductGroup),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $partial): array {
        if ($request->has('entry_type_id')) {
            $request->merge(['entry_type_id' => is_scalar($value = $request->input('entry_type_id')) && $value !== '' ? Sqid::decode(EntryType::class, (string) $value) : null]);
        }
        $organizationId = (int) $this->currentOrganization()->id;
        $presence = $partial ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'entry_type_id' => [...$presence, 'integer', Rule::exists('entry_types', 'id')->where('organization_id', $organizationId)],
            'product_group_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'period_kind' => [...$presence, Rule::enum(PeriodKind::class)],
            'is_mandatory' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'label' => [...$presence, 'string', 'max:150'],
            'label_i18n' => ['sometimes', 'nullable', 'array'],
            'label_i18n.*' => ['nullable', 'string', 'max:180'],
            'sort' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
        ]);
    }
}
