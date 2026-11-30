<?php
/*
 * Created on   : Fri Jun 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SupplierCatalogController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Procurement;

use App\Enums\Article\PricingChangeAlertStatus;
use App\Enums\Procurement\{CatalogItemStatus, CatalogSourceFormat, PunchoutProtocol};
use App\Enums\User\Permission as P;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\SaveSupplierCatalogSourceRequest;
use App\Models\Article\{Article, ArticleVariant, PricingChangeAlert};
use App\Models\Inventory\Warehouse;
use App\Models\Supplier\{Supplier, SupplierCatalogImport, SupplierCatalogItem, SupplierCatalogSource};
use App\Services\Article\PriceSuggestionService;
use App\Services\Numbering\NumberAuthority;
use App\Services\Procurement\{CatalogArticleAdopter, CatalogFetchService, CatalogImportDispatcher, CatalogLinkService, PunchoutHandoff, ShopinfoParser};
use App\Services\Procurement\OpenMasterdata\Exceptions\OpenMasterdataException;
use App\Services\Procurement\OpenMasterdata\{OpenMasterdataConfig, OpenMasterdataService};
use App\Support\{ErrorText, SqidEncoder};
use CommonToolkit\Helper\FileSystem\File;
use ERechnungToolkit\Enums\IdsConnectAction;
use ERechnungToolkit\Helper\IdsConnect\IdsConnectRequest;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Lieferantenkataloge (Feature 050, MVP-091/092): Katalogquellen verwalten und
 * CSV-Preislisten mit Mapping importieren. Der interne Artikelstamm bleibt
 * unberührt — Verknüpfung folgt in MVP-093. Modul-Gating über
 * `supplier-catalogs.*` → module.lager; lesen mit inventory.viewAny, verwalten
 * mit inventory.post.
 */
class SupplierCatalogController extends Controller {
    use ResolvesCurrentOrganization;

    /** Pflicht- und optionale Mapping-Zielfelder der Importmaske. */
    private const array MAPPING_FIELDS = [
        'external_no', 'external_no_fallback', 'name', 'purchase_price', 'list_price', 'currency', 'gtin',
        'manufacturer_no', 'manufacturer', 'category', 'availability', 'lead_time_days',
    ];

    public function index(): View {
        $this->canView();

        $sources = SupplierCatalogSource::query()
            ->with('supplier')
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate(25);

        return view('supplier-catalogs.index', [
            'sources' => $sources,
            'openAlerts' => PricingChangeAlert::query()->where('status', PricingChangeAlertStatus::Open)->count(),
        ]);
    }

    /** Übersicht offener Kalkulationswarnungen (MVP-094). */
    public function alerts(): View {
        $this->canView();

        return view('supplier-catalogs.alerts', [
            'alerts' => PricingChangeAlert::query()
                ->with(['article:id,name', 'supplier:id,name'])
                ->where('status', PricingChangeAlertStatus::Open)
                ->orderByDesc('id')
                ->paginate(50),
        ]);
    }

    public function acknowledgeAlert(PricingChangeAlert $alert): RedirectResponse {
        $this->canManage();
        abort_unless($alert->organization_id === $this->currentOrganization()->id, 404);

        $alert->forceFill([
            'status' => PricingChangeAlertStatus::Acknowledged,
            'acknowledged_by' => Auth::id(),
            'acknowledged_at' => now(),
        ])->save();

        return back()->with('success', __('procurement.alert.flash.acknowledged'));
    }

    public function create(): View {
        $this->canManage();

        return view('supplier-catalogs._form_dialog', [
            'isDialog' => true,
            'suppliers' => Supplier::query()->orderBy('name')->limit(500)->get(),
        ]);
    }

