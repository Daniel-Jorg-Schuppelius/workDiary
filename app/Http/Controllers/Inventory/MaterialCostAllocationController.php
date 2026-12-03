<?php
/*
 * Created on   : Wed Aug 06 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MaterialCostAllocationController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Inventory;

use App\Enums\Inventory\{OwnershipType, StockState};
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\SelectsSerials;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\IssueStockForCustomerRequest;
use App\Http\Requests\Material\SaveMaterialCostAllocationRequest;
use App\Models\Article\ArticleVariant;
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockMovement, StockSerial, Warehouse};
use App\Models\Material\MaterialCostAllocation;
use App\Services\Billing\Purchase\{PurchaseDocument, PurchaseDocuments};
use App\Services\Inventory\{CustomerStockAllocationService, InventoryLedger};
use App\Services\Licensing\FeatureFlagResolver;
use App\Support\{ErrorText, Sqid, Tz};
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Materialkosten-Zuordnung an der Kundenakte: freie Beträge oder Anteile aus
 * Eingangsbelegen (Einkaufsbeleg-Registry, MVP-1036) einem Kunden (optional
 * Projekt) zuordnen — Basis der
 * Gewinndarstellung (Umsatz − Materialkosten).
 */
class MaterialCostAllocationController extends Controller {
    use SelectsSerials;

    /** Höchstens so viele Bestände serienpflichtiger Ware im Entnahmedialog. */
    private const int SERIAL_STOCK_LIMIT = 100;

