<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Inventory;

use App\Enums\Inventory\{SerialSource, SerialStatus};
use App\Enums\User\Permission as P;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange, SelectsSerials};
use App\Http\Controllers\Controller;
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{StockSerial, Warehouse};
use App\Services\Inventory\SerialService;
use App\Support\{ErrorText, Sqid, Tz};
use Illuminate\Database\Eloquent\{Builder, Collection as EloquentCollection};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\View\View;
use RuntimeException;

/**
 * Seriennummern-Verwaltung (Feature 047/048, E2): Bestandsübersicht, Geräte-Pass
 * (Echtheits-/Statusprüfung), Nacherfassen, Sperren/Entsperren/Verschrotten. Modul-Gating über
 * `serials.*` → module.lager.
 */
class SerialController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;
    use SelectsSerials;

    public function __construct(private readonly SerialService $serials) {}

    public function index(Request $request): View {
        $this->canView();

        $status = $request->string('status')->toString() ?: 'all';
        $search = $request->string('q')->toString();
        $range = $this->globalDateRange();

        $serials = StockSerial::query()
            ->with(['article', 'variant', 'customer'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereLikeEscaped('serial_no', $search)
                ->orWhereHas('article', fn ($a) => $a->where(fn ($n) => $n->whereLikeEscaped('name', $search)->orWhereLikeEscaped('number', $search)))
                ->orWhereHas('customer', fn ($c) => $c->whereLikeEscaped('name', $search))))
            ->whereBetween('created_at', Tz::dayBounds($range['from'], $range['to']))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return view('serials.index', [
            'serials' => $serials,
            'status' => $status,
            'search' => $search,
            'statuses' => SerialStatus::cases(),
            'canManage' => Auth::user()?->can(P::InventoryPost->value) ?? false,
        ]);
    }

    public function show(StockSerial $serial): View {
        $this->canView();
        $serial->load(['article', 'variant', 'warehouse', 'customer', 'manufacturingOrder', 'installedIn', 'delivery']);

        return view('serials.show', [
            'serial' => $serial,
            'canManage' => Auth::user()?->can(P::InventoryPost->value) ?? false,
        ]);
    }

    /** Geräte-Pass: Status einer Seriennummer per Eingabe prüfen (Echtheitsprüfung). */
    public function verify(Request $request): View {
        $this->canView();
        $serialNo = $request->string('serial')->toString();
        $serials = $serialNo !== ''
            ? $this->serials->matches($this->currentOrganization()->id, $serialNo)->load(['article', 'customer'])
            : new EloquentCollection();

        return view('serials.verify', [
            'query' => $serialNo,
            'serials' => $serials,
            'searched' => $serialNo !== '',
        ]);
    }

    /** Dialog „Seriennummern nacherfassen“ (MVP-1901), aus Auslieferung und Verbrauch mit Variante und Lager vorbelegt. */
    public function captureForm(Request $request): View {
        $this->canManage();
        $variantId = Sqid::decode(ArticleVariant::class, $request->string('variant')->toString());

        return view('serials._capture_dialog', [
            'variants' => ArticleVariant::query()->with('article:id,name')
                ->where(fn (Builder $q) => $q->whereHas('article', fn (Builder $a) => $a->where('serial_required', true))->orWhere('id', $variantId ?? 0))
                ->orderBy('id')->limit(500)->get(),
            'warehouses' => Warehouse::query()->where('active', true)->orderByDesc('is_default')->orderBy('name')->get(),
            'variantId' => $variantId,
            'warehouseId' => Sqid::decode(Warehouse::class, $request->string('warehouse')->toString()),
        ]);
    }

    public function capture(Request $request): RedirectResponse {
        $this->canManage();
        $data = $request->validate([
            'variant' => ['required', 'string'],
            'warehouse' => ['required', 'string'],
            'serial_numbers' => ['required', 'string', 'max:20000'],
        ]);
        $variant = ArticleVariant::query()->with('article')->find(Sqid::decode(ArticleVariant::class, $data['variant']) ?? 0);
        $warehouse = Warehouse::query()->find(Sqid::decode(Warehouse::class, $data['warehouse']) ?? 0);
        if (! $variant instanceof ArticleVariant || ! $warehouse instanceof Warehouse) {
            $field = $variant instanceof ArticleVariant ? 'warehouse' : 'variant';

            return back()->withInput()->withErrors([$field => __('validation.exists', ['attribute' => __('validation.attributes.' . $field)])]);
        }
        $numbers = $this->serialLines($data['serial_numbers']);
        foreach ($numbers as $number) {
            if (mb_strlen($number) > StockSerial::SERIAL_NO_LENGTH) {
                return back()->withInput()->withErrors(['serial_numbers' => __('validation.max.string', ['attribute' => __('validation.attributes.serial_no'), 'max' => StockSerial::SERIAL_NO_LENGTH])]);
            }
        }

        try {
            $captured = $this->serials->capture($variant, $warehouse, $numbers, ($variant->article->manufacturable ?? false) ? SerialSource::Manufactured : SerialSource::Purchased, Auth::id() !== null ? (int) Auth::id() : null);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['serial_numbers' => ErrorText::for($e)]);
        }

        return redirect()->toList('serials.index')->with('success', trans_choice('inventory.serial.flash.captured', count($captured), ['warehouse' => $warehouse->name]));
    }

    public function block(Request $request, StockSerial $serial): RedirectResponse {
        $this->canManage();
        $reason = $request->string('reason')->toString() ?: __('inventory.serial.blocked_default');

        return $this->changeStatus(fn () => $this->serials->block($serial, $reason), 'inventory.serial.flash.blocked');
    }

    public function unblock(StockSerial $serial): RedirectResponse {
        $this->canManage();

        return $this->changeStatus(fn () => $this->serials->unblock($serial), 'inventory.serial.flash.unblocked');
    }

    /** Nur der Status: der Lagerbestand ändert sich nicht, und die Meldung sagt es, wenn das Stück im Lager lag. */
    public function scrap(StockSerial $serial): RedirectResponse {
        $this->canManage();

        return $this->changeStatus(fn () => $this->serials->scrap($serial), $serial->warehouse_id !== null ? 'inventory.serial.flash.scrapped_in_stock' : 'inventory.serial.flash.scrapped');
    }

    private function changeStatus(callable $change, string $flash): RedirectResponse {
        try {
            $change();
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __($flash));
    }

    private function canView(): void {
        abort_unless((Auth::user()?->can(P::InventoryViewAny->value) ?? false) || (Auth::user()?->can(P::InventoryPost->value) ?? false), 403);
    }

    private function canManage(): void {
        Gate::authorize(P::InventoryPost->value);
    }
}
