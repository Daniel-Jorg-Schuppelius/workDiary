<?php
/*
 * Created on   : Sat Aug 01 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PrintOrderController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Print;

use App\Enums\Attachments\UploadPurpose;
use App\Enums\Print\{PrintOrderStatus, PrintOutputKind};
use App\Enums\Print\PrintQcStatus;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\Article\Article;
use App\Models\Asset\Asset;
use App\Models\Customer\Customer;
use App\Models\Platform\Organization;
use App\Models\Print\PrintOrder;
use App\Models\Shipping\Shipment;
use App\Services\Attachments\FileAttacher;
use App\Services\Document\DocumentService;
use App\Services\Print\Contracts\ProductionOrderFactory;
use App\Services\Print\PrintOrderService;
use App\Support\{Sqid, Tz};
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Druckaufträge (MVP-459): Fachakte am Fertigungsauftrag mit Dateicheck,
 * Druckfreigabe (Hash-Bindung), Produktions-, QK- und Ausgabe-Gates.
 * Sichtbar nur mit installiertem Branchenprofil `druck-kopiershop` (404);
 * Rechte laufen über die Fertigungs-Policy (1:1-Spezialisierung).
 */
class PrintOrderController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    public function __construct(
        private readonly PrintOrderService $orders,
        private readonly ProductionOrderFactory $manufacturing,
        private readonly DocumentService $documents,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', PrintOrder::class);
        $this->printOrganization();
        [$from, $to] = $this->globalDateRangeBounds();

        $statusFilter = PrintOrderStatus::tryFrom($request->string('status')->toString())?->value;
        // Kachel „offen“ (ux-pattern-katalog §4): alle Status außer ausgegeben und storniert.
        $showOpen = $request->string('show')->toString() === 'open';
        $orders = PrintOrder::query()
            ->with(['manufacturingOrder.article', 'documentVersion'])
            // Offene Aufträge immer zeigen; geschlossene nur im globalen Zeitraum.
            ->where(function ($query) use ($from, $to): void {
                $query->open()->orWhereBetween('created_at', Tz::dayBounds($from, $to));
            })
            ->when($statusFilter !== null, fn($q) => $q->where('status', $statusFilter))
            ->when($showOpen, fn($q) => $q->open())
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('print.orders.index', [
            'orders' => $orders,
            'showOpen' => $showOpen,
            'openCount' => PrintOrder::query()->open()->count(),
        ]);
    }

    public function show(PrintOrder $order): View {
        Gate::authorize('view', $order);
        $this->assertInOrganization($order->organization_id);

        $order->load(['manufacturingOrder.article', 'document', 'documentVersion', 'asset', 'shipment', 'approver', 'qcChecker']);

        $claimsEnabled = app(\App\Services\Licensing\FeatureFlagResolver::class)->isEnabled('module.claims');
        // Herkunft aus dem Kundeneingang (MVP-1076): Dateien, Angebot, Kundenfreigabe.
        $intake = \App\Models\Customer\CustomerIntake::query()
            ->where('target_type', $order->getMorphClass())
            ->where('target_id', $order->id)
            ->with('quote:id,number,version')
            ->first();

        return view('print.orders.show', [
            'order' => $order,
            'machines' => Asset::query()->inOperation()->orderBy('name')->get(['id', 'name']),
            'shipments' => Shipment::query()->orderByDesc('id')->limit(50)->get(),
            'claimLinks' => $claimsEnabled
                ? \App\Models\Claims\ClaimCaseLink::query()
                    ->where('linkable_type', $order->getMorphClass())
                    ->where('linkable_id', $order->id)
                    ->with('claimCase')
                    ->latest('id')
                    ->get()
                : collect(),
            'canOpenClaim' => $claimsEnabled && Gate::allows('create', \App\Models\Claims\ClaimCase::class),
            'intake' => $intake,
            'intakeFiles' => $intake?->attachments()->orderBy('created_at')->get() ?? collect(),
        ]);
    }

    /** Dialogfragment „Neuer Druckauftrag" (data-entry-modal-trigger). */
    public function create(): View {
        Gate::authorize('create', PrintOrder::class);
        $this->printOrganization();

        return view('print.orders._form_dialog', [
            'articles' => Article::query()->where('manufacturable', true)->orderBy('name')->get(['id', 'name']),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Legt Fertigungsauftrag (Entwurf) + Druck-Fachakte in einem Zug an. */
    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', PrintOrder::class);
        $organization = $this->printOrganization();

        $request->merge([
            'article_id' => Sqid::decodeOrNumeric(Article::class, $request->input('article_id')),
            'customer_id' => Sqid::decodeOrNumeric(Customer::class, $request->input('customer_id')),
        ]);
        $validated = $request->validate([
            'article_id' => ['required', 'integer', new \App\Rules\ExistsInCurrentOrganization('articles')],
            'customer_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('customers')],
            'target_qty' => ['required', 'numeric', 'min:0.0001'],
            'unit' => ['required', 'string', 'max:16'],
            'due_at' => ['nullable', 'date'],
            'output_kind' => ['required', 'string', 'in:' . implode(',', PrintOutputKind::values())],
            'files_retain_until' => ['nullable', 'date', 'after:' . Tz::today()->toDateString()],
        ]);

        $article = Article::query()->findOrFail((int) $validated['article_id']);
        $manufacturingOrder = $this->manufacturing->createDraft($organization, $article, null, (string) $validated['target_qty'], (string) $validated['unit'], [
            'customer_id' => $validated['customer_id'] ?? null,
            'due_at' => $validated['due_at'] ?? null,
        ]);
        $order = $this->orders->open($manufacturingOrder, $request->user() ?? abort(401), [
            'output_kind' => $validated['output_kind'],
            'files_retain_until' => $validated['files_retain_until'] ?? null,
        ]);

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.created'));
    }

    /** Produktionsdatei hochladen und mit SHA-256 an den Auftrag binden. */
    public function uploadFile(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        // Druckvorstufe braucht EPS, AI, TIFF — eigene Positivliste und Grenze
        // des Zwecks, nicht die allgemeine Anhangliste (Sicherheitsaudit 2026-09-13).
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:' . FileAttacher::effectiveMaxKb(UploadPurpose::PrintData)],
        ]);
        if (! FileAttacher::accepts($validated['file'], UploadPurpose::PrintData)) {
            throw ValidationException::withMessages(['file' => (string) __('uploads.error.type', ['name' => '„' . File::sanitizeDisplayName($validated['file']->getClientOriginalName()) . '“'])]);
        }
        $actor = $request->user() ?? abort(401);

        $document = $order->document;
        if ($document === null) {
            $document = $this->documents->create(null, $actor, [
                'title' => (string) __('print.document_title', ['number' => (string) $order->manufacturingOrder?->number]),
                'document_type' => 'other',
            ], $validated['file']);
            $version = $document->versions()->orderByDesc('version_no')->firstOrFail();
        } else {
            $version = $this->documents->addVersion($document, $actor, $validated['file']);
        }

        $this->orders->bindFile($order, $document, $version, $actor);

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.file_bound'));
    }

    public function runPreflight(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        $this->orders->runPreflight($order, $request->user() ?? abort(401));

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.preflight_recorded'));
    }

    /** Manuellen Befund (Sichtprüfung/externes Werkzeug) dokumentieren. */
    public function recordManualPreflight(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        $validated = $request->validate([
            'errors' => ['nullable', 'string', 'max:4000'],
            'warnings' => ['nullable', 'string', 'max:4000'],
        ]);
        $this->orders->recordManualPreflight(
            $order,
            $this->splitLines($validated['errors'] ?? null),
            $this->splitLines($validated['warnings'] ?? null),
            $request->user() ?? abort(401),
        );

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.preflight_recorded'));
    }

    public function overridePreflight(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->orders->overridePreflight($order, (string) $validated['reason'], $request->user() ?? abort(401));

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.preflight_overridden'));
    }

    /** Druckfreigabe: friert Parameter + Datei-Hash als Snapshot ein. */
    public function approve(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        $validated = $request->validate([
            'final_format' => ['required', 'string', 'max:80'],
            'pages' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'orientation' => ['nullable', 'string', 'max:24'],
            'bleed_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'safety_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'color_mode' => ['required', 'string', 'max:40'],
            'color_profile' => ['nullable', 'string', 'max:80'],
            'spot_colors' => ['nullable', 'string', 'max:200'],
            'material' => ['required', 'string', 'max:120'],
            'grammage' => ['nullable', 'string', 'max:40'],
            'quantity' => ['required', 'numeric', 'min:1'],
            'due_date' => ['required', 'date'],
            'finishing' => ['nullable', 'string', 'max:500'],
        ]);
        $validated['finishing'] = $this->splitLines($validated['finishing'] ?? null);
        $this->orders->approve($order, $validated, $request->user() ?? abort(401));

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.approved'));
    }

    public function startProduction(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        $request->merge(['asset_id' => Sqid::decodeOrNumeric(Asset::class, $request->input('asset_id'))]);
        $validated = $request->validate([
            'asset_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('assets')],
        ]);
        $machine = isset($validated['asset_id'])
            ? Asset::query()->findOrFail((int) $validated['asset_id'])
            : null;

        try {
            $this->orders->startProduction($order, $machine, $request->user() ?? abort(401));
        } catch (\App\Exceptions\AssetNotUsableException $e) {
            // D12-Guard: strukturiert zurückmelden statt 500 (Maschinen-Gate).
            return redirect()->route('print-orders.show', $order)->withErrors(['asset_id' => $e->getMessage()]);
        }

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.production_started'));
    }

    public function qualityCheck(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        $validated = $request->validate([
            'result' => ['required', 'string', Rule::enum(PrintQcStatus::class)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->orders->qualityCheck($order, PrintQcStatus::from((string) $validated['result']), $validated['note'] ?? null, $request->user() ?? abort(401));

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.quality_checked'));
    }

    public function resumeProduction(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        $this->orders->resumeProduction($order, $request->user() ?? abort(401));

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.production_started'));
    }

    /** Ausgabe: Abholung (Nachweis), Versand (Sendung) oder Tresen. */
    public function issue(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        $request->merge(['shipment_id' => Sqid::decodeOrNumeric(Shipment::class, $request->input('shipment_id'))]);
        $validated = $request->validate([
            'handover_name' => ['nullable', 'string', 'max:200'],
            'handover_note' => ['nullable', 'string', 'max:1000'],
            'shipment_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('shipments')],
        ]);
        $shipment = isset($validated['shipment_id'])
            ? Shipment::query()->findOrFail((int) $validated['shipment_id'])
            : null;
        $this->orders->issue($order, [
            'handover_name' => $validated['handover_name'] ?? null,
            'handover_note' => $validated['handover_note'] ?? null,
            'shipment' => $shipment,
        ], $request->user() ?? abort(401));

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.issued'));
    }

    public function cancel(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $this->assertInOrganization($order->organization_id);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->orders->cancel($order, (string) $validated['reason'], $request->user() ?? abort(401));

        return redirect()->route('print-orders.show', $order)->with('status', (string) __('print.flash.cancelled'));
    }

    /**
     * Reklamation zum Druckauftrag (Issue #75): der Fall wird per
     * ClaimCaseLink an die Fachakte gebunden — darüber sind freigegebene
     * Datei, Produktions-Snapshot und QK-Ergebnis referenzierbar.
     */
    public function openClaim(Request $request, PrintOrder $order): RedirectResponse {
        Gate::authorize('view', $order);
        $this->assertInOrganization($order->organization_id);
        abort_unless(app(\App\Services\Licensing\FeatureFlagResolver::class)->isEnabled('module.claims'), 404);
        Gate::authorize('create', \App\Models\Claims\ClaimCase::class);

        $validated = $request->validate([
            'description' => ['nullable', 'string', 'max:4000'],
            'affected_quantity' => ['nullable', 'numeric', 'min:0.0001'],
        ]);

        $actor = $request->user() ?? abort(401);
        $manufacturing = $order->manufacturingOrder;
        $quantity = $validated['affected_quantity'] ?? null;

        $claim = app(\App\Services\Claims\Contracts\ClaimIntake::class)->open($this->printOrganization(), $actor, [
            'title' => (string) __('print.claim.title', ['number' => $manufacturing->number ?? $order->sqid]),
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'customer_id' => $manufacturing?->customer_id,
        ]);
        \App\Models\Claims\ClaimCaseLink::query()->create([
            'organization_id' => $order->organization_id,
            'claim_case_id' => $claim->id,
            'linkable_type' => $order->getMorphClass(),
            'linkable_id' => $order->id,
            'role' => 'affected',
            'note' => $quantity !== null
                ? (string) __('print.claim.affected_quantity_note', ['quantity' => $quantity])
                : null,
            'created_by' => $actor->id,
        ]);
        $order->audit('print.claim_opened', ['claim' => $claim->number, 'affected_quantity' => $quantity]);

        return redirect()->route('claims.show', $claim)->with('status', (string) __('print.flash.claim_opened', ['number' => $claim->number]));
    }

    /** @return list<string> */
    private function splitLines(?string $raw): array {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $raw) ?: []), static fn(string $line): bool => $line !== ''));
    }

    private function assertInOrganization(int $organizationId): void {
        $organization = $this->printOrganization();
        abort_unless($organizationId === $organization->id, 404);
    }

    /** Branchenprofil-Gate: 404 ohne installiertes Profil (Muster Recipes). */
    private function printOrganization(): Organization {
        $organization = $this->currentOrganization();
        abort_unless($organization->hasBranchProfile(PrintOrderService::PROFILE_CODE), 404);

        return $organization;
    }
}
