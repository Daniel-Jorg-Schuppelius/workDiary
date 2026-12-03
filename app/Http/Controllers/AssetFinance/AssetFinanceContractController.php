<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AssetFinanceContractController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\AssetFinance;

use App\Enums\AssetFinance\{AssetFinanceKind, AssetFinanceStatus, AssetFinanceTermKind};
use App\Exceptions\DocumentTextUnavailableException;
use App\Http\Controllers\Controller;
use App\Models\Asset\Asset;
use App\Models\AssetFinance\AssetFinanceContract;
use App\Models\Document\Document;
use App\Models\Finance\CostCenter;
use App\Models\Investments\{InvestmentCase, InvestmentLink};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Supplier\Supplier;
use App\Rules\ExistsInCurrentOrganization;
use App\Services\AssetFinance\AssetFinanceService;
use App\Services\Document\{ContractTextAnalyzer, DocumentTextExtractor};
use App\Support\{ErrorText, Sqid};
use App\Support\Tz;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Leasing-/Finanzierungsakten (Feature 074, MVP-271/272/274): Bestand mit
 * Restlaufzeiten, Akte mit Konditionen (finance-Recht!), Verknüpfungen zu
 * Investition/Bestellung/Asset und Statuslebenszyklus.
 */
class AssetFinanceContractController extends Controller {
    public function __construct(private readonly AssetFinanceService $service) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', AssetFinanceContract::class);

        $statusFilter = AssetFinanceStatus::tryFrom($request->string('status')->toString())?->value;
        $kindFilter = AssetFinanceKind::tryFrom($request->string('kind')->toString())?->value;
        // Kachelfilter (ux-pattern-katalog §4): laufend bzw. Ende in sechs Monaten; die Kachelwerte bleiben stehen.
        $show = $request->string('show')->toString();
        if (! in_array($show, ['open', 'ending_soon'], true)) {
            $show = '';
        }

