<?php
/*
 * Created on   : Mon Jul 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContractController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Contract;

use App\Enums\Contract\{ContractKind, ContractObligationKind, ContractPartnerType, ContractStatus, ContractTermKind, IndexationMethod};
use App\Enums\User\Permission;
use App\Exceptions\DocumentTextUnavailableException;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\AssetFinance\AssetFinanceContract;
use App\Models\Contract\{Contract, ContractObligation, ContractTemplate};
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Finance\CostCenter;
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Rules\ExistsInCurrentOrganization;
use App\Services\Contract\{ContractService, ContractTemplateService};
use App\Services\Contract\WorkQueue\CounsellingVisitObligationNoticeSource;
use App\Services\Document\{ContractTextAnalyzer, DocumentTextExtractor};
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\WorkQueue\WorkQueue;
use App\Support\{ErrorText, Sqid};
use App\Support\Tz;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;

/**
 * Allgemeine Vertragsverwaltung (Welle D, CLM): Vertragsbestand mit Status
 * und nächstem Kündigungstermin, Vertragsakte mit Obligationen-/Vertrags-
 * kalender und additive Verknüpfung eines Leasing-/Finanzierungsvertrags.
 */
class ContractController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(private readonly ContractService $service, private readonly FeatureFlagResolver $featureFlags) {}

    public function index(Request $request, CounsellingVisitObligationNoticeSource $legacyNotice): View {
        Gate::authorize('viewAny', Contract::class);
        $legacy = $legacyNotice->legacy($this->currentOrganizationId());

        $statusFilter = ContractStatus::tryFrom($request->string('status')->toString())?->value;
        $kindFilter = ContractKind::tryFrom($request->string('kind')->toString())?->value;
        // Kachelfilter (ux-pattern-katalog §4): laufend bzw. Ende in drei Monaten; die Kachelwerte bleiben stehen.
        $show = $request->string('show')->toString();
        if (! in_array($show, ['open', 'ending_soon', CounsellingVisitObligationNoticeSource::LIST_FILTER], true)) {
            $show = '';
        }

        $contracts = Contract::query()
            ->with(['customer', 'supplier', 'responsible'])
            ->when($statusFilter !== null, fn ($q) => $q->where('status', $statusFilter))
            ->when($kindFilter !== null, fn ($q) => $q->where('kind', $kindFilter))
            ->when(in_array($show, ['open', 'ending_soon'], true), fn ($q) => $q->open())
            // Auch beendete Verträge: ihre Altpflichten bleiben sonst für immer offen.
            ->when($show === CounsellingVisitObligationNoticeSource::LIST_FILTER, fn ($q) => $q->whereIn('id', (clone $legacy)->select('contract_id')))
            ->when($show === 'ending_soon', fn ($q) => $q->whereNotNull('ends_on')->where('ends_on', '<', \App\Support\Query\DateRange::dayAfter(Tz::today()->addMonths(3))))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('contracts.index', [
            'contracts' => $contracts,
            'show' => $show,
            'legacyObligationCount' => (clone $legacy)->count(),
            'nextTermination' => collect($contracts->items())
                ->mapWithKeys(fn (Contract $c): array => [
                    $c->id => $c->status->isOpen() ? $this->service->nextTerminationDate($c) : null,
                ]),
            'openCount' => Contract::query()->open()->count(),
            'endingSoonCount' => Contract::query()->open()
                ->whereNotNull('ends_on')
                ->whereDate('ends_on', '<=', Tz::today()->addMonths(3)->toDateString())
                ->count(),
        ]);
    }

    /** Vertragswerte je Kostenstelle (MVP-894). */
    public function costCenters(): View {
        Gate::authorize('viewAny', Contract::class);

        return view('contracts.cost-centers', ['rows' => $this->service->valueByCostCenter()]);
    }

    public function show(Contract $contract): View {
        Gate::authorize('view', $contract);

        $contract->load(['customer', 'supplier', 'document', 'responsible', 'obligations.responsible', 'attachments']);

        // Panel „Abos & Lizenzen" (Feature 152): nur mit Modul und Recht, sonst gar nicht gerendert.
        $resaleSubscriptions = null;
        if ($this->featureFlags->isEnabled('module.reselling') && Gate::allows(Permission::ResellingView->value)) {
            $resaleSubscriptions = $contract->resaleSubscriptions()->with(['customer:id,name', 'foreignCustomer:id,name'])->get();
        }

        // Unterzeichnung (Feature 157): nur bei Vertragsarten mit Signaturschicht.
        $signingRevisions = null;
        if ($contract->kind->requiresSigning()) {
            $signingRevisions = $contract->signingRevisions()
                ->with(['manifestItems.documentVersion', 'requests.links', 'requests.evidences.reviewer', 'requests.evidences.recorder', 'links.creator', 'predecessor', 'supersededBy', 'preparer'])
                ->get();
        }

        return view('contracts.show', [
            'contract' => $contract,
            'signingRevisions' => $signingRevisions,
            'nextTermination' => $contract->status->isOpen() ? $this->service->nextTerminationDate($contract) : null,
            'noticeDeadline' => $contract->status->isOpen() ? $this->service->noticeDeadline($contract) : null,
            'indexationPreview' => app(\App\Services\Contract\ContractIndexationService::class)->calculate($contract),
            'obligationKinds' => ContractObligationKind::cases(),
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
            'assetFinanceOptions' => AssetFinanceContract::query()->orderByDesc('id')->limit(200)->get(['id', 'number', 'partner_name']),
            'linkedAssetFinance' => AssetFinanceContract::query()->where('contract_id', $contract->id)->get(['id', 'number', 'partner_name']),
            'resaleSubscriptions' => $resaleSubscriptions,
        ]);
    }

    /**
     * Dialog „Neuer Vertrag" — aus der Kundenakte mit vorbelegtem Kunden und,
     * bei `agreement=1`, beschränkt auf die Vertragsarten mit Unterzeichnung
     * (Feature 157: AVV/NDA).
     */
    public function create(Request $request, ContractTextAnalyzer $analyzer, DocumentTextExtractor $extractor): View {
        Gate::authorize('create', Contract::class);

        $presetCustomer = null;
        if ($request->filled('customer')) {
            $presetCustomer = Customer::query()->whereKey(Sqid::decodeOrNumeric(Customer::class, $request->query('customer')))->first();
        }

        // Vorlage (MVP-893): belegt den Dialog vor, Pflichten folgen beim Speichern.
        $templates = app(ContractTemplateService::class);
        $templateId = Sqid::decode(ContractTemplate::class, $request->string('template')->toString());
        $template = $templateId !== null ? ContractTemplate::query()->where('is_active', true)->find($templateId) : null;

        $preset = $template instanceof ContractTemplate ? $templates->preset($template) : [];

        // Vorschläge aus einem DMS-Dokument (MVP-906): füllen nur, was die Vorlage frei lässt.
        $analysis = null;
        $documentId = Sqid::decode(Document::class, $request->string('document')->toString());
        $document = $documentId !== null ? Document::query()->visibleTo($this->authUser())->with('currentVersion')->find($documentId) : null;
        if ($document instanceof Document && $document->currentVersion !== null) {
            try {
                $analysis = $analyzer->analyze($extractor->extract($document->currentVersion));
                $preset += $analysis['fields'] + ['title' => $document->title];
            } catch (DocumentTextUnavailableException) {
                $analysis = ['fields' => [], 'hints' => []];
            }
            $preset['document_id'] = $document->sqid;
        }

        return view('contracts._form_dialog', array_merge($this->formOptions(), [
            'presetCustomer' => $presetCustomer,
            'agreementOnly' => $request->boolean('agreement'),
            'templates' => $templates->choices($request->boolean('agreement')),
            'preset' => $preset,
            'analysis' => $analysis,
            'analysisDocument' => $document,
        ]));
    }

    /** Laufenden Vertrag im Anlege-Dialog bearbeiten, vorbelegt mit seinem Stand (Vollscan 2026-10-21). */
    public function edit(Contract $contract): View {
        Gate::authorize('update', $contract);
        abort_if($contract->kind === ContractKind::Employment || ! $contract->status->isOpen(), 409);

        $contract->loadMissing(['customer', 'supplier', 'document', 'responsible', 'costCenter']);

        return view('contracts._form_dialog', array_merge($this->formOptions(), [
            'contract' => $contract,
            'presetCustomer' => $contract->customer,
            'preset' => [
                'title' => $contract->title,
                'kind' => $contract->kind->value,
                'partner_type' => $contract->partner_type->value,
                'partner_name' => $contract->partner_name,
                'supplier_id' => $contract->supplier?->sqid,
                'responsible_user_id' => $contract->responsible?->sqid,
                'term_kind' => $contract->term_kind->value,
                'notice_period_days' => $contract->notice_period_days,
                'starts_on' => $contract->starts_on->toDateString(),
                'ends_on' => $contract->ends_on?->toDateString(),
                'min_term_months' => $contract->min_term_months,
                'renew_period_months' => $contract->renew_period_months,
                'auto_renew' => $contract->auto_renew,
                'indexation_method' => $contract->indexation_method->value,
                'indexation_value' => $contract->indexation_value,
                'indexation_review_on' => $contract->indexation_review_on?->toDateString(),
                'indexation_note' => $contract->indexation_note,
                'value_amount' => $contract->value_amount,
                'currency' => $contract->currency->value,
                'value_period' => $contract->value_period,
                'cost_center_id' => $contract->costCenter?->sqid,
                'document_id' => $contract->document?->sqid,
                'notes' => $contract->notes,
            ],
        ]));
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', Contract::class);

        $actor = $request->user() ?? abort(401);
        $organization = $actor->organization ?? abort(403);

        $templateId = Sqid::decode(ContractTemplate::class, $request->string('template_id')->toString());
        $template = $templateId !== null ? ContractTemplate::query()->find($templateId) : null;
        $contract = DB::transaction(function () use ($organization, $actor, $request, $template): Contract {
            $contract = $this->service->create($organization, $actor, $this->validated($request));
            if ($template instanceof ContractTemplate) {
                app(ContractTemplateService::class)->applyObligations($template, $contract);
            }

            return $contract;
        });

        return redirect()->route('contracts.show', $contract)
            ->with('status', __('Vertrag :number angelegt.', ['number' => $contract->number]));
    }

    public function update(Request $request, Contract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        if (! $contract->status->isOpen()) {
            return back()->withErrors(['status' => __('Beendete oder stornierte Verträge sind unveränderlich.')]);
        }

        $contract->fill($this->validated($request))->save();

        return back()->with('status', __('Vertrag aktualisiert.'));
    }

    public function activate(Request $request, Contract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        return $this->transition(fn () => $this->service->activate($contract, $request->user() ?? abort(401)), __('Vertrag aktiviert.'));
    }

    public function terminate(Request $request, Contract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);

        return $this->transition(fn () => $this->service->terminate($contract, $request->user() ?? abort(401), $data['reason']), __('Vertrag gekündigt.'));
    }

    public function end(Request $request, Contract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        return $this->transition(fn () => $this->service->end($contract, $request->user() ?? abort(401)), __('Vertrag beendet.'));
    }

    /** Obligation/Termin ergänzen (Vertragskalender). */
    public function storeObligation(Request $request, Contract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        $data = $request->validate([
            'kind' => ['required', Rule::enum(ContractObligationKind::class)],
            'title' => ['required', 'string', 'max:255'],
            'due_on' => ['required', 'date'],
            'warn_days_before' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'recurring' => ['sometimes', 'boolean'],
            'recurrence_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'responsible_user_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('users')],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($request->filled('responsible_user_id')) {
            $data['responsible_user_id'] = Sqid::decodeOrNumeric(User::class, $request->input('responsible_user_id'));
        }
        $data['recurring'] = $request->boolean('recurring');
        $data['warn_days_before'] ??= 30;

        $this->service->addObligation($contract, $data);

        return back()->with('status', __('Obligation ergänzt.'));
    }

    public function completeObligation(Request $request, ContractObligation $obligation): RedirectResponse {
        Gate::authorize('update', $obligation->contract()->firstOrFail());

        $this->service->completeObligation($obligation, $request->user() ?? abort(401));

        return back()->with('status', __('Obligation als erledigt markiert.'));
    }

    public function editObligation(ContractObligation $obligation): View {
        $contract = $obligation->contract()->firstOrFail();
        Gate::authorize('update', $contract);
        abort_if($obligation->status->isSettled() || $obligation->isSourceManaged(), 404);

        return view('contracts._obligation_dialog', [
            'contract' => $contract,
            'obligation' => $obligation,
            'usage' => $this->service->obligationUsage($obligation),
            'reminded' => $obligation->remindedInCurrentRound(),
            'deletable' => $this->service->obligationDeletable($obligation),
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Ändert nur gesendete Felder; die Art bleibt, sie trägt die Reihe der Merker. */
    public function updateObligation(Request $request, ContractObligation $obligation): RedirectResponse {
        Gate::authorize('update', $obligation->contract()->firstOrFail());

        if ($request->has('responsible_user_id')) {
            $request->merge(['responsible_user_id' => $request->filled('responsible_user_id') ? Sqid::decodeOrNumeric(User::class, $request->input('responsible_user_id')) : null]);
        }
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'due_on' => ['sometimes', 'required', 'date'],
            'warn_days_before' => ['sometimes', 'required', 'integer', 'min:0', 'max:3650'],
            'recurring' => ['sometimes', 'boolean'],
            'recurrence_months' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:120'],
            'responsible_user_id' => ['sometimes', 'nullable', 'integer', new ExistsInCurrentOrganization('users')],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        if ($request->has('recurring')) {
            $data['recurring'] = $request->boolean('recurring');
        }

        $this->service->updateObligation($obligation, $data);

        return back()->with('status', __('contract.obligation.updated'));
    }

    public function destroyObligation(ContractObligation $obligation): RedirectResponse {
        Gate::authorize('update', $obligation->contract()->firstOrFail());

        $this->service->deleteObligation($obligation);

        return back()->with('status', __('contract.obligation.deleted'));
    }

    /** Pflicht ohne Folgepflicht schließen — beendet eine wiederkehrende Serie. */
    public function closeObligation(Request $request, ContractObligation $obligation): RedirectResponse {
        Gate::authorize('update', $obligation->contract()->firstOrFail());
        $actor = $request->user() ?? abort(401);

        return $this->transition(fn () => $this->service->closeObligation($obligation, $actor), __('contract.obligation.closed'));
    }

    /**
     * Alle offenen Altpflichten „Beratungsbesuch alle drei Monate“ der
     * Organisation schließen — dieselbe Menge, die der Hinweis im Arbeitsvorrat
     * zählt. Verträge ohne Bearbeitungsrecht bleiben stehen und werden genannt.
     */
    public function closeLegacyObligations(Request $request, CounsellingVisitObligationNoticeSource $legacyNotice, WorkQueue $workQueue): RedirectResponse {
        Gate::authorize('create', Contract::class);
        $actor = $request->user() ?? abort(401);

        [$closed, $skipped] = DB::transaction(function () use ($legacyNotice, $actor): array {
            $closed = $skipped = 0;
            foreach ($legacyNotice->legacy($this->currentOrganizationId())->with('contract')->orderBy('id')->get() as $obligation) {
                if ($obligation->contract === null || Gate::forUser($actor)->denies('update', $obligation->contract)) {
                    $skipped++;

                    continue;
                }
                $this->service->closeObligation($obligation, $actor);
                $closed++;
            }

            return [$closed, $skipped];
        });
        // Der Hinweis soll sofort verschwinden, nicht erst mit dem Ablauf des Vorrats-Caches.
        $workQueue->forget($actor, $this->currentOrganization());

        return redirect()->route('contracts.index', $skipped > 0 ? ['show' => CounsellingVisitObligationNoticeSource::LIST_FILTER] : [])
            ->with('status', $skipped > 0
                ? __('contract.obligation.legacy_closed_skipped', ['count' => $closed, 'skipped' => $skipped])
                : __('contract.obligation.legacy_closed', ['count' => $closed]));
    }

    /** Additive Verknüpfung eines Leasing-/Finanzierungsvertrags (org-konsistent). */
    public function linkAssetFinance(Request $request, Contract $contract): RedirectResponse {
        Gate::authorize('update', $contract);

        $request->merge(['asset_finance_id' => Sqid::decodeOrNumeric(AssetFinanceContract::class, $request->input('asset_finance_id'))]);
        $data = $request->validate([
            'asset_finance_id' => ['required', 'integer', new ExistsInCurrentOrganization('asset_finance_contracts')],
        ]);

        $assetFinance = AssetFinanceContract::query()->whereKey($data['asset_finance_id'])->firstOrFail();

        try {
            $this->service->linkAssetFinanceContract($assetFinance, $contract);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['asset_finance_id' => ErrorText::for($e)]);
        }

        return back()->with('status', __('Leasingvertrag verknüpft.'));
    }

    /** @param callable():mixed $action */
    private function transition(callable $action, string $success): RedirectResponse {
        try {
            $action();
        } catch (\RuntimeException $e) {
            return back()->withErrors(['status' => ErrorText::for($e)]);
        }

        return back()->with('status', $success);
    }

    /** @return array<string, mixed> */
    private function formOptions(): array {
        return [
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'documents' => Document::query()->visibleTo($this->authUser())->orderByDesc('id')->limit(200)->get(['id', 'title']),
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('code')->get(['id', 'code', 'label']),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array {
        $fieldModels = [
            'customer_id' => Customer::class,
            'supplier_id' => Supplier::class,
            'document_id' => Document::class,
            'responsible_user_id' => User::class,
            'cost_center_id' => CostCenter::class,
        ];
        foreach ($fieldModels as $field => $model) {
            if ($request->filled($field)) {
                $request->merge([$field => Sqid::decodeOrNumeric($model, $request->input($field))]);
            }
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            // Arbeitsverträge entstehen nur über die Personalakte (MVP-939).
            'kind' => ['required', Rule::enum(ContractKind::class)->except([ContractKind::Employment])],
            'partner_type' => ['required', Rule::enum(ContractPartnerType::class)],
            'customer_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('customers')],
            'supplier_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('suppliers')],
            'partner_name' => ['nullable', 'string', 'max:255'],
            'term_kind' => ['required', Rule::enum(ContractTermKind::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:starts_on'],
            'min_term_months' => ['nullable', 'integer', 'min:0', 'max:1200'],
            'auto_renew' => ['sometimes', 'boolean'],
            'renew_period_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'indexation_method' => ['required', Rule::enum(IndexationMethod::class)],
            'indexation_value' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'indexation_review_on' => ['nullable', 'date'],
            'indexation_note' => ['nullable', 'string', 'max:255'],
            'value_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', Rule::enum(\CommonToolkit\Enums\CurrencyCode::class)],
            'value_period' => ['required', Rule::in(['once', 'monthly', 'quarterly', 'yearly'])],
            'cost_center_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('cost_centers')],
            'document_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('documents')],
            'responsible_user_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('users')],
            'notes' => ['nullable', 'string', 'max:8000'],
        ]);
        $validated['auto_renew'] = $request->boolean('auto_renew');

        // Kundenvereinbarungen (Feature 157): zwingend ein Kunde der Organisation
        // als Partner — Kunden werden nie als Auftragsverarbeiter angelegt.
        if (ContractKind::from((string) $validated['kind'])->requiresSigning()) {
            if (empty($validated['customer_id'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['customer_id' => (string) __('contract-signing.error.customer_required')]);
            }
            $validated['partner_type'] = ContractPartnerType::Customer->value;
        }

        return $validated;
    }
}
