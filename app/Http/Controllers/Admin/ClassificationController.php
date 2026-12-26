<?php
/*
 * Created on   : Sat May 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ClassificationController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Admin;

use App\Enums\Classification\ClassificationDomain;
use App\Exceptions\ClassificationValidationException;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Classification\Classification;
use App\Services\Classification\ClassificationManager;
use App\Support\Setting;
use CommonToolkit\Helper\Data\StringHelper;
use CommonToolkit\Parsers\CSVDocumentParser;
use Illuminate\Http\{RedirectResponse, Request, UploadedFile};
use Illuminate\Support\Facades\{Gate, Lang};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClassificationController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly ClassificationManager $manager,
    ) {}

    public function index(): View {
        Gate::authorize('viewAny', Classification::class);

        $organization = $this->currentOrganization();

        $platformByDomain = Classification::query()
            ->whereNull('organization_id')
            ->orderBy('domain')
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get()
            ->groupBy(static fn(Classification $classification): string => $classification->domain->value);

        $orgByDomain = Classification::query()
            ->where('organization_id', $organization->id)
            ->orderBy('domain')
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get()
            ->groupBy(static fn(Classification $classification): string => $classification->domain->value);

        return view('admin.classifications.index', [
            'organization' => $organization,
            'domains' => ClassificationDomain::cases(),
            'domainLabels' => $this->domainLabels(),
            'platformByDomain' => $platformByDomain,
            'orgByDomain' => $orgByDomain,
        ]);
    }

    public function create(Request $request): View {
        Gate::authorize('create', Classification::class);

        // "Override anlegen" sendet source als Sqid; integer() ergäbe 0 und
        // das Vorlagen-Prefill ginge still verloren.
        $sourceClassification = $this->resolveSourceClassification(
            (int) \App\Support\Sqid::decodeOrNumeric(Classification::class, $request->string('source')->toString(), 0),
        );
        $domain = $sourceClassification instanceof Classification
            ? $sourceClassification->domain
            : $this->resolveDomain($request->string('domain')->toString());

        return view('admin.classifications._form_dialog', [
            'classification' => new Classification([
                'domain' => $domain?->value,
                'active' => true,
                'sort_order' => 100,
            ]),
            'domains' => ClassificationDomain::cases(),
            'domainLabels' => $this->domainLabels(),
            'sourceClassification' => $sourceClassification,
        ]);
    }

    public function importForm(): View {
        Gate::authorize('create', Classification::class);

        return view('admin.classifications._import_dialog');
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', Classification::class);

        $validated = $request->validate([
            // Vorlage darf Plattform-Default (org NULL) oder eigene Org sein.
            'source_classification_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('classifications', includeGlobal: true)],
            'domain' => ['required_without:source_classification_id', 'string', Rule::in(array_map(static fn(ClassificationDomain $domain): string => $domain->value, ClassificationDomain::cases()))],
            'code' => ['required_without:source_classification_id', 'string', 'max:60'],
            'label' => ['required', 'string', 'max:180'],
            'label_i18n' => ['nullable', 'array'],
            'label_i18n.*' => ['nullable', 'string', 'max:180'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'color_hex' => ['nullable', 'string', 'max:7', new \App\Rules\HexColor],
            'icon' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string'],
            'active' => ['nullable', 'boolean'],
        ]);

        $organization = $this->currentOrganization();
        $sourceClassification = $this->resolveSourceClassification($validated['source_classification_id'] ?? null);

        try {
            $payload = $this->payloadFromRequest($request, $validated, $sourceClassification instanceof Classification);

            if ($sourceClassification instanceof Classification) {
                $this->manager->overridePlatformDefault($organization->id, $sourceClassification, $payload);
            } else {
                $domain = ClassificationDomain::from((string) $validated['domain']);
                $this->manager->createForOrganization($organization->id, $domain, $payload);
            }
        } catch (ClassificationValidationException $exception) {
            return $this->redirectWithManagerError($exception);
        }

        return redirect()->route('admin.classifications.index')
            ->with('success', __('Klassifikation wurde gespeichert.'));
    }

    public function edit(Classification $classification): View {
        Gate::authorize('update', $classification);
        $this->assertSameOrganization($classification, 403);

        return view('admin.classifications._form_dialog', [
            'classification' => $classification,
            'domains' => ClassificationDomain::cases(),
            'domainLabels' => $this->domainLabels(),
            'sourceClassification' => null,
        ]);
    }

    public function update(Request $request, Classification $classification): RedirectResponse {
        Gate::authorize('update', $classification);
        $this->assertSameOrganization($classification, 403);

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:180'],
            'label_i18n' => ['nullable', 'array'],
            'label_i18n.*' => ['nullable', 'string', 'max:180'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'color_hex' => ['nullable', 'string', 'max:7', new \App\Rules\HexColor],
            'icon' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string'],
            'active' => ['nullable', 'boolean'],
        ]);

        try {
            $this->manager->update($classification, $this->payloadFromRequest($request, $validated, true));
        } catch (ClassificationValidationException $exception) {
            return $this->redirectWithManagerError($exception);
        }

        return redirect()->route('admin.classifications.index')
            ->with('success', __('Klassifikation wurde aktualisiert.'));
    }

    public function import(Request $request): RedirectResponse {
        Gate::authorize('create', Classification::class);

        $request->validate([
            'file' => ['required', 'file', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel', 'max:' . (int) Setting::get('uploads.csv_import_kb', 10240)],
        ]);

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return back()->with('error', __('Keine CSV-Datei hochgeladen.'));
        }

        try {
            $rows = $this->parseImportFile($file);
            $result = $this->manager->importCsv($this->currentOrganization()->id, $rows);
        } catch (ClassificationValidationException $exception) {
            return redirect()->route('admin.classifications.index')
                ->with('error', $exception->getMessage());
        }

        return redirect()->route('admin.classifications.index')
            ->with('success', __('CSV-Import: :created angelegt, :updated aktualisiert.', [
                'created' => $result['created'],
                'updated' => $result['updated'],
            ]));
    }

    public function reorder(Request $request, string $domain): RedirectResponse {
        Gate::authorize('create', Classification::class);

        $domainEnum = ClassificationDomain::tryFrom($domain);
        abort_unless($domainEnum instanceof ClassificationDomain, 404);

        $validated = $request->validate([
            'sort_map' => ['required', 'array'],
            'sort_map.*' => ['integer', 'min:0', 'max:100000'],
        ]);

        $organization = $this->currentOrganization();
        $submitted = [];

        foreach ($validated['sort_map'] as $id => $sortOrder) {
            $submitted[] = [
                'id' => (int) $id,
                'sort_order' => (int) $sortOrder,
            ];
        }

        usort($submitted, static function (array $left, array $right): int {
            $bySort = $left['sort_order'] <=> $right['sort_order'];

            return $bySort !== 0 ? $bySort : ($left['id'] <=> $right['id']);
        });

        $orderedIds = Classification::query()
            ->where('organization_id', $organization->id)
            ->where('domain', $domainEnum->value)
            ->whereIn('id', array_column($submitted, 'id'))
            ->pluck('id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        $knownIds = array_flip($orderedIds);
        $orderedIds = [];
        foreach ($submitted as $row) {
            if (isset($knownIds[$row['id']])) {
                $orderedIds[] = $row['id'];
            }
        }

        if ($orderedIds === []) {
            return redirect()->route('admin.classifications.index')
                ->with('error', __('Keine gültigen Klassifikationen zum Umordnen übergeben.'));
        }

        $this->manager->reorder($organization->id, $domainEnum, $orderedIds);

        return redirect()->route('admin.classifications.index')
            ->with('success', __('Reihenfolge für :domain wurde gespeichert.', ['domain' => $this->domainLabels()[$domainEnum->value] ?? $domainEnum->value]));
    }

    public function destroy(Classification $classification): RedirectResponse {
        Gate::authorize('delete', $classification);
        $this->ensureKnownClassification($classification);

        try {
            $this->manager->delete($classification);
        } catch (ClassificationValidationException $exception) {
            return redirect()->route('admin.classifications.index')
                ->with('error', $exception->usage === [] ? $exception->getMessage() : $this->referencedMessage($classification, $exception->usage));
        }

        return redirect()->route('admin.classifications.index')
            ->with('success', __('Klassifikation wurde gelöscht.'));
    }

    /** Ausweg, wenn der Löschschutz greift: stilllegen statt löschen (Konzept „Kernklassifikationen“ §6). */
    public function deactivate(Classification $classification): RedirectResponse {
        Gate::authorize('update', $classification);
        $this->ensureKnownClassification($classification);

        try {
            $this->manager->deactivate($classification);
        } catch (ClassificationValidationException $exception) {
            return $this->redirectWithManagerError($exception);
        }

        return redirect()->route('admin.classifications.index')
            ->with('success', __('classification.flash.deactivated', ['label' => $classification->label]));
    }

    /** @param  array<string, int>  $usage  Tabelle → Anzahl */
    private function referencedMessage(Classification $classification, array $usage): string {
        $parts = [];
        foreach ($usage as $table => $count) {
            $key = 'classification.reference.' . $table;
            $parts[] = (Lang::has($key) ? __($key) : $table) . ': ' . $count;
        }

        return (string) __('classification.error.referenced', ['label' => $classification->label, 'usage' => implode(', ', $parts)]);
    }

    public function deactivateDefault(Classification $classification): RedirectResponse {
        Gate::authorize('deactivateDefault', Classification::class);
        abort_unless($classification->isPlatformDefault(), 404);

        $organization = $this->currentOrganization();
        $this->manager->deactivatePlatformDefaultForOrganization($organization->id, $classification);

        return redirect()->route('admin.classifications.index')
            ->with('success', __('Plattform-Default wurde für diese Organisation deaktiviert.'));
    }

    private function ensureKnownClassification(Classification $classification): void {
        $organization = $this->currentOrganization();

        if ($classification->organization_id !== null && $classification->organization_id !== $organization->id) {
            abort(403);
        }
    }

    private function resolveSourceClassification(?int $classificationId): ?Classification {
        if ($classificationId === null || $classificationId === 0) {
            return null;
        }

        $classification = Classification::query()->findOrFail($classificationId);
        abort_unless($classification->isPlatformDefault(), 404);

        return $classification;
    }

    private function resolveDomain(?string $value): ?ClassificationDomain {
        if ($value === null || $value === '') {
            return null;
        }

        return ClassificationDomain::tryFrom($value);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function payloadFromRequest(Request $request, array $validated, bool $skipCode): array {
        $payload = [
            'label' => (string) $validated['label'],
            'sort_order' => (int) ($validated['sort_order'] ?? 100),
            'color_hex' => StringHelper::trimToNull($validated['color_hex'] ?? null),
            'icon' => StringHelper::trimToNull($validated['icon'] ?? null),
            'description' => StringHelper::trimToNull($validated['description'] ?? null),
            'active' => $request->boolean('active'),
            // Übersetzungen (MVP-912); Quellwert bleibt `label`.
            'label_i18n' => Classification::cleanTranslations($request->input('label_i18n')),
        ];

        if (! $skipCode) {
            $payload['code'] = (string) $validated['code'];
        }

        return $payload;
    }

    private function redirectWithManagerError(ClassificationValidationException $exception): RedirectResponse {
        $field = match ($exception->errorCode) {
            ClassificationValidationException::CODE_INVALID_CODE,
            ClassificationValidationException::CODE_DUPLICATE => 'code',
            ClassificationValidationException::CODE_INVALID_LABEL => 'label',
            ClassificationValidationException::CODE_INVALID_COLOR => 'color_hex',
            default => 'classification',
        };

        return back()
            ->withInput()
            ->withErrors([$field => $exception->getMessage()]);
    }

    /**
     * @return list<array{domain?: string, code?: string, label?: string, sort_order?: int|string|null, color_hex?: string|null, icon?: string|null}>
     */
    private function parseImportFile(UploadedFile $file): array {
        $path = $file->getRealPath();
        if (! is_string($path) || $path === '') {
            throw ClassificationValidationException::importInvalid(0, 'CSV-Datei konnte nicht gelesen werden.');
        }

        // Delimiter-Erkennung und Zeilen-Parsing über das gemeinsame CSV-Toolkit.
        try {
            $delimiter = CSVDocumentParser::detectDelimiter($path);
        } catch (\Throwable) {
            throw ClassificationValidationException::importInvalid(1, 'CSV-Datei ist leer.');
        }

        $headers = array_map(
            fn(string $header): string => $this->normalizeHeader($header),
            array_values(CSVDocumentParser::readHeader($path, $delimiter)->getColumnNames()),
        );

        foreach (['domain', 'code', 'label'] as $requiredHeader) {
            if (! in_array($requiredHeader, $headers, true)) {
                throw ClassificationValidationException::importInvalid(1, "Pflichtspalte '{$requiredHeader}' fehlt.");
            }
        }

        $rows = [];
        foreach (CSVDocumentParser::streamRows($path, $delimiter) as $dataLine) {
            $fields = $dataLine->getFields();

            $row = [];
            foreach ($headers as $index => $header) {
                if ($header === '') {
                    continue;
                }

                $value = isset($fields[$index]) ? trim((string) $fields[$index]->getDecodedValue()) : null;
                $row[$header] = $value === '' ? null : $value;
            }

            if ($row === [] || $this->isEmptyImportRow($row)) {
                continue;
            }

            $importRow = [
                'domain' => (string) ($row['domain'] ?? ''),
                'code' => (string) ($row['code'] ?? ''),
                'label' => (string) ($row['label'] ?? ''),
            ];

            if (array_key_exists('sort_order', $row)) {
                $importRow['sort_order'] = $row['sort_order'];
            }
            if (array_key_exists('color_hex', $row)) {
                $importRow['color_hex'] = $row['color_hex'];
            }
            if (array_key_exists('icon', $row)) {
                $importRow['icon'] = $row['icon'];
            }

            $rows[] = $importRow;
        }

        return $rows;
    }

    private function normalizeHeader(string $header): string {
        $normalized = strtolower(trim($header));
        $normalized = ltrim($normalized, "\xEF\xBB\xBF");

        return str_replace([' ', '-'], '_', $normalized);
    }

    /**
     * @param  array<string, string|null>  $row
     */
    private function isEmptyImportRow(array $row): bool {
        foreach ($row as $value) {
            if ($value !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    private function domainLabels(): array {
        $labels = [];
        foreach (ClassificationDomain::cases() as $domain) {
            $labels[$domain->value] = $domain->label();
        }

        return $labels;
    }
}
