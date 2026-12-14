<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Invoicing;

use App\Enums\DocumentDesign\RenderDocumentKind;
use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Http\Controllers\Concerns\{AuthorizesOrganizationManagement, ResolvesCurrentOrganization};
use App\Http\Controllers\Controller;
use App\Http\Requests\Invoicing\SaveTextBlockRequest;
use App\Models\Invoicing\{InvoiceMailTemplate, TextBlock};
use App\Models\Platform\Organization;
use App\Services\DocumentDesign\SampleDocumentService;
use App\Services\Invoicing\TextBlocks\{TextBlockCatalog, TextPlaceholders};
use App\Support\{DocumentLocale, Locales, SortableQuery};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Pflege der Textbausteine (Feature 186, MVP-2007/2008). Rechte wie die
 * Mail-Vorlagen: wer abrechnen darf, pflegt auch die Texte.
 */
class TextBlockController extends Controller {
    use AuthorizesOrganizationManagement;
    use ResolvesCurrentOrganization;

    public function index(Request $request): View {
        $this->authorizeBilling();
        $q = trim($request->string('q')->toString());
        $slot = TextBlockSlot::tryFrom($request->string('slot')->toString());
        $document = TextBlockDocument::tryFrom($request->string('document')->toString());
        $query = TextBlock::query()
            ->when($q !== '', static fn ($query) => $query->search($q))
            ->when($slot !== null, static fn ($query) => $query->where('slot', $slot?->value))
            ->when($document !== null, static fn ($query) => $query->whereJsonContains('document_kinds', $document?->value));
        [$sort, $dir] = SortableQuery::apply($query, $request, ['name' => 'name', 'slot' => 'slot', 'default' => 'is_default', 'active' => 'is_active'], 'name', 'asc');

        return view('admin.invoicing.text-blocks.index', [
            'blocks' => $query->orderBy('sort_order')->orderBy('name')->orderBy('id')->paginate(50)->withQueryString(),
            'q' => $q,
            'slot' => $slot,
            'document' => $document,
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    public function create(): View {
        $this->authorizeBilling();

        return $this->dialog(new TextBlock(['document_kinds' => [], 'texts' => [], 'slot' => TextBlockSlot::Intro]));
    }

    public function edit(TextBlock $textBlock): View {
        $this->authorizeBilling();

        return $this->dialog($textBlock);
    }

    public function store(SaveTextBlockRequest $request): RedirectResponse {
        $this->authorizeBilling();
        TextBlock::query()->create($request->attributesForBlock() + [
            'organization_id' => $this->currentOrganization()->id,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        return redirect()->toList('admin.text-blocks.index')->with('success', __('textblocks.flash.saved'));
    }

    public function update(SaveTextBlockRequest $request, TextBlock $textBlock): RedirectResponse {
        $this->authorizeBilling();
        $textBlock->update($request->attributesForBlock() + ['updated_by' => Auth::id()]);

        return redirect()->toList('admin.text-blocks.index')->with('success', __('textblocks.flash.updated'));
    }

    public function toggle(TextBlock $textBlock): RedirectResponse {
        $this->authorizeBilling();
        $textBlock->update(['is_active' => ! $textBlock->is_active, 'updated_by' => Auth::id()]);

        return back()->with('success', $textBlock->is_active ? __('textblocks.flash.activated') : __('textblocks.flash.deactivated'));
    }

    public function destroy(TextBlock $textBlock): RedirectResponse {
        $this->authorizeBilling();
        // Eine Mail-Vorlage nennt den Baustein beim Schlüssel; ohne ihn ginge die Mail mit einer Lücke hinaus.
        $templates = InvoiceMailTemplate::query()->get()
            ->filter(static fn (InvoiceMailTemplate $template): bool => in_array($textBlock->key, $template->blockKeys(), true));
        if ($templates->isNotEmpty()) {
            return back()->with('error', __('textblocks.validation.in_use', ['templates' => $templates->pluck('name')->implode(', ')]));
        }
        $textBlock->delete();

        return back()->with('success', __('textblocks.flash.deleted'));
    }

    /** Text je Sprache mit Beispielwerten, dazu die Beispielbelege. */
    public function preview(TextBlock $textBlock): View {
        $this->authorizeBilling();
        $organization = $this->currentOrganization();
        $document = $textBlock->documents()[0] ?? TextBlockDocument::Quote;
        $texts = [];
        foreach ((array) $textBlock->texts as $locale => $text) {
            $texts[$locale] = DocumentLocale::run((string) $locale, static fn (): string => TextPlaceholders::fill($text, TextPlaceholders::sample($document, $organization), keepOpen: true));
        }

        return view('admin.invoicing.text-blocks._preview', [
            'block' => $textBlock,
            'texts' => $texts,
            'samples' => $textBlock->slot->column() === null ? [] : array_filter($textBlock->documents(), static fn (TextBlockDocument $kind): bool => RenderDocumentKind::tryFrom($kind->value) !== null),
        ]);
    }

    /** Beispielbeleg mit dem Baustein an seiner Stelle und den Standardbausteinen der übrigen Positionen. */
    public function previewPdf(Request $request, TextBlock $textBlock, SampleDocumentService $samples, TextBlockCatalog $catalog): Response {
        $this->authorizeBilling();
        $document = TextBlockDocument::tryFrom($request->string('document')->toString());
        $kind = $document === null ? null : RenderDocumentKind::tryFrom($document->value);
        abort_if($document === null || $kind === null || ! $textBlock->appliesTo($document) || $textBlock->slot->column() === null, 404);
        $organization = $this->currentOrganization();
        $locale = $this->previewLocale($request, $textBlock, $organization);

        $pdf = DocumentLocale::run($locale, function () use ($samples, $catalog, $organization, $document, $kind, $textBlock, $locale): string {
            $blocks = $catalog->for($organization->id, $document, ...TextBlockSlot::onDocument());
            $values = TextPlaceholders::sample($document, $organization);
            $texts = [];
            foreach (TextBlockSlot::onDocument() as $slot) {
                $text = $slot === $textBlock->slot
                    ? $textBlock->textFor($locale, $organization->locale)
                    : $catalog->defaultText($blocks, $slot, $locale, $organization->locale);
                $texts[$slot->value] = TextPlaceholders::fill((string) $text, $values);
            }

            return $samples->pdf($organization, $kind, texts: $texts);
        });

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="textbaustein-' . $textBlock->key . '.pdf"',
        ]);
    }

    private function previewLocale(Request $request, TextBlock $block, Organization $organization): string {
        $locale = $request->string('locale')->toString();

        return isset($block->texts[$locale]) ? $locale : DocumentLocale::for(null, $organization);
    }

    private function dialog(TextBlock $block): View {
        $organizationLocale = DocumentLocale::for(null, $this->currentOrganization());
        // Sprache der Organisation zuerst; Texte in inzwischen abgeschalteten Sprachen bleiben sichtbar.
        $locales = array_values(array_unique([$organizationLocale, ...Locales::enabledCodes(), ...array_keys((array) $block->texts)]));

        return view('admin.invoicing.text-blocks._dialog', [
            'block' => $block,
            'locales' => $locales,
            'organizationLocale' => $organizationLocale,
            'documents' => TextBlockDocument::cases(),
            'slots' => TextBlockSlot::cases(),
        ]);
    }
}
