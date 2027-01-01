<?php
/*
 * Created on   : Fri Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PostingInboxController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\PostingSourceKind;
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\Accounting\{AccountingAccount, AccountingEntry, AccountingTaxCode};
use App\Models\Finance\{BankTransaction, CashEntry, CostCenter};
use App\Models\Platform\Organization;
use App\Services\Accounting\{InternalTransferService, JournalService};
use App\Services\Accounting\Posting\{BankBookingSuggestions, PostingInboxService, PostingRuleReferences, PostingSourceRegistry};
use App\Support\{CarbonFmt, Sqid};
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;

/**
 * Buchungs-Inbox (Feature 125, MVP-673): ungebucht, blockiert, bereit.
 *
 * Der Controller erzeugt keine Buchungen — er reicht Vorschläge an den
 * {@see PostingInboxService} weiter, der über den JournalService schreibt.
 */
class PostingInboxController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    public function __construct(
        private readonly PostingInboxService $inbox,
        private readonly JournalService $journal,
        private readonly PostingSourceRegistry $registry,
        private readonly InternalTransferService $transfers,
        private readonly PostingRuleReferences $ruleReferences,
    ) {}

    public function index(Request $request): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerView->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        [$from, $to] = $this->globalDateRangeBounds();

        $kind = PostingSourceKind::tryFrom((string) $request->query('kind', ''));
        $items = $this->inbox->items(
            $organization,
            \Carbon\CarbonImmutable::parse($from),
            \Carbon\CarbonImmutable::parse($to),
            $kind,
            $request->boolean('include_posted'),
        );

        $actor = $request->user();
        // Vier-Augen: Eigene Entwürfe bieten kein Festschreiben an, es scheiterte sicher.
        $items = $items->map(fn (array $item): array => $item + [
            'awaits_second_person' => ($item['entry'] ?? null) instanceof AccountingEntry && $actor !== null
                && $this->journal->awaitsSecondPerson($item['entry'], $actor),
        ]);

        // Kachelfilter nach Zustand (ux-pattern-katalog §4): die Zählung bleibt über allen Zeilen stehen.
        $counts = $items->groupBy('state')->map->count();
        $state = (string) $request->query('state', '');
        if (! $counts->has($state)) {
            $state = '';
        }

        $shown = $state === '' ? $items : $items->where('state', $state)->values();

        return view('finance.accounting.inbox', [
            'items' => $shown,
            'ruleReferences' => $this->ruleReferences->forProposals($organization, $shown->pluck('proposal')),
            'canConfigure' => Gate::allows(Permission::AccountingLedgerConfigure->value),
            'state' => $state,
            'kinds' => PostingSourceKind::cases(),
            'selectedKind' => $kind,
            'includePosted' => $request->boolean('include_posted'),
            'canPrepare' => Gate::allows(Permission::AccountingLedgerPrepare->value),
            'canPost' => Gate::allows(Permission::AccountingLedgerPost->value),
            'fourEyes' => $this->inbox->fourEyesEnabled(),
            'counts' => $counts,
        ]);
    }

    /** Einen Vorschlag als geprüften Entwurf anlegen. */
    public function prepare(Request $request): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerPrepare->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        $actor = $request->user();
        abort_if($actor === null, 403);

        $data = $request->validate([
            'kind' => ['required', 'string', Rule::enum(PostingSourceKind::class)],
            'source_id' => ['required', 'integer'],
            // Quellen mit Kontext (AfA: Anlage × Jahr) sind nur über den
            // Idempotenzschlüssel eindeutig — die ID allein reicht dort nicht.
            'source_key' => ['nullable', 'string', 'max:96'],
            'post' => ['nullable', 'boolean'],
        ]);

        $kind = PostingSourceKind::from((string) $data['kind']);
        $adapter = $this->registry->for($kind);
        $sourceKey = (string) ($data['source_key'] ?? '');

        [$from, $to] = $this->globalDateRangeBounds();
        $source = $adapter
            ->candidates($organization, \Carbon\CarbonImmutable::parse($from), \Carbon\CarbonImmutable::parse($to))
            ->first(fn ($candidate): bool => $sourceKey !== ''
                ? $adapter->sourceKey($candidate) === $sourceKey
                : (int) $candidate->getKey() === (int) $data['source_id']);
        abort_if($source === null, 404);

        $entry = $this->inbox->prepare($organization, $adapter->proposalFor($organization, $source), $actor);

        if ($request->boolean('post')) {
            abort_unless(Gate::allows(Permission::AccountingLedgerPost->value), 403);
            $this->journal->post($entry, $actor);
        }

        return back()->with('status', __('accounting.inbox.flash.prepared'));
    }

    /** Dialog: Bankumsatz bewusst auf ein Klärungskonto buchen (MVP-681). */
    public function clearingForm(BankTransaction $transaction): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerPost->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        abort_unless((int) $transaction->organization_id === (int) $organization->id, 404);
        abort_if($transaction->isProvisional(), 404);

        return view('finance.accounting._clearing_dialog', [
            'transaction' => $transaction,
            'blocker' => $this->inbox->foreignCurrencyBlocker($organization, $transaction),
            'accounts' => AccountingAccount::query()
                ->where('organization_id', $organization->id)
                ->where('is_clearing', true)
                ->active()
                ->orderBy('number')
                ->get(),
        ]);
    }

    /**
     * Klärungsbuchung anlegen. Notiz und Wiedervorlage sind Pflicht — ein
     * Klärungskonto ohne beides ist ein Auffangbecken.
     */
    public function storeClearing(Request $request, BankTransaction $transaction): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerPost->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        abort_unless((int) $transaction->organization_id === (int) $organization->id, 404);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $data = $request->validate([
            // Sqid aus dem Dialog (numerisch nur für Altaufrufer) — `integer` wies jede Auswahl ab.
            'clearing_account' => ['required', 'string', 'max:64'],
            'note' => ['required', 'string', 'min:5', 'max:500'],
            'follow_up_on' => ['required', 'date'],
        ]);

        $clearing = AccountingAccount::query()
            ->where('organization_id', $organization->id)
            ->whereKey(Sqid::decodeOrNumeric(AccountingAccount::class, (string) $data['clearing_account']))
            ->firstOrFail();

        $entry = $this->inbox->postBankTransactionToClearing(
            $organization,
            $transaction,
            $clearing,
            (string) $data['note'],
            CarbonImmutable::parse((string) $data['follow_up_on']),
            $actor,
        );

        return back()->with('status', $entry->status->isPosted()
            ? __('accounting.clearing.flash.posted')
            : __('accounting.inbox.flash.awaiting_approval'));
    }

    /**
     * Dialog: Bankumsatz ohne Beleg direkt aufs Sachkonto buchen (MVP-1557),
     * vorbelegt mit der Kontierung gleichartiger früherer Buchungen (Feature 207,
     * MVP-1660) — gebucht wird erst mit dem Absenden.
     */
    public function bankDirectForm(BankTransaction $transaction, BankBookingSuggestions $suggestions): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerPost->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        abort_unless((int) $transaction->organization_id === (int) $organization->id, 404);
        abort_if($transaction->isProvisional(), 404);

        return view('finance.accounting._bank_direct_dialog', [
            'transaction' => $transaction,
            'rest' => app(\App\Services\Finance\ReconciliationService::class)->unallocated($transaction),
            'blocker' => $this->inbox->foreignCurrencyBlocker($organization, $transaction),
            'suggestion' => $suggestions->forTransaction($organization, $transaction),
            'accounts' => AccountingAccount::query()
                ->where('organization_id', $organization->id)
                ->where('is_bank', false)
                ->where('is_cash', false)
                ->where('is_clearing', false)
                ->active()
                ->orderBy('number')
                ->get(),
            'taxCodes' => AccountingTaxCode::query()
                ->where('organization_id', $organization->id)
                ->validOn($transaction->booking_date)
                ->orderBy('code')
                ->get(),
            'costCenters' => CostCenter::query()->where('organization_id', $organization->id)->where('active', true)->orderBy('code')->get(),
        ]);
    }

    public function storeBankDirect(Request $request, BankTransaction $transaction): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerPost->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        abort_unless((int) $transaction->organization_id === (int) $organization->id, 404);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $data = $request->validate([
            'account' => ['required', 'string', 'max:64'],
            'tax_code' => ['nullable', 'string', 'max:64'],
            'cost_center' => ['nullable', 'string', 'max:64'],
            'note' => ['required', 'string', 'min:3', 'max:150'],
        ]);

        $account = AccountingAccount::query()
            ->where('organization_id', $organization->id)
            ->whereKey(Sqid::decodeOrNumeric(AccountingAccount::class, (string) $data['account']))
            ->firstOrFail();
        $taxCode = empty($data['tax_code']) ? null : AccountingTaxCode::query()
            ->where('organization_id', $organization->id)
            ->validOn($transaction->booking_date)
            ->whereKey(Sqid::decodeOrNumeric(AccountingTaxCode::class, (string) $data['tax_code']))
            ->firstOrFail();

        $entry = $this->inbox->postBankTransactionToAccount(
            $organization,
            $transaction,
            $account,
            $taxCode,
            // Die Zugehörigkeit zur Organisation prüft der JournalService.
            empty($data['cost_center']) ? null : Sqid::decodeOrNumeric(CostCenter::class, (string) $data['cost_center']),
            (string) $data['note'],
            $actor,
        );

        return back()->with('status', $entry->status->isPosted()
            ? __('accounting.bank_direct.flash.posted')
            : __('accounting.inbox.flash.awaiting_approval'));
    }

    /** Dialog: interne Umbuchung zwischen Geldkonten (MVP-681). */
    public function transferForm(Request $request): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerPost->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        $source = $this->transferSource($organization, $request->query('source'));
        $accounts = AccountingAccount::query()
            ->where('organization_id', $organization->id)
            ->where(function ($query): void {
                $query->where('is_bank', true)->orWhere('is_cash', true)->orWhere('is_clearing', true);
            })
            ->active()
            ->orderBy('number')
            ->get();

        // Die Seite des Belegs bekommt ein Konto seiner Art vorgeschlagen, die Gegenseite eines der anderen.
        $ofKind = static fn (bool $cash): ?string => $accounts->first(static fn (AccountingAccount $account): bool => $cash ? $account->is_cash : $account->is_bank)?->sqid;
        $out = $source === null ? null : $this->transfers->flowsOut($source);
        $isCash = $source instanceof CashEntry;

        return view('finance.accounting._transfer_dialog', [
            'accounts' => $accounts,
            'source' => $source === null ? null : $this->transferDocument($source) + [
                'amount' => $this->transfers->amountOf($source),
                'booked_on' => ($source instanceof CashEntry ? $source->booked_on : $source->booking_date)->toDateString(),
                'note' => Str::limit((string) $source->purpose, 400),
                'from_account' => $ofKind($out ? $isCash : ! $isCash),
                'to_account' => $ofKind($out ? ! $isCash : $isCash),
            ],
            'counterparts' => $source === null ? [] : $this->inbox->transferCounterparts($organization, $source)->map($this->transferDocument(...))->all(),
        ]);
    }

    /** @return array{token: string, label: string} */
    private function transferDocument(CashEntry|BankTransaction $document): array {
        $isCash = $document instanceof CashEntry;

        return [
            'token' => ($isCash ? 'cash:' : 'bank:') . $document->sqid,
            'label' => implode(' · ', array_filter([
                (string) __($isCash ? 'accounting.transfer.source.cash' : 'accounting.transfer.source.bank'),
                CarbonFmt::fdate($isCash ? $document->booked_on : $document->booking_date),
                NumberHelper::toGermanFormat((string) $this->transfers->amountOf($document), 2, withThousandsSeparator: true),
                Str::limit((string) $document->purpose, 60),
            ])),
        ];
    }

    /** Beleg einer Seite der Umbuchung aus `cash:<sqid>` bzw. `bank:<sqid>`. */
    private function transferSource(Organization $organization, mixed $token): CashEntry|BankTransaction|null {
        [$type, $sqid] = array_pad(explode(':', is_string($token) ? $token : '', 2), 2, '');
        $class = match ($type) {
            'cash' => CashEntry::class,
            'bank' => BankTransaction::class,
            default => null,
        };
        $id = $class === null ? null : Sqid::decode($class, $sqid);

        return $id === null ? null : $class::query()->where('organization_id', $organization->id)->whereKey($id)->first();
    }

    /** Interne Umbuchung festschreiben (bei Vier-Augen: Entwurf zur Freigabe). */
    public function storeTransfer(Request $request): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerPost->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        $actor = $request->user();
        abort_if($actor === null, 403);

        $data = $request->validate([
            'from_account' => ['required', 'string', 'max:64'],
            'to_account' => ['required', 'string', 'max:64'],
            'amount' => ['required', 'numeric', 'decimal:0,8', 'gt:0'],
            'booked_on' => ['required', 'date'],
            'note' => ['required', 'string', 'min:3', 'max:500'],
            'source' => ['nullable', 'string', 'max:64'],
            'counter_source' => ['nullable', 'string', 'max:64'],
        ]);

        $accounts = AccountingAccount::query()->where('organization_id', $organization->id);
        $coupled = ['from_source' => null, 'to_source' => null];
        foreach (['source', 'counter_source'] as $field) {
            if (($data[$field] ?? null) === null) {
                continue;
            }
            $source = $this->transferSource($organization, $data[$field]);
            $side = $source !== null && $this->transfers->flowsOut($source) ? 'from_source' : 'to_source';
            $blocker = $source === null || $coupled[$side] !== null
                ? (string) __('accounting.transfer.error.source_mismatch')
                : $this->inbox->transferBlocker($organization, $source);
            if ($blocker !== null) {
                throw ValidationException::withMessages([$field => [$blocker]]);
            }
            $coupled[$side] = $source;
        }

        $transfer = $this->transfers->record($organization, array_filter($coupled) + [
            'booked_on' => CarbonImmutable::parse((string) $data['booked_on']),
            'amount' => Decimal::of((string) $data['amount'], 2)->getValue(),
            'from_account' => (clone $accounts)->whereKey(Sqid::decodeOrNumeric(AccountingAccount::class, (string) $data['from_account']))->firstOrFail(),
            'to_account' => (clone $accounts)->whereKey(Sqid::decodeOrNumeric(AccountingAccount::class, (string) $data['to_account']))->firstOrFail(),
            'note' => (string) $data['note'],
        ], $actor);

        return back()->with('status', $transfer->entry?->status->isPosted() === false
            ? __('accounting.inbox.flash.awaiting_approval')
            : __('accounting.transfer.flash.recorded'));
    }

    /** Vorbereiteten Entwurf festschreiben (mit Vier-Augen-Prüfung). */
    public function post(Request $request, AccountingEntry $entry): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerPost->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        abort_unless((int) $entry->organization_id === (int) $organization->id, 404);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $this->journal->post($entry, $actor);

        return back()->with('status', __('accounting.ledger.flash.entry_posted'));
    }

    /**
     * Stapel: alle nicht blockierten Vorgänge des Zeitraums vorbereiten und
     * auf Wunsch festschreiben. Blocker stoppen nur ihren eigenen Vorgang.
     */
    public function batch(Request $request): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerPrepare->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        $actor = $request->user();
        abort_if($actor === null, 403);

        $post = $request->boolean('post');
        if ($post) {
            abort_unless(Gate::allows(Permission::AccountingLedgerPost->value), 403);
        }

        [$from, $to] = $this->globalDateRangeBounds();
        $kind = PostingSourceKind::tryFrom((string) $request->input('kind', ''));

        $batch = [];
        foreach ($this->inbox->items($organization, \Carbon\CarbonImmutable::parse($from), \Carbon\CarbonImmutable::parse($to), $kind) as $item) {
            if ($item['state'] !== 'open' && $item['state'] !== 'ready') {
                continue;
            }

            $batch[] = ['proposal' => $item['proposal'], 'entry' => $item['entry']];
        }

        $result = $this->inbox->processBatch($organization, $batch, $actor, $post);

        return back()->with('status', __('accounting.inbox.flash.batch', [
            'prepared' => $result['prepared'],
            'posted' => $result['posted'],
            'failed' => count($result['failed']),
        ]));
    }
}
