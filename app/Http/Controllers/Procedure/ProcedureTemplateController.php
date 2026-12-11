<?php
/*
 * Created on   : Sun Jun 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ProcedureTemplateController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Procedure;

use App\Enums\Procedure\{ProcedureProofType, ProcedureRiskLevel, ProcedureStepType};
use App\Http\Controllers\Controller;
use App\Models\Article\Product;
use App\Models\Customer\Customer;
use App\Models\Hr\Qualification;
use App\Models\Platform\User;
use App\Models\Procedure\{ProcedureTemplate, ProcedureTemplateVersion};
use App\Models\ServiceTicket\SlaContract;
use App\Services\Asset\AssetCategoryCatalog;
use App\Services\Procedure\{ProcedureApplicabilityResolver, ProcedureTemplateService, StepConfigForm};
use App\Services\Recipes\RecipeService;
use App\Support\Sqid;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Prozedurvorlagen-Designer (Feature 026 / MVP-025): Listenseite +
 * Modal zum Anlegen der Vorlage und Voll-Seiten-Designer zum Bearbeiten
 * der Schrittdefinitionen der jeweils aktuellen Draft-Version.
 *
 * Die Schritte werden als dynamische Zeilen
 * `steps[i][code|step_type|label|...|config]` aus dem Designer geliefert
 * und ueber {@see ProcedureTemplateService::syncSteps()} ersetzt. Nach
 * Veroeffentlichung einer Version sind deren Schritte unveraenderlich;
 * Korrekturen erzeugen eine neue Draft-Version.
 */
