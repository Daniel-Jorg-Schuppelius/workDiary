<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvestmentController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Investments;

use App\Enums\Investments\{InvestmentBudgetRequestStatus, InvestmentCaseStatus, InvestmentDeviationStatus};
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Http\Requests\Investments\{AddInvestmentActualRequest, AddInvestmentDeviationRequest, AddInvestmentLinkRequest, AddInvestmentOptionRequest, DecideInvestmentDeviationRequest, RejectInvestmentBudgetRequest, SaveInvestmentCaseRequest, StoreCostCenterRequest, StoreInvestmentReviewRequest, SubmitInvestmentBudgetRequest, SupplementInvestmentBudgetRequest, UpdateInvestmentStatusRequest};
use App\Models\Finance\CostCenter;
use App\Models\Investments\{InvestmentBudgetRequest, InvestmentCase, InvestmentDeviation, InvestmentOption};
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\Investments\Contracts\AssetCapitalizer;
use App\Services\Investments\InvestmentService;
use App\Support\{ErrorText, SortableQuery, Sqid, Tz};
use App\Support\Query\DateRange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};

/**
 * Investitionsakten (Feature 069, MVP-200–207): Liste, Akte mit
 * Variantenvergleich, Budgetantrag + Freigabekette, Verknüpfungen,
 * Ist-Werten, Abweichungen und Nachbewertung.
 */
