<?php
/*
 * Created on   : Mon May 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoiceMailTemplateController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentDesign\RenderDocumentKind;
use App\Http\Controllers\Concerns\{AuthorizesOrganizationManagement, ResolvesCurrentOrganization};
use App\Http\Controllers\Controller;
use App\Models\Invoicing\{InvoiceMailTemplate, TextBlock};
use App\Support\SortableQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\Rule;

class InvoiceMailTemplateController extends Controller {
    use AuthorizesOrganizationManagement;
    use ResolvesCurrentOrganization;

    public function index(Request $request): View {
        $this->authorizeBilling();
        $search = $request->string('q')->toString();
        [$sort, $dir] = SortableQuery::resolve($request, ['name', 'kind', 'subject', 'scope', 'default'], 'kind', 'asc');
        $query = InvoiceMailTemplate::query()->when($search !== '', fn($q) => $q->search($search));
        if ($sort === 'scope') {
            // „Global" (ohne Organisation) vor „Organisation", wie die Beschriftung sortiert.
            $query->orderByRaw('organization_id is null ' . ($dir === 'asc' ? 'desc' : 'asc'));
        } else {
            $query->orderBy(['name' => 'name', 'kind' => 'document_kind', 'subject' => 'subject', 'default' => 'is_default'][$sort], $dir);
        }
        $templates = $query
            ->orderBy('document_kind')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.invoice-mail-templates.index', [
            'templates' => $templates,
            'variablesByKind' => $this->variablesByKind(),
            'search' => $search,
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    public function create(): View {
        $this->authorizeBilling();

        return view('admin.invoice-mail-templates._form_dialog', [
            'template' => new InvoiceMailTemplate(['is_default' => false]),
            'kinds' => InvoiceMailTemplate::supportedKinds(),
            'variablesByKind' => $this->variablesByKind(),
            'textBlocks' => $this->textBlocks(),
        ]);
    }

    public function store(Request $request): RedirectResponse {
        $this->authorizeBilling();
        $data = $this->validateInput($request);

        DB::transaction(function () use ($data): InvoiceMailTemplate {
            $tpl = InvoiceMailTemplate::create($data + [
                'organization_id' => $this->currentOrganization()->id,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);
            $this->ensureSingleDefault($tpl);

            return $tpl;
        });

        return redirect()->toList('admin.invoice-mail-templates.index')
            ->with('status', __('Template gespeichert.'));
    }

    public function edit(InvoiceMailTemplate $invoiceMailTemplate): View {
        $this->authorizeBilling();

        return view('admin.invoice-mail-templates._form_dialog', [
            'template' => $invoiceMailTemplate,
            'kinds' => InvoiceMailTemplate::supportedKinds(),
            'variablesByKind' => $this->variablesByKind(),
            'textBlocks' => $this->textBlocks(),
        ]);
    }

    public function update(Request $request, InvoiceMailTemplate $invoiceMailTemplate): RedirectResponse {
        $this->authorizeBilling();
        $data = $this->validateInput($request);

        DB::transaction(function () use ($invoiceMailTemplate, $data): void {
            $invoiceMailTemplate->update($data + ['updated_by' => Auth::id()]);
            $this->ensureSingleDefault($invoiceMailTemplate);
        });

        return redirect()->toList('admin.invoice-mail-templates.index')
            ->with('status', __('Template aktualisiert.'));
    }

    public function destroy(InvoiceMailTemplate $invoiceMailTemplate): RedirectResponse {
        $this->authorizeBilling();
        $invoiceMailTemplate->delete();

        return redirect()->toList('admin.invoice-mail-templates.index')
            ->with('status', __('Template gelöscht.'));
    }

    /** @return array<string, mixed> */
    private function validateInput(Request $request): array {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            // Feature 128 (MVP-692): Vorlagen gelten je Belegart.
            'document_kind' => ['required', Rule::in(array_map(
                static fn (RenderDocumentKind $kind): string => $kind->value,
                InvoiceMailTemplate::supportedKinds(),
            ))],
            'is_default' => ['nullable', 'boolean'],
            'subject' => ['required', 'string', 'max:255', $this->knownBlocks()],
            'body_html' => ['required', 'string', 'max:65535', $this->knownBlocks()],
            'body_text' => ['required', 'string', 'max:65535', $this->knownBlocks()],
        ]);
    }

    /** Ein Baustein, den es nicht gibt, ließe in der Mail eine Lücke (Feature 186). */
    private function knownBlocks(): \Closure {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $keys = (new InvoiceMailTemplate(['subject' => (string) $value]))->blockKeys();
            $unknown = array_diff($keys, TextBlock::query()->whereIn('key', $keys)->pluck('key')->all());
            if ($unknown !== []) {
                $fail((string) __('textblocks.validation.unknown_block', ['names' => implode(', ', $unknown)]));
            }
        };
    }

    /** @return array<string, string> Schlüssel → Name der aktiven Textbausteine */
    private function textBlocks(): array {
        return TextBlock::query()->where('is_active', true)->orderBy('name')->pluck('name', 'key')->all();
    }

    /**
     * Setzt is_default für alle anderen Templates der gleichen Org-Scope UND
     * Belegart auf false, wenn $tpl is_default = true ist (Feature 128:
     * Default gilt je (Organisation, Belegart)).
     */
    private function ensureSingleDefault(InvoiceMailTemplate $tpl): void {
        if (! $tpl->is_default) {
            return;
        }
        InvoiceMailTemplate::query()
            ->where('id', '!=', $tpl->id)
            ->where('document_kind', $tpl->document_kind)
            ->where(function ($q) use ($tpl): void {
                if ($tpl->organization_id === null) {
                    $q->whereNull('organization_id');
                } else {
                    $q->where('organization_id', $tpl->organization_id);
                }
            })
            ->update(['is_default' => false]);
    }

    /**
     * Platzhalter-Doku je Belegart für die Admin-UI.
     *
     * @return array<string, array{label: string, variables: array<string, string>}>
     */
    private function variablesByKind(): array {
        $result = [];
        foreach (InvoiceMailTemplate::supportedKinds() as $kind) {
            $result[$kind->value] = [
                'label' => $kind->label(),
                'variables' => InvoiceMailTemplate::availableVariables($kind),
            ];
        }

        return $result;
    }
}
