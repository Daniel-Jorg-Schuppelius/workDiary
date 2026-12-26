<?php
/*
 * Created on   : Sun Jun 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BillOfQuantityController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Gaeb;

use App\Enums\Gaeb\{BoqItemStatus, BoqItemType, BoqProgressSource, GaebPhase};
use App\Enums\User\Permission as P;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Article\Article;
use App\Models\Diary\DiaryEntry;
use App\Models\Gaeb\{BillOfQuantity, BoqItem, BoqItemProgress};
use App\Models\Material\{Material, MaterialUsage};
use App\Models\Project\Project;
use App\Models\Protocol\Protocol;
use App\Services\Gaeb\{BoqCostingService, BoqExportService, BoqImportConflictException, BoqProgressService, BoqWorkflowException, BoqWorkflowService, GaebImportService};
use App\Support\{ErrorText, MorphMap, SqidEncoder};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\Helper\FileSystem\File;
use ERechnungToolkit\Enums\GaebFormat;
use ERechnungToolkit\Exceptions\TakeoffRecordException;
use ERechnungToolkit\Helper\Gaeb\GaebCharset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * GAEB-Leistungsverzeichnisse (Feature 049, MVP-081..085): LV-Übersicht,
 * Detailansicht, GAEB-Import mit Preflight, Aufmaß/Fortschritt, Verknüpfung,
 * LV-Workflow (Status/Nachtrag/Restleistung) und GAEB-Export. Modul-Gating über
 * `bill-of-quantities.*` → module.bau; lesen mit project.viewAny, ändern mit
 * project.update, importieren mit project.import.
 */
