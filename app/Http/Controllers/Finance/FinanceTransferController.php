<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FinanceTransferController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\{BillingMode, TransferChannel, TransferStatus, TransferTarget};
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Finance\BillingTransfer;
use App\Models\Material\MaterialUsage;
use App\Models\Platform\User;
use App\Models\Time\TimeEntry;
use App\Services\Ai\Contracts\{ItemTextSuggester, SuggestionView};
use App\Services\Billing\BillingModeResolver;
use App\Services\Finance\{BillingPositionBuilder, BillingTransferException, BillingTransferService, TransferPool};
use App\Services\Finance\Contracts\TransferSource;
use App\Services\Finance\Targets\{FacturationTarget, FacturationTargetRegistry, FileTarget, TransferTaxCases};
use App\Services\Licensing\ModuleExtensions;
use App\Support\{ErrorText, Sqid};
use App\Support\Query\DateRange;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Auth, Gate, Storage};
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Faktura-Übergabe (Feature 045, Teil B): Liste, Anlage, Vorschau und
 * Ausführung von Übergabenachweisen an Lexoffice bzw. als Datei-Paket.
 * Statusmaschine über {@see BillingTransferService}, Ziele über
 * {@see FacturationTargetRegistry}.
 */
class FinanceTransferController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    public function __construct(
        private readonly BillingTransferService $service,
        private readonly BillingModeResolver $modeResolver,
        private readonly TransferPool $pool,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', BillingTransfer::class);

        $filters = [
            'customer' => (string) $request->query('customer', ''),
            'channel' => (string) $request->query('channel', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'target' => (string) $request->query('target', 'all'),
        ];

        $customerId = Sqid::decode(Customer::class, $filters['customer']);

        $query = BillingTransfer::query()
            ->with(['customer:id,name', 'creator:id,name'])
            ->when($customerId !== null, fn($q) => $q->where('customer_id', $customerId))
            ->when(TransferChannel::tryFrom($filters['channel']) !== null, fn($q) => $q->where('channel', $filters['channel']))
            ->when(TransferStatus::tryFrom($filters['status']) !== null, fn($q) => $q->where('status', $filters['status']))
            ->orderByDesc('created_at');

        // Globaler Header-Zeitraum, Überlappung mit Leistungszeitraum (offene
        // Grenzen = Treffer). Gilt nur für ABGESCHLOSSENE Nachweise: aktive
        // (Entwurf/Bestätigt/Fehlgeschlagen) sind Arbeitsvorrat und bleiben
        // immer sichtbar — sonst „verschwindet" eine frisch angelegte
        // Übergabe, deren Leistungszeitraum nicht ins Header-Fenster fällt.
        $range = $this->globalDateRange();
        $activeStatuses = [TransferStatus::Draft->value, TransferStatus::Confirmed->value, TransferStatus::Failed->value];
        $query->where(fn($q) => $q
            ->whereIn('status', $activeStatuses)
            ->orWhere(fn($closed) => $closed
                ->where(fn($p) => $p->whereNull('period_to')->orWhereDate('period_to', '>=', $range['from']->toDateString()))
                ->where(fn($p) => $p->whereNull('period_from')->orWhereDate('period_from', '<', DateRange::dayAfter($range['to'])))));

        $hasActiveFilters = $customerId !== null
            || TransferChannel::tryFrom($filters['channel']) !== null
            || TransferStatus::tryFrom($filters['status']) !== null;

        $showPool = $request->query('view') === 'pool';
        $pool = $this->poolRows($request, $customerId, TransferChannel::tryFrom($filters['channel']), TransferTarget::tryFrom($filters['target']));

        return view('finance.transfers.index', [
            'transfers' => $showPool ? null : $query->paginate(25)->withQueryString(),
            'filters' => $filters,
            'hasActiveFilters' => $showPool
                ? $customerId !== null || TransferChannel::tryFrom($filters['channel']) !== null || TransferTarget::tryFrom($filters['target']) !== null || $pool['all']
                : $hasActiveFilters,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'canCreate' => $this->allowedChannels() !== [],
            'showPool' => $showPool,
            'pool' => $pool,
            'resaleDraftable' => $showPool && $this->resaleDraftable(),
        ]);
    }

    /**
     * Sammelanlage aus dem Übergabe-Vorrat (MVP-2123): je gewähltem Kunden und
     * Kanal ein Entwurf mit dem Ziel seines Fakturierungswegs. Bestätigt und
     * übertragen wird je Übergabe — erst dort stehen Positionen und Texte fest.
     */
    public function bulkStore(Request $request): RedirectResponse {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['string', 'max:80'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $period = ['from' => $data['from'] ?? null, 'to' => $data['to'] ?? null];
        $guard = app(\App\Services\AccountingMigration\CutoverGuard::class);

        $created = 0;
        /** @var list<string> $skipped */
        $skipped = [];
        foreach (array_unique($data['ids']) as $key) {
            [$sqid, $channelValue] = array_pad(explode(':', $key, 2), 2, '');
            $channel = TransferChannel::tryFrom($channelValue);
            $customerId = Sqid::decode(Customer::class, $sqid);
            if ($channel === null || ! in_array($channel, TransferPool::CHANNELS, true) || $customerId === null) {
                continue;
            }
            Gate::authorize('create', [BillingTransfer::class, $channel]);

            $customer = Customer::query()->with('organization:id,settings')->find($customerId);
            if (! $customer instanceof Customer) {
                continue;
            }
            $target = self::defaultTargetFor($this->modeResolver->effectiveFor($customer));
            $label = $customer->name . ' (' . $channel->label() . ')';
            if (! $guard->allowsTarget($customer, $target)) {
                $skipped[] = $label . ': ' . (string) $guard->blockReason($customer, $target);

                continue;
            }
            // Ein offener Entwurf hält die Quellen nicht; ein zweiter daneben führte dieselben Zeiten doppelt.
            if (BillingTransfer::query()->where('customer_id', $customer->id)->where('channel', $channel)->where('status', TransferStatus::Draft)->exists()) {
                $skipped[] = $label . ': ' . (string) __('finance.pool.skip.draft_exists');

                continue;
            }

            try {
                $this->service->createDraft($customer, $channel, $target, $period, null, $this->authUser());
                $created++;
            } catch (BillingTransferException $e) {
                $skipped[] = $label . ': ' . $e->getMessage();
            }
        }

        $redirect = $created > 0
            ? redirect()->route('finance.transfers.index', ['status' => TransferStatus::Draft->value])
                ->with('success', trans_choice('finance.pool.flash.created', $created, ['count' => $created]))
            : redirect()->route('finance.transfers.index', ['view' => 'pool'])
                ->with('error', (string) __('finance.pool.flash.none_created'));

        return $skipped !== []
            ? $redirect->with('warning', (string) __('finance.pool.flash.skipped', ['list' => implode(' · ', $skipped)]))
            : $redirect;
    }

    /**
     * Entwürfe aus markierten Zeiten der Liste „Offene Zeiten“ (MVP-2129): je
     * Kunde der Auswahl ein Entwurf nur mit diesen Zeiten, ohne Zeitraum. Was
     * nicht übergabefähig ist (nicht abrechenbar, ohne Kunde, reserviert,
     * Kundenkonto), fällt über {@see TransferPool::timeEntries()} heraus.
     */
    public function storeFromEntries(Request $request): RedirectResponse {
        Gate::authorize('create', [BillingTransfer::class, TransferChannel::Time]);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['string', 'max:40'],
        ]);
        $ids = Sqid::decodeMany(TimeEntry::class, $data['ids']);

        /** @var array<int, list<int>> $byCustomer */
        $byCustomer = [];
        foreach ($ids === [] ? [] : $this->pool->timeEntries(null)->whereIn('time_entries.id', $ids)->with('project:id,customer_id')->get() as $entry) {
            $entryCustomerId = $entry->project?->customer_id;
            if ($entryCustomerId !== null) {
                $byCustomer[(int) $entryCustomerId][] = (int) $entry->id;
            }
        }
        $guard = app(\App\Services\AccountingMigration\CutoverGuard::class);

        /** @var list<BillingTransfer> $created */
        $created = [];
        /** @var list<string> $skipped */
        $skipped = [];
        foreach (Customer::query()->with('organization:id,settings')->whereIn('id', array_keys($byCustomer))->orderBy('name')->get() as $customer) {
            $target = self::defaultTargetFor($this->modeResolver->effectiveFor($customer));
            if (! $guard->allowsTarget($customer, $target)) {
                $skipped[] = $customer->name . ': ' . (string) $guard->blockReason($customer, $target);

                continue;
            }
            try {
                $created[] = $this->service->createDraft($customer, TransferChannel::Time, $target, [], $byCustomer[(int) $customer->id], $this->authUser());
            } catch (BillingTransferException $e) {
                $skipped[] = $customer->name . ': ' . $e->getMessage();
            }
        }

        if ($created === []) {
            return back()->withErrors(['ids' => $skipped !== [] ? implode(' · ', $skipped) : (string) __('finance.pool.flash.none_transferable')]);
        }
        $redirect = (count($created) === 1
            ? redirect()->route('finance.transfers.show', $created[0])
            : redirect()->route('finance.transfers.index', ['status' => TransferStatus::Draft->value]))
            ->with('success', trans_choice('finance.pool.flash.created', count($created), ['count' => count($created)]));

        return $skipped !== []
            ? $redirect->with('warning', (string) __('finance.pool.flash.skipped', ['list' => implode(' · ', $skipped)]))
            : $redirect;
    }

    /**
     * Mehrere Entwürfe bestätigen (MVP-2130). Jede Übergabe geht den Weg des
     * Einzelschritts; ihre Hinweise nennt die Meldung je Kunde. Übertragen
     * bleibt je Übergabe.
     */
    public function bulkConfirm(Request $request): RedirectResponse {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['string', 'max:40'],
        ]);
        $ids = Sqid::decodeMany(BillingTransfer::class, $data['ids']);

        $confirmed = 0;
        /** @var list<string> $notes */
        $notes = [];
        foreach (BillingTransfer::query()->with('customer:id,name')->whereIn('id', $ids)->where('status', TransferStatus::Draft)->orderBy('id')->get() as $transfer) {
            Gate::authorize('confirm', $transfer);
            $label = ($transfer->customer->name ?? '—') . ' (' . $transfer->channel->label() . ')';
            try {
                $this->service->confirm($transfer, $this->authUser());
                $confirmed++;
            } catch (BillingTransferException $e) {
                $notes[] = $label . ': ' . $e->getMessage();

                continue;
            }
            foreach ($this->confirmWarnings($transfer) as $warning) {
                $notes[] = $label . ': ' . $warning;
            }
        }

        $redirect = redirect()->route('finance.transfers.index', ['status' => $confirmed > 0 ? TransferStatus::Confirmed->value : TransferStatus::Draft->value]);
        $redirect = $confirmed > 0
            ? $redirect->with('success', trans_choice('finance.pool.flash.confirmed', $confirmed, ['count' => $confirmed]))
            : $redirect->with('error', (string) __('finance.pool.flash.none_confirmed'));

        return $notes !== [] ? $redirect->with('warning', implode(' · ', $notes)) : $redirect;
    }

    /**
     * Anlage-Dialog (Modal-Partial). Optionaler ?customer={sqid} belegt das
     * Ziel aus dem effektiven billing_mode vor. Ohne Vorwahl gilt der
     * Org-Standard, und jede Kundenoption trägt ihr Ziel, dem die Zielauswahl
     * im Dialog folgt — ein fester Rückfall auf „Datei“ ließ Übergaben am
     * führenden Programm vorbeilaufen.
     */
    public function create(Request $request): View {
        $allowedChannels = $this->allowedChannels();
        abort_if($allowedChannels === [], 403);

        $customers = Customer::query()->with('organization:id,settings')->orderBy('name')->get(['id', 'name', 'billing_mode', 'organization_id']);

        $selected = null;
        $rawCustomer = (string) $request->query('customer', '');
        if ($rawCustomer !== '') {
            $selectedId = Sqid::decode(Customer::class, $rawCustomer);
            $selected = $selectedId !== null ? $customers->firstWhere('id', $selectedId) : null;
            abort_if($selected === null, 404);
        }

        $mode = $selected !== null ? $this->modeResolver->effectiveFor($selected) : null;
        $targetByCustomer = $customers->mapWithKeys(fn (Customer $customer): array => [
            (int) $customer->id => self::defaultTargetFor($this->modeResolver->effectiveFor($customer)),
        ]);

        // Vorbelegung aus „Offene Zeiten“ und dem Vorrat (MVP-2125): Kanal und Zeitraum der Herkunftsliste.
        $prefillChannel = TransferChannel::tryFrom((string) $request->query('channel', ''));
        $openCounts = $this->pool->counts(array_values(array_filter(TransferPool::CHANNELS, fn (TransferChannel $c): bool => in_array($c, $allowedChannels, true))));

        return view('finance.transfers._form_dialog', [
            'openCounts' => $openCounts,
            'prefill' => [
                'channel' => $prefillChannel !== null && in_array($prefillChannel, $allowedChannels, true) ? $prefillChannel->value : null,
                'from' => self::dayFromQuery($request, 'from'),
                'to' => self::dayFromQuery($request, 'to'),
            ],
            'customers' => $customers,
            'selectedCustomer' => $selected,
            'selectedMode' => $mode,
            'targetByCustomer' => $targetByCustomer,
            'allowedChannels' => $allowedChannels,
            'allowedTargets' => $this->availableTargets($selected, $mode, $targetByCustomer->all()),
            'defaultTarget' => self::defaultTargetFor($mode ?? $this->modeResolver->forOrganization($this->currentOrganizationOrNull())),
            'showDatevHint' => $mode === BillingMode::Datev,
        ]);
    }

    public function store(Request $request): RedirectResponse {
        $customerId = Sqid::decodeOrNumeric(Customer::class, (string) $request->input('customer_id'));
        $request->merge(['customer_id' => $customerId]);

        $data = $request->validate([
            'customer_id' => ['required', 'integer', new \App\Rules\ExistsInCurrentOrganization('customers')],
            'channel' => ['required', 'string', Rule::enum(TransferChannel::class)],
            'target' => ['required', 'string', Rule::enum(TransferTarget::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $channel = TransferChannel::from($data['channel']);
        Gate::authorize('create', [BillingTransfer::class, $channel]);

        /** @var Customer $customer */
        $customer = Customer::query()->findOrFail($data['customer_id']);

        // Ziel gegen effektiven Fakturierungsweg prüfen (Lexoffice nur bei Lexoffice-Hoheit).
        $target = TransferTarget::from($data['target']);
        $mode = $this->modeResolver->effectiveFor($customer);
        if (! in_array($target, self::allowedTargetsFor($mode), true)) {
            return back()->withErrors([
                'target' => (string) __('finance.error.target_not_allowed', ['mode' => $mode->label()]),
            ])->withInput();
        }

        // MVP-653: nach dem Umschaltstichtag ist das Quellsystem gesperrt —
        // dieselbe Quelle darf nie an beide Fakturaziele gehen.
        $guard = app(\App\Services\AccountingMigration\CutoverGuard::class);
        if (! $guard->allowsTarget($customer, $target)) {
            return back()->withErrors(['target' => (string) $guard->blockReason($customer, $target)])->withInput();
        }

        /** @var User $actor */
        $actor = Auth::user();

        try {
            $transfer = $this->service->createDraft(
                $customer,
                $channel,
                $target,
                ['from' => $data['from'] ?? null, 'to' => $data['to'] ?? null],
                null,
                $actor,
            );
        } catch (BillingTransferException $e) {
            return back()->withErrors(['from' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('finance.transfers.show', $transfer)
            ->with('success', __('finance.flash.created'));
    }

    /** Vorschau: entstehende Positionen (Zeit-Blöcke bzw. Material) + Quellen. */
    public function show(BillingTransfer $transfer): View {
        Gate::authorize('view', $transfer);

        $transfer->load(['customer:id,name,currency,hourly_rate', 'creator:id,name', 'externalReference',
            'corrects:id,status,transferred_at', 'corrections:id,corrects_transfer_id,status,created_at',
            'journal' => fn($q) => $q->orderBy('id')]);
        $transfer->items->loadMorph('source', [
            TimeEntry::class => ['project:id,name', 'user:id,name'],
            MaterialUsage::class => ['timesheet:id,work_date,project_id', 'timesheet.project:id,name'],
        ]);

        $positions = $this->transferPositions($transfer);
        // Steuerfall und Vorprüfung (MVP-1712): nur, solange noch etwas hinausgehen kann.
        $openForTransfer = in_array($transfer->status, [TransferStatus::Draft, TransferStatus::Confirmed, TransferStatus::Failed], true) && $positions->isNotEmpty();
        $taxCases = $openForTransfer ? app(TransferTaxCases::class)->for($transfer, $positions) : [];
        // Rechnung beim Anbieter (Feature 196): Nachweise und Versand trotz externer Rechnungshoheit.
        $externalInvoices = \App\Models\Finance\ExternalInvoice::query()
            ->whereIn('id', \App\Models\Finance\ExternalInvoicePosition::query()->where('billing_transfer_id', $transfer->id)->select('external_invoice_id'))
            ->orderBy('id')->get();

        return view('finance.transfers.show', [
            'transfer' => $transfer,
            // Rückweg zu den offenen Zeiten des Kunden (MVP-2125), für alle, die die Liste sehen dürfen.
            'openTimesUrl' => $transfer->channel === TransferChannel::Time
                && ($this->authUser()->isAdmin() || Gate::allows('timeEntry.viewAny'))
                    ? route('finance.open-times.index', ['customer' => Sqid::encode(Customer::class, (int) $transfer->customer_id), 'all' => 1])
                    : null,
            'positions' => $positions,
            'externalInvoices' => $externalInvoices,
            'taxCases' => $taxCases,
            'taxCaseBlocker' => $openForTransfer ? app(TransferTaxCases::class)->blocker($transfer, self::adapterFor($transfer), $taxCases) : null,
            'externalProvider' => $transfer->status === TransferStatus::Transferred ? app(\App\Services\Finance\ExternalInvoices\ExternalInvoiceProviders::class)->forTransfer($transfer) : null,
            'freeExternalPositions' => $transfer->status === TransferStatus::Transferred ? count(app(\App\Services\Finance\ExternalInvoices\ExternalInvoiceService::class)->freePositionIds($transfer)) : 0,
            // Summe der entstehenden Positionen: bei gesetzter Taktung liegt sie
            // über der Quellsumme des Transfers (die den Nachweis abbildet).
            'positionTotals' => [
                'quantity' => (float) $positions->sum(fn($p): float => $p->quantityFloat()),
                'amount' => (float) $positions->sum(fn($p): float => $p->amountFloat()),
            ],
            'unpricedPositions' => $positions->filter(fn($p): bool => $p->isUnpriced())->count(),
            // Erneute Pauschale für einen schon abgerechneten Auftrag (MVP-1850): gemeldet, nicht gesperrt.
            'flatRepeatOrders' => $openForTransfer ? app(BillingPositionBuilder::class)->repeatedFlatRateOrders($transfer) : [],
            // Bearbeiten nur zwischen Bestätigen und Übertragen; Menge/Preis
            // zusätzlich nur mit finance.config (sie bestimmen den Betrag).
            'canEditPositions' => Gate::allows('confirm', $transfer)
                && TransferPositionController::isOpenForEditing($transfer),
            'canEditTexts' => Gate::allows('confirm', $transfer) && self::textsEditable($transfer),
            // Korrektur-Übergabe zu einem übergebenen Nachweis (MVP-490) —
            // nur solange er nicht storniert ist (danach sind die Quellen frei
            // und gehören in eine frische Übergabe).
            'canCorrect' => $transfer->status === TransferStatus::Transferred
                && Gate::allows('markTransferred', $transfer)
                && Gate::allows(\App\Enums\User\Permission::FinanceConfig->value),
            // Storno eines übergebenen Nachweises: gibt die Quellen frei.
            'canCancel' => $transfer->status === TransferStatus::Transferred
                && Gate::allows('cancel', $transfer)
                && Gate::allows(\App\Enums\User\Permission::FinanceConfig->value),
            'canEditPositionPrices' => Gate::allows(\App\Enums\User\Permission::FinanceConfig->value),
            'aiUsable' => TransferPositionController::isOpenForEditing($transfer)
                && app(SuggestionView::class)->capabilityUsable(ItemTextSuggester::CAPABILITY_ITEM),
            'aiSuggestions' => app(SuggestionView::class)
                ->openSuggestionsFor((new \App\Models\Finance\BillingTransferPosition)->getMorphClass(), $positions),
        ]);
    }

    /** draft → confirmed bzw. failed → confirmed (erneut versuchen). */
    public function confirm(BillingTransfer $transfer): RedirectResponse {
        Gate::authorize('confirm', $transfer);

        try {
            $this->service->confirm($transfer, $this->authUser());
        } catch (BillingTransferException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        $warnings = $this->confirmWarnings($transfer);
        if ($warnings !== []) {
            return back()
                ->with('success', __('finance.flash.confirmed'))
                ->with('warning', implode(' ', $warnings));
        }

        return back()->with('success', __('finance.flash.confirmed'));
    }

    /**
     * confirmed → Ziel-Adapter ausführen: Erfolg ⇒ markTransferred (Quellen
     * verbraucht), Fehler ⇒ markFailed mit Meldung (Quellen bleiben frei,
     * Retry über confirm()).
     */
    public function execute(BillingTransfer $transfer, FacturationTargetRegistry $targets): RedirectResponse {
        Gate::authorize('markTransferred', $transfer);

        // Guard VOR Ziel-Aufruf: kein Remote-Entwurf aus unbestätigtem Transfer.
        if ($transfer->status !== TransferStatus::Confirmed) {
            return back()->withErrors([
                'status' => (string) __('finance.error.illegal_transition', [
                    'from' => $transfer->status->label(),
                    'to' => TransferStatus::Transferred->label(),
                ]),
            ]);
        }

        // Vorprüfung (MVP-1712): Ein Steuerfall, den das Ziel nicht abbildet, oder
        // mehrere Steuerfälle gehen nicht still als steuerpflichtig hinaus. Es
        // ist nichts gesendet; der Nachweis bleibt bestätigt.
        $taxBlocker = app(TransferTaxCases::class)->blocker($transfer, self::adapterFor($transfer));
        if ($taxBlocker !== null) {
            return back()->withErrors(['transfer' => $taxBlocker]);
        }

        try {
            $result = $targets->for($transfer->target)->transfer($transfer);
        } catch (Throwable $e) {
            $this->service->markFailed($transfer, mb_substr($e->getMessage(), 0, 1000), $this->authUser());

            return back()->withErrors(['transfer' => __('finance.flash.failed') . ' ' . ErrorText::for($e)]);
        }

        $this->service->markTransferred($transfer, $result->externalReference, $result->filePath, $this->authUser());

        return back()->with('success', __('finance.flash.transferred'));
    }

    /**
     * Rechnungstexte des Nachweises (MVP-491): Einleitung und Schlussbemerkung
     * des Belegs. Änderbar, solange nichts rausgegangen ist.
     */
    public function updateTexts(Request $request, BillingTransfer $transfer): RedirectResponse {
        Gate::authorize('confirm', $transfer);
        abort_unless(self::textsEditable($transfer), 403);

        $data = $request->validate([
            'intro_text' => ['nullable', 'string', 'max:2000'],
            'closing_text' => ['nullable', 'string', 'max:2000'],
        ]);

        $transfer->update([
            'intro_text' => filled($data['intro_text'] ?? null) ? trim((string) $data['intro_text']) : null,
            'closing_text' => filled($data['closing_text'] ?? null) ? trim((string) $data['closing_text']) : null,
        ]);

        $transfer->record('texts_edited', ['intro' => filled($transfer->intro_text), 'closing' => filled($transfer->closing_text)], Auth::id());

        return back()->with('success', __('finance.flash.texts_updated'));
    }

    /** Belegtexte sind bis zur Übergabe änderbar (Entwurf oder bestätigt). */
    public static function textsEditable(BillingTransfer $transfer): bool {
        return in_array($transfer->status, [TransferStatus::Draft, TransferStatus::Confirmed], true);
    }

    /**
     * Korrektur-Übergabe zu einem übergebenen Nachweis (MVP-490): legt einen
     * neuen Nachweis mit denselben Quellen an, der ausdrücklich auf den
     * ursprünglichen verweist. Der alte bleibt unverändert stehen.
     */
    public function correct(Request $request, BillingTransfer $transfer): RedirectResponse {
        Gate::authorize('markTransferred', $transfer);
        abort_unless(Gate::allows(\App\Enums\User\Permission::FinanceConfig->value), 403);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $correction = $this->service->createCorrection($transfer, $data['reason'] ?? null, $this->authUser());
        } catch (BillingTransferException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return redirect()
            ->route('finance.transfers.show', $correction)
            ->with('success', __('finance.flash.correction_created'));
    }

    /** draft|confirmed → voided (Quellen wieder frei). */
    public function void(BillingTransfer $transfer): RedirectResponse {
        Gate::authorize('void', $transfer);

        try {
            $this->service->void($transfer, $this->authUser());
        } catch (BillingTransferException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return redirect()
            ->toList('finance.transfers.index')
            ->with('success', __('finance.flash.voided'));
    }

    /**
     * transferred → cancelled (Storno): Rückweg, wenn der beim Ziel entstandene
     * Beleg-Entwurf verworfen wurde. Gibt die Quellen wieder frei (soweit kein
     * anderer Nachweis sie hält); den Beleg im Zielsystem entfernt der Storno
     * NICHT — das bestätigt der Nutzer im Dialog.
     */
    public function cancel(Request $request, BillingTransfer $transfer): RedirectResponse {
        Gate::authorize('cancel', $transfer);
        abort_unless(Gate::allows(\App\Enums\User\Permission::FinanceConfig->value), 403);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->cancel($transfer, $data['reason'] ?? null, $this->authUser());
        } catch (BillingTransferException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return back()->with('success', __('finance.flash.cancelled'));
    }

    /** Leistungsnachweis der übergebenen Zeiten (Feature 196): dieselbe Vorlage wie an der Rechnung. */
    public function activityReport(BillingTransfer $transfer): \Symfony\Component\HttpFoundation\Response {
        Gate::authorize('view', $transfer);

        $pdf = app(\App\Services\Invoicing\ActivityReportPdfRenderer::class)->outputForTransfer($transfer);
        abort_if($pdf === null, 404);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="leistungsnachweis-uebergabe-' . $transfer->getKey() . '.pdf"',
        ]);
    }

    /** Download des Datei-Übergabepakets (Gate-geprüft, Pfad-sicher). */
    public function download(BillingTransfer $transfer): StreamedResponse {
        Gate::authorize('view', $transfer);

        $path = (string) $transfer->file_path;
        // Pfad-Härtung: nur Finance-Export-Verzeichnis, keine Traversal-Segmente (defensiv, obwohl serverseitig gesetzt).
        abort_unless($path !== '' && str_starts_with($path, FileTarget::BASE_PATH . '/'), 404);
        abort_if(str_contains($path, '..'), 404);

        $disk = Storage::disk(FileTarget::DISK);
        abort_unless($disk->exists($path), 404);

        $stream = $disk->readStream($path);
        abort_if($stream === null, 404);

        return response()->streamDownload(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, basename($path), ['Content-Type' => 'text/csv']);
    }

    // ── intern ─────────────────────────────────────────────────────────

    /** Ziel-Adapter der Übergabe; ohne geladenes Plugin keiner (das Übertragen meldet das dann selbst). */
    private static function adapterFor(BillingTransfer $transfer): ?FacturationTarget {
        try {
            return app(FacturationTargetRegistry::class)->for($transfer->target);
        } catch (\RuntimeException) {
            return null;
        }
    }

    /**
     * Übergabe-Vorrat für Reiter und Zähler: offene Positionen je Kunde und
     * Kanal im Zeitraum der Kopfzeile, mit `all` ohne Zeitraum. Was außerhalb
     * liegt, wird gezählt gemeldet — wie in „Offene Zeiten“.
     *
     * @return array{rows: list<array{key: string, customer: Customer, channel: TransferChannel, count: int, quantity: float, amount: float, oldest: \Carbon\CarbonImmutable|null, target: TransferTarget, blocked: string|null, draft: BillingTransfer|null, selectable: bool}>, outside: int, all: bool, period: array{from: string|null, to: string|null}, targets: list<TransferTarget>}
     */
    private function poolRows(Request $request, ?int $customerId, ?TransferChannel $channel, ?TransferTarget $targetFilter): array {
        $all = $request->boolean('all');
        [$from, $to] = $this->globalDateRangeBounds();
        $period = $all ? ['from' => null, 'to' => null] : ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        $channels = array_values(array_filter(TransferPool::CHANNELS, fn (TransferChannel $c): bool => $channel === null || $c === $channel));

        $everything = $this->pool->rows($channels);
        $shown = $all ? $everything : $this->pool->rows($channels, $period);

        $customers = Customer::query()->with('organization:id,settings')
            ->whereIn('id', array_values(array_unique(array_column($everything, 'customer_id'))))
            ->get()->keyBy('id');
        /** @var array<int, TransferTarget> $targets Ziel aus dem Fakturierungsweg je Kunde */
        $targets = [];
        foreach ($customers as $customer) {
            $targets[(int) $customer->id] = self::defaultTargetFor($this->modeResolver->effectiveFor($customer));
        }
        $matches = static fn (array $row): bool => isset($targets[$row['customer_id']])
            && ($customerId === null || $row['customer_id'] === $customerId)
            && ($targetFilter === null || $targets[$row['customer_id']] === $targetFilter);
        $shown = array_values(array_filter($shown, $matches));
        $outside = $all ? 0 : max(0, array_sum(array_column(array_filter($everything, $matches), 'count')) - array_sum(array_column($shown, 'count')));

        $drafts = BillingTransfer::query()
            ->where('status', TransferStatus::Draft)
            ->whereIn('customer_id', array_values(array_unique(array_column($shown, 'customer_id'))))
            ->orderBy('id')
            ->get()
            ->keyBy(fn (BillingTransfer $transfer): string => $transfer->customer_id . ':' . $transfer->channel->value);
        $guard = app(\App\Services\AccountingMigration\CutoverGuard::class);
        $creatable = $this->allowedChannels();

        $rows = [];
        foreach ($shown as $row) {
            /** @var Customer $customer */
            $customer = $customers->get($row['customer_id']);
            $target = $targets[$row['customer_id']];
            $blocked = $guard->allowsTarget($customer, $target) ? null : (string) $guard->blockReason($customer, $target);
            $draft = $drafts->get($customer->id . ':' . $row['channel']->value);
            $rows[] = [
                'key' => $customer->sqid . ':' . $row['channel']->value,
                'customer' => $customer,
                'channel' => $row['channel'],
                'count' => $row['count'],
                'quantity' => $row['quantity'],
                'amount' => $row['amount'],
                'oldest' => $row['oldest'],
                'target' => $target,
                'blocked' => $blocked,
                'draft' => $draft,
                'selectable' => $blocked === null && $draft === null && in_array($row['channel'], $creatable, true),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => [mb_strtolower((string) $a['customer']->name), $a['channel']->value] <=> [mb_strtolower((string) $b['customer']->name), $b['channel']->value]);

        return [
            'rows' => $rows,
            'outside' => $outside,
            'all' => $all,
            'period' => $period,
            // Nur Ziele, die im Vorrat vorkommen — der Filter bietet nichts an, was leer bliebe.
            'targets' => array_values(array_filter(TransferTarget::cases(), static fn (TransferTarget $t): bool => in_array($t, $targets, true))),
        ];
    }

    /**
     * Hinweise nach dem Bestätigen (MVP-485, MVP-1712, MVP-1850): gemeldet, nicht
     * gesperrt — eine Nullrechnung, eine wiederholte Pauschale und ein Steuerfall,
     * den das Ziel nicht abbildet.
     *
     * @return list<string>
     */
    private function confirmWarnings(BillingTransfer $transfer): array {
        $warnings = [];
        $unpriced = $transfer->positions()->where('unit_price', '<=', 0)->count();
        if ($unpriced > 0) {
            $warnings[] = (string) __('finance.position.unpriced_hint', ['count' => $unpriced]);
        }
        $flatRepeats = app(BillingPositionBuilder::class)->repeatedFlatRateOrders($transfer);
        if ($flatRepeats !== []) {
            $warnings[] = trans_choice('invoicing.flat_repeat.transfer', count($flatRepeats), ['count' => count($flatRepeats), 'orders' => implode(', ', $flatRepeats)]);
        }
        $taxBlocker = app(TransferTaxCases::class)->blocker($transfer->refresh(), self::adapterFor($transfer));
        if ($taxBlocker !== null) {
            $warnings[] = (string) __('finance.tax_case.confirm_warning', ['reason' => $taxBlocker]);
        }

        return $warnings;
    }

    /** Reselling führt seine Perioden über den eigenen Rechnungsentwurf; der Vorrat verweist dorthin. */
    private function resaleDraftable(): bool {
        if (! Gate::allows('create', [BillingTransfer::class, TransferChannel::Resale])) {
            return false;
        }
        foreach (app(ModuleExtensions::class)->activeFor(TransferSource::class, $this->currentOrganizationOrNull()) as $class) {
            if (app($class)->channel() === TransferChannel::Resale) {
                return true;
            }
        }

        return false;
    }

    private static function dayFromQuery(Request $request, string $key): ?string {
        $value = (string) $request->query($key, '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    /** @return list<TransferChannel> */
    private function allowedChannels(): array {
        return array_values(array_filter(
            TransferChannel::cases(),
            fn(TransferChannel $c) => Gate::allows('create', [BillingTransfer::class, $c]),
        ));
    }

    /**
     * Zulässige Ziele je Fakturierungsweg: Lexoffice nur bei Lexoffice-Hoheit,
     * das Datei-Paket steht immer offen.
     *
     * @return list<TransferTarget>
     */
    public static function allowedTargetsFor(BillingMode $mode): array {
        return array_values(array_unique([$mode->transferTarget(), TransferTarget::File], SORT_REGULAR));
    }

    /**
     * Auswählbare Ziele: Hoheit des Fakturierungswegs minus die nach dem
     * Umschaltstichtag gesperrten Ziele (MVP-653). Ohne gewählten Kunden die
     * Ziele aller angebotenen Kunden plus Datei-Paket; der Server prüft beim
     * Speichern gegen den dann gewählten Kunden.
     *
     * @param  array<int, TransferTarget>  $customerTargets
     * @return list<TransferTarget>
     */
    private function availableTargets(?Customer $customer, ?BillingMode $mode, array $customerTargets = []): array {
        $targets = $mode !== null
            ? self::allowedTargetsFor($mode)
            : array_values(array_filter(TransferTarget::cases(), fn (TransferTarget $target): bool => $target === TransferTarget::File || in_array($target, $customerTargets, true)));

        if ($customer === null) {
            return $targets;
        }

        return array_values(app(\App\Services\AccountingMigration\CutoverGuard::class)->filterTargets($customer, $targets));
    }

    public static function defaultTargetFor(BillingMode $mode): TransferTarget {
        return match ($mode) {
            BillingMode::Lexoffice => TransferTarget::Lexoffice,
            BillingMode::OrgaMax => TransferTarget::OrgaMax,
            BillingMode::SevDesk => TransferTarget::SevDesk,
            BillingMode::Easybill => TransferTarget::Easybill,
            default => TransferTarget::File,
        };
    }

    /**
     * Positionen für die Anzeige: im Entwurf frisch berechnet, ab dem
     * Bestätigen die eingefrorenen (MVP-487). Beides liefert derselbe
     * {@see BillingPositionBuilder} — deshalb zeigt die Vorschau, was gesendet
     * wird.
     *
     * @return Collection<int, \App\Models\Finance\BillingTransferPosition>
     */
    private function transferPositions(BillingTransfer $transfer): Collection {
        return app(BillingPositionBuilder::class)->positionsFor($transfer);
    }
}
