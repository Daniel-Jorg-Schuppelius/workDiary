<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExpenseController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Travel;

use APIToolkit\Exceptions\ApiException;
use App\Enums\Expense\{ExpenseStatus, PaymentMethod};
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Http\Requests\Travel\SaveExpenseRequest;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Travel\{Expense, ExpenseCategory};
use App\Services\Billing\ExpenseLinkProviderResolver;
use App\Services\Expense\ExpenseService;
use App\Support\{CsvExport, SortableQuery, Tz};
use App\Support\ErrorText;
use App\Support\Query\DateRange;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    public function __construct(
        private readonly ExpenseService $service,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', Expense::class);

        [$from, $to] = $this->resolveRange($request);

        $statusFilter = $request->string('status')->toString();
        $statusEnum = $statusFilter !== '' ? ExpenseStatus::tryFrom($statusFilter) : null;

        $query = Expense::query()
            ->with(['category:id,label,color,icon', 'project:id,name', 'customer:id,name'])
            ->withCount('attachments')
            ->where('user_id', Auth::id())
            ->whereBetween('date', DateRange::days($from, $to));

        if ($statusEnum !== null) {
            $query->where('status', $statusEnum->value);
        }

        [$sort, $dir] = SortableQuery::apply($query, $request, [
            'date' => 'date',
            'vendor' => 'vendor',
            'description' => 'description',
            'amount' => 'amount_gross',
            'status' => 'status',
        ], 'date', 'desc');

        $expenses = $query->paginate(25)->withQueryString();

        $totalsQuery = Expense::query()
            ->where('user_id', Auth::id())
            ->whereBetween('date', DateRange::days($from, $to));

        $totals = [
            'gross' => (float) (clone $totalsQuery)->sum('amount_gross'),
            'reimbursable' => (float) (clone $totalsQuery)
                ->whereIn('status', [ExpenseStatus::Approved->value, ExpenseStatus::Reimbursed->value, ExpenseStatus::Invoiced->value])
                ->whereIn('payment_method', PaymentMethod::reimbursableValues())
                ->sum('amount_gross'),
            'pending' => (int) (clone $totalsQuery)->where('status', ExpenseStatus::Pending->value)->count(),
            'reimbursement_pending' => (float) Expense::query()
                ->where('user_id', Auth::id())
                ->where('status', ExpenseStatus::Approved->value)
                ->whereIn('payment_method', PaymentMethod::reimbursableValues())
                ->whereNull('reimbursed_at')
                ->sum('amount_gross'),
            'current_month' => (float) Expense::query()
                ->where('user_id', Auth::id())
                ->whereBetween('date', DateRange::days(Tz::today()->startOfMonth(), Tz::today()->endOfMonth()))
                ->sum('amount_gross'),
        ];

        return view('expenses.index', [
            'expenses' => $expenses,
            'from' => $from,
            'to' => $to,
            'totals' => $totals,
            'sort' => $sort,
            'dir' => $dir,
            'statusFilter' => $statusFilter,
            'statusOptions' => ExpenseStatus::cases(),
        ]);
    }

    /**
     * Scan-Beleg → Auslagen-Vorschlag (Feature 088 P3, MVP-669): erzeugt aus
     * einem PDF-Scan eine Entwurfs-Auslage mit extrahierten Werten und dem
     * Beleg als Anhang — der Mensch bestätigt im Formular, nie Auto-Buchung.
     */
    public function scan(Request $request, \App\Services\Expense\ExpenseScanService $scanner): RedirectResponse {
        Gate::authorize('create', Expense::class);

        $request->validate([
            'receipt' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,tif,tiff', 'max:20480'],
        ]);

        /** @var \Illuminate\Http\UploadedFile $file */
        $file = $request->file('receipt');
        /** @var \App\Models\Platform\User $actor */
        $actor = Auth::user();
        $organization = $this->currentOrganization();

        $result = $scanner->createDraftFromScan($file, $actor, $organization);

        return redirect()->toList('expenses.index')
            ->with('success', __('Beleg gelesen — bitte Werte prüfen und speichern. Kategorie und Händler ergänzt der Mensch, nicht die Maschine.'))
            ->with('open_dialog', route('expenses.edit', $result['expense']));
    }

    public function create(Request $request): View {
        Gate::authorize('create', Expense::class);

        return view('expenses._form_dialog', [
            'expense' => null,
            'date' => $request->date('date')?->toDateString() ?? Tz::today()->toDateString(),
        ] + $this->formData());
    }

    public function store(SaveExpenseRequest $request): RedirectResponse {
        Gate::authorize('create', Expense::class);

        $data = $request->validated();
        $data['user_id'] = Auth::id();
        /** @var User $user */
        $user = Auth::user();
        $data['organization_id'] = $this->currentOrganization()->id;

        $expense = $this->service->create($data);

        if ($request->boolean('submit_after_save')) {
            try {
                $this->service->submitForApproval($expense);
            } catch (ValidationException $e) {
                return $this->rejectedChange($expense, $e);
            }

            return redirect()->toList('expenses.index')
                ->with('success', __('Spese erfasst und zur Genehmigung eingereicht.'));
        }

        return redirect()->toList('expenses.index')
            ->with('success', __('Spese als Entwurf gespeichert.'));
    }

    public function edit(Expense $expense): View {
        Gate::authorize('update', $expense);

        return view('expenses._form_dialog', [
            'expense' => $expense,
            'date' => $expense->date->toDateString(),
        ] + $this->formData());
    }

    /**
     * Belegdatei zur Auslage (Feature 105, MVP-550). Erst mit hinterlegtem
     * Beleg ist die Auslage für sich prüfbar — und erst dann lässt sie sich
     * später überhaupt in die Buchhaltung übernehmen (Feature 106).
     */
    public function receipt(Expense $expense, ExpenseLinkProviderResolver $providers): View {
        Gate::authorize('view', $expense);

        $provider = $providers->current();
        $linked = $provider->voucherFor($expense);

        return view('expenses._receipt_dialog', [
            'expense' => $expense,
            'attachments' => $expense->attachments()->get(),
            'canUpload' => Gate::allows('update', $expense),
            'canLink' => Gate::allows('link', $expense),
            'linkedVoucher' => $linked,
            // Ohne angebundene Buchhaltung (NullExpenseLinkProvider) sagt der
            // Dialog das klar, statt nur „keine Vorschläge" zu zeigen (B9).
            'hasProvider' => $provider->isAvailable(),
            'providerLabel' => $provider->label(),
            // Feature 106: aktiver Belegpush - nur anbieten, wo er möglich ist.
            'canPush' => Gate::allows('link', $expense) && $provider->canPush($expense),
            'wasPushed' => $linked !== null && $provider->wasPushed($expense),
            // MVP-802: Gegenbeleg und daraus entstandene Korrektur.
            'counterVoucher' => $provider->counterVoucherFor($expense),
            'correction' => $expense->corrections()->orderBy('id')->first(),
            // Vorschläge nur, solange nichts zugeordnet ist — sonst lädt der
            // Dialog Kandidaten, die niemand mehr braucht.
            'suggestions' => $linked === null ? $provider->suggestionsFor($expense) : collect(),
        ]);
    }

    /**
     * Bestätigt die Zuordnung zu einem Buchhaltungsbeleg (Feature 105,
     * MVP-551). Ab dann führt der Beleg: die Auslage zählt nicht mehr
     * eigenständig in den Aufwand.
     */
    public function linkVoucher(Request $request, Expense $expense, ExpenseLinkProviderResolver $providers): RedirectResponse {
        Gate::authorize('link', $expense);

        try {
            $voucher = $providers->current()->link($expense, (string) $request->input('voucher'));
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }
        $expense->audit('expense.voucher_linked', ['voucher_number' => $voucher->number]);

        return back()->with('success', __('expenses.receipt.linked', ['number' => $voucher->number ?? '—']));
    }

    public function unlinkVoucher(Expense $expense, ExpenseLinkProviderResolver $providers): RedirectResponse {
        Gate::authorize('link', $expense);

        try {
            $providers->current()->unlink($expense);
        } catch (\RuntimeException $e) {
            // Gepushte Verknüpfung (Feature 106): der Beleg existiert
            // unwiderruflich - die Verknüpfung bleibt.
            return back()->with('error', ErrorText::for($e));
        }
        $expense->audit('expense.voucher_unlinked', []);

        return back()->with('success', __('expenses.receipt.unlinked'));
    }

    /**
     * Aktiver Belegpush in die Buchhaltung (Feature 106): legt die genehmigte
     * Auslage als Einkaufsbeleg im führenden System an — die Dublette kann
     * gar nicht erst entstehen, die externe ID kommt beim Anlegen zurück.
     *
     * Der Push ist terminal (kein Update/Delete im Zielsystem); Korrekturen
     * laufen als Gegenbeleg dort, die Auslage bleibt verknüpft und gesperrt.
     */
    public function pushVoucher(Expense $expense, ExpenseLinkProviderResolver $providers): RedirectResponse {
        Gate::authorize('link', $expense);

        $provider = $providers->current();
        $retry = $provider->wasPushed($expense);
        try {
            $voucher = $provider->pushVoucher($expense);
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        } catch (\Throwable $e) {
            report($e);
            // Nur eine Absage (4xx) belegt, dass nichts entstanden ist; nach Abbruch oder Serverfehler ist es offen.
            $refused = $e instanceof ApiException && intdiv($e->getResponse()?->getStatusCode() ?? 0, 100) === 4;

            return back()->with('error', $refused
                ? __('Die Übergabe an die Buchhaltung ist fehlgeschlagen — es wurde kein Beleg angelegt.')
                : __('expenses.receipt.push_unclear'));
        }
        if (! $retry) {
            $expense->audit('expense.voucher_pushed', ['external_id' => $voucher->externalId]);
        }

        $response = back()->with('success', __('Auslage als Beleg übergeben (ID :id). Ab jetzt führt der Beleg.', ['id' => $voucher->externalId]));

        return match (true) {
            $voucher->filesPending => $response->with('warning', __('expenses.receipt.files_pending')),
            $voucher->rejectedFiles !== [] => $response->with('warning', __('expenses.receipt.files_rejected', ['files' => implode(', ', $voucher->rejectedFiles)])),
            default => $response,
        };
    }

    /**
     * Korrektur einer übergebenen Auslage per Gegenbeleg (MVP-802): Der Beleg im
     * Zielsystem bleibt, eine Einkaufsgutschrift hebt ihn auf, und ein neuer
     * Entwurf mit Bezug auf die ursprüngliche Auslage nimmt die richtigen Werte auf.
     */
    public function correct(Request $request, Expense $expense, \App\Services\Expense\ExpenseCorrectionService $corrections): RedirectResponse {
        Gate::authorize('link', $expense);

        $data = $request->validate(['correction_reason' => ['required', 'string', 'min:5', 'max:500']]);

        try {
            $draft = $corrections->correct($expense, (string) $data['correction_reason'], $request->user() ?? abort(401));
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('Der Gegenbeleg konnte nicht angelegt werden — es wurde nichts geändert.'));
        }

        return redirect()->toList('expenses.index')
            ->with('success', __('Gegenbeleg angelegt. Die korrigierte Auslage liegt als Entwurf bereit (#:id).', ['id' => $draft->id]));
    }

    public function update(SaveExpenseRequest $request, Expense $expense): RedirectResponse {
        Gate::authorize('update', $expense);

        try {
            $this->service->update($expense, $request->validated());
        } catch (ValidationException $e) {
            return $this->rejectedChange($expense, $e);
        }

        if ($request->boolean('submit_after_save') && $expense->fresh()?->isSubmittable() === true) {
            try {
                $this->service->submitForApproval($expense);
            } catch (ValidationException $e) {
                return $this->rejectedChange($expense, $e);
            }

            return redirect()->toList('expenses.index')
                ->with('success', __('Spese gespeichert und zur Genehmigung eingereicht.'));
        }

        return redirect()->toList('expenses.index')
            ->with('success', __('Spese aktualisiert.'));
    }

    public function destroy(Expense $expense): RedirectResponse {
        Gate::authorize('delete', $expense);

        $this->service->delete($expense);

        return redirect()->toList('expenses.index')
            ->with('success', __('Spese gelöscht.'));
    }

    public function submit(Expense $expense): RedirectResponse {
        Gate::authorize('submit', $expense);

        try {
            $this->service->submitForApproval($expense);
        } catch (ValidationException $e) {
            return $this->rejectedChange($expense, $e);
        }

        return redirect()->toList('expenses.index')
            ->with('success', __('Spese zur Genehmigung eingereicht.'));
    }

    /** Einreichen oder Ändern abgewiesen; fehlt der Pflichtbeleg, öffnet sich der Belegdialog zum Hochladen. */
    private function rejectedChange(Expense $expense, ValidationException $e): RedirectResponse {
        $redirect = redirect()->toList('expenses.index')
            ->with('warning', (string) collect($e->errors())->flatten()->first());

        return array_key_exists('receipt', $e->errors())
            ? $redirect->with('open_dialog', route('expenses.receipt', $expense))
            : $redirect;
    }

    public function cancel(Expense $expense): RedirectResponse {
        Gate::authorize('cancel', $expense);

        $this->service->cancel($expense);

        return redirect()->toList('expenses.index')
            ->with('success', __('Spese storniert.'));
    }

    public function export(Request $request): StreamedResponse {
        Gate::authorize('viewAny', Expense::class);

        [$from, $to] = $this->resolveRange($request);

        $filename = sprintf('expenses-%s_%s.csv', $from->format('Y-m-d'), $to->format('Y-m-d'));

        $expenses = Expense::query()
            ->with([
                'user:id,name',
                'category:id,label',
                'project:id,name,customer_id',
                'customer:id,name',
            ])
            ->where('user_id', Auth::id())
            ->whereBetween('date', DateRange::days($from, $to))
            ->orderBy('date')
            ->get();

        $rows = (static function () use ($expenses): \Generator {
            foreach ($expenses as $expense) {
                yield [
                    $expense->date->format('Y-m-d'),
                    $expense->user->name ?? '',
                    $expense->category->label ?? '',
                    (string) $expense->vendor,
                    $expense->project->name ?? '',
                    $expense->customer->name ?? '',
                    $expense->amount_gross?->format(withSymbol: false, withThousandsSeparator: false) ?? '0,00',
                    $expense->amount_net?->format(withSymbol: false, withThousandsSeparator: false) ?? '0,00',
                    $expense->tax_amount?->format(withSymbol: false, withThousandsSeparator: false) ?? '0,00',
                    NumberHelper::toGermanFormat($expense->tax_rate !== null ? (float) $expense->tax_rate->getNumericValue() : 0.0, 2),
                    $expense->currency->value,
                    $expense->payment_method->label(),
                    $expense->status->label(),
                    $expense->billable ? 'ja' : 'nein',
                    Tz::toLocal($expense->decided_at)?->format('Y-m-d'),
                    Tz::toLocal($expense->reimbursed_at)?->format('Y-m-d'),
                    (string) $expense->reimbursement_reference,
                    (string) $expense->description,
                ];
            }
        })();

        return CsvExport::streamFromRows($filename, [
            'Datum',
            'Mitarbeiter',
            'Kategorie',
            'Händler',
            'Projekt',
            'Kunde',
            'Brutto',
            'Netto',
            'Steuer',
            'Steuersatz %',
            'Währung',
            'Zahlungsweise',
            'Status',
            'Abrechenbar',
            'Genehmigt am',
            'Erstattet am',
            'Erstattungsreferenz',
            'Beschreibung',
        ], $rows);
    }

    /** @return array<string, mixed> */
    private function formData(): array {
        return [
            'categories' => ExpenseCategory::query()
                ->where('is_active', true)
                ->orderBy('sort')
                ->orderBy('label')
                ->get(['id', 'slug', 'label', 'default_tax_rate', 'default_billable', 'requires_receipt', 'icon', 'color']),
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'customer_id', 'foreign_customer_id']),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => PaymentMethod::allowed(),
        ];
    }
}
