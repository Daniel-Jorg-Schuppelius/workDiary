<?php
/*
 * Created on   : Sat Jun 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SupplierAssessmentController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Isms;

use App\Enums\Isms\{IncidentSeverity, SupplierAssessmentStatus};
use App\Http\Controllers\Controller;
use App\Models\Isms\{IsmsScope, IsmsSupplierAssessment};
use App\Models\Platform\User;
use App\Models\Privacy\ProcessingAgreement;
use App\Models\Supplier\Supplier;
use App\Services\Isms\SupplierAssessmentService;
use App\Support\{SortableQuery, Sqid, SqidEncoder};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ISMS-Lieferantenbewertung (Feature 044, MVP 2/3 „Lieferanten und
 * Verträge"): Listenseite mit Filtern (Status/Kritikalität/Risiko), Modal-CRUD,
 * Statusübergängen und optionalem Bezug auf das Lieferanten-Stammdatenmodell.
 * Autorisierung über die IsmsSupplierAssessmentPolicy (isms.viewAny/view/manage).
 */
class SupplierAssessmentController extends Controller {
    public function __construct(
        private readonly SupplierAssessmentService $service,
        private readonly SqidEncoder $sqids,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', IsmsSupplierAssessment::class);

        $filters = [
            'status' => (string) $request->query('status', 'all'),
            'criticality' => (string) $request->query('criticality', 'all'),
            'risk' => (string) $request->query('risk', 'all'),
            'sort' => SortableQuery::resolve($request, ['criticality', 'review', 'risk'], 'criticality')[0],
            // Kachelfilter: Überprüfung überfällig.
            'show' => $request->query('show') === 'overdue' ? 'overdue' : '',
        ];

        $query = IsmsSupplierAssessment::query()->with(['owner', 'supplier', 'scope', 'processingAgreement']);

        if (SupplierAssessmentStatus::tryFrom($filters['status']) !== null) {
            $query->where('status', $filters['status']);
        }
        if (IncidentSeverity::tryFrom($filters['criticality']) !== null) {
            $query->where('criticality', $filters['criticality']);
        }
        if (IncidentSeverity::tryFrom($filters['risk']) !== null) {
            $query->where('risk_rating', $filters['risk']);
        }

        if ($filters['show'] === 'overdue') {
            $query->reviewOverdue();
        }

        match ($filters['sort']) {
            'review' => $query->orderByRaw('next_review_on is null')->orderBy('next_review_on'),
            'risk' => $query->orderByRaw('case risk_rating when ? then 0 when ? then 1 when ? then 2 when ? then 3 else 4 end', ['critical', 'high', 'medium', 'low'])->orderByDesc('assessment_no'),
            default => $query->orderByRaw('case criticality when ? then 0 when ? then 1 when ? then 2 when ? then 3 else 4 end', ['critical', 'high', 'medium', 'low'])->orderByDesc('assessment_no'),
        };

        $hasActiveFilters = $filters['show'] !== '' || $filters['status'] !== 'all'
            || $filters['criticality'] !== 'all'
            || $filters['risk'] !== 'all'
            || $filters['sort'] !== 'criticality';

        return view('isms.suppliers.index', [
            'assessments' => $query->paginate(25)->withQueryString(),
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'overdueCount' => IsmsSupplierAssessment::query()->reviewOverdue()->count(),
            'flaggedCount' => IsmsSupplierAssessment::query()->where('status', SupplierAssessmentStatus::Flagged->value)->count(),
            'canManage' => Gate::allows('create', IsmsSupplierAssessment::class),
        ]);
    }

    public function create(): View {
        Gate::authorize('create', IsmsSupplierAssessment::class);

        return view('isms.suppliers._form_dialog', [
            'assessment' => null,
            'suppliers' => $this->supplierOptions(),
            'scopes' => $this->scopeOptions(),
            'owners' => $this->ownerOptions(),
            'agreements' => $this->agreementOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', IsmsSupplierAssessment::class);

        /** @var User $creator */
        $creator = Auth::user();
        $this->service->create($creator, $this->validateAssessment($request, $creator));

        return redirect()->back()->with('success', __('isms.flash.supplier_created'));
    }

    public function edit(IsmsSupplierAssessment $supplier): View {
        Gate::authorize('update', $supplier);

        return view('isms.suppliers._form_dialog', [
            'assessment' => $supplier,
            'suppliers' => $this->supplierOptions(),
            'scopes' => $this->scopeOptions(),
            'owners' => $this->ownerOptions(),
            'agreements' => $this->agreementOptions(),
        ]);
    }

    public function update(Request $request, IsmsSupplierAssessment $supplier): RedirectResponse {
        Gate::authorize('update', $supplier);

        /** @var User $actor */
        $actor = Auth::user();
        $this->service->update($supplier, $actor, $this->validateAssessment($request, $actor));

        return redirect()->back()->with('success', __('isms.flash.supplier_updated'));
    }

    /** Statusübergang entlang SupplierAssessmentStatus::allowedTransitions(). */
    public function transition(Request $request, IsmsSupplierAssessment $supplier): RedirectResponse {
        Gate::authorize('transition', $supplier);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::enum(SupplierAssessmentStatus::class)],
        ]);