class InvestmentController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    public function __construct(private readonly InvestmentService $investments) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', InvestmentCase::class);

        $statusFilter = InvestmentCaseStatus::tryFrom($request->string('status')->toString());
        $category = $request->string('category')->toString();
        $categoryFilter = in_array($category, InvestmentCase::CATEGORIES, true) ? $category : '';

        // Verantwortliche, Kostenstelle, Budgetstatus und Risiko (Feature 069, MVP-1606).
        [$from, $to] = $this->globalDateRangeBounds();
        $closed = [InvestmentCaseStatus::Rejected, InvestmentCaseStatus::Completed, InvestmentCaseStatus::Cancelled, InvestmentCaseStatus::PostReview];
        $responsibleId = Sqid::decodeOrNumeric(User::class, $request->string('responsible')->toString());
        $costCenterId = Sqid::decodeOrNumeric(CostCenter::class, $request->string('cost_center')->toString());
        $budget = $request->string('budget')->toString();
        $budgetFilter = in_array($budget, ['none', ...array_column(InvestmentBudgetRequestStatus::cases(), 'value')], true) ? $budget : '';
        $urgency = $request->string('urgency')->toString();
        $urgencyFilter = in_array($urgency, ['low', 'medium', 'high'], true) ? $urgency : '';
        $withRisk = $request->boolean('risk');

        $query = InvestmentCase::query()
            ->with(['responsible', 'costCenter', 'budgetRequests'])
            ->when($statusFilter !== null, fn($q) => $q->where('status', $statusFilter))
            ->when($categoryFilter !== '', fn($q) => $q->where('category', $categoryFilter))
            // Offene Akten immer; abgeschlossene nach ihrem geplanten Zeitraum, ohne einen solchen nach dem Anlagedatum.
            ->where(fn($w) => $w->whereNotIn('status', $closed)
                ->orWhere(fn($planned) => $planned->where('starts_on', '<', DateRange::dayAfter($to))
                    ->where(fn($end) => $end->where('ends_on', '>=', $from->toDateString())
                        ->orWhere(fn($open) => $open->whereNull('ends_on')->where('starts_on', '>=', $from->toDateString()))))
                ->orWhere(fn($unplanned) => $unplanned->whereNull('starts_on')->whereBetween('created_at', Tz::dayBounds($from, $to))))
            ->when($responsibleId !== null, fn($q) => $q->where('responsible_user_id', $responsibleId))
            ->when($costCenterId !== null, fn($q) => $q->where('cost_center_id', $costCenterId))
            ->when($budgetFilter === 'none', fn($q) => $q->whereDoesntHave('budgetRequests'))
            // Budgetstatus meint den jüngsten Antrag der Akte.
            ->when($budgetFilter !== '' && $budgetFilter !== 'none', fn($q) => $q->whereHas('budgetRequests', fn($b) => $b
                ->where('status', $budgetFilter)
                ->whereRaw('version = (select max(latest.version) from investment_budget_requests as latest where latest.investment_case_id = investment_budget_requests.investment_case_id)')))
            ->when($urgencyFilter !== '', fn($q) => $q->where('urgency', $urgencyFilter))
            ->when($withRisk, fn($q) => $q->whereNotNull('risk_note')->where('risk_note', '!=', ''));

        [$sort, $dir] = SortableQuery::apply($query, $request, [
            'title' => 'title',
            'category' => 'category',
            'status' => 'status',
            'created' => 'id',
        ], 'created', 'desc');

        return view('investments.index', [
            'cases' => $query->paginate(25)->withQueryString(),
            'statuses' => InvestmentCaseStatus::options(),
            'categories' => InvestmentCase::CATEGORIES,
            'filters' => [
                'status' => $statusFilter->value ?? '',
                'category' => $categoryFilter,
                'responsible' => $responsibleId,
                'cost_center' => $costCenterId,
                'budget' => $budgetFilter,
                'urgency' => $urgencyFilter,
                'risk' => $withRisk,
            ],
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('code')->get(['id', 'code', 'label']),
            'budgetStatuses' => InvestmentBudgetRequestStatus::cases(),
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    public function create(): View {
        Gate::authorize('create', InvestmentCase::class);

        return $this->formView(new InvestmentCase());
    }

    public function store(SaveInvestmentCaseRequest $request): RedirectResponse {
        Gate::authorize('create', InvestmentCase::class);

        /** @var User $actor */
        $actor = Auth::user();
        $case = InvestmentCase::query()->create([
            ...$request->validated(),
            'organization_id' => $this->currentOrganization()->id,
            'created_by' => $actor->id,
        ]);
        $case->audit('investment.created', ['title' => $case->title]);

        return redirect()->route('investments.show', $case)->with('success', __('Investitionsakte angelegt.'));
    }

    public function show(InvestmentCase $case, AssetCapitalizer $capitalizer): View {
        Gate::authorize('view', $case);
        $case->load(['options.supplier', 'budgetRequests.approvals', 'links.linkable', 'actuals', 'deviations', 'review', 'responsible', 'costCenter', 'project']);
        $user = $this->authUser();
        $mayApprove = Gate::allows('approve', $case);

        return view('investments.show', [
            'case' => $case,
            // MVP-1541: Knöpfe nur für die Zuständigen der offenen Stufe, sonst der Hinweis, worauf der Antrag wartet.
            'budgetDecisions' => $case->budgetRequests
                ->mapWithKeys(function (InvestmentBudgetRequest $budgetRequest) use ($user, $mayApprove): array {
                    $step = $this->investments->openStep($budgetRequest);

                    return $step === null ? [] : [$budgetRequest->id => [
                        'may' => $mayApprove && $this->investments->mayDecide($budgetRequest, $step, $user),
                        'waiting' => $this->investments->waitingFor($step),
                    ]];
                })
                ->all(),
            'projection' => $this->investments->projection($case),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name', 'company']),
            'hasCostCenters' => CostCenter::query()->where('active', true)->exists(),
            // MVP-928: Lieferanten der Optionen und ihre Bewertung.
            'ratingSuppliers' => app(\App\Services\Investments\InvestmentSupplierRatingService::class)->suppliersFor($case),
            'supplierRatings' => \App\Models\Investments\InvestmentSupplierRating::query()->where('investment_case_id', $case->id)->get()->keyBy('supplier_id'),
            'canRateSuppliers' => $case->status->isRateable(),
            // MVP-909: nur mit Anlagenbuchhaltung, genehmigtem Budget und ohne aktivierte Anlage.
            'canCapitalize' => Gate::allows('update', $case) && Gate::allows(Permission::AccountingLedgerConfigure->value) && $capitalizer->available() && $case->approvedBudget() !== null
                && ! $case->links->contains(static fn ($link): bool => $link->linkable instanceof \App\Models\Accounting\FixedAsset),
        ]);
    }

    public function edit(InvestmentCase $case): View {
        Gate::authorize('update', $case);

        return $this->formView($case);
    }

    public function update(SaveInvestmentCaseRequest $request, InvestmentCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $case->update($request->validated());

        return redirect()->route('investments.show', $case)->with('success', __('Akte aktualisiert.'));
    }

    public function destroy(InvestmentCase $case): RedirectResponse {
        Gate::authorize('delete', $case);
        $case->options()->delete();
        $case->delete();

        return redirect()->toList('investments.index')->with('success', __('Akte gelöscht.'));
    }

    public function updateStatus(UpdateInvestmentStatusRequest $request, InvestmentCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $status = InvestmentCaseStatus::from($data['status']);

        // Gleicher Stand ist kein Wechsel: ein doppelt gesendetes Formular bleibt ohne Wirkung.
        if ($status === $case->status) {
            return back()->with('success', __('Status aktualisiert.'));
        }
        if (! in_array($status, $case->status->manualTargets($case->resumeTarget()), true)) {
            return back()->with('error', __('Statuswechsel von :from nach :to ist nicht zulässig.', ['from' => $case->status->label(), 'to' => $status->label()]));
        }
        // Umsetzung/Abschluss erst nach genehmigtem Budget.
        if (in_array($status, [InvestmentCaseStatus::InProgress, InvestmentCaseStatus::Completed], true) && $case->approvedBudget() === null) {
            return back()->with('error', __('Umsetzung erst nach genehmigtem Budget.'));
        }

        if ($status === InvestmentCaseStatus::Deferred) {
            $this->investments->defer($case);

            return back()->with('success', __('Akte zurückgestellt.'));
        }
        if ($case->status === InvestmentCaseStatus::Deferred) {
            $this->investments->resume($case);

            return back()->with('success', __('Akte wieder aufgenommen.'));
        }
        $case->update(['status' => $status]);
        if ($status === InvestmentCaseStatus::Completed) {
            $this->investments->stampAcquisitionSupplier($case);
        }

        return back()->with('success', __('Status aktualisiert.'));
    }

    // ── Kostenstellen (D2, Blocked-State-Auflösung) ──────────────────────

    public function storeCostCenter(StoreCostCenterRequest $request): RedirectResponse {
        Gate::authorize('create', InvestmentCase::class);
        $data = $request->validated();

        CostCenter::query()->firstOrCreate(
            ['organization_id' => $this->currentOrganization()->id, 'code' => $data['code']],
            ['label' => $data['label'], 'active' => true],
        );

        return back()->with('success', __('Kostenstelle angelegt.'));
    }

    // ── Variantenvergleich (MVP-201) ─────────────────────────────────────

    public function addOption(AddInvestmentOptionRequest $request, InvestmentCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $case->options()->create([
            'organization_id' => $case->organization_id,
            ...$data,
            'recurring_cost_yearly' => $data['recurring_cost_yearly'] ?? 0,
        ]);
        if (in_array($case->status, [InvestmentCaseStatus::Idea, InvestmentCaseStatus::Screening], true)) {
            $case->update(['status' => InvestmentCaseStatus::Comparison]);
        }

        return back()->with('success', __('Variante erfasst.'));
    }

    public function recommendOption(InvestmentCase $case, InvestmentOption $option): RedirectResponse {
        Gate::authorize('update', $case);
        abort_unless($option->investment_case_id === $case->id, 404);

        $case->options()->update(['recommended' => false]);
        $option->update(['recommended' => true]);
        $case->audit('investment.option_recommended', ['option' => $option->title]);

        return back()->with('success', __('Empfehlung gesetzt.'));
    }

    public function removeOption(InvestmentCase $case, InvestmentOption $option): RedirectResponse {
        Gate::authorize('update', $case);
        abort_unless($option->investment_case_id === $case->id, 404);
        $option->delete();

        return back()->with('success', __('Variante entfernt.'));
    }

    // ── Budgetantrag + Freigabe (MVP-202/203) ────────────────────────────

    public function submitBudget(SubmitInvestmentBudgetRequest $request, InvestmentCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        if (isset($data['cost_center_id'])) {
            $case->update(['cost_center_id' => $data['cost_center_id']]);
        }

        try {
            $this->investments->submitBudget($case->refresh(), $data, $this->authUser());
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('Budgetantrag eingereicht — Freigabekette gestartet.'));
    }

    public function approveBudget(Request $request, InvestmentCase $case, InvestmentBudgetRequest $budgetRequest): RedirectResponse {
        Gate::authorize('approve', $case);
        abort_unless($budgetRequest->investment_case_id === $case->id, 404);

        try {
            $result = $this->investments->approveBudget($budgetRequest, $this->authUser(), $request->input('reason'));
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', $result === 'approved_all'
            ? __('Budget genehmigt und eingefroren.')
            : __('Freigabestufe erteilt — weitere Stufe offen (Vier-Augen).'));
    }

    public function rejectBudget(RejectInvestmentBudgetRequest $request, InvestmentCase $case, InvestmentBudgetRequest $budgetRequest): RedirectResponse {
        Gate::authorize('approve', $case);
        abort_unless($budgetRequest->investment_case_id === $case->id, 404);
        $data = $request->validated();

        try {
            $this->investments->rejectBudget($budgetRequest, $this->authUser(), $data['reason']);
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('Budgetantrag abgelehnt.'));
    }

    // ── Verknüpfungen + Ist-Werte (MVP-204/205) ──────────────────────────

    public function addLink(AddInvestmentLinkRequest $request, InvestmentCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        if ($case->approvedBudget() === null) {
            return back()->with('error', __('Folgeobjekte werden erst nach der Freigabe verknüpft.'));
        }

        $data = $request->validated();

        $map = [
            'project' => \App\Models\Project\Project::class,
            'purchase_order' => \App\Models\Procurement\PurchaseOrder::class,
            'asset' => \App\Models\Asset\Asset::class,
            'incoming_einvoice' => \App\Models\Invoicing\IncomingEInvoice::class,
            'document' => \App\Models\Document\Document::class,
        ];
        $class = $map[$data['linkable_type']];
        $id = \App\Support\Sqid::decodeOrNumeric($class, $data['linkable_sqid']);
        $target = $id !== null ? $class::query()->whereKey($id)->first() : null;
        if ($target === null) {
            return back()->with('error', __('Zielobjekt nicht gefunden.'));
        }

        $case->links()->firstOrCreate([
            'organization_id' => $case->organization_id,
            'linkable_type' => $target->getMorphClass(),
            'linkable_id' => $target->getKey(),
        ], [
            'note' => $data['note'] ?? null,
            'created_by' => (int) Auth::id(),
        ]);
        $case->audit('investment.linked', ['type' => $data['linkable_type'], 'id' => $target->getKey()]);
        if ($target instanceof \App\Models\Asset\Asset) {
            $this->investments->stampAcquisitionSupplier($case);
        }
        if ($case->status === InvestmentCaseStatus::Approved) {
            $case->update(['status' => InvestmentCaseStatus::InProgress]);
        }

        return back()->with('success', __('Verknüpfung angelegt.'));
    }

    public function addActual(AddInvestmentActualRequest $request, InvestmentCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $case->actuals()->create([
            'organization_id' => $case->organization_id,
            'source' => 'manual',
            'amount' => (string) $data['amount'],
            'occurred_on' => $data['occurred_on'],
            'note' => $data['note'] ?? null,
            'created_by' => (int) Auth::id(),
        ]);

        return back()->with('success', __('Ist-Wert erfasst.'));
    }

    // ── Abweichungen + Nachtrag (MVP-206) ────────────────────────────────

    public function addDeviation(AddInvestmentDeviationRequest $request, InvestmentCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $case->deviations()->create([
            'organization_id' => $case->organization_id,
            'kind' => $data['kind'],
            'description' => $data['description'],
            'amount_delta' => $data['amount_delta'] ?? null,
            'status' => InvestmentDeviationStatus::Open,
            'created_by' => (int) Auth::id(),
        ]);

        return back()->with('success', __('Abweichung dokumentiert.'));
    }

    public function decideDeviation(DecideInvestmentDeviationRequest $request, InvestmentCase $case, InvestmentDeviation $deviation): RedirectResponse {
        Gate::authorize('approve', $case);
        abort_unless($deviation->investment_case_id === $case->id, 404);
        $data = $request->validated();

        try {
            $this->investments->decideDeviation($deviation, $data['decision'], $data['note'] ?? null, $this->authUser());
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('Abweichung entschieden.'));
    }

    public function supplementBudget(SupplementInvestmentBudgetRequest $request, InvestmentCase $case, InvestmentDeviation $deviation): RedirectResponse {
        Gate::authorize('update', $case);
        abort_unless($deviation->investment_case_id === $case->id, 404);
        $data = $request->validated();

        try {
            $this->investments->supplementBudget($case, $deviation, $data, $this->authUser());
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('Nachtrag eingereicht — Freigabekette gestartet.'));
    }

    // ── Nachbewertung (MVP-207) ──────────────────────────────────────────

    public function storeReview(StoreInvestmentReviewRequest $request, InvestmentCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        if (! $case->status->awaitsReview()) {
            return back()->with('error', __('Nachbewertung erst nach Abschluss oder Abbruch.'));
        }
        if ($case->review()->exists()) {
            return back()->with('error', __('Es existiert bereits eine Nachbewertung.'));
        }

        $data = $request->validated();

        $case->review()->create([
            'organization_id' => $case->organization_id,
            ...$data,
            'reviewed_by' => (int) Auth::id(),
            'reviewed_at' => now(),
        ]);
        $case->update(['status' => InvestmentCaseStatus::PostReview]);
        $case->audit('investment.reviewed', []);

        return back()->with('success', __('Nachbewertung dokumentiert.'));
    }

    private function formView(InvestmentCase $case): View {
        return view('investments._form_dialog', [
            'case' => $case,
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('code')->get(),
            'objectives' => \App\Models\Investments\StrategicObjective::query()->where('is_active', true)->orderBy('title')->get(['id', 'title']),
            'programs' => \App\Models\Investments\InvestmentProgram::query()->where('status', '!=', \App\Enums\Investments\InvestmentProgramStatus::Closed->value)->orderByDesc('starts_year')->get(['id', 'name', 'starts_year', 'ends_year']),
        ]);
    }
}