    public function store(SaveSupplierCatalogSourceRequest $request): RedirectResponse {
        $this->canManage();
        $data = $request->validated();

        $source = SupplierCatalogSource::query()->create([
            'organization_id' => $this->currentOrganization()->id,
            'supplier_id' => (int) $data['supplier'],
            'name' => $data['name'],
            'format' => $data['format'],
            'source_type' => $data['source_type'] ?? 'upload',
            'delimiter' => $data['delimiter'] ?? ';',
            'decimal_separator' => $data['decimal_separator'] ?? ',',
            'encoding' => $data['encoding'] ?? 'UTF-8',
            'has_header' => (bool) ($data['has_header'] ?? true),
            'sheet_name' => ($data['sheet_name'] ?? '') !== '' ? $data['sheet_name'] : null,
            'expected_customer_no' => ($data['expected_customer_no'] ?? '') !== '' ? $data['expected_customer_no'] : null,
            'remote_url' => $data['remote_url'] ?? null,
            'remote_host' => $data['remote_host'] ?? null,
            'remote_port' => $data['remote_port'] ?? null,
            'remote_path' => $data['remote_path'] ?? null,
            'remote_username' => $data['remote_username'] ?? null,
            'remote_host_fingerprint' => ($data['remote_host_fingerprint'] ?? '') !== '' ? $data['remote_host_fingerprint'] : null,
            'remote_password' => ($data['remote_password'] ?? '') !== '' ? $data['remote_password'] : null,
            'fetch_interval_minutes' => $data['fetch_interval_minutes'] ?? null,
            'punchout_url' => $data['punchout_url'] ?? null,
            'punchout_username' => $data['punchout_username'] ?? null,
            'punchout_password' => ($data['punchout_password'] ?? '') !== '' ? $data['punchout_password'] : null,
            'punchout_protocol' => $data['punchout_protocol'] ?? PunchoutProtocol::Oci->value,
            'punchout_customer_number' => ($data['punchout_customer_number'] ?? '') !== '' ? $data['punchout_customer_number'] : null,
            'omd_config' => $this->omdConfig($data, null),
        ]);

        return redirect()->route('supplier-catalogs.show', $source)
            ->with('success', __('procurement.catalog.flash.source_created'));
    }

    public function edit(SupplierCatalogSource $supplierCatalog): View {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);

