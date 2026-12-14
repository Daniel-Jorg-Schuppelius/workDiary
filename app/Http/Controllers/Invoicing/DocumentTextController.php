<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentTextController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Invoicing;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Http\Controllers\Controller;
use App\Models\Billing\DeliveryNote;
use App\Models\Contracts\DocumentTextHolder;
use App\Models\Invoicing\Invoice;
use App\Models\Sales\{OrderConfirmation, Quote};
use App\Rules\KnownTextPlaceholders;
use App\Services\Invoicing\TextBlocks\{DocumentTexts, TextPlaceholders};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;

/**
 * Einleitung, Bedingungen und Schluss am Entwurf (Feature 186, MVP-2009): ein
 * Dialog für Angebot, Auftragsbestätigung, Lieferschein und Rechnung. Ob der
 * Beleg noch änderbar ist, entscheidet `editTexts` seiner Policy.
 */
class DocumentTextController extends Controller {
    public function __construct(private readonly DocumentTexts $texts) {}

    public function quoteForm(Quote $quote): View {
        return $this->form($quote, route('quotes.texts.update', $quote));
    }

    public function quoteUpdate(Request $request, Quote $quote): RedirectResponse {
        return $this->save($request, $quote, route('quotes.show', $quote));
    }

    public function orderConfirmationForm(OrderConfirmation $orderConfirmation): View {
        return $this->form($orderConfirmation, route('order-confirmations.texts.update', $orderConfirmation));
    }

    public function orderConfirmationUpdate(Request $request, OrderConfirmation $orderConfirmation): RedirectResponse {
        return $this->save($request, $orderConfirmation, route('order-confirmations.show', $orderConfirmation));
    }

    public function deliveryNoteForm(DeliveryNote $deliveryNote): View {
        return $this->form($deliveryNote, route('delivery-notes.texts.update', $deliveryNote));
    }

    public function deliveryNoteUpdate(Request $request, DeliveryNote $deliveryNote): RedirectResponse {
        return $this->save($request, $deliveryNote, route('delivery-notes.show', $deliveryNote));
    }

    public function invoiceForm(Invoice $invoice): View {
        return $this->form($invoice, route('invoices.texts.update', $invoice));
    }

    public function invoiceUpdate(Request $request, Invoice $invoice): RedirectResponse {
        return $this->save($request, $invoice, route('invoices.show', $invoice));
    }

    private function form(Model&DocumentTextHolder $document, string $action): View {
        $kind = $this->kindOf($document);
        $options = [];
        foreach (TextBlockSlot::onDocument() as $slot) {
            $options[$slot->value] = $this->texts->options($document, $kind, $slot, keepPlaceholders: true);
        }

        return view('invoicing._document_texts_dialog', [
            'document' => $document,
            'number' => (string) $document->getAttribute('number'),
            'action' => $action,
            'slots' => TextBlockSlot::onDocument(),
            'options' => $options,
            'placeholders' => TextPlaceholders::available($kind),
        ]);
    }

    private function save(Request $request, Model&DocumentTextHolder $document, string $back): RedirectResponse {
        $kind = $this->kindOf($document);
        $rules = $names = [];
        foreach (TextBlockSlot::onDocument() as $slot) {
            $column = (string) $slot->column();
            $rules[$column] = ['nullable', 'string', 'max:' . $slot->maxLength(), new KnownTextPlaceholders([$kind], $slot)];
            $names[$column] = $slot->label();
        }
        $data = $request->validate($rules, [], $names);
        $document->update(array_map(static fn (?string $text): ?string => StringHelper::trimToNull($text), array_replace(array_fill_keys(array_keys($rules), null), $data)));

        return redirect()->to($back)->with('success', __('textblocks.flash.texts_saved'));
    }

    private function kindOf(Model&DocumentTextHolder $document): TextBlockDocument {
        Gate::authorize('editTexts', $document);

        return $document->textDocument() ?? abort(404);
    }
}