        /** @var User $actor */
        $actor = Auth::user();
        $this->service->transition($supplier, SupplierAssessmentStatus::from($data['status']), $actor);

        return redirect()->back()->with('success', __('isms.flash.supplier_transitioned'));
    }

    public function destroy(IsmsSupplierAssessment $supplier): RedirectResponse {
        Gate::authorize('delete', $supplier);

        /** @var User $actor */
        $actor = Auth::user();
        $this->service->delete($supplier, $actor);

        return redirect()->toList('isms.suppliers.index')->with('success', __('isms.flash.supplier_deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAssessment(Request $request, User $actor): array {
        // Das AVV-Feld kommt als opake Sqid (ProcessingAgreement) aus dem Select
        // — vor der Validierung in den numerischen FK dekodieren, damit die
        // org-gescopte exists-Rule greift (ungültig/leer ⇒ null).
        $request->merge([
            'processing_agreement_id' => $this->decodeAgreementId($request->input('processing_agreement_id')),
        ]);

        // Sqid-Inputs der Selects dekodieren (numerischer Fallback für Alt-Clients).
        foreach (['supplier_id' => Supplier::class, 'isms_scope_id' => IsmsScope::class, 'owner_user_id' => User::class] as $field => $model) {
            if ($request->filled($field)) {
                $request->merge([$field => Sqid::decodeOrNumeric($model, $request->input($field))]);
            }
        }

        $data = $request->validate([
            'supplier_id' => [
                'nullable', 'integer',
                Rule::exists('suppliers', 'id')->where('organization_id', $actor->organization_id),
            ],
            // Freitext-Name ist Pflicht, wenn kein Stammdaten-Lieferant gewählt ist.
            'supplier_name' => ['nullable', 'required_without:supplier_id', 'string', 'max:250'],
            'criticality' => ['nullable', 'string', Rule::enum(IncidentSeverity::class)],
            'service_description' => ['nullable', 'string', 'max:10000'],
            'isms_scope_id' => [
                'nullable', 'integer',
                Rule::exists('isms_scopes', 'id')->where('organization_id', $actor->organization_id),
            ],
            'security_requirements' => ['nullable', 'string', 'max:10000'],
            'has_nda' => ['nullable', 'boolean'],
            'has_dpa' => ['nullable', 'boolean'],
            'dpa_ref' => ['nullable', 'string', 'max:250'],
            // AVV-Kopplung (Welle D): org-gescopt — ein AVV einer fremden
            // Organisation wird abgelehnt (Cross-Tenant-Schutz).
            'processing_agreement_id' => [
                'nullable', 'integer',
                Rule::exists('privacy_processing_agreements', 'id')->where('organization_id', $actor->organization_id),
            ],
            'audit_right' => ['nullable', 'boolean'],
            'last_review_on' => ['nullable', 'date'],
            'next_review_on' => ['nullable', 'date'],
            'risk_rating' => ['nullable', 'string', Rule::enum(IncidentSeverity::class)],
            'findings' => ['nullable', 'string', 'max:10000'],
            'owner_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('organization_id', $actor->organization_id),
            ],
        ]);

        // Unchecked Checkboxen liefern keinen Key — explizit auf false setzen.
        foreach (['has_nda', 'has_dpa', 'audit_right'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        return $data;
    }

    /**
     * Dekodiert den AVV-Sqid aus dem Select in den numerischen FK. Leere /
     * ungültige Werte ⇒ null (nullable/exists regelt die Validierung).
     */
    private function decodeAgreementId(mixed $value): ?int {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return $this->sqids->decode(ProcessingAgreement::class, $value);
    }

    /** @return \Illuminate\Support\Collection<int, Supplier> */
    private function supplierOptions() {
        return Supplier::query()->orderBy('name')->get(['id', 'name', 'number']);
    }

    /**
     * Org-eigene Auftragsverarbeitungsverträge für die AVV-Verknüpfung
     * (org-gescopt über den globalen Org-Scope des ProcessingAgreement).
     *
     * @return \Illuminate\Support\Collection<int, ProcessingAgreement>
     */
    private function agreementOptions() {
        return ProcessingAgreement::query()
            ->with('processor:id,name')
            ->orderByDesc('valid_from')
            ->orderBy('title')
            ->get(['id', 'processor_id', 'title', 'status', 'valid_from']);
    }

    /** @return \Illuminate\Support\Collection<int, IsmsScope> */
    private function scopeOptions() {
        return IsmsScope::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']);
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function ownerOptions() {
        /** @var User $user */
        $user = Auth::user();

        return User::query()
            ->where('organization_id', $user->organization_id)
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