class BillOfQuantityController extends Controller {
    use \App\Http\Controllers\Reporting\Concerns\WritesReportCsv;

    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly GaebImportService $importer,
        private readonly BoqProgressService $progressService,
        private readonly BoqWorkflowService $workflow,
        private readonly BoqCostingService $costing,
        private readonly BoqExportService $exportService,
    ) {}

    public function index(): View {
        $this->canView();

        return view('bill-of-quantities.index', [
            'bills' => BillOfQuantity::query()
                ->with('project:id,name')
                ->withCount('items')
                ->orderByDesc('id')
                ->paginate(25),
        ]);
    }

    public function show(BillOfQuantity $billOfQuantity): View {
        $this->canView();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $billOfQuantity->load([
            'project:id,name',
            'items' => fn ($q) => $q->orderBy('position'),
            'items.section:id,reference_no,label',
            'items.progress',
            'items.mappings.mappable',
        ]);

        return view('bill-of-quantities.show', [
            'bill' => $billOfQuantity,
            'imports' => $billOfQuantity->imports()->orderByDesc('id')->limit(20)->get(),
            'costing' => $this->costing->summarize($billOfQuantity),
            'remaining' => $this->workflow->remainingItems($billOfQuantity),
            'canManage' => Auth::user()?->can(P::ProjectUpdate->value) ?? false,
            'billStatuses' => BoqItemStatus::cases(),
        ]);
    }

    /**
     * Dialog der Fortschrittsmeldung mit Bezug auf Materialverbrauch oder
     * Protokoll des Projekts und den bisherigen Meldungen (MVP-1582).
     */
    public function progressForm(BoqItem $boqItem): View {
        $this->canManage();
        abort_unless($boqItem->organization_id === $this->currentOrganization()->id, 404);

        return view('bill-of-quantities._progress_dialog', [
            'item' => $boqItem,
            'entries' => $boqItem->progress()->with(['materialUsage', 'protocol'])->orderByDesc('captured_at')->limit(50)->get(),
            'materialUsages' => $this->assignableMaterialUsages($boqItem)->get(),
            'protocols' => $this->projectProtocols($boqItem)?->orderByDesc('occurred_at')->limit(200)->get() ?? collect(),
        ]);
    }

    /** MVP-083: Aufmaß-/Fortschrittsmeldung zu einer Position erfassen. */
    public function recordProgress(Request $request, BoqItem $boqItem): RedirectResponse {
        $this->canManage();
        abort_unless($boqItem->organization_id === $this->currentOrganization()->id, 404);

        $validated = $request->validate([
            'quantity' => ['required', 'numeric'],
            'source' => ['nullable', 'string'],
            'note' => ['nullable', 'string', 'max:500'],
            'material_usage' => ['nullable', 'string'],
            'protocol' => ['nullable', 'string'],
        ]);

        // MVP-1582: der Bezug bestimmt die Quelle — ein Etikett ohne Beleg gibt es für diese beiden nicht mehr.
        $usageId = null;
        $protocolId = null;
        if (! empty($validated['material_usage'])) {
            $usageId = $this->assignableMaterialUsages($boqItem)
                ->whereKey(app(SqidEncoder::class)->decode(MaterialUsage::class, (string) $validated['material_usage']))
                ->value('id');
            if ($usageId === null) {
                throw ValidationException::withMessages(['material_usage' => __('gaeb.progress.error.material_usage')]);
            }
        }
        if (! empty($validated['protocol'])) {
            $protocolId = $this->projectProtocols($boqItem)
                ?->whereKey(app(SqidEncoder::class)->decode(Protocol::class, (string) $validated['protocol']))
                ->value('id');
            if ($protocolId === null) {
                throw ValidationException::withMessages(['protocol' => __('gaeb.progress.error.protocol')]);
            }
        }
        $source = match (true) {
            $usageId !== null => BoqProgressSource::Material,
            $protocolId !== null => BoqProgressSource::Protocol,
            default => BoqProgressSource::tryFrom((string) ($validated['source'] ?? 'manual')) ?? BoqProgressSource::Manual,
        };
        if ($usageId !== null && $protocolId !== null) {
            throw ValidationException::withMessages(['protocol' => __('gaeb.progress.error.one_reference')]);
        }
        if (in_array($source, [BoqProgressSource::Material, BoqProgressSource::Protocol], true) && $usageId === null && $protocolId === null) {
            throw ValidationException::withMessages(['source' => __('gaeb.progress.error.reference_required')]);
        }

        $this->progressService->record($boqItem, (string) $validated['quantity'], [
            'source' => $source,
            'material_usage_id' => $usageId !== null ? (int) $usageId : null,
            'protocol_id' => $protocolId !== null ? (int) $protocolId : null,
            'note' => $validated['note'] ?? null,
            'created_by' => Auth::user()?->id,
        ]);

        return back()->with('success', __('gaeb.progress.flash.recorded'));
    }

    /**
     * Materialverbrauch des LV-Projekts, der noch keiner Position zugeordnet
     * ist: die Auswertung rechnet einen Verbrauch nur bei eindeutigem Ziel zu.
     *
     * @return Builder<MaterialUsage>
     */
    private function assignableMaterialUsages(BoqItem $boqItem): Builder {
        $projectId = $boqItem->billOfQuantity?->project_id;

        return MaterialUsage::query()
            ->with('material:id,name')
            ->whereHas('timesheet', fn (Builder $q) => $q->where('project_id', $projectId ?? 0))
            ->whereNotIn('id', BoqItemProgress::query()->whereNotNull('material_usage_id')->select('material_usage_id'))
            ->orderByDesc('id')
            ->limit(200);
    }

    /**
     * Protokolle des LV-Projekts (am Projekt oder an einem seiner Einträge);
     * null ohne Projekt oder ohne Leserecht auf Protokolle.
     *
     * @return Builder<Protocol>|null
     */
    private function projectProtocols(BoqItem $boqItem): ?Builder {
        $projectId = $boqItem->billOfQuantity?->project_id;
        if ($projectId === null || ! Gate::allows('viewAny', Protocol::class)) {
            return null;
        }

        return Protocol::query()->where(function (Builder $q) use ($projectId): void {
            $q->where(fn (Builder $own) => $own
                ->where('subject_type', MorphMap::alias(Project::class))
                ->where('subject_id', $projectId))
                ->orWhere(fn (Builder $viaEntry) => $viaEntry
                    ->where('subject_type', MorphMap::alias(DiaryEntry::class))
                    ->whereIn('subject_id', DiaryEntry::query()->where('project_id', $projectId)->select('id')));
        });
    }

    /** Dialog zum Verknüpfen; Artikel und Material werden erst beim Öffnen geladen (Vollscan 2026-10-21). */
    public function mappingForm(BoqItem $boqItem): View {
        $this->canManage();
        abort_unless($boqItem->organization_id === $this->currentOrganization()->id, 404);

        return view('bill-of-quantities._mapping_dialog', [
            'item' => $boqItem,
            'articles' => Article::query()->orderBy('name')->get(['id', 'name', 'number']),
            'materials' => Material::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit']),
        ]);
    }

    /** MVP-083: LV-Position mit Artikel/Material verknüpfen. */
    public function addMapping(Request $request, BoqItem $boqItem): RedirectResponse {
        $this->canManage();
        abort_unless($boqItem->organization_id === $this->currentOrganization()->id, 404);

        $validated = $request->validate([
            'target_type' => ['nullable', 'in:article,material'],
            'target' => ['required', 'string'],
            'factor' => ['nullable', 'numeric'],
        ]);

        // Der Dialog sendet „typ:sqid“ in einem Feld, die API Typ und Sqid getrennt.
        $type = $validated['target_type'] ?? null;
        $target = (string) $validated['target'];
        if (str_contains($target, ':')) {
            [$type, $target] = explode(':', $target, 2);
        }
        abort_unless(in_array($type, ['article', 'material'], true), 422);

        $class = $type === 'article' ? Article::class : Material::class;
        $targetId = app(SqidEncoder::class)->decode($class, $target);
        abort_unless($targetId !== null && $class::query()->whereKey($targetId)->exists(), 422);

        $boqItem->mappings()->updateOrCreate(
            // Typspalte trägt den Alias (Morph-Map); die Leser vergleichen damit (Vollscan 2026-10-21).
            ['mappable_type' => MorphMap::alias($class), 'mappable_id' => $targetId],
            ['organization_id' => $boqItem->organization_id, 'factor' => (string) ($validated['factor'] ?? '1'), 'created_by' => Auth::user()?->id],
        );

        return back()->with('success', __('gaeb.mapping.flash.linked'));
    }

    /** MVP-084: Status einer einzelnen Position ändern. */
    public function transitionItem(Request $request, BoqItem $boqItem): RedirectResponse {
        $this->canManage();
        abort_unless($boqItem->organization_id === $this->currentOrganization()->id, 404);

        $validated = $request->validate(['status' => ['required', 'string']]);
        $to = BoqItemStatus::tryFrom((string) $validated['status']);
        abort_unless($to !== null, 422);

        try {
            $this->workflow->transitionItem($boqItem, $to);
        } catch (BoqWorkflowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('gaeb.workflow.flash.item_updated'));
    }

    /** MVP-084: Status des gesamten LV ändern. */
    public function transition(Request $request, BillOfQuantity $billOfQuantity): RedirectResponse {
        $this->canManage();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $validated = $request->validate(['status' => ['required', 'string']]);
        $to = BoqItemStatus::tryFrom((string) $validated['status']);
        abort_unless($to !== null, 422);

        try {
            $this->workflow->transitionBill($billOfQuantity, $to);
        } catch (BoqWorkflowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('gaeb.workflow.flash.bill_updated'));
    }

    /** MVP-084: Nachtrag als eigene LV-Position anlegen. */
    public function addAddendum(Request $request, BillOfQuantity $billOfQuantity): RedirectResponse {
        $this->canManage();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $validated = $request->validate([
            'reference_no' => ['required', 'string', 'max:60'],
            'short_text' => ['nullable', 'string', 'max:500'],
            'quantity' => ['nullable', 'numeric'],
            'unit' => ['nullable', 'string', 'max:16'],
            'unit_price' => ['nullable', 'numeric'],
        ]);

        abort_if(
            $billOfQuantity->items()->where('reference_no', $validated['reference_no'])->exists(),
            422,
        );

        $this->workflow->createAddendum($billOfQuantity, [
            'reference_no' => (string) $validated['reference_no'],
            'short_text' => $validated['short_text'] ?? null,
            'quantity' => isset($validated['quantity']) ? (string) $validated['quantity'] : null,
            'unit' => $validated['unit'] ?? null,
            'unit_price' => isset($validated['unit_price']) ? (string) $validated['unit_price'] : null,
            'type' => BoqItemType::Standard,
            'created_by' => Auth::user()?->id,
        ]);

        return back()->with('success', __('gaeb.workflow.flash.addendum_added'));
    }

    /** MVP-085: GAEB-DA-XML-Export eines LV-Stands herunterladen. */
    /**
     * Preisspiegel (MVP-620): mehrere Angebote zu dieser Ausschreibung
     * nebeneinander. Gekennzeichnet wird, nicht gewertet — die Vergabeordnung
     * verlangt bei ungewöhnlich niedrigen Angeboten Aufklärung.
     */
    public function priceComparison(BillOfQuantity $billOfQuantity, \App\Services\Gaeb\PriceComparisonService $comparison): View {
        $this->canView();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        return view('bill-of-quantities.price-comparison', [
            'bill' => $billOfQuantity,
            'comparison' => $comparison->compare($billOfQuantity),
        ]);
    }

    /**
     * Kostengruppen-Auswertung (Feature 109, MVP-642): Summen je Kostengruppe
     * über Positionen und Teilmengen.
     *
     * Der Anteil **ohne Zuordnung** steht immer mit in der Tabelle — ein
     * stillschweigend auf null gesetzter Rest machte die Auswertung wertlos.
     */
    public function costGroups(Request $request, BillOfQuantity $billOfQuantity, \App\Services\Gaeb\CostGroupReportService $report): View|Response {
        $this->canView();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        // „alle" ist keine vierte Ebene, sondern die Sicht auf alle drei
        // ineinander (MVP-648).
        $pivot = $request->query('level') === 'all';
        $level = (int) $request->integer('level', 2);
        $level = in_array($level, [1, 2, 3], true) ? $level : 2;

        // Export derselben Zahlen (MVP-644): Wer die Auswertung weiterreicht,
        // soll nicht abtippen müssen.
        if (in_array($request->query('export'), ['csv', 'xlsx'], true)) {
            return $this->exportCostGroups($billOfQuantity, $report, $level, $request, $pivot);
        }

        return view('bill-of-quantities.cost-groups', [
            'bill' => $billOfQuantity,
            'report' => $report->forBill($billOfQuantity, null, $level),
            'pivot' => $pivot ? $report->pivot($billOfQuantity) : null,
            // Kostenverfolgung (MVP-643) steht auf derselben Seite: Wer die
            // Summe je Gruppe liest, will als Nächstes wissen, was davon
            // ausgeführt ist.
            'lifecycle' => $report->lifecycle($billOfQuantity, null, $level),
            'level' => $level,
        ]);
    }

    /**
     * Kalkulationsdaten (Feature 109, MVP-647): **EKT und GKT** je Kostenart
     * und je Position, dazu der Abgleich mit dem angebotenen Preis.
     *
     * Die Differenz ist der eigentliche Zweck: Eine Kalkulation, die vom
     * Positionsbetrag abweicht, ist entweder unvollständig übertragen oder
     * bewusst korrigiert worden — beides muss sichtbar sein.
     */
    public function calculationData(Request $request, BillOfQuantity $billOfQuantity, \App\Services\Gaeb\BoqCalculationDataService $service): View|Response {
        $this->canView();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $report = $service->forBill($billOfQuantity);

        if (in_array($request->query('export'), ['csv', 'xlsx'], true)) {
            return $this->exportCalculationData($billOfQuantity, $report, $request);
        }

        return view('bill-of-quantities.calculation-data', [
            'bill' => $billOfQuantity,
            'report' => $report,
            // Zuschlagspositionen mit eigenen Ansätzen sind ein Formatverstoß
            // (X52) - er wird benannt, nicht bereinigt.
            'markupWithApproaches' => $service->markupItemsWithApproaches($billOfQuantity),
        ]);
    }

    /**
     * @param  array{items: list<array{item: BoqItem, ekt: float, gkt: float, calculated: float, offered: float|null, delta: float|null}>, byCostType: list<array{key: string, description: string|null, ekt: float, gkt: float, total: float}>, ekt: float, gkt: float, calculated: float, offered: float, delta: float, unpriced: int, currency: string}  $report
     */
    private function exportCalculationData(BillOfQuantity $bill, array $report, Request $request): Response {
        /** @var list<list<string|int|float|null>> $rows */
        $rows = [[
            (string) __('Block'), (string) __('Schlüssel'), (string) __('Bezeichnung'),
            (string) __('EKT'), (string) __('GKT'), (string) __('Kalkuliert'),
            (string) __('Angeboten'), (string) __('Differenz'),
        ]];

        foreach ($report['byCostType'] as $row) {
            $rows[] = [
                (string) __('Kostenarten'), $row['key'], $row['description'],
                NumberHelper::toGermanFormat($row['ekt'], 2),
                NumberHelper::toGermanFormat($row['gkt'], 2),
                NumberHelper::toGermanFormat($row['total'], 2), '', '',
            ];
        }

        foreach ($report['items'] as $row) {
            $rows[] = [
                (string) __('Positionen'), $row['item']->reference_no, $row['item']->short_text,
                NumberHelper::toGermanFormat($row['ekt'], 2),
                NumberHelper::toGermanFormat($row['gkt'], 2),
                NumberHelper::toGermanFormat($row['calculated'], 2),
                $row['offered'] === null ? '' : NumberHelper::toGermanFormat($row['offered'], 2),
                $row['delta'] === null ? '' : NumberHelper::toGermanFormat($row['delta'], 2),
            ];
        }

        return $this->csvWithMetadata(
            $rows,
            'kalkulationsdaten_' . $bill->sqid . '.csv',
            'boq.calculation_data',
            ['bill' => $bill->sqid],
            $request,
        );
    }

    /**
     * Zuordnungs-Oberfläche (Feature 109, MVP-639): Kostengruppe je Position
     * setzen, einzeln oder für eine Auswahl.
     *
     * Der Filter „ohne Kostengruppe" ist der eigentliche Arbeitsmodus — was
     * bereits zugeordnet ist, muss niemand ansehen.
     */
    public function catalogAssignment(Request $request, BillOfQuantity $billOfQuantity, \App\Services\Gaeb\CatalogAssignmentService $assignments): View {
        $this->canView();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $catalog = $assignments->costGroupCatalog($billOfQuantity);
        $onlyUnassigned = $request->boolean('unassigned');
        // Drill-down aus der Auswertung (MVP-642): Wer eine Summe anklickt,
        // will die Positionen dahinter sehen - auf derselben Gliederungsebene,
        // auf der er sie gelesen hat.
        $code = trim($request->string('code')->toString());

        $query = BoqItem::query()
            ->where('bill_of_quantity_id', $billOfQuantity->id)
            // Teilmengen samt ihren Zuordnungen mitladen (MVP-639): Eine
            // aufgeteilte Position wird je Teilmenge zugeordnet, nicht als
            // Ganzes — sonst landet der ganze Betrag in einer Gruppe, in die
            // er nur zum Teil gehört.
            ->with(['catalogAssignments', 'section', 'quantitySplits.catalogAssignments'])
            ->orderBy('reference_no');

        if ($catalog !== null && $code !== '') {
            // Die Auswertung fasst auf Ebene 1 und 2 zusammen; wer „310"
            // anklickt, meint auch 311 und 312. Verglichen wird deshalb auf
            // Präfix — ohne die auffüllenden Nullen der Ebene.
            $prefix = rtrim($code, '0');
            $prefix = $prefix === '' ? $code : $prefix;

            $query->whereHas('catalogAssignments', static function ($q) use ($catalog, $prefix): void {
                $q->where('catalog_key', $catalog->catalog_key)
                    ->whereLikeEscaped('code', $prefix, 'prefix');
            });
        }

        if ($catalog !== null && $onlyUnassigned) {
            $query->whereDoesntHave('catalogAssignments', static function ($q) use ($catalog): void {
                $q->where('catalog_key', $catalog->catalog_key);
            });
        }

        return view('bill-of-quantities.catalog-assignment', [
            'bill' => $billOfQuantity,
            'catalog' => $catalog,
            'options' => $catalog === null ? [] : $assignments->options($catalog),
            'items' => $query->paginate(50)->withQueryString(),
            'onlyUnassigned' => $onlyUnassigned,
            'code' => $code,
            'canManage' => Gate::allows(P::ProjectUpdate->value),
        ]);
    }

    /**
     * Zuordnung einer **Teilmenge** setzen oder entfernen (MVP-639).
     *
     * Sie schlägt in der Auswertung die Zuordnung der Position — deshalb hat
     * sie eine eigene Aktion und wird nicht über die Position mitgesetzt.
     */
    public function assignSplitCatalog(Request $request, \App\Models\Gaeb\BoqItemQuantitySplit $split, \App\Services\Gaeb\CatalogAssignmentService $assignments): RedirectResponse {
        $this->canManage();
        abort_unless($split->organization_id === $this->currentOrganization()->id, 404);

        $bill = $split->item?->billOfQuantity;
        $catalog = $bill === null ? null : $assignments->costGroupCatalog($bill);
        if ($catalog === null) {
            return back()->with('error', __('Kein Kostengruppenkatalog im Leistungsverzeichnis.'));
        }

        $data = $request->validate(['code' => ['nullable', 'string', 'max:40']]);

        try {
            $assignments->assign($split, $catalog, $data['code'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('Zuordnung gespeichert.'));
    }

    /** Zuordnung einer einzelnen Position setzen oder entfernen. */
    public function assignCatalog(Request $request, BoqItem $boqItem, \App\Services\Gaeb\CatalogAssignmentService $assignments): RedirectResponse {
        $this->canManage();
        abort_unless($boqItem->organization_id === $this->currentOrganization()->id, 404);

        $bill = $boqItem->billOfQuantity;
        $catalog = $bill === null ? null : $assignments->costGroupCatalog($bill);
        if ($catalog === null) {
            return back()->with('error', __('Kein Kostengruppenkatalog im Leistungsverzeichnis.'));
        }

        $data = $request->validate(['code' => ['nullable', 'string', 'max:40']]);

        try {
            $assignments->assign($boqItem, $catalog, $data['code'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('Zuordnung gespeichert.'));
    }

    /** Massenzuordnung über die Positionsauswahl. */
    public function assignCatalogBulk(Request $request, BillOfQuantity $billOfQuantity, \App\Services\Gaeb\CatalogAssignmentService $assignments): RedirectResponse {
        $this->canManage();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $catalog = $assignments->costGroupCatalog($billOfQuantity);
        if ($catalog === null) {
            return back()->with('error', __('Kein Kostengruppenkatalog im Leistungsverzeichnis.'));
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['string'],
        ]);

        $ids = [];
        foreach ($data['items'] as $sqid) {
            $id = app(SqidEncoder::class)->decode(BoqItem::class, $sqid);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        // Der Org-Scope liegt am Modell; die LV-Bindung wird zusätzlich
        // geprüft, damit keine fremde Position mitläuft.
        $items = BoqItem::query()
            ->whereKey($ids)
            ->where('bill_of_quantity_id', $billOfQuantity->id)
            ->get();

        try {
            $count = $assignments->assignMany($items, $catalog, $data['code'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', trans_choice(':count Position zugeordnet.|:count Positionen zugeordnet.', $count));
    }

    /**
     * Vorschlagsregeln auf ein Verzeichnis anwenden (MVP-640).
     *
     * Der Lauf füllt **nur Lücken**: Was importiert oder von Hand gesetzt ist,
     * bleibt unangetastet.
     */
    public function applyCatalogRules(BillOfQuantity $billOfQuantity, \App\Services\Gaeb\CatalogSuggestionService $suggestions): RedirectResponse {
        $this->canManage();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $result = $suggestions->apply($billOfQuantity);

        return back()->with('success', __(':applied Vorschläge gesetzt, :skipped Positionen unverändert.', [
            'applied' => $result['applied'],
            'skipped' => $result['skipped'],
        ]));
    }

    /**
     * Kostengruppen-Auswertung als CSV/XLSX (MVP-644).
     *
     * Beide Blöcke in einer Datei: die Summen und die Verfolgung. Getrennte
     * Dateien zwängen dazu, sie außerhalb wieder zusammenzufügen.
     */
    private function exportCostGroups(BillOfQuantity $bill, \App\Services\Gaeb\CostGroupReportService $report, int $level, Request $request, bool $pivot = false): Response {
        if ($pivot) {
            return $this->exportCostGroupPivot($bill, $report, $request);
        }

        $summary = $report->forBill($bill, null, $level);
        $lifecycle = $report->lifecycle($bill, null, $level);

        /** @var list<list<string|int|float|null>> $rows */
        $rows = [[
            (string) __('Block'), (string) __('Kostengruppe'), (string) __('Bezeichnung'),
            (string) __('Summe'), (string) __('Anteil'), (string) __('LV-Ansatz'),
            (string) __('Nachträge'), (string) __('Aufgemessen'), (string) __('Rest'),
        ]];

        foreach ($summary['rows'] as $row) {
            $rows[] = [
                (string) __('Summen'), $row['code'], $row['label'],
                NumberHelper::toGermanFormat($row['amount'], 2),
                NumberHelper::toGermanFormat($row['share'], 1), '', '', '', '',
            ];
        }
        $rows[] = [
            (string) __('Summen'), '', (string) __('Ohne Zuordnung'),
            NumberHelper::toGermanFormat($summary['unassigned'], 2), '', '', '', '', '',
        ];

        foreach ($lifecycle['rows'] as $row) {
            $rows[] = [
                (string) __('Kostenverfolgung'), $row['code'], $row['label'], '', '',
                NumberHelper::toGermanFormat($row['boq'], 2),
                NumberHelper::toGermanFormat($row['addenda'], 2),
                NumberHelper::toGermanFormat($row['executed'], 2),
                NumberHelper::toGermanFormat($row['remaining'], 2),
            ];
        }

        return $this->csvWithMetadata(
            $rows,
            'kostengruppen_' . $bill->sqid . '.csv',
            'boq.cost_groups',
            ['bill' => $bill->sqid, 'level' => $level],
            $request,
        );
    }

    /**
     * Pivot-Ausgabe (MVP-648): der Baum flach, jede Zeile mit ihrer Ebene.
     *
     * Eingerückte Nummern wären in einer Tabellenkalkulation nicht filterbar —
     * die Ebenenspalte ist es.
     */
    private function exportCostGroupPivot(BillOfQuantity $bill, \App\Services\Gaeb\CostGroupReportService $report, Request $request): Response {
        $tree = $report->pivot($bill);

        /** @var list<list<string|int|float|null>> $rows */
        $rows = [[
            (string) __('Ebene'), (string) __('Kostengruppe'), (string) __('Bezeichnung'),
            (string) __('Summe'), (string) __('Anteil'),
        ]];

        $walk = function (array $nodes) use (&$walk, &$rows): void {
            foreach ($nodes as $node) {
                $rows[] = [
                    $node['level'], $node['code'], $node['label'],
                    NumberHelper::toGermanFormat($node['amount'], 2),
                    NumberHelper::toGermanFormat($node['share'], 1),
                ];
                $walk($node['children']);
            }
        };
        $walk($tree['rows']);

        $rows[] = [
            1, '', (string) __('Ohne Zuordnung'),
            NumberHelper::toGermanFormat($tree['unassigned'], 2), '',
        ];

        return $this->csvWithMetadata(
            $rows,
            'kostengruppen_pivot_' . $bill->sqid . '.csv',
            'boq.cost_groups',
            ['bill' => $bill->sqid, 'level' => 'all'],
            $request,
        );
    }

    /**
     * Kostenermittlung aus dem LV-Stand erzeugen und als X51 ausgeben
     * (Feature 109, MVP-646).
     *
     * Erzeugt werden nur **Kostenanschlag** und **Kostenfeststellung** — für
     * Schätzung und Berechnung fehlt WorkDiary die Datengrundlage (D5).
     */
    public function costEstimateExport(Request $request, BillOfQuantity $billOfQuantity, \App\Services\Gaeb\CostEstimateService $estimates): Response {
        $this->canManage();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $stage = (string) $request->query('stage', \App\Models\Costing\CostEstimate::STAGE_QUOTE);
        abort_unless(in_array($stage, [
            \App\Models\Costing\CostEstimate::STAGE_QUOTE,
            \App\Models\Costing\CostEstimate::STAGE_FINAL,
        ], true), 422);

        $estimate = $estimates->deriveFromBill($billOfQuantity, $stage, $this->actorOrFail());
        $xml = $estimates->export($estimate);

        return response($xml, 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => 'attachment; filename="Kostenermittlung-' . $billOfQuantity->sqid . '.x51"',
        ]);
    }

    /** Fremde Kostenermittlung als Budget übernehmen (MVP-646). */
    /** Dialog: fremde X51 als Kostenermittlung übernehmen (Vollscan 2026-10-21). */
    public function costEstimateImportForm(): View {
        $this->canImport();

        return view('bill-of-quantities._cost_estimate_import_dialog', [
            'projects' => Project::query()->orderBy('name')->limit(500)->get(['id', 'name', 'customer_id', 'foreign_customer_id']),
        ]);
    }

    public function costEstimateImport(Request $request, \App\Services\Gaeb\CostEstimateService $estimates): RedirectResponse {
        $this->canImport();

        $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'project' => ['nullable', 'string'],
        ]);

        $projectId = null;
        $raw = $request->input('project');
        if (is_string($raw) && $raw !== '') {
            $projectId = app(SqidEncoder::class)->decode(Project::class, $raw);
        }
        $project = $projectId === null ? null : Project::query()->find($projectId);

        try {
            $estimate = $estimates->import(
                File::read((string) $request->file('file')->getRealPath()),
                $this->currentOrganization()->id,
                $this->actorOrFail(),
                $project,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('Kostenermittlung „:name" übernommen (:count Elemente).', [
            'name' => $estimate->name,
            'count' => $estimate->items()->count(),
        ]));
    }

    private function actorOrFail(): \App\Models\Platform\User {
        $user = Auth::user();
        abort_unless($user instanceof \App\Models\Platform\User, 403);

        return $user;
    }

    /**
     * Ausgabenwechsel eines Kostengruppenkatalogs (MVP-641).
     *
     * Ohne `confirm` bleibt es bei der **Vorschau**: Ein Wechsel der Norm ist
     * eine fachliche Entscheidung, und die Lücken der Zuordnungstabelle sind
     * das Eigentliche — sie zeigen, wo jemand entscheiden muss.
     */
    public function catalogEdition(Request $request, BillOfQuantity $billOfQuantity, \App\Services\Gaeb\CatalogEditionMigrationService $migration, \App\Services\Gaeb\CatalogAssignmentService $assignments): View|RedirectResponse {
        $this->canView();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $catalog = $assignments->costGroupCatalog($billOfQuantity);
        $from = $catalog === null ? null : $assignments->registryFor($catalog);

        $targets = \App\Models\Catalog\CatalogRegistry::query()
            ->visibleFor($this->currentOrganization()->id)
            ->where('kind', \App\Models\Catalog\CatalogRegistry::KIND_COST_GROUP)
            ->where('active', true)
            ->when($from !== null, fn($q) => $q->whereKeyNot($from?->id))
            ->when($catalog?->lacksEdition() === true, fn($q) => $q->whereNotNull('gaeb_type'))
            ->orderBy('name')
            ->get();

        $to = null;
        $selected = $request->query('to');
        if (is_string($selected) && $selected !== '') {
            $id = app(SqidEncoder::class)->decode(\App\Models\Catalog\CatalogRegistry::class, $selected);
            $to = $id === null ? null : $targets->firstWhere('id', $id);
        }

        $preview = ($catalog !== null && $from !== null && $to !== null)
            ? $migration->preview($billOfQuantity, $catalog, $from, $to)
            : null;

        if ($request->boolean('confirm') && $catalog !== null && $from !== null && $to !== null) {
            $this->canManage();
            $result = $migration->apply($billOfQuantity, $catalog, $from, $to);

            return redirect()
                ->route('bill-of-quantities.cost-groups', $billOfQuantity)
                ->with('success', __(':changed Zuordnungen umgestellt, :unmapped ohne Entsprechung unverändert.', [
                    'changed' => $result['changed'],
                    'unmapped' => $result['unmapped'],
                ]));
        }

        if ($request->isMethod('POST') && $catalog !== null && $catalog->lacksEdition()) {
            $this->canManage();
            $edition = $targets->firstWhere('id', app(SqidEncoder::class)->decode(\App\Models\Catalog\CatalogRegistry::class, (string) $request->string('edition')));
            if ($edition === null) {
                return back()->withErrors(['edition' => (string) __('gaeb.catalog_edition.required')]);
            }
            $migration->assignFirst($catalog, $edition);

            return redirect()
                ->route('bill-of-quantities.catalog-assignment', $billOfQuantity)
                ->with('success', __('gaeb.catalog_edition.assigned', ['edition' => trim($edition->name . ' ' . $edition->edition)]));
        }

        return view('bill-of-quantities.catalog-edition', [
            'bill' => $billOfQuantity,
            'catalog' => $catalog,
            'from' => $from,
            'to' => $to,
            'targets' => $targets,
            'preview' => $preview,
            'canManage' => Gate::allows(P::ProjectUpdate->value),
        ]);
    }

    public function export(Request $request, BillOfQuantity $billOfQuantity): Response|RedirectResponse {
        $this->canView();
        abort_unless($billOfQuantity->organization_id === $this->currentOrganization()->id, 404);

        $requested = $request->query('phase');
        $phase = (is_string($requested) ? GaebPhase::tryFrom($requested) : null) ?? GaebPhase::Award;

        $wanted = $request->query('format');
        $format = is_string($wanted) ? GaebFormat::tryFrom($wanted) : null;

        $format ??= $this->exportService->sourceFormat($billOfQuantity);

        try {
            $result = $this->exportService->export($billOfQuantity, $phase, Auth::user()?->id, $format);
        } catch (TakeoffRecordException $e) {
            // Gekürzt ergäbe der Wert beim Empfänger eine andere Menge.
            return redirect()
                ->route('bill-of-quantities.show', $billOfQuantity)
                ->with('error', (string) __('gaeb.export.takeoff_refused', ['ref' => (string) $e->getItem(), 'row' => (string) $e->getRow()]));
        } catch (\InvalidArgumentException $e) {
            // Die alten Formate fassen nicht jede Ordnungszahl; gekürzt zeigte sie auf eine andere Position.
            throw_if($format === GaebFormat::DaXml, $e);
            report($e);

            return redirect()
                ->route('bill-of-quantities.show', $billOfQuantity)
                ->with('error', (string) __('gaeb.export.refused'));
        }

        // Endung und Inhaltstyp folgen dem geschriebenen Format, nicht der
        // Annahme, es sei XML: Ein GAEB-90-Export als „.x86" wäre schlicht
        // falsch benannt.
        $filename = sprintf(
            'LV-%s.%s',
            $billOfQuantity->sqid,
            $result['format'] === GaebFormat::Da11
                ? 'd11'
                : $result['format']->extensionPrefix() . $phase->value
        );

        return response($result['xml'], 200, [
            'Content-Type' => match (GaebCharset::codepage($result['format'])) {
                null => 'application/xml',
                'CP850' => 'text/plain; charset=ibm850',
                default => 'text/plain; charset=windows-1252',
            },
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function importForm(): View {
        $this->canImport();

        return view('bill-of-quantities.import', [
            'isDialog' => true,
            'projects' => Project::query()->orderBy('name')->limit(500)->get(['id', 'name', 'customer_id', 'foreign_customer_id']),
        ]);
    }

    public function import(Request $request): RedirectResponse {
        $this->canImport();

        $validated = $request->validate([
            // Alle drei GAEB-Familien: DA XML ist XML, GAEB 90 und 2000 sind
            // Textdateien — die Familie erkennt der Reader am Inhalt.
            'file' => ['required', 'file', 'max:20480', 'mimetypes:text/xml,application/xml,text/plain'],
            'project' => ['nullable', 'string'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $projectId = null;
        if (!empty($validated['project'])) {
            $projectId = app(SqidEncoder::class)->decode(Project::class, (string) $validated['project']);
            if ($projectId !== null) {
                abort_unless(
                    Project::query()->whereKey($projectId)->exists(),
                    422,
                );
            }
        }

        $content = File::read((string) $request->file('file')->getRealPath());
        $filename = (string) $request->file('file')->getClientOriginalName();

        try {
            $import = $this->importer->import($content, $filename, $this->currentOrganization()->id, [
                'project_id' => $projectId,
                'name' => $validated['name'] ?? null,
                'created_by' => Auth::user()?->id,
            ]);
        } catch (BoqImportConflictException $e) {
            return back()->with('error', __('gaeb.flash.conflict', ['refs' => implode(', ', $e->conflictingRefs)]));
        }

        if ($import->status->value === 'preflight_failed') {
            $errors = $import->preflight['errors'] ?? [];

            return back()
                ->with('error', __('gaeb.flash.preflight_failed', ['count' => count($errors)]))
                ->with('gaebErrors', $errors);
        }

        return redirect()
            ->route('bill-of-quantities.show', $import->billOfQuantity)
            ->with('success', __('gaeb.flash.imported', ['items' => $import->item_count]));
    }

    private function canView(): void {
        Gate::authorize(P::ProjectViewAny->value);
    }

    private function canImport(): void {
        Gate::authorize(P::ProjectImport->value);
    }

    private function canManage(): void {
        Gate::authorize(P::ProjectUpdate->value);
    }

    /** Fachbericht außerhalb der Auswertungen: Den Export deckt das Fachrecht der Seite (E28). */
    protected function exportNeedsReportPermission(): bool {
        return false;
    }
}
