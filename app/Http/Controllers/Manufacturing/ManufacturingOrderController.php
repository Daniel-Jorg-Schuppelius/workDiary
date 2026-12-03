<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ManufacturingOrderController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Manufacturing;

use App\Enums\Billing\DeliveryNoteStatus;
use App\Enums\Manufacturing\ManufacturingOrderStatus;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange, SelectsSerials};
use App\Http\Controllers\Controller;
use App\Http\Requests\Manufacturing\SaveManufacturingOrderRequest;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockSerial, Warehouse};
use App\Models\Manufacturing\{ManufacturingOrder, ManufacturingOrderMaterial, WorkCenter};
use App\Models\Platform\User;
use App\Models\Shipping\CarrierConnection;
use App\Models\Supplier\Supplier;
use App\Services\Billing\DeliveryNoteService;
use App\Services\Manufacturing\{CapacityService, DeliveryService, ManufacturingInventoryService, ManufacturingOrderService, ManufacturingQualityService, ManufacturingRecordPdfRenderer, ManufacturingReportService, SubcontractService};
use App\Support\{DecimalQty, ErrorText, SqidEncoder};
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\View\View;
use RuntimeException;

/**
 * Fertigungs-/Montageauftrags-UI (Feature 047). Anlegen, freigeben, starten,
 * Material reservieren, Teilrückmeldungen erfassen und Fertigerzeugnisse
 * ausliefern. Modul-Gating über `manufacturing-orders.*` → module.lager.
 */
