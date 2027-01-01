<?php
/*
 * Created on   : Fri May 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoiceController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Invoicing;

use App\Enums\Finance\MandateStatus;
use App\Enums\Invoicing\{InvoiceDeliveryFormat, InvoiceStatus, TextBlockDocument, TextBlockSlot};
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\{AuthorizesOrganizationManagement, SplitsRecipientLists};
use App\Http\Controllers\Controller;
use App\Http\Requests\Invoicing\SaveInvoiceItemRequest;
use App\Mail\InvoiceMail;
use App\Models\Customer\Customer;
use App\Models\Finance\SepaMandate;
use App\Models\Integration\ExternalReference;
use App\Models\Invoicing\{Invoice, InvoiceItem, InvoiceMailTemplate};
use App\Models\Project\Project;
use App\Rules\KnownTextPlaceholders;
use App\Services\Invoicing\{DunningService, InvoiceIssueException, InvoiceIssueService, PlaceOfSupplyResolver};
use App\Services\Invoicing\InvoiceGenerator;
use App\Services\Invoicing\TextBlocks\DocumentTexts;
use App\Services\UI\DateRangeContext;
use App\Support\Tz;
use CommonToolkit\Enums\CountryCode;
use CommonToolkit\Helper\Data\{CryptoHelper, NumberHelper, StringHelper};
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB, Gate, Mail};
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class InvoiceController extends Controller {
    use AuthorizesOrganizationManagement;
    use SplitsRecipientLists;

    public function create(Request $request): View {
        Gate::authorize('create', Invoice::class);
        $customers = Customer::query()->orderBy('name')->get();
        $projects = Project::query()->orderBy('name')->get(['id', 'name', 'customer_id', 'foreign_customer_id']);
        $foreignCustomers = \App\Models\Customer\ForeignCustomer::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'company', 'customer_id']);
        $globalRange = app(DateRangeContext::class)->current();
        $defaultFrom = $globalRange['from']->toDateString();
        $defaultTo = $globalRange['to']->toDateString();

        // Feature 160 (MVP-856): Token je Dialog macht die Entwurfsanlage idempotent (Doppelklick).
        $draftToken = (string) \Illuminate\Support\Str::uuid();

        // Vorbelegung aus Auftrag oder Kundenakte (Feature 165, MVP-1194):
        // nur Sqids, nur Datensätze der eigenen Organisation.
        $prefillCustomerId = Customer::query()->find(\App\Support\Sqid::decodeOrNumeric(Customer::class, $request->query('customer_id')))?->sqid;
        $prefillProjectId = Project::query()->find(\App\Support\Sqid::decodeOrNumeric(Project::class, $request->query('project_id')))?->sqid;

        return view('invoices._form_dialog', compact('customers', 'projects', 'foreignCustomers', 'defaultFrom', 'defaultTo', 'draftToken', 'prefillCustomerId', 'prefillProjectId'));
    }

    /**
     * Read-only-Vorschau des Rechnungslaufs (MVP-462): rendert das Partial für
     * den Erstell-Dialog — Blöcke, Summen, Warnungen und Einzel-Einträge mit
     * Ausschluss-Checkboxen. Verbraucht nichts (keine Sperre, keine Nummer).
     */
    public function preview(Request $request, InvoiceGenerator $gen): View {
        Gate::authorize('create', Invoice::class);

        $request->merge([
            'customer_id' => \App\Support\Sqid::decodeOrNumeric(Customer::class, $request->input('customer_id')),
            'project_id' => \App\Support\Sqid::decodeOrNumeric(Project::class, $request->input('project_id')),
            'foreign_customer_id' => \App\Support\Sqid::decodeOrNumeric(\App\Models\Customer\ForeignCustomer::class, $request->input('foreign_customer_id')),
        ]);

        $data = $request->validate([
            'customer_id' => ['required', 'integer', new \App\Rules\ExistsInCurrentOrganization('customers')],
            'project_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('projects')],
            'foreign_customer_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('foreign_customers')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        /** @var Customer $customer */
        $customer = Customer::query()->findOrFail($data['customer_id']);
        /** @var Project|null $project */
        $project = isset($data['project_id']) ? Project::query()->find($data['project_id']) : null;
        /** @var \App\Models\Customer\ForeignCustomer|null $foreignCustomer */
        $foreignCustomer = isset($data['foreign_customer_id']) ? \App\Models\Customer\ForeignCustomer::query()->find($data['foreign_customer_id']) : null;

        try {
            $preview = $gen->previewTimeEntries($customer, $project, [
                'from' => $data['from'] ?? null,
                'to' => $data['to'] ?? null,
            ], $foreignCustomer);
        } catch (\App\Services\Billing\BillingModeLockedException $e) {
            return view('invoices._preview', ['preview' => null, 'blocked' => $e->getMessage()]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return view('invoices._preview', ['preview' => null, 'blocked' => collect($e->errors())->flatten()->first()]);
        }

        return view('invoices._preview', ['preview' => $preview, 'blocked' => null]);
    }

    public function store(Request $request, InvoiceGenerator $gen): RedirectResponse {
        Gate::authorize('create', Invoice::class);

        $rawCustomerId = $request->input('customer_id');
        $customerId = \App\Support\Sqid::decodeOrNumeric(\App\Models\Customer\Customer::class, $rawCustomerId);

        $rawProjectId = $request->input('project_id');
        $projectId = \App\Support\Sqid::decodeOrNumeric(\App\Models\Project\Project::class, $rawProjectId);

        $rawForeignId = $request->input('foreign_customer_id');
        $foreignCustomerId = \App\Support\Sqid::decodeOrNumeric(\App\Models\Customer\ForeignCustomer::class, $rawForeignId);

        $request->merge([
            'customer_id' => $customerId,
            'project_id' => $projectId,
            'foreign_customer_id' => $foreignCustomerId,
        ]);

        $data = $request->validate([
            'customer_id' => ['required', 'integer', new \App\Rules\ExistsInCurrentOrganization('customers')],
            'project_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('projects')],
            'foreign_customer_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('foreign_customers')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'content' => ['nullable', 'in:manual,service,material,proforma,down_payment'],
            'draft_token' => ['nullable', 'string', 'max:64'],
            'mark_partial' => ['nullable', 'boolean'],
            'dp_description' => ['required_if:content,down_payment', 'nullable', 'string', 'max:500'],
            'dp_amount' => ['required_if:content,down_payment', 'nullable', 'numeric', 'min:0.01', 'max:99999999.99'],
            'dp_service_date' => ['nullable', 'date'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'delivery_format' => ['nullable', \Illuminate\Validation\Rule::enum(InvoiceDeliveryFormat::class)],
            'buyer_reference' => ['nullable', 'string', 'max:100'],
            'excluded_time_entry_ids' => ['nullable', 'array', 'max:500'],
            'excluded_time_entry_ids.*' => ['string'],
        ]);

        // In der Vorschau abgewählte Einträge (MVP-462): Sqids dekodieren;
        // fremde/ungültige IDs sind harmlos, weil whereNotIn nur ausschließt.
        $excludedEntryIds = [];
        foreach ((array) ($data['excluded_time_entry_ids'] ?? []) as $sqid) {
            $decoded = \App\Support\Sqid::decodeOrNumeric(\App\Models\Time\TimeEntry::class, $sqid);
            if ($decoded !== null) {
                $excludedEntryIds[] = $decoded;
            }
        }

        /** @var Customer $customer */
        $customer = Customer::query()->findOrFail($data['customer_id']);
        /** @var Project|null $project */
        $project = isset($data['project_id']) ? Project::query()->find($data['project_id']) : null;
        /** @var \App\Models\Customer\ForeignCustomer|null $foreignCustomer */
        $foreignCustomer = isset($data['foreign_customer_id']) ? \App\Models\Customer\ForeignCustomer::query()->find($data['foreign_customer_id']) : null;

        // Hoheits-Sperre (Feature 045): führt ein externes Programm (Lexoffice/DATEV)
        // die Fakturierung des Kunden, ist die lokale Rechnungserstellung gesperrt.
        $billingMode = app(\App\Services\Billing\BillingModeResolver::class)->effectiveFor($customer);
        if ($billingMode->isExternal()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'customer_id' => (string) __('finance.error.local_invoicing_locked', ['program' => $billingMode->label()]),
            ]);
        }

        $range = [
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
        ];

        if (($data['content'] ?? 'service') === 'manual') {
            // Freier Entwurf (Feature 160, MVP-856): keine Quellposten, kein Zeitraum.
            $invoice = $this->manualDraft($gen, $customer, $project, $foreignCustomer, $data['draft_token'] ?? null);
        } elseif (($data['content'] ?? 'service') === 'proforma') {
            // Pro-forma (MVP-171): eigener Nummernkreis, keine Quellposten (Positionen manuell).
            $invoice = $gen->emptyProforma($customer, $project);
        } elseif (($data['content'] ?? 'service') === 'down_payment') {
            // Abschlags-/Anzahlungsrechnung (Belegkette 066): Teilentgelt vor Leistung, Anrechnung in der Schlussrechnung.
            $invoice = $gen->downPaymentFor(
                $customer,
                $project,
                (string) $data['dp_description'],
                (string) $data['dp_amount'],
                isset($data['dp_service_date']) ? \Illuminate\Support\Carbon::parse($data['dp_service_date']) : null,
            );
        } elseif (($data['content'] ?? 'service') === 'material') {
            // Material wird getrennt abgerechnet (eigene Rechnung mit Lieferdatum).
            $invoice = $gen->fromMaterialUsages($customer, $project, $range, $foreignCustomer);
        } else {
            $invoice = $gen->fromTimeEntries($customer, $project, $range, $foreignCustomer, $excludedEntryIds);
        }

        // Teilrechnung (Belegkette 066): reine Kennzeichnung des Entwurfs, keine Anrechnungslogik.
        if (! empty($data['mark_partial']) && $invoice->type === Invoice::TYPE_INVOICE) {
            $invoice->update(['type' => Invoice::TYPE_PARTIAL]);
        }

        // Zahlungsziel je Rechnung (MVP-163): steuert due_on bei issue()/markSent().
        if (isset($data['payment_terms_days'])) {
            $invoice->update(['payment_terms_days' => (int) $data['payment_terms_days']]);
        }
        $invoice->update([
            'delivery_format' => $invoice->isProforma()
                ? InvoiceDeliveryFormat::Pdf
                : ($data['delivery_format'] ?? $customer->delivery_format ?? InvoiceDeliveryFormat::Pdf),
            'buyer_reference' => $data['buyer_reference'] ?? null,
        ]);

        return redirect()->route('invoices.show', $invoice)->with('status', match ($data['content'] ?? 'service') {
            'proforma' => __('Pro-forma-Entwurf erstellt.'),
            'down_payment' => __('Abschlagsrechnungs-Entwurf erstellt.'),
            'material' => __('Materialrechnungs-Entwurf erstellt.'),
            'manual' => __('invoicing.free.flash.draft_created'),
            default => __('Rechnungsentwurf erstellt.'),
        });
    }

    /**
     * Freier Entwurf mit Doppelklick-Schutz (Feature 160, MVP-856): das Token
     * des Dialogs bindet die erste Anlage; jede Wiederholung liefert denselben
     * Entwurf statt einer zweiten Rechnungsnummer. Sperre statt Session, weil
     * zwei gleichzeitige Requests dieselbe Session lesen würden.
     */
    private function manualDraft(InvoiceGenerator $gen, Customer $customer, ?Project $project, ?\App\Models\Customer\ForeignCustomer $foreignCustomer, ?string $token): Invoice {
        $token = $token !== null ? preg_replace('/[^A-Za-z0-9\-]/', '', $token) : null;
        if ($token === null || $token === '') {
            return $gen->emptyDraft($customer, $project, $foreignCustomer);
        }
        $key = 'invoices.manual-draft.' . $customer->organization_id . '.' . $token;

        return \Illuminate\Support\Facades\Cache::lock($key . '.lock', 10)->block(5, function () use ($gen, $customer, $project, $foreignCustomer, $key): Invoice {
            $existingId = \Illuminate\Support\Facades\Cache::get($key);
            if ($existingId !== null) {
                $existing = Invoice::query()->whereKey((int) $existingId)->where('organization_id', $customer->organization_id)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }
            $invoice = $gen->emptyDraft($customer, $project, $foreignCustomer);
            \Illuminate\Support\Facades\Cache::put($key, $invoice->id, now()->addHour());

            return $invoice;
        });
    }

    public function show(Invoice $invoice): View {
        Gate::authorize('view', $invoice);
        $invoice->load(['items.timeEntries.user', 'items.article', 'items.stockDelivery.order', 'customer', 'project']);

        // Belegkette 066: anrechenbare offene Abschläge für den Schlussrechnungs-CTA.
        $openDownPaymentCount = 0;
        if ($invoice->status === InvoiceStatus::Draft && $invoice->type === Invoice::TYPE_INVOICE) {
            $openDownPaymentCount = app(InvoiceGenerator::class)
                ->openDownPaymentsFor($invoice->customer, $invoice->project_id, $invoice->currency->value)
                ->count();
        }
        $settledByInvoice = $invoice->settledByInvoice();

        // Lastschrift mit Belegbezug (MVP-1011): offene Rechnung, Kunde mit nutzbarem Mandat.
        $directDebitOffer = in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid], true)
            && Gate::allows(Permission::FinancePaymentRun->value)
            && SepaMandate::query()->where('customer_id', $invoice->customer_id)->where('status', MandateStatus::Active->value)->get()
                ->contains(static fn (SepaMandate $mandate): bool => $mandate->isUsable());

        // Entwurfsnummer: Das vergebende Programm übernimmt den Beleg beim Stellen (MVP-1166).
        $authority = app(\App\Services\Numbering\NumberAuthority::class);
        $numberIssuer = $invoice->status === InvoiceStatus::Draft && \App\Services\Numbering\NumberSequenceService::isDraft($invoice->number)
            ? $authority->sourceLabel($authority->sourceFor((int) $invoice->organization_id, $invoice->numberScope()))
            : null;

        // Teilbezahlt ohne Storno- und Korrekturweg (MVP-1544): sagen, warum.
        $cancellationBlocked = $this->authUser()->canManageBilling() ? $invoice->cancellationBlockedReason() : null;

        // Leistungsort (MVP-1688): Ergeben die Positionen verschiedene Steuerfälle, ist der Entwurf zu teilen.
        $placeOfSupplyMixed = $invoice->status === InvoiceStatus::Draft && $invoice->derivesTaxCase() && $invoice->organization !== null
            && count(app(\App\Services\Invoicing\TaxResolver::class)->casesForInvoice($invoice)) > 1;

        return view('invoices.show', compact('invoice', 'openDownPaymentCount', 'settledByInvoice', 'directDebitOffer', 'numberIssuer', 'cancellationBlocked', 'placeOfSupplyMixed'));
    }

    /**
     * Belegkette 066: Entwurf zur Schlussrechnung machen — rechnet alle offenen
     * Abschlagsrechnungen desselben Kontexts an (§ 14 Abs. 5 UStG).
     */
    public function makeFinal(Invoice $invoice, InvoiceGenerator $gen): RedirectResponse {
        Gate::authorize('update', $invoice);

        if ($invoice->type !== Invoice::TYPE_INVOICE) {
            return back()->with('error', __('Nur ein Standard-Rechnungsentwurf kann zur Schlussrechnung werden.'));
        }

        try {
            $gen->finalFromDraft($invoice);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('status', __('Entwurf in Schlussrechnung umgewandelt — offene Abschlagsrechnungen wurden angerechnet.'));
    }

    public function destroy(Invoice $invoice): RedirectResponse {
        Gate::authorize('delete', $invoice);
        // Transaktion: Positions-Löschung + Quellposten-Freigabe (Hooks in
        // Invoice/InvoiceItem) sollen atomar mit dem Rechnungs-Delete laufen.
        DB::transaction(fn() => $invoice->delete());

        return redirect()->route('invoices.index')->with('status', __('Rechnung gelöscht.'));
    }

    /** Validierungsbericht (MVP-164): Preflight + XSD + KoSIT VOR Ausstellung. */
    public function einvoiceValidation(Invoice $invoice): \Illuminate\View\View {
        Gate::authorize('view', $invoice);

        return view('invoices.einvoice-validation', [
            'invoice' => $invoice,
            'report' => app(\App\Services\Invoicing\EInvoice\EInvoiceValidationService::class)->validate($invoice),
        ]);
    }

    /** Prüfung/Freigabe (MVP-163): optionaler Schritt vor der Ausstellung. */
    public function approve(Invoice $invoice): RedirectResponse {
        Gate::authorize('issue', $invoice);
        abort_unless($invoice->status === InvoiceStatus::Draft, 422);
        // Mit Freigabezwang ist die Freigabe das zweite Augenpaar: nicht durch den Ersteller (MVP-1562).
        if ((string) data_get($invoice->organization?->settings, 'invoicing.require_approval', '0') === '1'
            && (int) $invoice->created_by === (int) Auth::id()) {
            return back()->with('error', __('invoicing.approval.self'));
        }

        $invoice->update(['approved_at' => now(), 'approved_by' => (int) Auth::id()]);
        $invoice->audit('invoice.approved', ['by' => (int) Auth::id()]);

        return redirect()->route('invoices.show', $invoice)->with('status', __('Rechnung freigegeben.'));
    }

    /** Mahn-Dialog (MVP-163, UI-Nacharbeit): Stufe + optionaler Mailversand. */
    public function dunForm(\Illuminate\Http\Request $request, Invoice $invoice): View {
        $this->authorizeBilling();
        abort_unless($invoice->isOverdue() && (int) $invoice->dunning_level < 3 && ! $invoice->isDunningBlocked(), 422);
        $invoice->load('customer');

        $nextLevel = (int) $invoice->dunning_level + 1;
        // Stufen-Defaults der Org-Konfiguration (MVP-691) als Vorbelegung —
        // der Nutzer kann sie im Dialog übersteuern (Override bleibt).
        $dunning = app(\App\Services\Invoicing\DunningService::class);
        $step = $dunning->stepConfig($nextLevel);
        $interest = $dunning->interest($invoice);

        // KI-Mahntext-Entwurf (Feature 084, MVP-405-Rest): ?ki=1 lädt den
        // Dialog mit vorbefülltem Zusatztext — nie Auto-Versand.
        [$aiUsable, $aiText, $aiError] = $this->coveringTextFor(
            $request,
            \App\Services\Ai\Contracts\CoveringTextSuggester::CAPABILITY_DUNNING_TEXT,
            fn (): string => app(\App\Services\Ai\Contracts\CoveringTextSuggester::class)->suggestDunningText($invoice, $nextLevel),
        );

        return view('invoices._dun_dialog', [
            'invoice' => $invoice,
            'nextLevel' => $nextLevel,
            // Phase 206: Ansprechpartner des Bereichs Rechnungen, sonst Hauptkontakt (Feature 217).
            'defaultTo' => \App\Services\Stammdaten\ContactPersons::recipientFor($invoice->customer, \App\Models\Contacts\ContactArea::INVOICES)['email'] ?? '',
            'defaultFee' => $step['fee'] > 0 ? NumberHelper::toUSFormat($step['fee'], 2) : null,
            'defaultPayUntil' => Tz::today($invoice->organization)->addDays($step['pay_days'])->toDateString(),
            'interest' => $interest,
            'dunningTexts' => app(DocumentTexts::class)->dunningForm($invoice, $nextLevel),
            'aiUsable' => $aiUsable,
            'aiText' => $aiText,
            'aiError' => $aiError,
        ]);
    }

    /**
     * Gemeinsamer KI-Zweig der Dialog-Loader (Feature 084, MVP-405-Rest):
     * prüft die Capability-Freischaltung und holt bei ?ki=1 synchron den
     * Entwurf; Fehler werden als Hinweis in den Dialog gereicht.
     *
     * @param  callable(): string  $suggest
     * @return array{0: bool, 1: ?string, 2: ?string}
     */
    private function coveringTextFor(\Illuminate\Http\Request $request, string $capability, callable $suggest): array {
        $usable = app(\App\Services\Ai\Contracts\SuggestionView::class)->capabilityUsable($capability);
        $text = null;
        $error = null;

        if ($usable && $request->boolean('ki')) {
            try {
                $text = $suggest();
            } catch (\App\Services\Ai\Exceptions\AiException $e) {
                $error = $e->getMessage();
            }
        }

        return [$usable, $text !== '' ? $text : null, $error];
    }

    /** Mahnstufe erhöhen (MVP-163): nur für überfällige Rechnungen, max. 3. */
    public function dun(Request $request, Invoice $invoice): RedirectResponse {
        // Mahnen betrifft AUSGESTELLTE Rechnungen — die issue-Policy (nur
        // draft) passt nicht; Maßstab ist das Abrechnungsrecht.
        $this->authorizeBilling();

        $data = $request->validate([
            'send_mail' => ['nullable', 'boolean'],
            'email' => ['nullable', 'required_if_accepted:send_mail', 'email:rfc'],
            'note' => ['nullable', 'string', 'max:1000'],
            // MVP-650: optionale Mahngebühr + Zahlungsziel fürs Mahnschreiben.
            'fee' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'pay_until' => ['nullable', 'date'],
            // Textbausteine der Stufe (MVP-2010)
            'texts' => ['nullable', 'array:intro,closing,mail'],
            'texts.intro' => ['nullable', 'string', 'max:5000', new KnownTextPlaceholders([TextBlockDocument::Dunning], TextBlockSlot::Intro)],
            'texts.closing' => ['nullable', 'string', 'max:5000', new KnownTextPlaceholders([TextBlockDocument::Dunning], TextBlockSlot::Closing)],
            'texts.mail' => ['nullable', 'string', 'max:5000', new KnownTextPlaceholders([TextBlockDocument::Dunning], TextBlockSlot::Mail)],
        ]);

        // Vollzug im DunningService (MVP-691): eingegebene Gebühr/Frist sind
        // Override — die Dialog-Vorbelegung kam bereits aus der Org-Konfiguration.
        try {
            $result = app(\App\Services\Invoicing\DunningService::class)->dunInvoice($invoice, [
                'fee' => isset($data['fee']) && is_numeric($data['fee']) ? (float) $data['fee'] : null,
                'pay_until' => ! empty($data['pay_until']) ? \Carbon\CarbonImmutable::parse((string) $data['pay_until']) : null,
                'note' => $data['note'] ?? null,
                'send_mail' => ! empty($data['send_mail']),
                'email' => isset($data['email']) ? (string) $data['email'] : null,
                'texts' => $data['texts'] ?? null,
            ]);
        } catch (\App\Services\Invoicing\DunningException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($result['mailed']) {
            return redirect()->route('invoices.show', $invoice)
                ->with('status', __('Mahnstufe :level vermerkt und Mahnung an :email versendet.', ['level' => $result['level'], 'email' => (string) ($data['email'] ?? '')]));
        }

        return redirect()->route('invoices.show', $invoice)->with('status', __('Mahnstufe :level vermerkt.', ['level' => $result['level']]));
    }

    /** Dialog „Mahnsperre setzen" (MVP-874): Grund ist Pflicht. */
    public function dunningBlockForm(Invoice $invoice): View {
        $this->authorizeBilling();

        return view('invoices._dunning_block_dialog', ['invoice' => $invoice, 'isDialog' => true]);
    }

    /** Mahnsperre setzen (Feature 127, MVP-691/874): gesperrte Rechnungen bleiben im Mahnlauf und im Einzeldialog außen vor. */
    public function blockDunning(Request $request, Invoice $invoice, DunningService $dunning): RedirectResponse {
        $this->authorizeBilling();
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $dunning->block($invoice, (string) $data['reason'], $request->user() ?? abort(401));

        return redirect()->route('invoices.show', $invoice)->with('status', __('finance.dunning.flash_blocked', ['nr' => (string) $invoice->number]));
    }

    public function unblockDunning(Request $request, Invoice $invoice, DunningService $dunning): RedirectResponse {
        $this->authorizeBilling();
        $dunning->unblock($invoice, $request->user() ?? abort(401));

        return back()->with('status', __('finance.dunning.flash_unblocked', ['nr' => (string) $invoice->number]));
    }

    /**
     * Zustellversuch protokollieren (MVP-168): Kanal/Format/Empfänger/Hash.
     *
     * @param  array<string, mixed>  $meta
     */
    private function recordDispatch(Invoice $invoice, string $channel, ?string $format, ?string $recipient, ?string $sha256, array $meta = []): \App\Models\Document\DocumentDispatch {
        return \App\Models\Document\DocumentDispatch::query()->create([
            'organization_id' => $invoice->organization_id,
            'invoice_id' => $invoice->id,
            'document_kind' => \App\Enums\DocumentDesign\RenderDocumentKind::Invoice->value,
            'document_id' => $invoice->id,
            'channel' => $channel,
            'format' => $format,
            'status' => $channel === \App\Models\Document\DocumentDispatch::CHANNEL_EMAIL ? \App\Enums\Document\DocumentDispatchStatus::Queued : \App\Enums\Document\DocumentDispatchStatus::Sent,
            'recipient' => $recipient,
            'sha256' => $sha256,
            'meta' => $meta !== [] ? $meta : null,
            'created_by' => Auth::id(),
        ]);
    }

    /**
     * Widerspruch gegen eine (umsatzsteuerliche) Gutschrift dokumentieren
     * (§ 14 Abs. 2 UStG; Feature 066, Vollaudit 2026-07 M27): Lifecycle-
     * Vermerk mit Pflichtnote — der festgeschriebene Beleg bleibt unverändert.
     */
    public function documentObjection(Request $request, Invoice $invoice): RedirectResponse {
        $this->authorizeBilling();

        if (! $invoice->isCreditNote()) {
            return back()->with('error', __('Ein Widerspruch ist nur bei Gutschriften dokumentierbar.'));
        }
        if ($invoice->objection_at !== null) {
            return back()->with('error', __('Für diese Gutschrift ist bereits ein Widerspruch dokumentiert.'));
        }

        $data = $request->validate([
            'objection_note' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $invoice->update([
            'objection_at' => now(),
            'objection_note' => (string) $data['objection_note'],
        ]);
        $invoice->audit('invoice.objectionDocumented', ['note' => (string) $data['objection_note']]);

        return back()->with('status', __('Widerspruch dokumentiert — die Gutschrift verliert ihre Wirkung als Rechnung.'));
    }

    public function issue(Invoice $invoice): RedirectResponse {
        Gate::authorize('issue', $invoice);

        // Ausstellung läuft über die einzige Schreibstelle (Vollscan 2026-08-23,
        // B1): Pro-forma-Guard, Freigabepflicht (MVP-163), E-Rechnungs-
        // Validierung (MVP-164), Partei-Snapshot + tax_context-Freeze (MVP-162/243).
        $issuer = app(InvoiceIssueService::class);
        try {
            $issuer->assertIssuable($invoice);
        } catch (InvoiceIssueException $e) {
            if ($e->reason === InvoiceIssueException::REASON_EINVOICE_INVALID) {
                return redirect()->route('invoices.einvoice-validation', $invoice)->with('error', $e->getMessage());
            }

            return back()->with('error', $e->getMessage());
        }

        try {
            $issuer->issue($invoice);
        } catch (InvoiceIssueException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)->with('status', __('Rechnung gestellt.'));
    }

    public function pay(Invoice $invoice): RedirectResponse {
        Gate::authorize('pay', $invoice);
        $invoice->update([
            'status' => InvoiceStatus::Paid,
            'paid_on' => Tz::today($invoice->organization),
        ]);

        return redirect()->route('invoices.show', $invoice)->with('status', __('Rechnung bezahlt.'));
    }

    public function pdf(Invoice $invoice): SymfonyResponse {
        Gate::authorize('view', $invoice);
        $invoice->load(['items', 'customer', 'project']);

        // Hook: Wenn ein Plugin den PDF-Render übernehmen will (z. B. Lexoffice
        // liefert das offizielle PDF einer gepushten Rechnung), redirected
        // dieser Hook auf die Plugin-Route. So bleibt der Core entkoppelt.
        $hooked = ExternalReference::query()
            ->where('external_type', 'invoice')
            ->forReferenceable($invoice)
            ->first();

        if ($hooked !== null) {
            $pluginRoute = 'invoices.' . $hooked->plugin_id . '.pdf';
            if (\Illuminate\Support\Facades\Route::has($pluginRoute)) {
                return redirect()->route($pluginRoute, $invoice);
            }
        }

        $bytes = app(\App\Services\Invoicing\InvoicePdfRenderer::class)->output($invoice);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="rechnung-' . $invoice->number . '.pdf"',
        ]);
    }

    /**
     * E-Rechnung (Feature 045, Abschnitt 8): XRechnung-XML (UBL 2.1) zur
     * lokalen Ausgangsrechnung. Nur im Pfad „WorkDiary führt" — bei externer
     * Fakturierungshoheit (Lexoffice/DATEV) liegt die E-Rechnungs-Pflicht
     * beim führenden Programm (⇒ 404). Preflight-Fehler führen zurück zur
     * Detailansicht; Warnungen blockieren den Download nicht.
     */
    public function einvoiceDownload(Invoice $invoice, \App\Services\Invoicing\EInvoice\XRechnungGenerator $generator): SymfonyResponse {
        Gate::authorize('view', $invoice);
        $invoice->load(['items', 'customer']);

        // Pro-forma ist keine steuerliche Rechnung — nie als XRechnung (MVP-171).
        abort_if($invoice->isProforma(), 404);

        $billingMode = app(\App\Services\Billing\BillingModeResolver::class)->effectiveFor($invoice->customer);
        abort_if($billingMode->isExternal(), 404);

        $result = $generator->preflight($invoice);
        if ($result['errors'] !== []) {
            return redirect()->route('invoices.show', $invoice)
                ->with('error', __('invoicing.einvoice.error_intro') . ' ' . implode(' ', $result['errors']));
        }

        // Syntax aus dem Zustellformat (MVP-805): CII nur auf Wunsch des Empfängers.
        $syntax = $generator->syntaxFor($invoice);
        $xml = $generator->generate($invoice, $syntax);
        $filename = 'XRechnung_' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $invoice->number) . '.xml';
        $format = 'xrechnung_' . $syntax->value;

        // Übergabenachweis (MVP-168): Format + Dateihash revisionsfest im Audit.
        $invoice->audit('invoice.einvoice_exported', [
            'format' => $format,
            'filename' => $filename,
            'sha256' => CryptoHelper::hash($xml),
        ]);
        $this->recordDispatch($invoice, \App\Models\Document\DocumentDispatch::CHANNEL_DOWNLOAD, $format, null, CryptoHelper::hash($xml), ['filename' => $filename]);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * GAEB-Rechnung (X89) bzw. rechnungsbegründende Unterlage (X89B).
     *
     * **Keine zweite Rechnungshoheit** (D8): Führt ein externes System, bleibt
     * es führend — dann gibt es hier auch keine vollständige Rechnung
     * auszugeben, und der Download entfällt wie bei der XRechnung.
     *
     * Anders als dort ist die **Pro-forma-Rechnung zulässig**: GAEB kennt sie
     * als eigene Art, und die Datei sagt über `InvoiceType` selbst, dass sie
     * keine Zahlung fordert. Eine XRechnung könnte das nicht.
     */
    public function gaebDownload(Invoice $invoice, \App\Services\Invoicing\Contracts\InvoiceGaebExporter $export, Request $request): SymfonyResponse {
        Gate::authorize('view', $invoice);
        $invoice->load(['items', 'customer', 'organization']);

        $billingMode = app(\App\Services\Billing\BillingModeResolver::class)->effectiveFor($invoice->customer);
        abort_if($billingMode->isExternal(), 404);

        // X89B ist die Anlage zu einer Rechnung, keine Rechnung selbst.
        $phase = $request->string('format')->lower()->toString() === 'x89b'
            ? \ERechnungToolkit\Enums\GaebPhase::InvoiceAttachment
            : \ERechnungToolkit\Enums\GaebPhase::Invoice;

        $result = $export->export($invoice, $phase);

        $invoice->audit('invoice.einvoice_exported', [
            'format' => 'gaeb_' . strtolower($phase->value),
            'filename' => $result['filename'],
            'sha256' => CryptoHelper::hash($result['content']),
            'losses' => $result['losses'],
        ]);
        $this->recordDispatch(
            $invoice,
            \App\Models\Document\DocumentDispatch::CHANNEL_DOWNLOAD,
            'gaeb_' . strtolower($phase->value),
            null,
            CryptoHelper::hash($result['content']),
            ['filename' => $result['filename']],
        );

        return response($result['content'], 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
        ]);
    }

    /**
     * ZUGFeRD-Download (Feature 045, Abschnitt 8): PDF/A-3 (EN 16931) mit
     * eingebettetem CII-XML zur lokalen Ausgangsrechnung. Gleiche Gates und
     * Hoheits-Sperre wie {@see einvoiceDownload()}; die visuelle Darstellung
     * ist die bestehende Rechnungs-PDF-View (`invoices.pdf`). BT-10
     * (BuyerReference) ist hier — anders als bei der XRechnung — keine
     * Pflicht (Preflight mit Profil EN 16931).
     */
    public function zugferdDownload(Invoice $invoice, \App\Services\Invoicing\EInvoice\XRechnungGenerator $generator): SymfonyResponse {
        Gate::authorize('view', $invoice);
        $invoice->load(['items', 'customer', 'project']);

        // Pro-forma ist keine steuerliche Rechnung — nie als ZUGFeRD (MVP-171).
        abort_if($invoice->isProforma(), 404);

        $billingMode = app(\App\Services\Billing\BillingModeResolver::class)->effectiveFor($invoice->customer);
        abort_if($billingMode->isExternal(), 404);

        abort_unless($generator->zugferdAvailable(), 503, (string) __('invoicing.einvoice.zugferd.unavailable'));

        $result = $generator->preflight($invoice, \ERechnungToolkit\Enums\ERechnungProfile::EN16931);
        if ($result['errors'] !== []) {
            return redirect()->route('invoices.show', $invoice)
                ->with('error', __('invoicing.einvoice.zugferd.error_intro') . ' ' . implode(' ', $result['errors']));
        }

        // Feature 076: dieselbe komponierte Darstellung (Firmenbogen/Design)
        // wie der direkte PDF-Download — vor der XML-Einbettung (MVP-301).
        $visualHtml = app(\App\Services\Invoicing\InvoicePdfRenderer::class)->composedHtml($invoice);
        $pdf = $generator->generateZugferdPdf($invoice, $visualHtml);

        if ($pdf === null) {
            return redirect()->route('invoices.show', $invoice)
                ->with('error', __('invoicing.einvoice.zugferd.failed'));
        }

        $filename = 'ZUGFeRD_' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $invoice->number) . '.pdf';

        // Übergabenachweis (MVP-168, Restpaket): analog zum XRechnung-Pfad.
        $invoice->audit('invoice.einvoice_exported', [
            'format' => 'zugferd_pdf',
            'filename' => $filename,
            'sha256' => CryptoHelper::hash($pdf),
        ]);
        $this->recordDispatch($invoice, \App\Models\Document\DocumentDispatch::CHANNEL_DOWNLOAD, 'zugferd_pdf', null, CryptoHelper::hash($pdf), ['filename' => $filename]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function itemForm(Request $request, Invoice $invoice, ?InvoiceItem $item = null): View {
        Gate::authorize('update', $invoice);
        $item ??= new InvoiceItem(['line_kind' => in_array($request->query('kind'), ['title', 'text'], true) ? $request->query('kind') : 'item']);

        return view('invoices._item_form_dialog', [
            'invoice' => $invoice,
            'item' => $item,
            'textBlocks' => ($kind = $invoice->textDocument()) === null ? [] : app(DocumentTexts::class)->options($invoice, $kind, TextBlockSlot::Line),
            // Feature 160 (MVP-857): Typ für die Gruppierung, aktive Varianten für die Variantenwahl.
            'articles' => \App\Models\Article\Article::query()->where('sellable', true)->orderBy('name')->limit(500)
                ->with(['variants' => fn($q) => $q->where('status', \App\Enums\Article\ArticleStatus::Active->value)->orderBy('name')])
                ->get(['id', 'number', 'name', 'type', 'base_unit', 'default_sale_price', 'currency']),
        ]);
    }

    public function addItem(SaveInvoiceItemRequest $request, Invoice $invoice): RedirectResponse {
        Gate::authorize('update', $invoice);
        $data = $request->validated();
        if (($data['line_kind'] ?? 'item') !== 'item') {
            $invoice->items()->create($this->structureLine($data) + [
                'organization_id' => $invoice->organization_id,
                'position' => $data['position'] ?? ((int) $invoice->items()->max('position') + 1),
            ]);

            return redirect()->route('invoices.show', $invoice)->with('status', __('Position hinzugefügt.'));
        }
        $variantId = $this->resolveVariant($data);

        $item = $invoice->items()->create([
            'organization_id' => $invoice->organization_id,
            'article_id' => $data['article_id'] ?? null,
            'article_variant_id' => $variantId,
            'article_number_snapshot' => $this->articleNumberSnapshot($data['article_id'] ?? null, $variantId),
            'service_date' => $data['service_date'] ?? null,
            'service_from' => $data['service_from'] ?? null,
            'service_to' => $data['service_to'] ?? null,
            'description' => $data['description'],
            'quantity' => (string) $data['quantity'],
            'unit' => $data['unit'] ?? (string) __('invoicing.unit_hour'),
            'unit_price' => (string) $data['unit_price'],
            'discount_percent' => $data['discount_percent'] ?? null,
            'discount_amount' => $data['discount_amount'] ?? null,
            'tax_rate' => $data['tax_rate'] ?? null,
            'tax_category' => $data['tax_category'] ?? null,
            'labour_share_percent' => $data['labour_share_percent'] ?? null,
            'position' => $data['position'] ?? ((int) $invoice->items()->max('position') + 1),
        ]);

        // Kupferzuschlag zum Tagespreis als eigene Position (MVP-804, Feature 107).
        $surcharge = $request->boolean('add_copper_surcharge')
            ? app(\App\Services\Article\MetalSurchargeService::class)->salesSurchargeItem($item->article_id, (string) $item->quantity, $item->unit)
            : null;
        if ($surcharge !== null) {
            $invoice->items()->create($surcharge + [
                'organization_id' => $invoice->organization_id,
                'service_date' => $item->service_date,
                'tax_rate' => $data['tax_rate'] ?? null,
                'tax_category' => $data['tax_category'] ?? null,
                'position' => (int) $invoice->items()->max('position') + 1,
            ]);
        }

        $this->refreshTotals($invoice);

        return redirect()->route('invoices.show', $invoice)->with('status', __('Position hinzugefügt.'));
    }

    public function updateItem(SaveInvoiceItemRequest $request, Invoice $invoice, InvoiceItem $item): RedirectResponse {
        Gate::authorize('update', $invoice);
        abort_unless($item->invoice_id === $invoice->id, 404);
        $data = $request->validated();
        if (! $item->lineKind()->isPriced()) {
            $item->update(['description' => $data['description'], 'position' => $data['position'] ?? $item->position]);

            return redirect()->route('invoices.show', $invoice)->with('status', __('Position aktualisiert.'));
        }

        $oldDescription = (string) $item->description;
        $variantId = $this->resolveVariant($data);

        $item->update([
            'article_id' => $data['article_id'] ?? null,
            'article_variant_id' => $variantId,
            'article_number_snapshot' => $this->articleNumberSnapshot($data['article_id'] ?? null, $variantId),
            'service_date' => $data['service_date'] ?? null,
            'service_from' => $data['service_from'] ?? null,
            'service_to' => $data['service_to'] ?? null,
            'description' => $data['description'],
            'quantity' => (string) $data['quantity'],
            'unit' => $data['unit'] ?? $item->unit,
            'unit_price' => (string) $data['unit_price'],
            'discount_percent' => $data['discount_percent'] ?? null,
            'discount_amount' => $data['discount_amount'] ?? null,
            'tax_rate' => array_key_exists('tax_rate', $data) ? $data['tax_rate'] : $item->tax_rate,
            'tax_category' => array_key_exists('tax_category', $data) ? $data['tax_category'] : $item->tax_category,
            'labour_share_percent' => array_key_exists('labour_share_percent', $data) ? $data['labour_share_percent'] : $item->labour_share_percent,
            'position' => $data['position'] ?? $item->position,
        ]);

        // Wörterbuch-Kandidaten aus der manuellen Korrektur — Aufnahme NUR
        // über den bestätigten „Merken?"-Dialog, nie still.
        $pairs = \App\Services\Invoicing\TextCorrectionDiff::candidates($oldDescription, (string) $data['description']);
        if ($pairs !== []) {
            session()->flash('text_correction_learn', ['pairs' => $pairs]);
        }

        $this->refreshTotals($invoice);

        return redirect()->route('invoices.show', $invoice)->with('status', __('Position aktualisiert.'));
    }

    /**
     * Titel- oder Textzeile (MVP-1054): nur Bezeichnung, kein Betrag.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function structureLine(array $data): array {
        return [
            'line_kind' => (string) $data['line_kind'],
            'description' => (string) $data['description'],
            'quantity' => '0',
            'unit' => '',
            'unit_price' => '0',
        ];
    }

    public function removeItem(Invoice $invoice, InvoiceItem $item): RedirectResponse {
        Gate::authorize('update', $invoice);
        abort_unless($item->invoice_id === $invoice->id, 404);

        $item->delete();
        $this->refreshTotals($invoice);

        return redirect()->route('invoices.show', $invoice)->with('status', __('Position entfernt.'));
    }

    /**
     * Feature 160 (MVP-857): eine Variante gehört zum gewählten Artikel der
     * eigenen Organisation — sonst Feldfehler statt stiller Korrektur.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveVariant(array $data): ?int {
        $variantId = isset($data['article_variant_id']) && $data['article_variant_id'] !== '' ? (int) $data['article_variant_id'] : null;
        if ($variantId === null) {
            return null;
        }
        $articleId = isset($data['article_id']) && $data['article_id'] !== '' ? (int) $data['article_id'] : null;
        $variant = \App\Models\Article\ArticleVariant::query()->whereKey($variantId)->first();
        if ($articleId === null || $variant === null || (int) $variant->article_id !== $articleId) {
            throw \Illuminate\Validation\ValidationException::withMessages(['article_variant_id' => (string) __('invoicing.free.error.variant_mismatch')]);
        }

        return $variantId;
    }

    /** SKU der Variante, sonst Artikelnummer — als Belegwert eingefroren (Feature 160). */
    private function articleNumberSnapshot(mixed $articleId, ?int $variantId): ?string {
        if ($variantId !== null) {
            $sku = \App\Models\Article\ArticleVariant::query()->whereKey($variantId)->value('sku');
            if (is_string($sku) && $sku !== '') {
                return mb_substr($sku, 0, 64);
            }
        }
        if ($articleId !== null && $articleId !== '') {
            $number = \App\Models\Article\Article::query()->whereKey((int) $articleId)->value('number');
            if (is_string($number) && $number !== '') {
                return mb_substr($number, 0, 64);
            }
        }

        return null;
    }

    /** Feature 160 (MVP-858): offene Fertigungsauslieferungen des Kunden zur Übernahme (globaler Header-Zeitraum). */
    public function deliveriesForm(Invoice $invoice, \App\Services\Invoicing\DeliveryInvoicingService $service): View {
        Gate::authorize('update', $invoice);
        Gate::authorize('viewAny', \App\Models\Manufacturing\ManufacturingOrder::class);
        abort_unless(app(\App\Services\Licensing\FeatureFlagResolver::class)->isEnabled('module.lager'), 404);
        $range = app(DateRangeContext::class)->current();

        return view('invoices._deliveries_dialog', [
            'invoice' => $invoice,
            'candidates' => $service->candidatesFor($invoice, $range['from'], $range['to']),
            'range' => $range,
        ]);
    }

    public function attachDeliveries(Request $request, Invoice $invoice, \App\Services\Invoicing\DeliveryInvoicingService $service): RedirectResponse {
        Gate::authorize('update', $invoice);
        Gate::authorize('viewAny', \App\Models\Manufacturing\ManufacturingOrder::class);
        abort_unless(app(\App\Services\Licensing\FeatureFlagResolver::class)->isEnabled('module.lager'), 404);
        $data = $request->validate([
            'delivery_ids' => ['required', 'array', 'min:1', 'max:100'],
            'delivery_ids.*' => ['required', 'string', 'max:64'],
        ]);
        $ids = [];
        foreach ((array) $data['delivery_ids'] as $raw) {
            $decoded = \App\Support\Sqid::decodeOrNumeric(\App\Models\Inventory\StockDelivery::class, $raw);
            if ($decoded !== null) {
                $ids[] = (int) $decoded;
            }
        }
        $items = $service->attach($invoice, $ids, $request->user());

        return redirect()->route('invoices.show', $invoice)->with('status', __('invoicing.free.flash.deliveries_attached', ['count' => $items->count()]));
    }

    private function refreshTotals(Invoice $invoice): void {
        $invoice->load(['items', 'customer', 'organization']);
        // Der Steuerfall folgt den aktuellen Kundendaten, solange der Beleg Entwurf ist (MVP-1623).
        $this->flashTaxCaseAlignment(app(\App\Services\Invoicing\InvoiceIssueService::class)->alignTaxCase($invoice));
        $invoice->recalculate();
        $invoice->save();
    }

    /** Ein von Hand geänderter Hinweistext bleibt beim Steuerfallwechsel stehen — die Person prüft ihn selbst. */
    private function flashTaxCaseAlignment(\App\Enums\Invoicing\TaxCaseAlignment $alignment): void {
        if ($alignment === \App\Enums\Invoicing\TaxCaseAlignment::NoteKept) {
            session()->flash('warning', (string) __('invoicing.tax_case.note_kept'));
        } elseif ($alignment === \App\Enums\Invoicing\TaxCaseAlignment::Mixed) {
            session()->flash('warning', (string) __('invoicing.tax_case.place_of_supply_mixed'));
        } elseif ($alignment === \App\Enums\Invoicing\TaxCaseAlignment::LineRates) {
            session()->flash('warning', (string) __('invoicing.tax_case.line_rates_aligned'));
        }
    }

    /** MVP-416: Rabatt-/Skonto-Konditionen des Entwurfs (Dialog); Ort des Grundstücks nur bei einer Grundstücksleistung (MVP-1706). */
    public function conditionsForm(Invoice $invoice): View {
        Gate::authorize('update', $invoice);

        return view('invoices._conditions_dialog', [
            'invoice' => $invoice,
            'propertyPlace' => $invoice->organization !== null && app(PlaceOfSupplyResolver::class)->includesProperty($invoice),
        ]);
    }

    /** MVP-416: Belegrabatt (Prozent XOR Betrag) + Skonto-Kondition — nur vor Ausstellung. */
    public function updateConditions(Request $request, Invoice $invoice): RedirectResponse {
        Gate::authorize('update', $invoice);
        abort_if($invoice->party_snapshot !== null, 403, (string) __('Ausgestellte Belege sind unveränderlich.'));

        $propertyCountry = $request->input('property_country');
        if (is_string($propertyCountry)) {
            $request->merge(['property_country' => StringHelper::trimToNull(strtoupper($propertyCountry))]);
        }
        $data = $request->validate([
            // MVP-1706: leer = Einsatzort des Auftrags bzw. Inland.
            'property_country' => ['sometimes', 'nullable', 'string', Rule::enum(CountryCode::class)],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'prohibits:discount_amount'],
            'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'skonto_percent' => ['nullable', 'numeric', 'min:0.01', 'max:100', 'required_with:skonto_days'],
            'skonto_days' => ['nullable', 'integer', 'min:1', 'max:365', 'required_with:skonto_percent'],
            // MVP-1053: leer = Regel der Organisation.
            'labour_cost_disclosure' => ['nullable', 'in:0,1'],
        ]);

        $invoice->fill([
            'discount_percent' => $data['discount_percent'] ?? null,
            'discount_amount' => $data['discount_amount'] ?? null,
            'skonto_percent' => $data['skonto_percent'] ?? null,
            'skonto_days' => $data['skonto_days'] ?? null,
            'is_labour_cost_disclosed' => isset($data['labour_cost_disclosure']) ? $data['labour_cost_disclosure'] === '1' : null,
        ]);
        if (array_key_exists('property_country', $data)) {
            $invoice->property_country = $data['property_country'];
        }
        $invoice->load(['items', 'customer', 'organization']);
        $this->flashTaxCaseAlignment(app(\App\Services\Invoicing\InvoiceIssueService::class)->alignTaxCase($invoice));
        $invoice->recalculate();
        $invoice->save();

        return redirect()->route('invoices.show', $invoice)->with('status', __('Konditionen gespeichert.'));
    }

    /**
     * Direktes Storno (nur draft/issued). Bezahlte Rechnungen müssen über
     * eine Korrekturrechnung storniert werden — siehe {@see creditNote()}.
     */
    /**
     * Storniert eine Rechnung.
     *
     * **Entwurf**: schlichter Statuswechsel — der Beleg hat das Haus nie
     * verlassen. **Ausgestellt**: es entsteht ein Stornobeleg mit eigener
     * Nummer, im selben Schritt ausgestellt — lässt er sich nicht ausstellen,
     * bleibt die Rechnung unverändert (Sicherheitsscan 2026-08-23, S-37). Vorher setzte auch dort nur
     * der Status um; die ausgestellte Rechnung blieb beim Kunden im Umlauf,
     * ohne Gegenbeleg. Nach § 14c UStG und GoBD wird ein ausgestellter Beleg
     * nur durch einen zweiten storniert, nicht durch ein geändertes Etikett.
     */
    public function cancel(Request $request, Invoice $invoice, InvoiceGenerator $gen): RedirectResponse {
        Gate::authorize('cancel', $invoice);
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        // Ausgestellt oder nur durch freiwerdende Vorauszahlungen teilbezahlt (MVP-1544): Stornobeleg.
        if ($invoice->status !== InvoiceStatus::Draft) {
            try {
                $cancellation = $gen->cancellationFor($invoice, $data['reason'] ?? null, (int) Auth::id());
            } catch (InvoiceIssueException $e) {
                return back()->with('error', $e->getMessage());
            }

            return redirect()->route('invoices.show', $cancellation)
                ->with('status', __('invoicing.cancellation.issued', ['number' => $cancellation->number]));
        }

        $invoice->cancel($data['reason'] ?? null, (int) Auth::id());

        return redirect()->route('invoices.show', $invoice)
            ->with('status', __('Rechnung storniert.'));
    }

    /**
     * Erzeugt eine Gutschrift (Korrekturrechnung) zu einer bezahlten Rechnung.
     * Leitet auf die neue Korrekturrechnung weiter.
     */
    public function creditNote(Invoice $invoice, InvoiceGenerator $gen): RedirectResponse {
        Gate::authorize('createCreditNote', $invoice);
        $credit = $gen->creditNoteFor($invoice, (int) Auth::id());

        return redirect()->route('invoices.show', $credit)
            ->with('status', $this->createdNotice($credit, __('Korrekturrechnung :nr erstellt.', ['nr' => $credit->number])));
    }

    /** Vergibt ein Programm die Nummer, wirkt die Korrektur erst mit der Übertragung (MVP-1154). */
    private function createdNotice(Invoice $document, string $created): string {
        if (! \App\Services\Numbering\NumberSequenceService::isDraft($document->number)) {
            return $created;
        }
        $authority = app(\App\Services\Numbering\NumberAuthority::class);

        return (string) __('numbering.flash.transfer_pending', [
            'document' => $document->documentLabel(),
            'program' => $authority->sourceLabel($authority->sourceFor((int) $document->organization_id, $document->numberScope())),
        ]);
    }

    /**
     * Zeigt den Versand-Dialog mit Empfängern, Template-Auswahl und Freitext.
     */
    public function sendForm(\Illuminate\Http\Request $request, Invoice $invoice): View {
        Gate::authorize('send', $invoice);
        $invoice->load(['customer', 'items']);

        // KI-Begleittext-Entwurf (Feature 084, MVP-405-Rest): ?ki=1 lädt den
        // Dialog mit vorbefülltem custom_text — nie Auto-Versand.
        [$aiUsable, $aiText, $aiError] = $this->coveringTextFor(
            $request,
            \App\Services\Ai\Contracts\CoveringTextSuggester::CAPABILITY_MAIL_TEXT,
            fn (): string => app(\App\Services\Ai\Contracts\CoveringTextSuggester::class)->suggestMailText($invoice),
        );

        $templates = InvoiceMailTemplate::query()
            ->forKind(\App\Enums\DocumentDesign\RenderDocumentKind::Invoice)
            ->where(function ($q) use ($invoice): void {
                $q->where('organization_id', $invoice->organization_id)
                    ->orWhereNull('organization_id');
            })
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $defaultTemplate = InvoiceMailTemplate::defaultFor($invoice->organization_id);
        // Phase 206: Ansprechpartner des Bereichs Rechnungen, sonst Hauptkontakt (Feature 217).
        $defaultTo = \App\Services\Stammdaten\ContactPersons::recipientFor($invoice->customer, \App\Models\Contacts\ContactArea::INVOICES)['email'] ?? '';

        return view('invoices._send_dialog', [
            'invoice' => $invoice,
            'templates' => $templates,
            'defaultTemplateId' => $defaultTemplate->id,
            'defaultTo' => $defaultTo,
            'variables' => InvoiceMailTemplate::availableVariables(),
            'mailText' => app(DocumentTexts::class)->mail($invoice, $invoice->textDocument() ?? TextBlockDocument::Invoice),
            'aiUsable' => $aiUsable,
            'aiText' => $aiText,
            'aiError' => $aiError,
        ]);
    }

    /**
     * Versendet die Rechnung. Multi-Empfänger (To/CC), automatisches BCC an
     * Absender, optional Statusübergang draft→issued, Queue, PDF-Anhang.
     */
    public function send(Request $request, Invoice $invoice): RedirectResponse {
        Gate::authorize('send', $invoice);

        // Der Versand stellt einen Entwurf aus (markSent) — dieselben
        // Voraussetzungen wie issue(), sonst verließe eine unfreigegebene
        // Rechnung das Haus (Vollscan 2026-08-23, B1).
        $issuer = app(InvoiceIssueService::class);
        if ($issuer->wouldIssue($invoice)) {
            try {
                $issuer->assertIssuable($invoice);
            } catch (InvoiceIssueException $e) {
                return back()->with('error', $e->getMessage());
            }
        }

        // Feature 128 (MVP-692): Der Dialog postet die Vorlage als Sqid
        // (InvoiceMailTemplate nutzt HasSqid); rohe IDs (Tests/API) bleiben gültig.
        $rawTemplate = $request->input('template_id');
        if (is_string($rawTemplate) && $rawTemplate !== '' && ! ctype_digit($rawTemplate)) {
            $request->merge(['template_id' => app(\App\Support\SqidEncoder::class)->decode(InvoiceMailTemplate::class, $rawTemplate)]);
        }

        $this->splitRecipientLists($request);

        $data = $request->validate([
            'template_id' => ['required', 'integer', new \App\Rules\ExistsInCurrentOrganization('invoice_mail_templates')],
            'to' => ['required', 'array', 'min:1', 'max:20'],
            'to.*' => ['required', 'email:rfc'],
            'cc' => ['nullable', 'array', 'max:20'],
            'cc.*' => ['email:rfc'],
            'bcc' => ['nullable', 'array', 'max:20'],
            'bcc.*' => ['email:rfc'],
            'custom_text' => ['nullable', 'string', 'max:5000'],
            'bcc_sender' => ['nullable', 'boolean'],
            'delivery_format' => ['nullable', \Illuminate\Validation\Rule::enum(InvoiceDeliveryFormat::class)],
        ]);

        $deliveryFormat = InvoiceDeliveryFormat::tryFrom((string) ($data['delivery_format'] ?? ''))
            ?? $invoice->delivery_format
            ?? InvoiceDeliveryFormat::Pdf;
        if ($invoice->isProforma() && $deliveryFormat->isElectronic()) {
            return back()->withInput()->with('error', __('invoice-import.error.proforma'));
        }
        // Behördenempfänger (Feature 196): genau eine XRechnungs-Datei je Mail, kein PDF daneben.
        $invoice->loadMissing(['customer', 'organization']);
        $recipientProfile = app(\App\Services\Invoicing\EInvoice\RecipientProfiles::class)->for($invoice->customer, $invoice->organization);
        if ($recipientProfile->xmlOnlyMail() && ! in_array($deliveryFormat, [InvoiceDeliveryFormat::XRechnung, InvoiceDeliveryFormat::XRechnungCii], true)) {
            return back()->withInput()->with('error', __('invoicing.recipient_profile.error.xml_only'));
        }
        if ($deliveryFormat->isElectronic()) {
            $invoice->loadMissing(['items', 'customer']);
            // Der Queue-Job sieht nach markSent() den gestellten Datensatz; der Preflight prüft ihn im Speicher.
            $validationInvoice = $issuer->issuedProbe($invoice);
            $generator = app(\App\Services\Invoicing\EInvoice\XRechnungGenerator::class);
            $profile = $deliveryFormat->needsZugferd()
                ? \ERechnungToolkit\Enums\ERechnungProfile::EN16931
                : \ERechnungToolkit\Enums\ERechnungProfile::XRECHNUNG;
            $preflight = $generator->preflight($validationInvoice, $profile);
            if ($preflight['errors'] !== []) {
                return back()->withInput()->with('error', __('invoicing.einvoice.error_intro') . ' ' . implode(' ', $preflight['errors']));
            }
            if ($deliveryFormat->needsZugferd() && ! $generator->zugferdAvailable()) {
                return back()->withInput()->with('error', __('invoicing.einvoice.zugferd.unavailable'));
            }
        }

        /** @var InvoiceMailTemplate $template */
        $template = InvoiceMailTemplate::query()->findOrFail($data['template_id']);
        // Org-Sicherheit: globale Templates oder Templates der eigenen Org
        if ($template->organization_id !== null && $template->organization_id !== $invoice->organization_id) {
            abort(403);
        }
        // Feature 128 (MVP-692): Vorlagen gelten je Belegart.
        abort_unless($template->document_kind === \App\Enums\DocumentDesign\RenderDocumentKind::Invoice->value, 422, (string) __('Vorlage passt nicht zur Belegart.'));

        // Vergibt ein Programm die Nummer, stellt der Versand erst aus — Betreff und PDF tragen dann dessen Nummer (MVP-1166).
        if (\App\Services\Numbering\NumberSequenceService::isDraft($invoice->number) && ! $issuer->wouldIssue($invoice)) {
            return back()->withInput()->with('error', __('numbering.issue.issue_first', ['document' => $invoice->documentLabel()]));
        }
        // Elektronisch erst ausstellen (Feature 196): die XML trägt die Unterlagen, die erst die Ausstellung erzeugt und einfriert.
        if ($issuer->wouldIssue($invoice) && (\App\Services\Numbering\NumberSequenceService::isDraft($invoice->number) || $deliveryFormat->isElectronic())) {
            try {
                $issuer->issue($invoice);
            } catch (InvoiceIssueException $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        }

        // Belegsprache (Feature 034, MVP-721; MVP-1680): Vorlagen-Platzhalter (Belegart, Datum) in der Sprache des Belegs.
        $rendered = \App\Support\DocumentLocale::run($invoice->documentLocale(), fn (): array => $template->renderForInvoice($invoice, $data['custom_text'] ?? null));

        $bcc = $data['bcc'] ?? [];
        if (! empty($data['bcc_sender'])) {
            $senderAddr = (string) config('mail.from.address');
            if ($senderAddr !== '' && ! in_array($senderAddr, $bcc, true)) {
                $bcc[] = $senderAddr;
            }
        }

        // Zustellnachweis (MVP-168): jeder Versand ist ein eigener Versuch.
        // Vollaudit 2026-07 (M26): Dispatch VOR dem Queuen — Status/Message-ID/
        // Dateihash schreibt der Versandpfad (Listener + Mailable) nach.
        $dispatch = $this->recordDispatch($invoice, \App\Models\Document\DocumentDispatch::CHANNEL_EMAIL, $deliveryFormat->dispatchFormat(), implode(', ', $data['to']), null, [
            'cc' => $data['cc'] ?? [],
            'template_id' => $template->id,
        ]);

        $mail = new InvoiceMail($invoice, $rendered['subject'], $rendered['html'], $rendered['text'], (int) $dispatch->id, $deliveryFormat);
        $pending = Mail::to($data['to']);
        if (! empty($data['cc'])) {
            $pending->cc($data['cc']);
        }
        if (! empty($bcc)) {
            $pending->bcc($bcc);
        }
        $pending->queue($mail);

        $invoice->markSent();

        return redirect()->route('invoices.show', $invoice)
            ->with('status', __('Rechnung an :count Empfänger versendet.', [
                'count' => count($data['to']),
            ]));
    }

    /**
     * Pro-forma → echte Rechnung (MVP-171): neue Nummer aus dem
     * Rechnungskreis, voller Ausstellungs-Weg danach; die Pro-forma
     * bleibt unverändert verknüpft.
     */
    public function proformaConvert(Invoice $invoice, \App\Services\Invoicing\QuoteService $quotes): RedirectResponse {
        Gate::authorize('create', Invoice::class);
        abort_unless($invoice->isProforma(), 404);

        /** @var \App\Models\Platform\User $actor */
        $actor = Auth::user();
        try {
            $real = $quotes->proformaToInvoice($invoice, $actor);
        } catch (\App\Services\Billing\BillingModeLockedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('invoices.show', $real)
            ->with('status', __('Rechnung :nr aus Pro-forma :proforma erstellt.', ['nr' => $real->number, 'proforma' => $invoice->number]));
    }
}