    /** Modal-Fragment zum Anlegen (data-entry-modal-trigger). */
    public function create(Customer $customer): View {
        Gate::authorize('update', $customer);

        return view('customers.material._form_dialog', [
            'customer' => $customer,
            // Gutschriften mindern Ausgaben und taugen nicht als Kostenquelle.
            'purchaseDocuments' => app(PurchaseDocuments::class)->search($customer->organization()->firstOrFail(), null, null, 200)
                ->reject(static fn (PurchaseDocument $document): bool => $document->credit)
                ->values(),
            'projects' => $customer->projects()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(SaveMaterialCostAllocationRequest $request, Customer $customer): RedirectResponse {
        Gate::authorize('update', $customer);

        $document = $request->purchaseDocument();
        $description = trim((string) $request->validated('description', ''));
        if ($description === '' && $document !== null) {
            $description = $document->reference();
        }

        $customer->materialCostAllocations()->create([
            'organization_id' => $customer->organization_id,
            'project_id' => $request->validated('project_id'),
            'source_type' => $document?->morphClass,
            'source_id' => $document?->morphId,
            'description' => $description !== '' ? $description : null,
            'allocated_amount' => $request->validated('allocated_amount'),
            'currency' => $customer->currency->value,
            'allocated_on' => $request->validated('allocated_on'),
            'created_by' => Auth::id(),
        ]);

        return redirect()
            ->route('customers.show', $customer)
            ->with('status', __('customer-material.flash_saved'));
    }

    public function destroy(
        Customer $customer,
        MaterialCostAllocation $allocation,
        CustomerStockAllocationService $service,
    ): RedirectResponse {
        Gate::authorize('update', $customer);

        // Fremd-Zuordnung (anderer Kunde) nie über diese Route löschbar.
        abort_unless((int) $allocation->customer_id === (int) $customer->getKey(), 404);

        // Aus einer Lagerentnahme entstandene Zuordnung wird zurückgebucht
        // (Zugang ins Lager); freie/Beleg-Zuordnungen werden nur entfernt.
        try {
            $service->reverse($allocation);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return redirect()
            ->route('customers.show', $customer)
            ->with('status', __('customer-material.flash_deleted'));
    }

    /** Dialog „Zurückbuchen“: welche Nummern der Entnahme zurückkommen (MVP-1937). */
    public function returnForm(Customer $customer, MaterialCostAllocation $allocation, CustomerStockAllocationService $service): View {
        Gate::authorize('update', $customer);
        abort_unless((int) $allocation->customer_id === (int) $customer->getKey() && $allocation->hasSerials(), 404);

        return view('customers.material._return_dialog', [
            'customer' => $customer,
            'allocation' => $allocation,
            'serials' => $service->returnableSerials($allocation),
        ]);
    }

    public function returnStock(Request $request, Customer $customer, MaterialCostAllocation $allocation, CustomerStockAllocationService $service): RedirectResponse {
        Gate::authorize('update', $customer);
        abort_unless((int) $allocation->customer_id === (int) $customer->getKey() && $allocation->hasSerials(), 404);
        $data = $request->validate(['serials' => ['required', 'array', 'max:1000'], 'serials.*' => ['string']]);
        $ids = array_values(array_unique(array_map(
            static fn (string $sqid): int => Sqid::decode(StockSerial::class, $sqid) ?? throw ValidationException::withMessages(['serials' => __('inventory.serial.issue.error.unknown')]),
            $data['serials'],
        )));

        try {
            $service->reverse($allocation, $ids);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['serials' => ErrorText::for($e)]);
        }

        return redirect()->route('customers.show', $customer)->with('status', trans_choice('customer-material.flash_returned', count($ids)));
    }

    /**
     * Modal-Fragment für die Lagerentnahme (nur mit aktivem Lagermodul). Serienpflichtige Ware steht als eigene Liste
     * je Lager; von dort öffnet sich derselbe Dialog mit der Auswahl der Nummern (MVP-1937).
     */
    public function createStock(Request $request, Customer $customer): View {
        Gate::authorize('update', $customer);
        $this->ensureInventoryModule();
        Gate::authorize(Permission::InventoryPost->value);
        $variant = ArticleVariant::query()->with('article')->find(Sqid::decode(ArticleVariant::class, $request->string('variant')->toString()) ?? 0);
        $warehouse = Warehouse::query()->where('active', true)->find(Sqid::decode(Warehouse::class, $request->string('warehouse')->toString()) ?? 0);
        $options = $variant instanceof ArticleVariant && $warehouse instanceof Warehouse && ($variant->article->serial_required ?? false)
            ? $this->serialOptions($variant, $warehouse)
            : null;

        return view('customers.material._stock_form_dialog', [
            'customer' => $customer,
            'options' => $options,
            'serialStock' => $options === null ? $this->serialStock() : [],
            'warehouses' => Warehouse::query()->where('active', true)->orderByDesc('is_default')->orderBy('name')->get(),
            'variants' => ArticleVariant::query()->with('article:id,name')
                ->where('status', \App\Enums\Article\ArticleStatus::Active->value)
                ->whereHas('article', static fn ($q) => $q->where('serial_required', false))
                ->orderBy('id')->limit(500)->get(),
            'projects' => $customer->projects()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Serienpflichtige Ware mit physischem Eigenbestand je Lager.
     *
     * @return list<array{variant: ArticleVariant, warehouse: Warehouse, qty: string}>
     */
    private function serialStock(): array {
        $variants = ArticleVariant::query()->with('article:id,name')
            ->where('status', \App\Enums\Article\ArticleStatus::Active->value)
            ->whereHas('article', static fn ($q) => $q->where('serial_required', true))
            ->orderBy('id')->limit(500)->get()->keyBy('id');
        if ($variants->isEmpty()) {
            return [];
        }
        $warehouses = Warehouse::query()->where('active', true)->orderBy('name')->get()->keyBy('id');
        $sums = [];
        $rows = StockMovement::query()
            ->whereIn('article_variant_id', $variants->modelKeys())
            ->whereIn('warehouse_id', $warehouses->modelKeys())
            ->where('stock_state', StockState::Physical->value)
            ->where('ownership_type', OwnershipType::Own->value)
            ->orderBy('article_variant_id')->orderBy('warehouse_id')
            ->toBase()
            ->get(['article_variant_id', 'warehouse_id', 'qty_base']);
        foreach ($rows as $row) {
            $key = $row->article_variant_id . ':' . $row->warehouse_id;
            $sums[$key] = NumberHelper::addPrecise($sums[$key] ?? '0', NumberHelper::normalizeDecimalString((string) $row->qty_base), InventoryLedger::SCALE);
        }

        $stock = [];
        foreach ($sums as $key => $qty) {
            [$variantId, $warehouseId] = explode(':', $key);
            $variant = $variants->get((int) $variantId);
            $warehouse = $warehouses->get((int) $warehouseId);
            if ($variant instanceof ArticleVariant && $warehouse instanceof Warehouse && NumberHelper::isPositivePrecise($qty, InventoryLedger::SCALE)) {
                $stock[] = ['variant' => $variant, 'warehouse' => $warehouse, 'qty' => $qty];
            }
        }

        return array_slice($stock, 0, self::SERIAL_STOCK_LIMIT);
    }

    public function storeStock(
        IssueStockForCustomerRequest $request,
        Customer $customer,
        CustomerStockAllocationService $service,
    ): RedirectResponse {
        Gate::authorize('update', $customer);
        $this->ensureInventoryModule();
        Gate::authorize(Permission::InventoryPost->value);

        /** @var ArticleVariant $variant */
        $variant = ArticleVariant::query()->findOrFail($request->validated('variant_id'));
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->findOrFail($request->validated('warehouse_id'));
        $serials = (bool) ($variant->article->serial_required ?? false) ? $this->selectedSerials($request, $variant) : null;

        try {
            $service->issueForCustomer(
                $customer,
                $variant,
                $warehouse,
                (string) $request->validated('qty'),
                $request->validated('project_id'),
                $request->validated('allocated_on') ?? Tz::today($customer->organization)->toDateString(),
                Auth::id() !== null ? (int) Auth::id() : null,
                serialIds: $serials ?? [],
            );
        } catch (RuntimeException $e) {
            // Mit Nummern bleibt der Dialog offen: die Auswahl ginge sonst verloren.
            return $serials !== null ? back()->withInput()->withErrors(['qty' => ErrorText::for($e)]) : back()->with('error', ErrorText::for($e));
        }

        return redirect()
            ->route('customers.show', $customer)
            ->with('status', __('customer-material.flash_stock_issued'));
    }

    /** Ohne aktives Lagermodul existiert die Lagerentnahme nicht (404). */
    private function ensureInventoryModule(): void {
        abort_unless(app(FeatureFlagResolver::class)->isEnabled('module.lager'), 404);
    }
}
