<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PaymentRunController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Enums\Invoicing\InvoiceStatus;
use App\Enums\User\Permission;
use App\Http\Controllers\Controller;
use App\Models\Finance\{BankAccount, PaymentRun, PaymentRunItem, SepaMandate};
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Billing\Sepa\{PaymentProposalService, PaymentRunService, SepaText};
use App\Services\Finance\Ebics\EbicsPaymentSubmission;
use App\Services\Invoicing\DunningService;
use App\Support\{ErrorText, Sqid};
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use RuntimeException;

/**
 * SEPA-Zahlungsausgang (Feature 120, MVP-609).
 *
 * workDiary erzeugt eine Datei, keinen Zahlungsauftrag — die Autorisierung
 * bleibt im Banking-Programm. Der Export braucht das private Formatpaket
 * (AGENTS.md §9.1); ohne es bleibt der Rest der Seite bedienbar.
 */
class PaymentRunController extends Controller {
    public function __construct(
        private readonly PaymentRunService $runs,
        private readonly PaymentProposalService $proposals,
        private readonly DunningService $dunning,
    ) {}

    public function index(Request $request): View {
        abort_unless(Gate::allows(Permission::FinancePaymentRun->value), 403);
        $mandates = SepaMandate::query()
            ->with('customer')
            ->where('status', \App\Enums\Finance\MandateStatus::Active->value)
            ->orderBy('reference')
            ->get()
            ->filter(static fn (SepaMandate $mandate): bool => $mandate->isUsable())
            ->values();
        // Offene Rechnungen der Mandatskunden (MVP-1011): Belegbezug der Lastschrift.
        $invoices = Invoice::query()
            ->whereIn('customer_id', $mandates->pluck('customer_id')->filter()->unique()->all())
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid])
            ->with('customer:id,name,company')
            ->orderByDesc('id')
            ->limit(200)
            ->get();
        $preselected = $request->filled('invoice')
            ? $invoices->firstWhere('id', Sqid::decodeOrNumeric(Invoice::class, (string) $request->query('invoice')))
            : null;

        return view('finance.payment-runs.index', [
            'runs' => PaymentRun::query()
                ->with(['bankAccount'])
                ->withCount('items')
                ->orderByDesc('id')
                ->paginate(25),
            'formatsAvailable' => FinancialFormatsSupport::isAvailable(),
            // Einstieg für den Lastschrifteinzug (MVP-795): Konten und nutzbare
            // Mandate, damit der pain.008-Weg nicht nur über Tests erreichbar ist.
            'accounts' => BankAccount::query()->where('is_active', true)->orderBy('label')->get(),
            'mandates' => $mandates,
            'invoices' => $invoices,
            'preselectedInvoice' => $preselected,
            'preselectedAmount' => $preselected instanceof Invoice ? $this->dunning->openAmount($preselected)->getAmount() : null,
        ]);
    }

    /** Zahlungsvorschlag: fällige, freigegebene Eingangsrechnungen. */
    public function proposals(): View {
        abort_unless(Gate::allows(Permission::FinancePaymentRun->value), 403);

        return view('finance.payment-runs.proposals', [
            'proposals' => $this->proposals->proposals(),
            'retentions' => app(\App\Services\Billing\Sepa\IncomingRetentionService::class)->payable(),
            'accounts' => BankAccount::query()->where('is_active', true)->orderBy('label')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse {
        abort_unless(Gate::allows(Permission::FinancePaymentRun->value), 403);

        $data = $request->validate([
            'bank_account' => ['required', 'string'],
            'invoices' => ['required_without:retentions', 'array'],
            'invoices.*' => ['string'],
            'retentions' => ['required_without:invoices', 'array'],
            'retentions.*' => ['string'],
            'execution_date' => ['nullable', 'date'],
            'label' => ['nullable', 'string', 'max:191'],
        ]);

        $actor = $request->user();
        abort_if($actor === null, 403);

        $account = BankAccount::query()->findOrFail(Sqid::decodeOrNumeric(BankAccount::class, (string) $data['bank_account']));
        $ids = array_values(array_filter(array_map(
            static fn (string $value): int => (int) Sqid::decodeOrNumeric(IncomingEInvoice::class, $value),
            array_values($data['invoices'] ?? []),
        )));
        $retentionIds = array_values(array_filter(array_map(
            static fn (string $value): int => (int) Sqid::decodeOrNumeric(\App\Models\Finance\IncomingInvoiceRetention::class, $value),
            array_values($data['retentions'] ?? []),
        )));

        try {
            $run = $this->runs->createFromProposals(
                $account,
                $actor,
                $ids,
                filled($data['execution_date'] ?? null) ? CarbonImmutable::parse((string) $data['execution_date']) : null,
                $data['label'] ?? null,
                $retentionIds,
            );
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        $redirect = redirect()->route('finance.payment-runs.show', $run)->with('status', __('sepa.run_created'));
        $omitted = $this->runs->omitted($run, $ids, $retentionIds);

        return $omitted === [] ? $redirect : $redirect->with('warning', trans_choice('sepa.run_omitted', count($omitted), [
            'count' => count($omitted),
            'list' => PaymentRunService::omittedList($omitted),
        ]));
    }

    /**
     * Lastschrifteinzug anlegen (Vollscan 2026-09-15, `P9-34`). Der Dienst,
     * der Dateibauer und die Vorlauffristen waren gebaut, aber nur über Tests
     * erreichbar: keine Route, kein Formular. Damit blieb `pain.008` in der
     * Anwendung unbenutzbar.
     */
    public function storeDirectDebit(Request $request): RedirectResponse {
        abort_unless(Gate::allows(Permission::FinancePaymentRun->value), 403);

        $data = $request->validate([
            'bank_account' => ['required', 'string'],
            'mandate' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference' => ['required', 'string', 'max:' . SepaText::PURPOSE_LENGTH, static function (string $attribute, mixed $value, Closure $fail): void {
                $length = SepaText::length(is_string($value) ? $value : null);
                if ($length > SepaText::PURPOSE_LENGTH) {
                    $fail((string) __('sepa.error.purpose_too_long', ['length' => $length]));
                }
            }],
            'execution_date' => ['nullable', 'date'],
            'invoice' => ['nullable', 'string', 'max:64'],
        ]);

        $actor = $request->user();
        abort_if($actor === null, 403);

        $account = BankAccount::query()->findOrFail(Sqid::decodeOrNumeric(BankAccount::class, (string) $data['bank_account']));
        $mandate = SepaMandate::query()->findOrFail(Sqid::decodeOrNumeric(SepaMandate::class, (string) $data['mandate']));
        $invoice = filled($data['invoice'] ?? null)
            ? Invoice::query()->findOrFail(Sqid::decodeOrNumeric(Invoice::class, (string) $data['invoice']))
            : null;

        try {
            $run = $this->runs->createDirectDebit(
                $account,
                $actor,
                $mandate,
                (float) $data['amount'],
                (string) $data['reference'],
                filled($data['execution_date'] ?? null) ? CarbonImmutable::parse((string) $data['execution_date']) : null,
                $invoice,
            );
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return redirect()->route('finance.payment-runs.show', $run)->with('status', __('sepa.direct_debit_created'));
    }

    /**
     * Abweichende Rechnungs-IBAN ausdrücklich bestätigen (Vollscan 2026-08-23,
     * E3): Freigabe-Recht nötig (Betrugs-Vektor), Bestätigung landet
     * revisionssicher im Audit-Log — erst danach fällt der Blocker weg.
     */
    public function confirmIban(Request $request, IncomingEInvoice $invoice): RedirectResponse {
        abort_unless(Gate::allows(Permission::FinancePaymentRelease->value), 403);
        $actor = $this->authUser();
        // Abdruck der Lage, die die Person gesehen hat (Feature 208, N2): unter Sperre verglichen.
        $data = $request->validate(['token' => ['required', 'string', 'size:64']]);

        $outcome = \Illuminate\Support\Facades\DB::transaction(function () use ($invoice, $actor, $data): string {
            $invoice->newQueryWithoutScopes()->whereKey($invoice->getKey())->lockForUpdate()->first();
            $invoice->refresh();
            if (! hash_equals($this->proposals->confirmationToken($invoice), (string) $data['token'])) {
                return 'stale';
            }
            $supplier = $this->proposals->supplierFor($invoice);
            $master = $this->proposals->ibanDiffersFromMaster($invoice, $supplier);
            // GiroCode (MVP-1663): dieselbe Bestätigung deckt die abweichende bzw. neue IBAN im Code — gebunden an die bestätigte Lage.
            $giroCode = $this->proposals->giroCodeUnconfirmed($invoice);
            if (! $master && ! $giroCode) {
                return 'none';
            }

            if ($master) {
                // An genau diese IBAN gebunden (Feature 208, M4): jede spätere Änderung sperrt wieder.
                $invoice->forceFill([
                    'creditor_iban_confirmed_at' => now(),
                    'creditor_iban_confirmed_by' => $actor->id,
                    'creditor_iban_confirmed_hash' => \App\Support\Crypto\BlindIndex::ofIban((string) $invoice->creditor_iban),
                ])->save();
                $invoice->audit('incomingEInvoice.ibanConfirmed', [
                    'invoice_iban_tail' => substr((string) $invoice->creditor_iban, -4),
                    'master_iban_tail' => substr((string) $supplier?->primaryBankAccount()?->iban, -4),
                    'supplier_id' => $supplier?->id,
                ]);
            }
            if ($giroCode) {
                app(\App\Services\Invoicing\GiroCode\GiroCodeCheck::class)->confirm($invoice, $actor, $supplier);
            }
            $this->runs->adoptConfirmedPayee($invoice);

            return 'confirmed';
        });

        return match ($outcome) {
            'stale' => back()->with('error', (string) __('sepa.error.confirmation_stale')),
            'none' => back()->with('error', (string) __('sepa.error.no_iban_deviation')),
            default => back()->with('status', (string) __('sepa.iban_confirmed')),
        };
    }

    public function show(PaymentRun $run): View {
        abort_unless(Gate::allows(Permission::FinancePaymentRun->value), 403);

        $ebics = app(EbicsPaymentSubmission::class);
        $connection = $ebics->connectionFor($run);
        $ebicsEntry = $connection !== null ? $ebics->lastEntry($run, $connection) : null;

        return view('finance.payment-runs.show', [
            'run' => $run->load(['items.incomingEInvoice', 'items.mandate', 'bankAccount', 'releasedBy']),
            'canRelease' => Gate::allows(Permission::FinancePaymentRelease->value),
            // Gesperrte Positionen mit dem Abdruck der gezeigten Lage — bestätigt wird am Lauf selbst.
            'holds' => array_map(
                fn (array $held): array => [...$held, 'token' => $this->proposals->confirmationToken($held['invoice'])],
                $this->runs->currentHolds($run),
            ),
            'formatsAvailable' => FinancialFormatsSupport::isAvailable(),
            // EBICS (MVP-124): einreichbar, wenn das Konto einen freigeschalteten Zugang hat.
            'ebicsSubmission' => $ebicsEntry?->eventKey() === EbicsPaymentSubmission::EVENT_SUBMITTED ? $ebicsEntry : null,
            // Begonnen ohne Ergebnis: erst bei der Bank prüfen, dann als nicht eingereicht bestätigen.
            'ebicsUnclear' => $ebicsEntry?->eventKey() === EbicsPaymentSubmission::EVENT_STARTED ? $ebicsEntry : null,
            'ebicsAvailable' => $connection !== null,
        ]);
    }

    public function release(Request $request, PaymentRun $run): RedirectResponse {
        abort_unless(Gate::allows(Permission::FinancePaymentRelease->value), 403);
        $actor = $request->user();
        abort_if($actor === null, 403);

        try {
            $this->runs->release($run, $actor);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('status', __('sepa.run_released'));
    }

    public function export(Request $request, PaymentRun $run): RedirectResponse|Response {
        abort_unless(Gate::allows(Permission::FinancePaymentRelease->value), 403);
        $actor = $request->user();
        abort_if($actor === null, 403);

        if (! FinancialFormatsSupport::isAvailable()) {
            return back()->with('error', FinancialFormatsSupport::unavailableMessage('sepa.error.unavailable'));
        }

        try {
            $xml = $this->runs->export($run, $actor);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return response($xml, 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => 'attachment; filename="' . ($run->fresh()->message_id ?? 'sepa') . '.xml"',
        ]);
    }

    public function cancel(PaymentRun $run): RedirectResponse {
        abort_unless(Gate::allows(Permission::FinancePaymentRun->value), 403);

        try {
            $this->runs->cancel($run);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('status', __('sepa.run_cancelled'));
    }

    public function removeItem(PaymentRun $run, PaymentRunItem $item): RedirectResponse {
        abort_unless(Gate::allows(Permission::FinancePaymentRun->value), 403);
        abort_unless((int) $item->payment_run_id === (int) $run->id, 404);

        try {
            $this->runs->removeItem($item);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('status', __('sepa.item_removed'));
    }

    public function adjustForm(PaymentRun $run, PaymentRunItem $item): View {
        abort_unless(Gate::allows(Permission::FinancePaymentRun->value), 403);
        abort_unless((int) $item->payment_run_id === (int) $run->id, 404);

        return view('finance.payment-runs._adjust_dialog', ['run' => $run, 'item' => $item]);
    }

    public function adjust(Request $request, PaymentRun $run, PaymentRunItem $item): RedirectResponse {
        abort_unless(Gate::allows(Permission::FinancePaymentRun->value), 403);
        abort_unless((int) $item->payment_run_id === (int) $run->id, 404);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'deduction_reason' => ['nullable', 'string', 'max:191'],
        ]);

        try {
            $this->runs->adjustItem($item, (float) $data['amount'], $data['deduction_reason'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return redirect()->route('finance.payment-runs.show', $run)->with('status', __('sepa.item_adjusted'));
    }
}