class ManufacturingOrderController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;
    use SelectsSerials;

    public function __construct(
        private readonly ManufacturingOrderService $orders,
        private readonly ManufacturingInventoryService $inventory,
        private readonly ManufacturingReportService $reports,
        private readonly DeliveryService $deliveries,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', ManufacturingOrder::class);

        $status = $request->string('status')->toString() ?: 'all';
        $range = $this->globalDateRange();
        $orders = ManufacturingOrder::query()
            ->with(['article', 'variant'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->whereBetween('created_at', [$range['from']->startOfDay(), $range['to']->endOfDay()])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('manufacturing.index', [
            'orders' => $orders,
            'status' => $status,
            'statuses' => ManufacturingOrderStatus::cases(),
        ]);
    }

    public function create(): View {
        Gate::authorize('create', ManufacturingOrder::class);

        return view('manufacturing._form_dialog', [
            'isDialog' => true,
            'articles' => Article::query()->where('manufacturable', true)->orderBy('name')->limit(500)->get(),
            'variants' => ArticleVariant::query()->with('article')->orderBy('id')->limit(500)->get(),
            'warehouses' => Warehouse::query()->orderBy('name')->get(),
        ]);
    }

    public function store(SaveManufacturingOrderRequest $request): RedirectResponse {
        Gate::authorize('create', ManufacturingOrder::class);
        $data = $request->validated();

        $article = Article::query()->findOrFail((int) $data['article']);
        $variant = isset($data['variant']) ? ArticleVariant::query()->find((int) $data['variant']) : null;

        $order = $this->orders->createDraft($this->currentOrganization(), $article, $variant, (string) $data['target_qty'], (string) $data['unit'], [
            'warehouse_id' => $data['warehouse'] ?? null,
            'customer_id' => $data['customer'] ?? null,
            'priority' => $data['priority'] ?? 100,
            'due_at' => $data['due_at'] ?? null,
            'created_by' => Auth::id(),
        ]);

        return redirect()->route('manufacturing-orders.show', $order)->with('success', __('manufacturing.order.flash.created'));
    }

    public function show(ManufacturingOrder $order, ManufacturingQualityService $quality): View {
        Gate::authorize('view', $order);
        $order->load(['article', 'variant', 'warehouse', 'materials.article:id,serial_required', 'reports', 'deliveries.customer', 'deliveries.shipment', 'deliveries.parcels.serials', 'deliveries.invoiceItems.invoice', 'deliveries.deliveryNoteItem.deliveryNote', 'procedureRun']);

        return view('manufacturing.show', [
            'order' => $order,
            'suppliers' => Supplier::query()->orderBy('name')->limit(500)->get(),
            'workCenters' => WorkCenter::query()->where('active', true)->orderBy('name')->get(),
            'canManage' => Auth::user()?->can(\App\Enums\User\Permission::InventoryPost->value) ?? false,
            // Aktive Versandanbindungen für die „Versandauftrag erzeugen"-Aktion (Rang 20).
            'carriers' => CarrierConnection::query()->where('active', true)->orderBy('name')->get(),
            'quality' => $order->reports->isNotEmpty() ? $quality->metricsFor($order) : null,
            // Vollaudit 2026-07 (M20): Ersatzmaterialprozess (MVP-068).
            'substitutes' => \App\Models\Material\MaterialSubstitute::query()
                ->where('manufacturing_order_id', $order->id)
                ->with(['substituteArticle:id,name', 'plannedArticle:id,name'])
                ->orderByDesc('id')
                ->get(),
            // Verbaute Seriennummern je Artikel (MVP-1904).
            'installedSerials' => StockSerial::query()->where('installed_manufacturing_order_id', $order->id)->orderBy('serial_no')->get(['id', 'article_id', 'serial_no'])->groupBy('article_id'),
            'substituteArticles' => \App\Models\Article\Article::query()->orderBy('name')->limit(500)->get(['id', 'name']),
        ]);
    }

    /** Liefert den Fertigungsnachweis als PDF (Feature 047, MVP-065). */
    public function recordPdf(ManufacturingOrder $order, ManufacturingRecordPdfRenderer $renderer): \Illuminate\Http\Response {
        Gate::authorize('view', $order);

        return response($renderer->render($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $renderer->number($order) . '.pdf"',
        ]);
    }

    /**
     * Bucht den Ist-Verbrauch einer Materialposition über den Lagerkern
     * (Feature 047, MVP-065): Reservierung erfüllen bzw. direkte Entnahme,
     * Ist-Kosten aus dem Bewertungsverfahren.
     */
    public function consumeMaterial(Request $request, ManufacturingOrder $order, ManufacturingOrderMaterial $material): RedirectResponse {
        Gate::authorize('update', $order);
        abort_unless($material->manufacturing_order_id === $order->id, 404);

        if (! in_array($order->status->value, ['released', 'in_progress'], true)) {
            return back()->with('error', __('manufacturing.order.flash.consume_not_allowed'));
        }

        $data = $request->validate(['quantity' => ['required', 'numeric', 'gt:0']]);
        $qty = DecimalQty::positive((string) $data['quantity']);
        $serials = $this->selectedSerials($request, $this->inventory->materialVariant($material));

        try {
            $this->inventory->consume($material, $qty, serialIds: $serials);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['quantity' => ErrorText::for($e)]);
        }

        // Nicht gesperrt (MVP-1904): ohne erfasste Nummern stünde die Fertigung still — aber gesagt.
        if ($material->article?->serial_required && NumberHelper::comparePrecise((string) count($serials), $qty, ManufacturingInventoryService::SCALE) < 0) {
            return redirect()->route('manufacturing-orders.show', $order)
                ->with('warning', __('manufacturing.order.flash.consumed_without_serials', ['chosen' => count($serials), 'qty' => NumberHelper::toGermanFormat($qty, ManufacturingInventoryService::SCALE, trimTrailingZeros: true)]));
        }

        return redirect()->route('manufacturing-orders.show', $order)->with('success', __('manufacturing.order.flash.consumed'));
    }

    /** Dialog „Verbrauch buchen“ mit den verbauten Seriennummern (MVP-1904). */
    public function consumeForm(ManufacturingOrder $order, ManufacturingOrderMaterial $material): View {
        Gate::authorize('update', $order);
        abort_unless($material->manufacturing_order_id === $order->id, 404);
        $variant = $this->inventory->materialVariant($material);

        return view('manufacturing._consume_dialog', [
            'order' => $order,
            'material' => $material,
            'options' => $variant !== null && $order->warehouse !== null ? $this->serialOptions($variant, $order->warehouse, $order) : null,
        ]);
    }

    /**
     * Ersatzmaterial beantragen (Feature 048 MVP-068; Vollaudit 2026-07, M20):
     * der ShortageService hatte zuvor keinen UI-Aufrufer.
     */
    public function requestSubstitute(Request $request, ManufacturingOrder $order): RedirectResponse {
        Gate::authorize('update', $order);

        $data = $request->validate([
            'material' => ['required', 'string'],
            'substitute_article' => ['required', 'string'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        // Sqid aus dem Dialog (W3.3); die Bindung an den Auftrag bleibt.
        $material = ManufacturingOrderMaterial::query()
            ->where('manufacturing_order_id', $order->id)
            ->find(\App\Support\Sqid::decodeOrNumeric(ManufacturingOrderMaterial::class, (string) $data['material']));
        if ($material === null) {
            return back()->with('error', __('Unbekannte Materialposition.'));
        }

        $articleId = \App\Support\Sqid::decodeOrNumeric(\App\Models\Article\Article::class, (string) $data['substitute_article']);
        $article = $articleId !== null
            ? \App\Models\Article\Article::query()->where('organization_id', $order->organization_id)->find($articleId)
            : null;
        if ($article === null) {
            return back()->with('error', __('Unbekannter Ersatzartikel.'));
        }

        app(\App\Services\Manufacturing\ShortageService::class)->requestSubstitute(
            $material,
            $article,
            null,
            (string) $data['quantity'],
            (string) $data['reason'],
            Auth::id() !== null ? (int) Auth::id() : null,
        );

        return back()->with('success', __('Ersatzmaterial beantragt — Entscheidung ausstehend.'));
    }

    /** Ersatzmaterial-Antrag entscheiden — eigenes Recht (Vollaudit 2026-07, M22). */
    public function decideSubstitute(Request $request, ManufacturingOrder $order, \App\Models\Material\MaterialSubstitute $substitute): RedirectResponse {
        Gate::authorize(\App\Enums\User\Permission::InventorySubstituteApprove->value);
        abort_unless($substitute->manufacturing_order_id === $order->id, 404);

        $data = $request->validate(['decision' => ['required', 'in:approve,reject']]);

        $shortages = app(\App\Services\Manufacturing\ShortageService::class);
        $actor = Auth::id() !== null ? (int) Auth::id() : null;

        try {
            $data['decision'] === 'approve'
                ? $shortages->approveSubstitute($substitute, $actor)
                : $shortages->rejectSubstitute($substitute, $actor);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('Ersatzmaterial-Antrag entschieden.'));
    }

    /** Weist den Auftrag einem Arbeitsplatz mit geplanter Belegungsdauer zu (E7). */
    public function assignWorkCenter(Request $request, ManufacturingOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $data = $request->validate([
            'work_center' => ['required', 'string'],
            'minutes' => ['required', 'integer', 'min:0', 'max:999999999'],
            'day' => ['nullable', 'date'],
        ]);

        $wcId = app(SqidEncoder::class)->decode(WorkCenter::class, (string) $data['work_center']);
        $workCenter = $wcId !== null ? WorkCenter::query()->find($wcId) : null;
        if (! $workCenter instanceof WorkCenter) {
            return back()->with('error', __('manufacturing.capacity.flash.assign_failed'));
        }

        app(CapacityService::class)->assign(
            $order,
            $workCenter,
            (int) $data['minutes'],
            isset($data['day']) ? Carbon::parse((string) $data['day']) : null,
        );

        return back()->with('success', __('manufacturing.capacity.flash.assigned'));
    }

    /** Vergibt den Auftrag als Fremdfertigung an einen Lieferanten (Feature 047/048, E7). */
    public function subcontract(Request $request, ManufacturingOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $supplierId = app(SqidEncoder::class)->decode(Supplier::class, $request->string('supplier')->toString());
        $supplier = $supplierId !== null ? Supplier::query()->find($supplierId) : null;
        if (! $supplier instanceof Supplier) {
            return back()->with('error', __('manufacturing.order.flash.subcontract_failed'));
        }

        try {
            $po = app(SubcontractService::class)->commission($order, $supplier, Auth::id() !== null ? (int) Auth::id() : null);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return redirect()->route('purchase-orders.show', $po)->with('success', __('manufacturing.order.flash.subcontracted'));
    }

    public function release(ManufacturingOrder $order): RedirectResponse {
        return $this->guarded($order, fn () => $this->orders->release($order), 'manufacturing.order.flash.released');
    }

    public function start(ManufacturingOrder $order): RedirectResponse {
        return $this->guarded($order, fn () => $this->orders->startExecution($order, Auth::id() !== null ? (int) Auth::id() : null), 'manufacturing.order.flash.started');
    }

    public function reserve(ManufacturingOrder $order): RedirectResponse {
        return $this->guarded($order, fn () => $this->inventory->reserveMaterials($order), 'manufacturing.order.flash.reserved');
    }

    public function report(Request $request, ManufacturingOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $data = $request->validate([
            'produced_qty' => ['required', 'numeric', 'min:0'],
            'good_qty' => ['required', 'numeric', 'min:0'],
            'scrap_qty' => ['nullable', 'numeric', 'min:0'],
            'rework_qty' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $this->reports->report(
                $order,
                (string) $data['produced_qty'],
                (string) $data['good_qty'],
                (string) ($data['scrap_qty'] ?? '0'),
                (string) ($data['rework_qty'] ?? '0'),
                Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('manufacturing.order.flash.reported'));
    }

    private function deliveryVariant(ManufacturingOrder $order): ?ArticleVariant {
        return $order->variant ?? ArticleVariant::query()->where('article_id', $order->article_id)->orderByDesc('is_default')->first();
    }

    /** Dialog „Ausliefern“ mit der Auswahl der Seriennummern (MVP-1901). */
    public function deliverForm(ManufacturingOrder $order): View {
        Gate::authorize('update', $order);
        $variant = $this->deliveryVariant($order);

        return view('manufacturing._deliver_dialog', [
            'order' => $order,
            'options' => $variant !== null && $order->warehouse !== null ? $this->serialOptions($variant, $order->warehouse, $order) : null,
        ]);
    }

    public function deliver(Request $request, ManufacturingOrder $order): RedirectResponse {
        Gate::authorize('update', $order);
        $data = $request->validate(['quantity' => ['required', 'numeric', 'gt:0']]);

        $variant = $this->deliveryVariant($order);
        $warehouse = $order->warehouse;
        if ($variant === null || $warehouse === null) {
            return back()->with('error', __('manufacturing.order.flash.deliver_needs_variant_warehouse'));
        }
        $serials = $this->selectedSerials($request, $variant);
        $customer = $order->customer_id !== null ? Customer::query()->find($order->customer_id) : null;

        try {
            $delivery = $this->deliveries->deliver($variant, $warehouse, (string) $data['quantity'], $order, $customer, createdBy: Auth::id() !== null ? (int) Auth::id() : null, serialIds: $serials);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['quantity' => ErrorText::for($e)]);
        }

        // MVP-1164: Vergibt ein Programm die Lieferscheinnummer, überträgt es ihn jetzt; lehnt es ab, bleibt er Entwurf.
        $note = $delivery->deliveryNoteItem()->first()?->deliveryNote()->first();
        $actor = Auth::user();
        if ($note !== null && $note->status === DeliveryNoteStatus::Draft && $actor instanceof User) {
            try {
                app(DeliveryNoteService::class)->deliver($note, $actor);
            } catch (RuntimeException $e) {
                return redirect()->route('manufacturing-orders.show', $order)->with('warning', __('billing.delivery_note.flash.issue_failed', ['number' => $note->number, 'error' => ErrorText::for($e)]));
            }
        }

        return redirect()->route('manufacturing-orders.show', $order)->with('success', __('manufacturing.order.flash.delivered'));
    }

    /** Abschluss (MVP-1493): ohne Gutmenge ein Validierungsfehler am Feld `good_qty`. */
    public function complete(ManufacturingOrder $order): RedirectResponse {
        return $this->guarded($order, fn () => $this->orders->complete($order), 'manufacturing.order.flash.completed');
    }

    /** Unterbrechen bis Material, Freigabe o. Ä. da ist. */
    public function wait(ManufacturingOrder $order): RedirectResponse {
        return $this->guarded($order, fn () => $this->orders->transition($order, ManufacturingOrderStatus::Waiting), 'manufacturing.order.flash.waiting');
    }

    public function block(ManufacturingOrder $order): RedirectResponse {
        return $this->guarded($order, fn () => $this->orders->transition($order, ManufacturingOrderStatus::Blocked), 'manufacturing.order.flash.blocked');
    }

    public function resume(ManufacturingOrder $order): RedirectResponse {
        return $this->guarded($order, fn () => $this->orders->resume($order), 'manufacturing.order.flash.resumed');
    }

    public function cancel(ManufacturingOrder $order): RedirectResponse {
        return $this->guarded($order, function () use ($order): void {
            $this->orders->transition($order, ManufacturingOrderStatus::Cancelled);
            // Storno gibt verbliebene Materialreservierungen frei (MVP-071) und schließt offene Fehlmaterial-Bedarfe.
            $this->inventory->releaseRemainingReservations($order);
            $this->inventory->closeOpenShortages($order);
        }, 'manufacturing.order.flash.cancelled');
    }

    /** Führt eine Auftragsaktion mit Berechtigungsprüfung + Fehlerbehandlung aus. */
    private function guarded(ManufacturingOrder $order, callable $action, string $successKey): RedirectResponse {
        Gate::authorize('update', $order);
        try {
            $action();
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return redirect()->route('manufacturing-orders.show', $order)->with('success', __($successKey));
    }
}