class ProcedureTemplateController extends Controller {
    public function __construct(
        private readonly ProcedureTemplateService $service,
        private readonly StepConfigForm $stepConfig,
        private readonly AssetCategoryCatalog $assetCategories,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', ProcedureTemplate::class);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', 'all'),
        ];

        $query = ProcedureTemplate::query()->with('versions');

        if ($filters['q'] !== '') {
            $query->search($filters['q']);
        }
        if ($filters['status'] === 'active') {
            $query->where('active', true);
        } elseif ($filters['status'] === 'archived') {
            $query->where('active', false);
        }

        $templates = $query->orderBy('name')->paginate(25)->withQueryString();

        return view('procedures.templates.index', [
            'templates' => $templates,
            'filters' => $filters,
            'hasActiveFilters' => $filters['q'] !== '' || $filters['status'] !== 'all',
            'canManage' => Gate::allows('create', ProcedureTemplate::class),
        ]);
    }

    public function create(): View {
        Gate::authorize('create', ProcedureTemplate::class);

        return view('procedures.templates._form_dialog', ['template' => null]);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', ProcedureTemplate::class);

        /** @var array{code: string, name: string, name_i18n?: ?array<string, string>, description?: ?string, domain?: ?string} $data */
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_.\-]+$/'],
            'name' => ['required', 'string', 'min:3', 'max:180'],
            'name_i18n' => ['nullable', 'array'],
            'name_i18n.*' => ['nullable', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'domain' => ['nullable', 'string', 'max:40'],
        ]);

        /** @var User $author */
        $author = Auth::user();
        $data['name_i18n'] = ProcedureTemplate::cleanTranslations($data['name_i18n'] ?? null);
        $template = $this->service->create($author->organization()->firstOrFail(), $author, $data);

        return redirect()
            ->route('procedures.edit', $template)
            ->with('success', __('procedure.flash.created'));
    }

    /**
     * Voll-Seiten-Designer: Stammdaten der Vorlage + Schritte der
     * aktuellen Draft-Version. Existiert keine Draft-Version (alle
     * veroeffentlicht), wird die Schritt-Liste read-only dargestellt;
     * der Nutzer kann eine neue Version anlegen.
     */
    public function edit(ProcedureTemplate $template): View {
        Gate::authorize('update', $template);

        $template->load('versions.steps');
        $draft = $this->latestDraft($template);

        return view('procedures.templates.edit', array_merge([
            'template' => $template,
            'draft' => $draft,
            'versions' => $template->versions->sortByDesc('version')->values(),
            'stepTypes' => ProcedureStepType::cases(),
            'proofTypes' => ProcedureProofType::cases(),
            'riskLevels' => ProcedureRiskLevel::cases(),
            'canPublish' => Gate::allows('publish', $template),
            'stepConfig' => $this->stepConfig,
            'qualificationCodes' => Qualification::query()->active()->orderBy('name')->get(['name', 'abbreviation'])
                ->map(static fn (Qualification $q): string => (string) ($q->abbreviation ?: $q->name))->unique()->values()->all(),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'number']),
            'assetCategories' => $this->assetCategories->options((int) $template->organization_id),
            'products' => Product::query()->orderBy('name')->get(['id', 'name']),
            'slaContracts' => SlaContract::query()->orderBy('label')->get(['id', 'label', 'code']),
        ], $this->recipeViewData($template, $draft)));
    }

    /**
     * Rezeptpflege-Daten (MVP-455): Positionen der bearbeitbaren bzw. jüngsten
     * veröffentlichten Version, Skalierung/Plankosten und — nur im
     * Partyservice-Kontext — Profil + Allergenlage.
     *
     * @return array<string, mixed>
     */
    private function recipeViewData(ProcedureTemplate $template, ?ProcedureTemplateVersion $draft): array {
        $recipes = app(\App\Services\Recipes\RecipeService::class);
        $version = $draft ?? $template->versions->whereNotNull('published_at')->sortByDesc('version')->first();
        $organization = $template->organization;

        $data = [
            'recipeVersion' => $version,
            'recipeRequirements' => collect(),
            'recipeArticles' => collect(),
            'recipePartyActive' => $organization !== null && $organization->hasBranchProfile(RecipeService::PROFILE_CODE),
            'recipeProfile' => null,
            'recipeAllergens' => null,
            'recipeAllergenOptions' => collect(),
            'recipePlan' => null,
            'recipePortions' => '1',
        ];

        if (! $version instanceof ProcedureTemplateVersion) {
            return $data;
        }

        $data['recipeRequirements'] = $version->materialRequirements()->with(['article', 'variant'])->get();
        $data['recipeArticles'] = \App\Models\Article\Article::query()
            ->where('status', \App\Enums\Article\ArticleStatus::Active->value)
            ->orderBy('number')
            ->get(['id', 'number', 'name', 'base_unit']);

        if ($data['recipePartyActive']) {
            $profile = \App\Models\Recipes\RecipeProfile::query()
                ->where('procedure_template_version_id', $version->id)
                ->first();
            $portions = (string) request()->query('portions', (string) ($profile->base_portions ?? '1'));
            if (! is_numeric($portions) || (float) $portions <= 0) {
                $portions = '1';
            }

            $data['recipeProfile'] = $profile;
            $data['recipeAllergens'] = $recipes->allergens($version);
            $data['recipePlan'] = $recipes->planCosts($version, $portions);
            $data['recipePortions'] = $portions;
            $data['recipeAllergenOptions'] = \App\Models\Classification\Classification::query()
                ->where('domain', \App\Enums\Classification\ClassificationDomain::Allergen->value)
                ->where(function ($q) use ($template): void {
                    $q->whereNull('organization_id')->orWhere('organization_id', $template->organization_id);
                })
                ->where('active', true)
                ->orderBy('sort_order')
                ->get();
        }

        return $data;
    }

    /**
     * Speichert Stammdaten, Versions-Metadaten und (bei Draft) die
     * komplette Schritt-Liste.
     */
    public function update(Request $request, ProcedureTemplate $template): RedirectResponse {
        Gate::authorize('update', $template);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:180'],
            'name_i18n' => ['nullable', 'array'],
            'name_i18n.*' => ['nullable', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'domain' => ['nullable', 'string', 'max:40'],
            'risk_level' => ['nullable', Rule::enum(ProcedureRiskLevel::class)],
            'change_note' => ['nullable', 'string', 'max:2000'],
            'applicability_entry_types' => ['nullable', 'string', 'max:2000'],
            'applicability_tags' => ['nullable', 'string', 'max:2000'],
            'steps' => ['nullable', 'array'],
            'steps.*' => ['array'],
            'steps.*.code' => ['nullable', 'string', 'max:60'],
            'steps.*.step_type' => ['nullable', Rule::enum(ProcedureStepType::class)],
            'steps.*.label' => ['nullable', 'string', 'max:180'],
            'steps.*.description' => ['nullable', 'string', 'max:2000'],
            'steps.*.required' => ['nullable'],
            'steps.*.blocking' => ['nullable'],
            'steps.*.requires_second_person' => ['nullable'],
            'steps.*.requires_proof_type' => ['nullable', Rule::enum(ProcedureProofType::class)],
            'steps.*.required_role' => ['nullable', 'string', 'max:40'],
            'steps.*.required_qualification_code' => ['nullable', 'string', 'max:60'],
            'applicability_customers' => ['nullable', 'array'],
            'applicability_customers.*' => ['string'],
            'applicability_asset_categories' => ['nullable', 'array'],
            'applicability_asset_categories.*' => ['string', 'max:60'],
            'applicability_products' => ['nullable', 'array'],
            'applicability_products.*' => ['string'],
            'applicability_sla_contracts' => ['nullable', 'array'],
            'applicability_sla_contracts.*' => ['string'],
            'allow_blocked' => ['nullable', 'boolean'],
        ] + $this->stepConfig->rules('steps.*.'));

        $this->service->updateTemplate($template, [
            'name' => $data['name'],
            'name_i18n' => ProcedureTemplate::cleanTranslations($data['name_i18n'] ?? null),
            'description' => $data['description'] ?? null,
            'domain' => $data['domain'] ?? null,
        ]);

        $draft = $this->latestDraft($template);
        if ($draft !== null) {
            $this->service->updateVersion($draft, [
                'risk_level' => $data['risk_level'] ?? ProcedureRiskLevel::Normal->value,
                'change_note' => $data['change_note'] ?? null,
                'applicability' => $this->buildApplicability($data, $draft->applicability ?? [], (int) $template->organization_id),
                'allow_blocked' => $request->boolean('allow_blocked'),
            ]);

            $this->service->syncSteps($draft, $this->normalizeSteps($data['steps'] ?? []));
        }

        return redirect()
            ->route('procedures.edit', $template)
            ->with('success', __('procedure.flash.updated'));
    }

    public function storeVersion(ProcedureTemplate $template): RedirectResponse {
        Gate::authorize('update', $template);

        if ($this->latestDraft($template) !== null) {
            return redirect()
                ->route('procedures.edit', $template)
                ->with('info', __('procedure.flash.draftExists'));
        }

        /** @var User $author */
        $author = Auth::user();
        $latest = $template->versions()->orderByDesc('version')->first();
        $version = $this->service->addVersion($template, $author, [
            'change_note' => __('procedure.flash.versionInitial'),
            'risk_level' => $latest !== null ? $latest->risk_level : ProcedureRiskLevel::Normal,
            'applicability' => $latest?->applicability,
            'allow_blocked' => (bool) $latest?->allow_blocked,
        ]);

        // Schritte der letzten Version als Startpunkt uebernehmen.
        if ($latest !== null) {
            $carryOver = [];
            foreach ($latest->steps as $s) {
                $carryOver[] = [
                    'code' => $s->code,
                    'step_type' => $s->step_type->value,
                    'label' => $s->label,
                    'description' => $s->description,
                    'required' => $s->required,
                    'blocking' => $s->blocking,
                    'config' => $s->config,
                    'required_role' => $s->required_role,
                    'required_qualification_code' => $s->required_qualification_code,
                    'requires_second_person' => $s->requires_second_person,
                    'requires_proof_type' => $s->requires_proof_type?->value,
                    'library_step_id' => $s->library_step_id,
                ];
            }
            $this->service->syncSteps($version, $carryOver);

            // Rezeptur (MVP-455): Materialpositionen + Partyservice-Profil der
            // letzten Version als Startpunkt der neuen Draft-Version übernehmen.
            foreach ($latest->materialRequirements as $requirement) {
                $copy = $requirement->replicate();
                $copy->procedure_template_version_id = $version->id;
                $copy->save();
            }
            $profile = \App\Models\Recipes\RecipeProfile::query()
                ->where('procedure_template_version_id', $latest->id)
                ->first();
            if ($profile !== null) {
                \App\Models\Recipes\RecipeProfile::query()->create([
                    'organization_id' => $profile->organization_id,
                    'procedure_template_version_id' => $version->id,
                    'base_portions' => $profile->base_portions,
                    'base_yield_qty' => $profile->base_yield_qty,
                    'yield_unit' => $profile->yield_unit,
                    'allergen_overrides' => $profile->allergen_overrides,
                ]);
            }
        }

        return redirect()
            ->route('procedures.edit', $template)
            ->with('success', __('procedure.flash.versionCreated', ['version' => $version->version]));
    }

    public function publish(ProcedureTemplate $template, ProcedureTemplateVersion $version): RedirectResponse {
        Gate::authorize('publish', $template);
        abort_unless($version->procedure_template_id === $template->id, 404);

        /** @var User $publisher */
        $publisher = Auth::user();
        $published = $this->service->publish($version, $publisher);

        return redirect()
            ->route('procedures.edit', $template)
            ->with('success', __('procedure.flash.published', ['version' => $published->version]));
    }

    public function activate(ProcedureTemplate $template): RedirectResponse {
        Gate::authorize('update', $template);

        $this->service->updateTemplate($template, ['active' => true]);

        return redirect()->back()->with('success', __('procedure.flash.activated'));
    }

    public function archive(ProcedureTemplate $template): RedirectResponse {
        Gate::authorize('update', $template);

        $this->service->updateTemplate($template, ['active' => false]);

        return redirect()->back()->with('success', __('procedure.flash.archived'));
    }

    /**
     * Liefert die einzige offene Draft-Version (groesste Versionsnummer
     * ohne published_at) oder null.
     */
    private function latestDraft(ProcedureTemplate $template): ?ProcedureTemplateVersion {
        return $template->versions
            ->whereNull('published_at')
            ->sortByDesc('version')
            ->first();
    }

    /**
     * Normalisiert die Designer-Zeilen und verwirft leere Zeilen. `config`
     * baut {@see StepConfigForm} — Schlüssel, die der Designer nicht kennt,
     * bleiben erhalten.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function normalizeSteps(array $rows): array {
        $steps = [];
        foreach ($rows as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            $label = trim((string) ($row['label'] ?? ''));
            $type = ProcedureStepType::tryFrom((string) ($row['step_type'] ?? ''));
            if ($code === '' || $label === '' || $type === null) {
                continue;
            }

            $secondPerson = StepConfigForm::flag($row['requires_second_person'] ?? false);

            $steps[] = [
                'code' => $code,
                'step_type' => $type->value,
                'label' => $label,
                'description' => trim((string) ($row['description'] ?? '')) ?: null,
                'required' => StepConfigForm::flag($row['required'] ?? false),
                'blocking' => StepConfigForm::flag($row['blocking'] ?? false),
                'config' => $this->stepConfig->fromForm($row, $type, $secondPerson),
                'required_role' => trim((string) ($row['required_role'] ?? '')) ?: null,
                'required_qualification_code' => trim((string) ($row['required_qualification_code'] ?? '')) ?: null,
                'requires_second_person' => $secondPerson,
                'requires_proof_type' => ProcedureProofType::tryFrom((string) ($row['requires_proof_type'] ?? ''))?->value,
            ];
        }

        return $steps;
    }

    /**
     * Zuordnungsregeln aus dem Formular; Schlüssel, die der Designer nicht
     * pflegt, bleiben aus dem Bestand erhalten. Auswahlwerte sind Sqids und
     * werden gegen die eigene Organisation aufgelöst.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>|null
     */
    private function buildApplicability(array $data, array $existing, int $organizationId): ?array {
        // Eine inzwischen ausgeblendete Kategorie bleibt wählbar, solange die Vorlage sie nennt.
        $categories = array_merge(array_keys($this->assetCategories->options($organizationId)), (array) ($existing['asset_categories'] ?? []));

        $rules = array_filter(array_diff_key($existing, array_flip(ProcedureApplicabilityResolver::RULE_KEYS)) + [
            'diary_entry_type' => $this->splitList((string) ($data['applicability_entry_types'] ?? '')),
            'tags_any' => $this->splitList((string) ($data['applicability_tags'] ?? '')),
            'customer_ids' => $this->ownIds(Customer::class, $data['applicability_customers'] ?? null),
            'asset_categories' => array_values(array_unique(array_intersect((array) ($data['applicability_asset_categories'] ?? []), $categories))),
            'product_ids' => $this->ownIds(Product::class, $data['applicability_products'] ?? null),
            'sla_contract_ids' => $this->ownIds(SlaContract::class, $data['applicability_sla_contracts'] ?? null),
        ], static fn (mixed $value): bool => $value !== [] && $value !== null);

        return $rules === [] ? null : $rules;
    }

    /**
     * Sqids einer Mehrfachauswahl als IDs der eigenen Organisation (der Mandanten-Scope des Modells filtert).
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     * @return list<int>
     */
    private function ownIds(string $model, mixed $sqids): array {
        if (! is_array($sqids) || $sqids === []) {
            return [];
        }

        return array_values($model::query()->whereIn('id', Sqid::decodeMany($model, $sqids))->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all());
    }

    /**
     * @return array<int, string>
     */
    private function splitList(string $value): array {
        return collect(preg_split('/[,\n]+/', $value) ?: [])
            ->map(fn($v) => trim($v))
            ->filter()
            ->values()
            ->all();
    }
}