        return view('asset-finance.index', [
            'show' => $show,
            'contracts' => AssetFinanceContract::query()
                ->with(['responsible', 'contractAssets.asset', 'supplier'])
                ->when($statusFilter !== null, fn($q) => $q->where('status', $statusFilter))
                ->when($kindFilter !== null, fn($q) => $q->where('kind', $kindFilter))
                ->when($show !== '', fn($q) => $q->open())
                ->when($show === 'ending_soon', fn($q) => $q->whereNotNull('ends_on')->where('ends_on', '<', \App\Support\Query\DateRange::dayAfter(Tz::today()->addMonths(6))))
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString(),
            'openCount' => AssetFinanceContract::query()->open()->count(),
            'endingSoonCount' => AssetFinanceContract::query()->open()
                ->whereNotNull('ends_on')
                ->whereDate('ends_on', '<=', Tz::today()->addMonths(6)->toDateString())
                ->count(),
        ]);
    }

    public function show(AssetFinanceContract $contract): View {
        Gate::authorize('view', $contract);

        $contract->load([
            'supplier', 'costCenter', 'project', 'purchaseOrder', 'responsible',
            'contractAssets.asset', 'terms', 'rateSchedules.incomingEInvoice',
            'deadlines.responsible', 'usageLimits', 'options', 'endProcesses.decider',
            'costSnapshots', 'attachments',
        ]);

        $canFinance = Gate::allows('finance', $contract);

        // Vollaudit 2026-07 (M32): Prüfstatus der Vertrags-Assets — die
        // Prüfpflichtenverwaltung (Feature 075) bleibt führend, die Leasingakte
        // spiegelt nur den abgeleiteten Status.
        $complianceService = app(\App\Services\Asset\Contracts\AssetComplianceStatusProvider::class);
        $complianceByAsset = [];
        foreach ($contract->contractAssets as $contractAsset) {
            if ($contractAsset->asset !== null) {
                $complianceByAsset[(int) $contractAsset->asset->id] = $complianceService->statusFor($contractAsset->asset);
            }
        }

        return view('asset-finance.show', [
            'contract' => $contract,
            'canFinance' => $canFinance,
            'complianceByAsset' => $complianceByAsset,
            'projection' => $canFinance ? $this->service->projection($contract) : null,
            'investmentLink' => InvestmentLink::query()
                ->where('linkable_type', $contract->getMorphClass())
                ->where('linkable_id', $contract->id)
                ->with('investmentCase')
                ->first(),
            'termKinds' => AssetFinanceTermKind::cases(),
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
            'assets' => Asset::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Anlege-Dialog (Formulare in Dialogen). */
    public function create(Request $request, ContractTextAnalyzer $analyzer, DocumentTextExtractor $extractor): View {
        Gate::authorize('create', AssetFinanceContract::class);

        // Vorschläge aus einem DMS-Dokument (MVP-934): übernommen wird erst beim Speichern.
        $preset = [];
        $analysis = null;
        $documentId = Sqid::decode(Document::class, $request->string('document')->toString());
        $document = $documentId !== null ? Document::query()->visibleTo($this->authUser())->with('currentVersion')->find($documentId) : null;
        if ($document instanceof Document && $document->currentVersion !== null) {
            try {
                $analysis = $analyzer->leasing($extractor->extract($document->currentVersion));
                $preset = $analysis['fields'];
            } catch (DocumentTextUnavailableException) {
                $analysis = ['fields' => [], 'hints' => []];
            }
        }

        return view('asset-finance._form_dialog', [
            'preset' => $preset,
            'analysis' => $analysis,
            'analysisDocument' => $document,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'customer_id', 'foreign_customer_id']),
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
            'assets' => Asset::query()->orderBy('name')->get(['id', 'name']),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('code')->get(['id', 'code', 'label']),
            'investmentCases' => InvestmentCase::query()->orderByDesc('id')->limit(100)->get(['id', 'title']),
            'purchaseOrders' => $this->purchaseOrderOptions(null),
        ]);
    }

    /** Offene Akte bearbeiten; Konditionen nur mit finance-Recht, Assets und Investitionsakte pflegt die Akte selbst (Vollscan 2026-10-21). */
    public function edit(AssetFinanceContract $contract): View {
        Gate::authorize('update', $contract);
        abort_unless($contract->status->isOpen(), 409);
        $contract->loadMissing(['supplier', 'responsible', 'costCenter', 'project']);

        return view('asset-finance._form_dialog', [
            'contract' => $contract,
            'mayEditTerms' => Gate::allows('finance', $contract),
            'preset' => [
                'starts_on' => $contract->starts_on->toDateString(),
                'ends_on' => $contract->ends_on?->toDateString(),
                'notice_period_days' => $contract->notice_period_days,
                'payment_rhythm' => $contract->payment_rhythm,
                'rate_amount' => $contract->rate_amount,
                'special_payment' => $contract->special_payment,
                'residual_value' => $contract->residual_value,
                'purchase_option_amount' => $contract->purchase_option_amount,
            ],
            'analysis' => null,
            'analysisDocument' => null,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'customer_id', 'foreign_customer_id']),
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
            'assets' => collect(),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('code')->get(['id', 'code', 'label']),
            'investmentCases' => collect(),
            'purchaseOrders' => $this->purchaseOrderOptions($contract->purchase_order_id),
        ]);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', AssetFinanceContract::class);

        $actor = $request->user() ?? abort(401);
        $organization = $actor->organization ?? abort(403);
        $data = $this->validated($request);

        $assetIds = array_values(array_map('intval', (array) ($data['asset_ids'] ?? [])));
        $investmentCaseId = $data['investment_case_id'] ?? null;
        unset($data['asset_ids'], $data['investment_case_id']);

        $contract = $this->service->create($organization, $actor, $data, $assetIds);

        // MVP-274: Verknüpfung zur Investitionsplanung — die Investition
        // bleibt führend für Budget/Freigabe (Datenführerschaft).
        if ($investmentCaseId !== null) {
            InvestmentLink::query()->create([
                'organization_id' => $organization->id,
                'investment_case_id' => (int) $investmentCaseId,
                'linkable_type' => $contract->getMorphClass(),
                'linkable_id' => $contract->id,
                'note' => (string) __('Leasing-/Finanzierungsakte'),
                'created_by' => $actor->id,
            ]);
        }

        return redirect()->route('asset-finance.show', $contract)
            ->with('status', __('Leasingakte :number angelegt.', ['number' => $contract->number]));
    }

    public function update(Request $request, AssetFinanceContract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        if (! $contract->status->isOpen()) {
            return back()->withErrors(['status' => __('Beendete oder stornierte Akten sind unveränderlich.')]);
        }

        $data = $this->validated($request);
        unset($data['asset_ids'], $data['investment_case_id']);

        // Konditionen (Beträge) nur mit finance-Recht ändern.
        if (! Gate::allows('finance', $contract)) {
            unset($data['rate_amount'], $data['special_payment'], $data['residual_value'], $data['purchase_option_amount']);
        }

        $contract->fill($data)->save();

        return back()->with('status', __('Leasingakte aktualisiert.'));
    }

    public function activate(Request $request, AssetFinanceContract $contract): RedirectResponse {
        Gate::authorize('finance', $contract);

        try {
            $this->service->activate($contract, $request->user() ?? abort(401));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['status' => ErrorText::for($e)]);
        }

        return back()->with('status', __('Vertrag aktiviert — Konditionen eingefroren, Ratenplan erzeugt.'));
    }

    public function terminate(Request $request, AssetFinanceContract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);

        try {
            $this->service->terminate($contract, $request->user() ?? abort(401), $data['reason']);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['status' => ErrorText::for($e)]);
        }

        return back()->with('status', __('Vertrag gekündigt.'));
    }

    public function cancel(Request $request, AssetFinanceContract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);

        try {
            $this->service->cancel($contract, $request->user() ?? abort(401), $data['reason']);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['status' => ErrorText::for($e)]);
        }

        return back()->with('status', __('Entwurf storniert.'));
    }

    public function close(Request $request, AssetFinanceContract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        try {
            $this->service->close($contract, $request->user() ?? abort(401));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['status' => ErrorText::for($e)]);
        }

        return back()->with('status', __('Akte abgeschlossen.'));
    }

    /** Strukturierte Kondition ergänzen (MVP-272, finance-Recht). */
    public function storeTerm(Request $request, AssetFinanceContract $contract): RedirectResponse {
        Gate::authorize('finance', $contract);

        $data = $request->validate([
            'kind' => ['required', Rule::enum(AssetFinanceTermKind::class)],
            'label' => ['required', 'string', 'max:255'],
            'amount' => ['nullable', 'numeric'],
            'unit' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $contract->terms()->create(array_merge($data, ['organization_id' => $contract->organization_id]));

        return back()->with('status', __('Kondition ergänzt.'));
    }

    /**
     * Bestellungen für den Bestellbezug (Feature 074, MVP-1606): die jüngsten,
     * dazu die bereits hinterlegte; leer ohne Einkaufsmodul oder Leserecht.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Procurement\PurchaseOrder>
     */
    private function purchaseOrderOptions(?int $selectedId): \Illuminate\Support\Collection {
        if (! app(\App\Services\Navigation\NavGate::class)->allows('purchase-orders.index') || ! Gate::allows(\App\Enums\User\Permission::InventoryViewAny->value)) {
            return collect();
        }

        return \App\Models\Procurement\PurchaseOrder::query()
            ->with('supplier:id,name')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'number', 'supplier_id'])
            ->when($selectedId !== null, fn ($orders) => $orders->contains('id', $selectedId)
                ? $orders
                : $orders->concat(\App\Models\Procurement\PurchaseOrder::query()->with('supplier:id,name')->whereKey($selectedId)->get(['id', 'number', 'supplier_id'])));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array {
        $fieldModels = [
            'supplier_id' => Supplier::class,
            'cost_center_id' => CostCenter::class,
            'project_id' => Project::class,
            'purchase_order_id' => \App\Models\Procurement\PurchaseOrder::class,
            'responsible_user_id' => User::class,
            'investment_case_id' => InvestmentCase::class,
        ];
        foreach ($fieldModels as $field => $model) {
            if ($request->filled($field)) {
                $request->merge([$field => Sqid::decodeOrNumeric($model, $request->input($field))]);
            }
        }
        if ($request->filled('asset_ids')) {
            $request->merge([
                'asset_ids' => array_map(
                    fn($value) => Sqid::decodeOrNumeric(Asset::class, $value),
                    (array) $request->input('asset_ids'),
                ),
            ]);
        }

        return $request->validate([
            'kind' => ['required', Rule::enum(AssetFinanceKind::class)],
            'partner_name' => ['required', 'string', 'max:255'],
            'supplier_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('suppliers')],
            'contract_no' => ['nullable', 'string', 'max:255'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:starts_on'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'payment_rhythm' => ['required', Rule::in(['monthly', 'quarterly', 'yearly'])],
            'rate_amount' => ['nullable', 'numeric', 'min:0'],
            'special_payment' => ['nullable', 'numeric', 'min:0'],
            'residual_value' => ['nullable', 'numeric', 'min:0'],
            'purchase_option_amount' => ['nullable', 'numeric', 'min:0'],
            'cost_center_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('cost_centers')],
            'cost_center_label' => ['nullable', 'string', 'max:255'],
            'project_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('projects')],
            'purchase_order_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('purchase_orders')],
            'responsible_user_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('users')],
            'investment_case_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('investment_cases')],
            'insurance_note' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:8000'],
            'asset_ids' => ['sometimes', 'array'],
            'asset_ids.*' => ['integer', new ExistsInCurrentOrganization('assets')],
        ]);
    }
}