        return view('supplier-catalogs._form_dialog', [
            'isDialog' => true,
            'source' => $supplierCatalog,
            'suppliers' => Supplier::query()->orderBy('name')->limit(500)->get(),
        ]);
    }

    public function update(SaveSupplierCatalogSourceRequest $request, SupplierCatalogSource $supplierCatalog): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);
        $data = $request->validated();

        $supplierCatalog->fill([
            'supplier_id' => (int) $data['supplier'],
            'name' => $data['name'],
            'format' => $data['format'],
            'source_type' => $data['source_type'] ?? 'upload',
            'delimiter' => $data['delimiter'] ?? ';',
            'decimal_separator' => $data['decimal_separator'] ?? ',',
            'encoding' => $data['encoding'] ?? 'UTF-8',
            'has_header' => (bool) ($data['has_header'] ?? false),
            'sheet_name' => ($data['sheet_name'] ?? '') !== '' ? $data['sheet_name'] : null,
            'expected_customer_no' => ($data['expected_customer_no'] ?? '') !== '' ? $data['expected_customer_no'] : null,
            'remote_url' => $data['remote_url'] ?? null,
            'remote_host' => $data['remote_host'] ?? null,
            'remote_port' => $data['remote_port'] ?? null,
            'remote_path' => $data['remote_path'] ?? null,
            'remote_username' => $data['remote_username'] ?? null,
            'remote_host_fingerprint' => ($data['remote_host_fingerprint'] ?? '') !== '' ? $data['remote_host_fingerprint'] : null,
            'fetch_interval_minutes' => $data['fetch_interval_minutes'] ?? null,
            'punchout_url' => $data['punchout_url'] ?? null,
            'punchout_username' => $data['punchout_username'] ?? null,
            'punchout_protocol' => $data['punchout_protocol'] ?? PunchoutProtocol::Oci->value,
            'punchout_customer_number' => ($data['punchout_customer_number'] ?? '') !== '' ? $data['punchout_customer_number'] : null,
            'omd_config' => $this->omdConfig($data, is_array($supplierCatalog->omd_config) ? $supplierCatalog->omd_config : null),
        ]);
        // Passwörter nur ersetzen, wenn neue angegeben wurden (sonst bestehende behalten).
        if (($data['remote_password'] ?? '') !== '') {
            $supplierCatalog->remote_password = $data['remote_password'];
        }
        if (($data['punchout_password'] ?? '') !== '') {
            $supplierCatalog->punchout_password = $data['punchout_password'];
        }
        $supplierCatalog->save();

        return redirect()->route('supplier-catalogs.show', $supplierCatalog)
            ->with('success', __('procurement.catalog.flash.updated'));
    }

    public function destroy(SupplierCatalogSource $supplierCatalog): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);
        $supplierCatalog->delete();

        return redirect()->route('supplier-catalogs.index')->with('success', __('procurement.catalog.flash.deleted'));
    }

    public function toggleActive(SupplierCatalogSource $supplierCatalog): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);
        $supplierCatalog->forceFill(['active' => ! $supplierCatalog->active])->save();

        return back()->with('success', __('procurement.catalog.flash.toggled'));
    }

    public function show(Request $request, SupplierCatalogSource $supplierCatalog): View {
        $this->canView();

        $status = (string) $request->input('status', 'all');
        $search = trim((string) $request->input('q', ''));
        $items = $supplierCatalog->items()
            ->with('article:id,name')
            ->withCount('priceTiers')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            // MVP-601: Suche inkl. Lieferanten-Matchcode.
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereLikeEscaped('external_no', $search)
                ->orWhereLikeEscaped('name', $search)
                ->orWhereLikeEscaped('matchcode', $search)
                ->orWhereLikeEscaped('gtin', $search)
                ->orWhereLikeEscaped('manufacturer_no', $search)))
            ->orderBy('external_no')
            ->paginate(50)
            ->withQueryString();

        // Verkaufspreisvorschläge je Artikel (MVP-095) für die aktuelle Seite.
        $pricing = app(PriceSuggestionService::class);
        $suggestions = [];
        foreach ($items as $item) {
            $suggestion = $pricing->suggestForItem($item);
            if ($suggestion !== null) {
                $suggestions[$item->id] = $suggestion;
            }
        }

        // Gespeicherte attr.*-Mappings als {code, column}-Zeilen für die Maske.
        $attrMapping = [];
        foreach ((array) ($supplierCatalog->mapping ?? []) as $target => $column) {
            if (str_starts_with((string) $target, 'attr.')) {
                $attrMapping[] = ['code' => substr((string) $target, 5), 'column' => (string) $column];
            }
        }

        return view('supplier-catalogs.show', [
            'omd' => $this->omdLookup($request, $supplierCatalog),
            'source' => $supplierCatalog->load('supplier'),
            'imports' => $supplierCatalog->imports()->limit(10)->get(),
            'items' => $items,
            'suggestions' => $suggestions,
            'status' => $status,
            'statuses' => CatalogItemStatus::cases(),
            'mappingFields' => self::MAPPING_FIELDS,
            'attrMapping' => $attrMapping,
            'canManage' => Auth::user()?->can(P::InventoryPost->value) ?? false,
            'approvalMode' => $this->currentOrganization()->pricingApprovalMode(),
            'warehouses' => $supplierCatalog->hasPunchout() ? Warehouse::query()->orderBy('name')->get() : collect(),
        ]);
    }

    /** Importiert eine hochgeladene Katalogdatei (CSV/XLSX mit Mapping, DATANORM oder BMEcat). */
    public function import(Request $request, SupplierCatalogSource $supplierCatalog): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);

        $request->validate([
            'catalog_csv' => ['required', 'file', 'max:16384'],
            'import_mode' => ['nullable', 'in:auto,snapshot,delta'],
        ]);
        $content = File::read((string) $request->file('catalog_csv')?->getRealPath());

        $mapping = $this->mappingFromRequest($request);
        if (in_array($supplierCatalog->format, [CatalogSourceFormat::Csv, CatalogSourceFormat::Xlsx], true) && $mapping !== []) {
            // Mapping merken — für späteren automatischen Abruf wiederverwendbar.
            $supplierCatalog->forceFill(['mapping' => $mapping])->save();
        }

        $mode = $request->string('import_mode')->toString();

        return $this->runImport($supplierCatalog, $content, $mapping, in_array($mode, ['snapshot', 'delta'], true) ? $mode : null);
    }

    /** Ruft die Katalogdatei einer Remote-Quelle ab und importiert sie (MVP-091, „Später"). */
    public function fetchRemote(SupplierCatalogSource $supplierCatalog, CatalogFetchService $fetch): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);

        try {
            $content = $fetch->fetch($supplierCatalog);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        /** @var array<string, string> $mapping */
        $mapping = $supplierCatalog->mapping ?? [];

        return $this->runImport($supplierCatalog, $content, $mapping);
    }

    /**
     * Führt den formatabhängigen Import aus und liefert die Flash-Antwort.
     *
     * @param  array<string, string>  $mapping
     */
    private function runImport(SupplierCatalogSource $source, string $content, array $mapping, ?string $datanormMode = null): RedirectResponse {
        try {
            $summary = app(CatalogImportDispatcher::class)->run($source, $content, $mapping, SupplierCatalogImport::TRIGGER_MANUAL, $datanormMode);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('procurement.catalog.flash.imported', [
            'created' => $summary['created'],
            'updated' => $summary['updated'],
            'price_changed' => $summary['price_changed'],
            'discontinued' => $summary['discontinued'],
        ]));
    }

    /** Modal-Formular zur Verknüpfung eines Katalogartikels mit einem internen Artikel (MVP-093). */
    public function linkForm(SupplierCatalogItem $catalogItem): View {
        $this->canManage();
        $this->assertSameOrganization($catalogItem);

        return view('supplier-catalogs._link_dialog', [
            'item' => $catalogItem->load('source'),
            'articles' => Article::query()->where('purchasable', true)->orderBy('name')->limit(500)->get(),
        ]);
    }

    public function link(Request $request, SupplierCatalogItem $catalogItem, CatalogLinkService $links): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($catalogItem);
        $data = $request->validate([
            'article' => ['required', 'string'],
            'variant' => ['nullable', 'string'],
        ]);

        $articleId = app(SqidEncoder::class)->decode(Article::class, (string) $data['article']);
        $article = $articleId !== null ? Article::query()->find($articleId) : null;
        if (! $article instanceof Article) {
            return back()->with('error', __('procurement.flash.unknown_article'));
        }

        $variant = null;
        if (! empty($data['variant'])) {
            $variantId = app(SqidEncoder::class)->decode(ArticleVariant::class, (string) $data['variant']);
            $variant = $variantId !== null ? ArticleVariant::query()->find($variantId) : null;
        }

        try {
            $links->link($catalogItem, $article, $variant);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('procurement.catalog.flash.linked'));
    }

    public function unlink(SupplierCatalogItem $catalogItem, CatalogLinkService $links): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($catalogItem);
        $links->unlink($catalogItem);

        return back()->with('success', __('procurement.catalog.flash.unlinked'));
    }

    /** Position bewusst nicht übernehmen bzw. wieder aufnehmen (Feature 050, MVP-1620). */
    public function toggleIgnored(SupplierCatalogItem $catalogItem, CatalogLinkService $links): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($catalogItem);
        try {
            $item = $links->toggleIgnored($catalogItem);
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __($item->status === \App\Enums\Procurement\CatalogItemStatus::Ignored ? 'procurement.catalog.flash.ignored' : 'procurement.catalog.flash.unignored'));
    }

    /** Auto-Vorschlag eines internen Artikels anhand der EAN/GTIN (MVP-093). */
    public function propose(SupplierCatalogItem $catalogItem, CatalogLinkService $links): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($catalogItem);
        $article = $links->propose($catalogItem);

        if ($article === null) {
            return back()->with('error', __('procurement.catalog.flash.no_match'));
        }

        return back()->with('success', __('procurement.catalog.flash.proposed', ['article' => $article->name]));
    }

    /** Modal: Zusammenfassung vor der Massen-Übernahme in den Artikelstamm (MVP-541). */
    public function adoptForm(SupplierCatalogSource $supplierCatalog, CatalogArticleAdopter $adopter): View {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);

        return view('supplier-catalogs._adopt_dialog', [
            'isDialog' => true,
            'source' => $supplierCatalog,
            'counts' => $adopter->countAdoptable($supplierCatalog),
            'numbersLedBy' => app(NumberAuthority::class)->articleNumbersLockedBy($supplierCatalog->organization_id),
        ]);
    }

    /** Massen-Übernahme: alle unverknüpften Tarif-Gruppen der Quelle (MVP-541). */
    public function adopt(SupplierCatalogSource $supplierCatalog, CatalogArticleAdopter $adopter): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);

        return $this->adoptResponse($adopter->adoptSource($supplierCatalog), (int) $supplierCatalog->organization_id);
    }

    /** Einzel-Übernahme: die komplette Tarif-Gruppe des Items (MVP-541). */
    public function adoptItem(SupplierCatalogItem $catalogItem, CatalogArticleAdopter $adopter): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($catalogItem);

        /** @var SupplierCatalogSource $source */
        $source = $catalogItem->source()->firstOrFail();

        return $this->adoptResponse($adopter->adoptGroup($source, $catalogItem), (int) $source->organization_id);
    }

    /**
     * @param  array{articles: int, variants: int, linked: int, skipped: int, errors: list<string>}  $summary
     */
    private function adoptResponse(array $summary, int $organizationId): RedirectResponse {
        if ($summary['linked'] === 0 && $summary['skipped'] === 0) {
            return back()->with('error', __('procurement.catalog.adopt.error.nothing'));
        }

        $message = (string) __('procurement.catalog.adopt.flash.adopted', [
            'articles' => $summary['articles'],
            'variants' => $summary['variants'],
            'linked' => $summary['linked'],
            'skipped' => $summary['skipped'],
        ]);
        $numbersLedBy = app(NumberAuthority::class)->articleNumbersLockedBy($organizationId);
        if ($numbersLedBy !== null && $summary['articles'] + $summary['variants'] > 0) {
            $message .= ' ' . __('procurement.catalog.adopt.numbers_led', ['program' => $numbersLedBy]);
        }
        if ($summary['errors'] !== []) {
            $message .= ' ' . implode(' ', array_slice($summary['errors'], 0, 3));
        }

        return back()->with($summary['linked'] > 0 ? 'success' : 'error', $message);
    }

    /** Übernimmt den vorgeschlagenen Verkaufspreis in den verknüpften Artikel (MVP-095, Freigabe). */
    public function applyPrice(SupplierCatalogItem $catalogItem, PriceSuggestionService $pricing): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($catalogItem);

        // Vier-Augen-Modus (MVP-095): statt direkter Übernahme entsteht ein
        // Freigabe-Antrag, den eine zweite Person genehmigen muss.
        if ($this->currentOrganization()->pricingApprovalMode() === 'four_eyes') {
            /** @var \App\Models\Platform\User $requester */
            $requester = Auth::user();

            try {
                app(\App\Services\Article\PriceApprovalService::class)->request($catalogItem, $requester);
            } catch (\RuntimeException $e) {
                return back()->with('error', ErrorText::for($e));
            }

            return back()->with('success', __('procurement.approval.flash.requested'));
        }

        try {
            $suggestion = $pricing->applyToArticle($catalogItem);
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('procurement.margin.flash.applied', ['price' => $suggestion['price']]));
    }

    /**
     * Aktiver Absprung in den Lieferanten-Shop: rendert eine selbst absendende
     * POST-Form an die Shop-Adresse. OCI (MVP-096) bekommt eine zeitlich
     * begrenzte signierte HOOK_URL mit Quelle, Ziel-Lager und Nutzer, da der
     * Cross-Site-POST des Shops keine Session mitbringt. IDS-Connect (MVP-1071)
     * erlaubt nur 256 Zeichen — dort trägt die Rücksprungadresse ein
     * Einmal-Token, der Kontext liegt serverseitig ({@see PunchoutHandoff}).
     */
    public function punchout(Request $request, SupplierCatalogSource $supplierCatalog, PunchoutHandoff $handoff): \Illuminate\Contracts\View\View|RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);

        if (! $supplierCatalog->hasPunchout()) {
            return redirect()->route('supplier-catalogs.show', $supplierCatalog)->with('error', __('procurement.oci.flash.no_punchout'));
        }

        $warehouseId = app(SqidEncoder::class)->decode(Warehouse::class, (string) $request->query('warehouse'));
        $warehouse = $warehouseId !== null ? Warehouse::query()->find($warehouseId) : null;
        if (! $warehouse instanceof Warehouse) {
            return redirect()->route('supplier-catalogs.show', $supplierCatalog)->with('error', __('procurement.oci.flash.missing_context'));
        }

        /** @var \App\Models\Platform\User $user */
        $user = Auth::user();

        if ($supplierCatalog->punchout_protocol === PunchoutProtocol::Ids) {
            try {
                $fields = IdsConnectRequest::formFields(
                    IdsConnectAction::ReceiveCart,
                    hookUrl: route('oci-carts.ids-return', $handoff->issueHook($supplierCatalog, $warehouse, $user)),
                    customerNumber: $supplierCatalog->punchout_customer_number,
                    userName: $supplierCatalog->punchout_username,
                    password: $supplierCatalog->punchout_password,
                );
            } catch (InvalidArgumentException) {
                return redirect()->route('supplier-catalogs.show', $supplierCatalog)->with('error', __('procurement.ids.flash.hook_too_long'));
            }

            return view('supplier-catalogs.punchout', ['source' => $supplierCatalog, 'fields' => $fields, 'multipart' => true]);
        }

        // Quelle als ID (kein Sqid am Modell): die HMAC-Signatur der URL
        // verhindert Manipulation/Enumeration.
        $hookUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute('oci-carts.return', now()->addHours(2), [
            'source' => $supplierCatalog->id,
            'warehouse' => $warehouse->sqid,
            'user' => $user->sqid,
        ]);

        return view('supplier-catalogs.punchout', [
            'source' => $supplierCatalog,
            'fields' => [
                'USERNAME' => (string) $supplierCatalog->punchout_username,
                'PASSWORD' => (string) $supplierCatalog->punchout_password,
                'HOOK_URL' => $hookUrl,
                'OCI_VERSION' => '4.0',
                'RETURNTARGET' => '_top',
            ],
            'multipart' => false,
        ]);
    }

    /**
     * Artikelseite im IDS-Shop öffnen (Aktion ADL, MVP-1071) — ohne
     * Rücksprung; bestellt wird über den Warenkorb-Absprung.
     */
    public function shopDeepLink(SupplierCatalogItem $catalogItem): \Illuminate\Contracts\View\View {
        $this->canManage();
        $this->assertSameOrganization($catalogItem);
        $source = SupplierCatalogSource::query()->find($catalogItem->supplier_catalog_source_id);
        abort_unless($source instanceof SupplierCatalogSource && $source->hasPunchout() && $source->punchout_protocol === PunchoutProtocol::Ids, 404);

        return view('supplier-catalogs.punchout', [
            'source' => $source,
            'fields' => IdsConnectRequest::formFields(
                IdsConnectAction::ArticleDeepLink,
                customerNumber: $source->punchout_customer_number,
                userName: $source->punchout_username,
                password: $source->punchout_password,
                articleNumber: (string) $catalogItem->external_no,
            ),
            'multipart' => true,
        ]);
    }

    /**
     * Open Masterdata (MVP-1072): Zugang aus dem Formular — leere Geheimnisse
     * behalten die gespeicherten, ein anderes Format verwirft den Zugang.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $existing
     * @return array<string, mixed>|null
     */
    private function omdConfig(array $data, ?array $existing): ?array {
        if (($data['format'] ?? '') !== CatalogSourceFormat::OpenMasterdata->value) {
            return null;
        }
        $input = (array) ($data['omd'] ?? []);
        foreach (['client_secret', 'password'] as $secret) {
            if (trim((string) ($input[$secret] ?? '')) === '') {
                $input[$secret] = $existing[$secret] ?? '';
            }
        }

        return OpenMasterdataConfig::fromArray($input)->toArray();
    }

    /**
     * Artikelabfrage beim Großhändler (MVP-1072) aus der Suchmaske der Quelle.
     *
     * @return array<string, mixed>|null
     */
    private function omdLookup(Request $request, SupplierCatalogSource $source): ?array {
        if ($source->format !== CatalogSourceFormat::OpenMasterdata) {
            return null;
        }
        $lookup = [
            'configured' => $source->hasOpenMasterdata(),
            'by' => (string) $request->query('omd_by', OpenMasterdataService::BY_SUPPLIER_PID),
            'value' => trim((string) $request->query('omd_value', '')),
            'manufacturer_id' => trim((string) $request->query('omd_manufacturer_id', '')),
            'manufacturer_id_type' => trim((string) $request->query('omd_manufacturer_id_type', 'GLN')),
            'error' => null,
            'product' => null,
            'record' => [],
            'item' => null,
        ];
        if ($lookup['value'] === '') {
            return $lookup;
        }
        try {
            $lookup = array_merge($lookup, app(OpenMasterdataService::class)->lookup($source, $lookup['by'], $lookup['value'], $lookup['manufacturer_id'], $lookup['manufacturer_id_type']));
        } catch (OpenMasterdataException $e) {
            $lookup['error'] = (string) __('procurement.omd.error.' . $e->reason);
        }

        return $lookup;
    }

    /** Abgefragten Artikel in den Katalog übernehmen bzw. nachführen (MVP-1072). */
    public function omdAdopt(Request $request, SupplierCatalogSource $supplierCatalog, OpenMasterdataService $service): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);
        $data = $request->validate([
            'omd_by' => ['required', Rule::in([OpenMasterdataService::BY_SUPPLIER_PID, OpenMasterdataService::BY_GTIN, OpenMasterdataService::BY_MANUFACTURER])],
            'omd_value' => ['required', 'string', 'max:100'],
            'omd_manufacturer_id' => ['required_if:omd_by,manufacturer', 'nullable', 'string', 'max:100'],
            'omd_manufacturer_id_type' => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $item = $service->adopt($supplierCatalog, $data['omd_by'], $data['omd_value'], $data['omd_manufacturer_id'] ?? null, $data['omd_manufacturer_id_type'] ?? null);
        } catch (OpenMasterdataException $e) {
            return redirect()->route('supplier-catalogs.show', $supplierCatalog)->with('error', __('procurement.omd.error.' . $e->reason));
        }

        return redirect()->route('supplier-catalogs.show', [$supplierCatalog, 'q' => $item->external_no])
            ->with('success', __('procurement.omd.flash.adopted', ['no' => $item->external_no]));
    }

    /** Preise und Verfügbarkeit der geführten Artikel beim Großhändler nachfragen (MVP-1072). */
    public function omdRefresh(SupplierCatalogSource $supplierCatalog, OpenMasterdataService $service): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);

        try {
            $summary = $service->refreshPrices($supplierCatalog, 100);
        } catch (OpenMasterdataException $e) {
            return back()->with('error', __('procurement.omd.error.' . $e->reason));
        }

        return back()->with($summary['failed'] > 0 ? 'warning' : 'success', __('procurement.omd.flash.refreshed', $summary));
    }

    /**
     * Liest eine hochgeladene shopinfo.xml und leitet Mapping-Vorschlag,
     * Encoding/Delimiter sowie den Katalog-Download-Hinweis ab (MVP-092). Die
     * URL wird nicht verfolgt — nur angezeigt; Mapping wird zur Vorbefüllung
     * der Importmaske gemerkt.
     */
    public function discoverShopinfo(Request $request, SupplierCatalogSource $supplierCatalog, ShopinfoParser $parser): RedirectResponse {
        $this->canManage();
        $this->assertSameOrganization($supplierCatalog);
        $request->validate(['shopinfo' => ['required', 'file', 'max:4096']]);

        $content = File::read((string) $request->file('shopinfo')?->getRealPath());
        try {
            $discovery = $parser->parse($content);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        $changes = [];
        if (! empty($discovery['delimiter'])) {
            $changes['delimiter'] = substr((string) $discovery['delimiter'], 0, 4);
        }
        if (! empty($discovery['charset'])) {
            $changes['encoding'] = substr((string) $discovery['charset'], 0, 32);
        }
        if ($discovery['mapping'] !== []) {
            $changes['mapping'] = $discovery['mapping']; // persistiert für automatischen Abruf
        }
        if ($changes !== []) {
            $supplierCatalog->forceFill($changes)->save();
        }

        return back()
            ->with('success', __('procurement.catalog.shopinfo.flash.discovered', ['count' => count($discovery['mapping'])]))
            ->with('shopinfo_mapping', $discovery['mapping'])
            ->with('shopinfo_url', $discovery['catalog_url']);
    }

    /**
     * Baut das CSV-Mapping (Zielfeld => Spaltenname) aus dem Request.
     *
     * @return array<string, string>
     */
    private function mappingFromRequest(Request $request): array {
        /** @var array<string, string> $raw */
        $raw = (array) $request->input('mapping', []);
        $mapping = [];
        foreach (self::MAPPING_FIELDS as $field) {
            $column = trim((string) ($raw[$field] ?? ''));
            if ($column !== '') {
                $mapping[$field] = $column;
            }
        }

        // Freie Zusatzattribute (MVP-541): Code wird geslugt und auf die Länge
        // der Options-Codes (article_option_definitions.code, 40) gekappt.
        /** @var array<int, array{code?: string, column?: string}> $attrRows */
        $attrRows = (array) $request->input('mapping_attr', []);
        foreach ($attrRows as $rowInput) {
            $code = \Illuminate\Support\Str::slug((string) ($rowInput['code'] ?? ''), '_');
            $column = trim((string) ($rowInput['column'] ?? ''));
            if ($code === '' || $column === '') {
                continue;
            }
            $mapping['attr.' . mb_substr($code, 0, 40)] = $column;
        }

        return $mapping;
    }

    private function canView(): void {
        abort_unless((Auth::user()?->can(P::InventoryViewAny->value) ?? false) || (Auth::user()?->can(P::InventoryPost->value) ?? false), 403);
    }

    private function canManage(): void {
        Gate::authorize(P::InventoryPost->value);
    }
}
