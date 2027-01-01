<?php
/*
 * Created on   : Sat Jun 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PaymentReconciliationController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\{AllocationKind, MatchStatus, StatementChainCheck};
use App\Enums\Invoicing\InvoiceStatus;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\Billing\CustomerBillingAgreement;
use App\Models\Club\ClubFeeClaim;
use App\Models\Finance\{BankAccount, BankStatement, BankTransaction, PaymentAllocation};
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Travel\Expense;
use App\Services\Accounting\AccountingSovereigntyResolver;
use App\Services\Accounting\Posting\PostingInboxService;
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Finance\{BankImportException, BankImportService, MatchingService, ReconciliationService};
use App\Services\Invoicing\IncomingInvoiceCoverage;
use App\Support\Query\DateRange;
use App\Support\{Sqid, Tz};
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Gate, Storage};
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Zahlungsabgleich (Feature 045): Bankauszüge importieren (CAMT.053/MT940),
 * Umsätze prüfen, Zuordnungen bestätigen und reversibel zurücknehmen.
 * Belegstatus ändert sich erst nach Bestätigung ({@see ReconciliationService}).
 */
class PaymentReconciliationController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    private const string STORAGE_DISK = 'local';

    public function __construct(
        private readonly BankImportService $importService,
        private readonly MatchingService $matchingService,
        private readonly ReconciliationService $reconciliationService,
        private readonly PostingInboxService $inbox,
        private readonly AccountingSovereigntyResolver $sovereignty,
        private readonly IncomingInvoiceCoverage $incomingCoverage,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', BankStatement::class);

        [$from, $to] = $this->globalDateRangeBounds();
        $show = in_array($request->query('show'), ['open', 'matched'], true) ? (string) $request->query('show') : '';
        $open = [MatchStatus::Unmatched->value, MatchStatus::Suggested->value];
        $inRange = static fn(Builder $q): Builder => $q
            ->where(fn(Builder $p) => $p->where('period_from', '<', DateRange::dayAfter($to))->where('period_to', '>=', DateRange::day($from)))
            ->orWhere(fn(Builder $p) => $p->whereNull('period_from')->whereBetween('created_at', Tz::dayBounds($from, $to)));

        // Auszüge mit offenen Umsätzen stehen immer da, erledigte im Zeitraum.
        $statements = BankStatement::query()
            ->when($show === 'open', fn(Builder $q) => $q->whereHas('transactions', fn(Builder $t) => $t->booked()->whereIn('match_status', $open)))
            ->when($show === 'matched', fn(Builder $q) => $q->where($inRange)->whereHas('transactions', fn(Builder $t) => $t->booked()->where('match_status', MatchStatus::Matched->value)))
            ->when($show === '', fn(Builder $q) => $q->where(fn(Builder $w) => $w->where($inRange)
                ->orWhereHas('transactions', fn(Builder $t) => $t->booked()->whereIn('match_status', $open))))
            ->with('bankAccount')
            ->withCount([
                'transactions',
                'transactions as open_count' => fn($q) => $q->whereIn('match_status', $open),
                'transactions as matched_count' => fn($q) => $q->where('match_status', MatchStatus::Matched->value),
            ])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $totals = [
            'open' => BankTransaction::query()->booked()->whereIn('match_status', $open)->count(),
            'matched' => BankTransaction::query()->booked()->where('match_status', MatchStatus::Matched->value)->whereHas('statement', $inRange)->count(),
        ];

        $importAvailable = FinancialFormatsSupport::isAvailable();

        return view('finance.reconciliation.index', compact('statements', 'totals', 'importAvailable', 'show'));
    }

    public function create(): View {
        Gate::authorize('create', BankStatement::class);

        $accounts = BankAccount::query()->where('is_active', true)->orderBy('label')->get();

        return view('finance.reconciliation._upload_dialog', compact('accounts'));
    }

    public function upload(Request $request): RedirectResponse {
        Gate::authorize('create', BankStatement::class);

        if (! FinancialFormatsSupport::isAvailable()) {
            return back()->with('error', FinancialFormatsSupport::unavailableMessage('bank.import.error.unavailable'));
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'bank_account' => ['nullable', 'string'],
        ]);

        $bankAccount = null;
        if (! empty($validated['bank_account'])) {
            $accountId = Sqid::decode(BankAccount::class, (string) $validated['bank_account']);
            $bankAccount = $accountId !== null ? BankAccount::query()->find($accountId) : null;
        }

        $orgId = $this->currentOrganizationId();

        try {
            $statements = $this->importService->import($request->file('file'), $orgId, $bankAccount);
        } catch (BankImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        $first = $statements[0] ?? null;
        if ($first === null) {
            return back()->with('error', __('bank.import.error.empty'));
        }

        $message = trans_choice('bank.import.flash.imported', array_sum(array_map(static fn(BankStatement $s): int => (int) $s->tx_count, $statements)));
        $known = array_sum(array_map(static fn(BankStatement $s): int => (int) $s->known_tx_count, $statements));
        if ($known > 0) {
            $message .= ' ' . trans_choice('bank.import.flash.known', $known);
        }

        return redirect()
            ->route('finance.reconciliation.show', $first->sqid)
            ->with('success', $message);
    }

    public function show(BankStatement $statement): View {
        Gate::authorize('view', $statement);

        $statement->load(['bankAccount', 'transactions.allocations']);
        // Die Policy fragt je Umsatz nach dem Auszug — ohne Rückverweis lüde sie ihn je Zeile neu.
        $statement->transactions->each->setRelation('statement', $statement);

        $suggestions = [];
        $returnOrigins = [];
        $splitSuggestions = [];
        $detailReturnOrigins = [];
        $hasOpenDebits = ! $statement->is_provisional && $statement->transactions->contains(static fn (BankTransaction $transaction): bool => $transaction->match_status->isOpen() && ! $transaction->isCredit());
        $payables = $hasOpenDebits ? $this->matchingService->payables() : null;
        foreach ($statement->transactions as $transaction) {
            // Vorläufige Auszüge (MVP-1274) sind Vorschau: keine Vorschläge.
            if ($statement->is_provisional || ! $transaction->match_status->isOpen()) {
                continue;
            }

            // Sammelbuchung: je TransactionDetail ein Vorschlag; Sammel-Rücklastschriften
            // laufen über die Rückläufer-Kompensation je Detail statt über Split-Confirm.
            if ($transaction->hasSplitDetails()) {
                $detailReturnOrigins[$transaction->id] = $this->matchingService->suggestReturnOriginsForDetails($transaction);
                if ($detailReturnOrigins[$transaction->id] === []) {
                    $splitSuggestions[$transaction->id] = $this->matchingService->suggestSplitFor($transaction, $payables);
                }

                continue;
            }

            $suggestions[$transaction->id] = $this->matchingService->suggestFor($transaction, payables: $payables);
            // Rückläufer-Workflow (MVP-334): Kandidaten der ursprünglichen Zuordnung vorschlagen.
            if ($transaction->isReturnCandidate()) {
                $returnOrigins[$transaction->id] = $this->matchingService->suggestReturnOrigins($transaction);
            }
        }

        $unallocated = [];
        foreach ($statement->transactions as $transaction) {
            if ($transaction->allocations->isNotEmpty()) {
                $unallocated[$transaction->id] = $this->reconciliationService->unallocated($transaction, $transaction->allocations)->toFloat();
            }
        }

        return view('finance.reconciliation.show', [
            'unallocated' => $unallocated,
            'statement' => $statement,
            'postingStates' => $statement->is_provisional ? [] : $this->postingStates($statement->transactions),
            // Gegenstück für den Hinweis bei Lücke oder Abweichung der Saldenkette (MVP-1279).
            'chainPrevious' => in_array($statement->chain_check, [StatementChainCheck::Gap, StatementChainCheck::Mismatch], true) ? $statement->previousStatement() : null,
            'suggestions' => $suggestions,
            'returnOrigins' => $returnOrigins,
            'splitSuggestions' => $splitSuggestions,
            'detailReturnOrigins' => $detailReturnOrigins,
            'splitTargets' => $splitSuggestions !== [] ? $this->splitTargetOptions() : [],
        ]);
    }

    /**
     * Buchungsstand der Umsätze (Feature 125, MVP-681).
     *
     * Gelesen aus dem Journal, nicht auf der Bankseite gespeichert: Eine
     * eigene Statusspalte würde beim ersten Storno auseinanderlaufen. Ohne
     * lokale Buchungshoheit bleibt die Spalte leer statt zu behaupten,
     * es sei etwas zu tun.
     *
     * @param  iterable<BankTransaction>  $transactions
     * @return array<int|string, array<string, mixed>>
     */
    private function postingStates(iterable $transactions): array {
        $organization = $this->currentOrganization();
        if (! $this->sovereignty->allowsLocalPosting($organization)) {
            return [];
        }

        return $this->inbox->bankTransactionStates($organization, $transactions);
    }

    /**
     * Kandidatenpool für freie Belegsuche und Sammelbuchung: offene Rechnungen,
     * freigegebene Eingangsrechnungen und Spesen, Beitragsforderungen und
     * Kundenkonten. Werte im Format `<typ>:<sqid>`
     * ({@see ReconciliationService::TARGET_TYPES}).
     *
     * `document_amount` belegt bei Belegen in anderer Währung den
     * ausgeglichenen Belegbetrag vor (MVP-2015) — nur mit einem Umsatz.
     *
     * @return list<array{value: string, label: string, currency: string, document_amount: float|null}>
     */
    private function splitTargetOptions(?BankTransaction $transaction = null): array {
        $options = [];
        $add = function (Invoice|Expense|ClubFeeClaim|IncomingEInvoice $target, string $label, ?Money $amount, ?float $open = null) use (&$options, $transaction): void {
            $options[] = [
                'value' => ReconciliationService::targetType($target) . ':' . $target->sqid,
                'label' => $label . ' · ' . ($amount?->format() ?? '0,00'),
                'currency' => ($target->currency ?? CurrencyCode::Euro)->value,
                'document_amount' => $transaction !== null ? $this->matchingService->documentAmountFor($transaction, $target, $open) : null,
            ];
        };

        // Ein Geldeingang gleicht Forderungen aus, eine Belastung Verbindlichkeiten (wie die Vorschläge).
        $receivables = $transaction?->isCredit() !== false;
        $payables = $transaction?->isCredit() !== true;

        $invoices = ! $receivables ? collect() : Invoice::query()
            ->whereNotIn('status', [InvoiceStatus::Paid, InvoiceStatus::Cancelled])
            ->whereIn('type', Invoice::RECEIVABLE_TYPES)
            ->with('customer:id,name')
            ->orderBy('number')
            ->get();
        foreach ($invoices as $invoice) {
            $add($invoice, $invoice->number . ' · ' . ($invoice->customer->name ?? ''), $invoice->total);
        }

        // Eine Belastung zahlt auch das Guthaben einer Korrekturrechnung an den Kunden aus.
        $credits = ! $payables ? collect() : Invoice::query()
            ->whereIn('status', Invoice::ISSUED_STATUSES)
            ->where('type', Invoice::TYPE_CREDIT_NOTE)
            ->with('customer:id,name')
            ->orderBy('number')
            ->get();
        $rests = $credits->isEmpty() ? [] : $this->matchingService->payoutRests($credits);
        foreach ($credits as $credit) {
            $rest = $rests[$credit->id] ?? 0.0;
            if ($rest > 0.0) {
                $add($credit, __('bank.assign.credit_note') . ' ' . $credit->number . ' · ' . ($credit->customer->name ?? ''), Money::ofFloat($rest, $credit->documentCurrency()), $rest);
            }
        }

        foreach ($payables ? $this->incomingCoverage->assignable() : [] as ['invoice' => $incoming, 'open' => $open]) {
            $add($incoming, __('bank.incoming.label') . ' ' . $incoming->invoice_number . ' · ' . ($incoming->counterpartyName() ?? ''), $open, $open->toFloat());
        }

        $expenses = ! $payables ? collect() : Expense::query()
            ->where('status', \App\Enums\Expense\ExpenseStatus::Approved->value)
            ->whereNull('reimbursed_at')
            ->get();
        foreach ($expenses as $expense) {
            $add($expense, \App\Support\EntityType::label(Expense::class) . ' #' . $expense->id, $expense->amount_gross);
        }

        foreach ($receivables ? ClubFeeClaim::query()->open()->with('account:id,name')->get() : [] as $claim) {
            $add($claim, __('club.fees.pdf.kind') . ' ' . $claim->number . ' · ' . ($claim->account->name ?? ''), $claim->openAmount());
        }

        // Kundenkonten (Feature 098, Konto-Modus): Gutschriften lassen sich
        // direkt als Konto-Zahlung zuordnen — Label mit erwartetem Abschlag.
        $agreements = ! $receivables ? collect() : CustomerBillingAgreement::query()
            ->where('active', true)
            ->where('mode', \App\Enums\Billing\BillingAgreementMode::Account->value)
            ->with('customer:id,name')
            ->get();
        foreach ($agreements as $agreement) {
            $options[] = [
                'value' => ReconciliationService::targetType($agreement) . ':' . $agreement->sqid,
                'label' => __('customer-billing.panel_title') . ': ' . ($agreement->customer->name ?? '#' . $agreement->customer_id)
                    . ($agreement->expected_monthly_amount !== null ? ' · ~' . $agreement->expected_monthly_amount->format() : ''),
                'currency' => $agreement->currency->value,
                'document_amount' => null,
            ];
        }

        return $options;
    }

    /**
     * Lastschrift-Rückläufer (MVP-334): kompensiert die Original-Zuordnung
     * GoBD-konform (negative Chargeback, Original bleibt Historie) und öffnet
     * den Posten wieder.
     */
    public function processReturn(Request $request, BankTransaction $transaction): RedirectResponse {
        Gate::authorize('reconcile', $transaction);

        $validated = $request->validate([
            'allocation' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $allocationId = Sqid::decode(PaymentAllocation::class, (string) $validated['allocation']);
        $original = $allocationId !== null ? PaymentAllocation::query()->find($allocationId) : null;
        if ($original === null) {
            return back()->with('error', __('bank.reconcile.error.target_not_found'));
        }

        try {
            $this->reconciliationService->processReturn($transaction, $original, $validated['reason'] ?? null);
        } catch (BankImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('bank.return.flash.processed'));
    }

    /**
     * Dialog: freie Belegsuche für einen Einzelumsatz (MVP-1557) — derselbe
     * Kandidatenpool wie bei der Sammelbuchung, unabhängig von den Vorschlägen.
     */
    public function assignForm(BankTransaction $transaction): View {
        Gate::authorize('reconcile', $transaction);
        abort_unless($transaction->match_status->isOpen() && ! $transaction->isProvisional(), 404);

        return view('finance.reconciliation._assign_dialog', [
            'transaction' => $transaction,
            'targets' => $this->splitTargetOptions($transaction),
            // Rückläufer laufen über ihren eigenen Weg, nie über die freie Zuordnung.
            'kinds' => array_values(array_filter(AllocationKind::cases(), static fn (AllocationKind $kind): bool => $kind !== AllocationKind::Chargeback)),
        ]);
    }

    public function confirm(Request $request, BankTransaction $transaction): RedirectResponse {
        Gate::authorize('reconcile', $transaction);

        $validated = $request->validate([
            'allocations' => ['required', 'array', 'min:1'],
            // Die freie Belegsuche (MVP-1557) nennt das Ziel in einem Feld: `invoice:<sqid>`.
            'allocations.*.target' => ['nullable', 'string', 'max:80', 'regex:/^(' . implode('|', array_keys(ReconciliationService::TARGET_TYPES)) . '):.+$/'],
            'allocations.*.type' => ['required_without:allocations.*.target', 'nullable', 'string', Rule::in(array_keys(ReconciliationService::TARGET_TYPES))],
            'allocations.*.id' => ['required_without:allocations.*.target', 'nullable', 'string'],
            'allocations.*.amount' => ['required', 'numeric', 'min:0.01'],
            // Nur bei Beleg in anderer Währung (MVP-2015); leer = Umrechnung zum hinterlegten Kurs.
            'allocations.*.document_amount' => ['nullable', 'numeric', 'min:0.01'],
            'allocations.*.kind' => ['nullable', Rule::enum(AllocationKind::class)->except([AllocationKind::Chargeback])],
            'allocations.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        $allocations = [];
        foreach ($validated['allocations'] as $row) {
            if (! empty($row['target'])) {
                [$row['type'], $row['id']] = explode(':', (string) $row['target'], 2);
            }
            $targetClass = ReconciliationService::TARGET_TYPES[$row['type']];
            $targetId = Sqid::decode($targetClass, (string) $row['id']);
            if ($targetId === null) {
                return back()->with('error', __('bank.reconcile.error.target_not_found'));
            }
            $allocation = [
                'type' => $targetClass,
                'id' => $targetId,
                'amount' => (float) $row['amount'],
                'document_amount' => isset($row['document_amount']) ? (float) $row['document_amount'] : null,
                'note' => $row['note'] ?? null,
            ];
            $kind = isset($row['kind']) && $row['kind'] !== '' ? AllocationKind::tryFrom((string) $row['kind']) : null;
            if ($kind !== null) {
                $allocation['kind'] = $kind;
            }
            $allocations[] = $allocation;
        }

        try {
            $this->reconciliationService->confirm($transaction, $allocations);
        } catch (BankImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('bank.reconcile.flash.confirmed'));
    }

    public function ignore(BankTransaction $transaction): RedirectResponse {
        Gate::authorize('reconcile', $transaction);
        $this->reconciliationService->ignore($transaction);

        return back()->with('success', __('bank.reconcile.flash.ignored'));
    }

    public function unassignable(BankTransaction $transaction): RedirectResponse {
        Gate::authorize('reconcile', $transaction);
        $this->reconciliationService->markUnassignable($transaction);

        return back()->with('success', __('bank.reconcile.flash.unassignable'));
    }

    public function unmatch(PaymentAllocation $allocation): RedirectResponse {
        $transaction = $allocation->transaction;
        abort_if($transaction === null, 404);
        Gate::authorize('reconcile', $transaction);

        try {
            $this->reconciliationService->unmatch($allocation);
        } catch (BankImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('bank.reconcile.flash.unmatched'));
    }

    public function download(BankStatement $statement): StreamedResponse {
        Gate::authorize('download', $statement);

        $path = (string) $statement->file_path;
        abort_unless($path !== '' && str_starts_with($path, 'imports/bank/'), 404);
        abort_if(str_contains($path, '..'), 404);

        $disk = Storage::disk(self::STORAGE_DISK);
        abort_unless($disk->exists($path), 404);

        $stream = $disk->readStream($path);
        abort_if($stream === null, 404);

        return response()->streamDownload(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, basename($path));
    }
}
