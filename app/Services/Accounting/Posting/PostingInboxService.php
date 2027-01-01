<?php
/*
 * Created on   : Fri Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PostingInboxService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Posting;

use App\Enums\Finance\{AccountingEntryStatus, DirectBookingKind, PostingSourceKind, TaxCodeDirection, TransactionDirection};
use App\Models\Accounting\{AccountingAccount, AccountingEntry, AccountingTaxCode};
use App\Models\Finance\{BankTransaction, CashEntry};
use App\Models\Platform\{Organization, User};
use App\Services\Accounting\{AccountingSovereigntyResolver, InternalTransferService, JournalService};
use App\Services\Finance\ReconciliationService;
use App\Services\TimeExport\CostCenterResolver;
use App\Support\Query\DateRange;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\{Collection, Str};
use Illuminate\Validation\ValidationException;

/**
 * Buchungs-Inbox (Feature 125, MVP-673): eine Liste über alle Quellen statt
 * eines Formularzwangs je Beleg.
 *
 * Die Inbox führt keinen eigenen Bestand — sie verbindet die vorhandenen
 * Fachobjekte mit ihrem Buchungsstatus. Eine fünfte Belegtabelle hätte nur
 * einen weiteren Ort geschaffen, an dem etwas veralten kann.
 *
 * Grundsatz „Vorschlag vor Festbuchung": Auch ein eindeutiger Adapter erzeugt
 * `ready`, nie `posted`. Ein Auto-Post-Modus wäre erst nach belastbaren
 * Pilotdaten und eigenem Freigabeentscheid zulässig.
 */
class PostingInboxService {
    /** Org-Einstellung: Vorbereiter darf nicht selbst festschreiben. */
    public const string FOUR_EYES_KEY = 'finance.accounting_four_eyes';

    private const int TRANSFER_WINDOW_DAYS = 10;

    public function __construct(
        private readonly PostingSourceRegistry $registry,
        private readonly JournalService $journal,
        private readonly AccountingSovereigntyResolver $sovereignty,
        private readonly InternalTransferService $transfers,
        private readonly PostingRuleResolver $rules,
    ) {}

    /**
     * Offene und vorbereitete Vorgänge des Zeitraums.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function items(
        Organization $organization,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?PostingSourceKind $kind = null,
        bool $includePosted = false,
    ): Collection {
        // Regeln, Profil, Buchungsstand, Übergabestand und Vorauszahlungen je Liste statt je Vorgang laden.
        $window = app(PostingInboxWindow::class);
        $window->open();
        try {
            return $this->collectItems($window, $organization, $from, $to, $kind, $includePosted);
        } finally {
            $window->close();
        }
    }

    /** @return Collection<int, array<string, mixed>> */
    private function collectItems(PostingInboxWindow $window, Organization $organization, CarbonImmutable $from, CarbonImmutable $to, ?PostingSourceKind $kind, bool $includePosted): Collection {
        $items = collect();
        $coupled = $this->transfers->coupledSources($organization);

        foreach ($this->registry->all() as $adapter) {
            if ($kind instanceof PostingSourceKind && $adapter->kind() !== $kind) {
                continue;
            }

            $sources = collect($adapter->candidates($organization, $from, $to));
            $window->prime($organization, $sources);
            $entries = $this->journal->activeEntriesForSources($organization, array_values($sources->map(static fn ($source): string => $adapter->sourceKey($source))->all()));
            foreach ($sources as $source) {
                $sourceKey = $adapter->sourceKey($source);
                // Ein gekoppelter Beleg ist über die interne Umbuchung gebucht.
                $transfer = $coupled[$source->getMorphClass() . ':' . $source->getKey()] ?? null;
                $entry = $transfer->entry ?? $entries[$sourceKey] ?? null;

                $changed = $transfer === null && $entry?->status->isPosted() === true && $adapter->changedSincePosting($source, $entry);
                if ($entry?->status->isPosted() === true && ! $includePosted && ! $changed) {
                    continue;
                }

                $proposal = $entry === null
                    ? $adapter->proposalFor($organization, $source)
                    : null;

                $items->push([
                    'kind' => $adapter->kind(),
                    'source' => $source,
                    'source_key' => $sourceKey,
                    'entry' => $entry,
                    'proposal' => $proposal,
                    'blockers' => $proposal instanceof PostingProposal
                        ? $proposal->blockers
                        : [...$this->sovereigntyBlockers($organization, $entry), ...($changed ? [(string) __('accounting.inbox.blocker.changed_since_posting')] : [])],
                    'state' => $this->stateOf($entry, $proposal),
                ]);
            }
        }

        // Entwürfe aus Fachvorgängen (Skonto, Klärung, Umbuchung, …) haben
        // keinen Adapter. Sie stehen unabhängig vom Zeitraum hier, sonst sähe
        // die freigebende Person sie nicht (E9).
        if (! $kind instanceof PostingSourceKind) {
            foreach ($this->journal->pendingDirectBookings($organization) as $entry) {
                $directKind = DirectBookingKind::of($entry);
                if (! $directKind instanceof DirectBookingKind) {
                    continue;
                }

                $items->push([
                    'kind' => $directKind,
                    'source' => $entry,
                    'source_key' => (string) $entry->source_key,
                    'entry' => $entry,
                    'proposal' => null,
                    'blockers' => $this->sovereigntyBlockers($organization, $entry),
                    'state' => $this->stateOf($entry, null),
                ]);
            }
        }

        return $items->sortBy(fn (array $item): string => $this->sortKey($item))->values();
    }

    /**
     * Bewusste Klärungsbuchung für einen Bankumsatz (Feature 125, MVP-681).
     *
     * Ein Umsatz, den niemand zuordnen kann, darf auf ein Klärungskonto —
     * aber nur mit Notiz und Wiedervorlage und nur auf ausdrückliche Auswahl.
     * Automatisch wäre das Klärungskonto ein Auffangbecken, und der
     * Jahresabschluss fände dort alles wieder, was niemand angesehen hat.
     *
     * @throws ValidationException
     */
    public function postBankTransactionToClearing(
        Organization $organization,
        BankTransaction $transaction,
        AccountingAccount $clearing,
        string $note,
        CarbonImmutable $followUpOn,
        User $actor,
    ): AccountingEntry {
        if (! $clearing->is_clearing) {
            throw ValidationException::withMessages([
                'clearing_account' => [(string) __('accounting.clearing.error.not_a_clearing_account')],
            ]);
        }

        // Vorläufige Umsätze (MVP-1274) bucht erst der verbindliche Auszug.
        if ($transaction->isProvisional()) {
            throw ValidationException::withMessages([
                'clearing_account' => [(string) __('bank.reconcile.error.provisional')],
            ]);
        }

        if (trim($note) === '') {
            throw ValidationException::withMessages([
                'note' => [(string) __('accounting.clearing.error.note_required')],
            ]);
        }
        // Die Klärungsbuchung trägt den ganzen Umsatz; neben einer Zuordnung stünde er doppelt auf der Bank.
        if ($transaction->allocations()->exists()) {
            throw ValidationException::withMessages([
                'clearing_account' => [(string) __('accounting.clearing.error.partly_assigned')],
            ]);
        }

        $sourceKey = $this->clearingKey($transaction);
        $existing = $this->journal->activeEntryForSource($organization, $sourceKey);
        if ($existing instanceof AccountingEntry) {
            return $existing;
        }

        $foreign = $this->foreignCurrencyBlocker($organization, $transaction);
        if ($foreign !== null) {
            throw ValidationException::withMessages(['clearing_account' => [$foreign]]);
        }

        $bookedOn = CarbonImmutable::parse($transaction->booking_date)->startOfDay();
        $this->sovereignty->assertLocalPostingAllowed($organization, $bookedOn);

        $bank = $this->rules->bankLedger($organization, $transaction, $bookedOn);
        if ($bank['account'] === null) {
            throw ValidationException::withMessages(['clearing_account' => [(string) $bank['blocker']]]);
        }

        $amount = NumberHelper::roundPrecise(NumberHelper::absPrecise(NumberHelper::normalizeDecimalString((string) $transaction->amount)), 2);
        if (NumberHelper::isZeroPrecise($amount)) {
            throw ValidationException::withMessages([
                'clearing_account' => [(string) __('accounting.inbox.blocker.no_amount')],
            ]);
        }

        // Die Geldseite folgt dem Umsatz; nur die offene Gegenseite wandert
        // aufs Klärungskonto.
        $moneyOnDebit = $transaction->isCredit();

        return $this->journal->postDirectOrSubmit($organization, [
            'booked_on' => $bookedOn,
            'memo' => (string) __('accounting.clearing.memo', ['purpose' => Str::limit((string) $transaction->purpose, 80) ?: '—']),
            'source_type' => $transaction->getMorphClass(),
            'source_id' => $transaction->getKey(),
            'source_key' => $sourceKey,
            'snapshot' => [
                'clearing' => [
                    'note' => $note,
                    'follow_up_on' => $followUpOn->toDateString(),
                    'account' => $clearing->number,
                ],
            ],
            'lines' => [
                [
                    'accounting_account_id' => $bank['account']->id,
                    'debit' => $moneyOnDebit ? $amount : '0.00',
                    'credit' => $moneyOnDebit ? '0.00' : $amount,
                ],
                [
                    'accounting_account_id' => $clearing->id,
                    'debit' => $moneyOnDebit ? '0.00' : $amount,
                    'credit' => $moneyOnDebit ? $amount : '0.00',
                    'memo' => $note,
                ],
            ],
        ], $actor, DirectBookingKind::Clearing);
    }

    /**
     * Bankumsatz ohne Beleg direkt aufs Sachkonto (Feature 125, MVP-1557):
     * Bankgebühr, Zinsen, Privatentnahme, Verrechnung. Der Umsatz ist der
     * Bruttobetrag; mit Steuerkennzeichen wird die Steuer herausgerechnet.
     * Geld- und Klärungskonten sind ausgeschlossen — dafür gibt es die
     * interne Umbuchung und die Klärungsbuchung.
     *
     * @throws ValidationException
     */
    public function postBankTransactionToAccount(
        Organization $organization,
        BankTransaction $transaction,
        AccountingAccount $account,
        ?AccountingTaxCode $taxCode,
        ?int $costCenterId,
        string $note,
        User $actor,
    ): AccountingEntry {
        if ($account->is_bank || $account->is_cash || $account->is_clearing) {
            throw ValidationException::withMessages([
                'account' => [(string) __('accounting.bank_direct.error.money_account')],
            ]);
        }

        // Vorläufige Umsätze (MVP-1274) bucht erst der verbindliche Auszug.
        if ($transaction->isProvisional()) {
            throw ValidationException::withMessages([
                'account' => [(string) __('bank.reconcile.error.provisional')],
            ]);
        }
        // Mit Zuordnungen bucht die Zahlung ihren Teil; hierher gehört nur der Rest ohne Beleg.
        $reconciliation = app(ReconciliationService::class);
        $rest = $reconciliation->unallocated($transaction);
        $partlyAssigned = $transaction->allocations()->exists();
        if ($partlyAssigned && $rest->isZero()) {
            throw ValidationException::withMessages([
                'account' => [(string) __('accounting.bank_direct.error.already_assigned')],
            ]);
        }

        // Klärungsbuchung und Direktbuchung schließen einander aus.
        foreach ([$this->directKey($transaction), $this->clearingKey($transaction)] as $key) {
            $existing = $this->journal->activeEntryForSource($organization, $key);
            if ($existing instanceof AccountingEntry) {
                return $existing;
            }
        }

        $foreign = $this->foreignCurrencyBlocker($organization, $transaction);
        if ($foreign !== null) {
            throw ValidationException::withMessages(['account' => [$foreign]]);
        }

        $bookedOn = CarbonImmutable::parse($transaction->booking_date)->startOfDay();
        $this->sovereignty->assertLocalPostingAllowed($organization, $bookedOn);

        $bank = $this->rules->bankLedger($organization, $transaction, $bookedOn);
        if ($bank['account'] === null) {
            throw ValidationException::withMessages(['account' => [(string) $bank['blocker']]]);
        }

        $gross = Money::of($rest->getValue(), $this->journal->baseCurrency($organization));
        if ($gross->isZero()) {
            throw ValidationException::withMessages([
                'account' => [(string) __('accounting.inbox.blocker.no_amount')],
            ]);
        }

        // Geldeingang: Bank im Soll, Sachkonto im Haben — Geldausgang umgekehrt.
        $accountOnDebit = ! $transaction->isCredit();
        $side = static fn (Money $amount, bool $debit): array => [
            'debit' => $debit ? $amount->getAmount() : '0.00',
            'credit' => $debit ? '0.00' : $amount->getAmount(),
        ];

        $net = $gross;
        $taxLine = [];
        $taxAmount = null;
        if ($taxCode instanceof AccountingTaxCode && $taxCode->isSelfAssessed() && $taxCode->tax_account_id !== null && $taxCode->input_tax_account_id !== null && ! NumberHelper::isZeroPrecise((string) $taxCode->rate)) {
            // Steuerschuld des Empfängers (MVP-1621): Der Umsatz ist netto; Vorsteuer und Umsatzsteuer entstehen in gleicher Höhe.
            $tax = $gross->percentage((string) $taxCode->rate);
            $taxAmount = $accountOnDebit ? $tax->getAmount() : NumberHelper::negatePrecise($tax->getAmount());
            $taxLine = [
                ['accounting_account_id' => (int) $taxCode->input_tax_account_id, 'memo' => $taxCode->code] + $side($tax, $accountOnDebit),
                ['accounting_account_id' => (int) $taxCode->tax_account_id, 'memo' => $taxCode->code] + $side($tax, ! $accountOnDebit),
            ];
        } elseif ($taxCode instanceof AccountingTaxCode && ! $taxCode->isSelfAssessed() && $taxCode->tax_account_id !== null && ! NumberHelper::isZeroPrecise((string) $taxCode->rate)) {
            $net = $gross->times(100)->dividedBy(NumberHelper::addPrecise('100', (string) $taxCode->rate, 2));
            $tax = $gross->minus($net);
            // Vorzeichen nach Wirkung: Vorsteuer im Soll, Umsatzsteuer im Haben erhöhen die Kennziffer.
            $increases = $taxCode->direction === TaxCodeDirection::Input ? $accountOnDebit : ! $accountOnDebit;
            $taxAmount = $increases ? $tax->getAmount() : NumberHelper::negatePrecise($tax->getAmount());
            $taxLine = [['accounting_account_id' => (int) $taxCode->tax_account_id, 'memo' => $taxCode->code] + $side($tax, $accountOnDebit)];
        }

        $entry = $this->journal->postDirectOrSubmit($organization, [
            'booked_on' => $bookedOn,
            'memo' => (string) __('accounting.bank_direct.memo', ['note' => $note]),
            'source_type' => $transaction->getMorphClass(),
            'source_id' => $transaction->getKey(),
            'source_key' => $this->directKey($transaction),
            // `set_aside`: Die Buchung legt den Umsatz beiseite — wird sie verworfen, steht er wieder offen.
            'snapshot' => ['bank_direct' => ['account' => $account->number, 'note' => $note, 'set_aside' => $transaction->match_status->isOpen()]],
            'lines' => [
                ['accounting_account_id' => $bank['account']->id] + $side($gross, ! $accountOnDebit),
                [
                    'accounting_account_id' => $account->id,
                    'accounting_tax_code_id' => $taxCode?->id,
                    'tax_amount' => $taxAmount,
                    'cost_center_id' => $costCenterId,
                    'memo' => $note,
                ] + $side($net, $accountOnDebit),
                ...$taxLine,
            ],
        ], $actor, DirectBookingKind::BankDirect);

        // Ohne Beleg gibt es nichts zuzuordnen: Der Umsatz verlässt die offene Liste des Abgleichs.
        if ($transaction->match_status->isOpen()) {
            $partlyAssigned ? $reconciliation->closeRest($transaction, $actor) : $reconciliation->ignore($transaction, $actor);
        }

        return $entry;
    }

    /**
     * Ohne belegte Umrechnung (§ 16 Abs. 6 UStG) stünde der Fremdbetrag 1:1 in der
     * Buchwährung im Journal — dieselbe Sperre wie bei der Zahlung mit Beleg.
     *
     * @param  CurrencyCode|null  $base  Buchwährung, wenn der Aufrufer sie für eine Liste schon kennt
     */
    public function foreignCurrencyBlocker(Organization $organization, BankTransaction $transaction, ?CurrencyCode $base = null): ?string {
        $base ??= $this->journal->baseCurrency($organization);

        return $transaction->currency === $base ? null : (string) __('accounting.inbox.blocker.bank_foreign_currency', [
            'currency' => $transaction->currency->value,
            'base' => $base->value,
        ]);
    }

    /** Idempotenzschlüssel der Direktbuchung eines Bankumsatzes aufs Sachkonto. */
    public function directKey(BankTransaction $transaction): string {
        return 'bankdirect:bank:' . $transaction->getKey();
    }

    /**
     * Kostenstelle je Zeile aus der gemeinsamen KOST-Regel (Feature 142):
     * dieselbe Entscheidung wie im DATEV-Stapel, damit Journal und Export
     * nicht zwei Kostenstellen für denselben Beleg behaupten.
     *
     * @return list<array<string, mixed>>
     */
    private function withCostCenter(Organization $organization, PostingProposal $proposal): array {
        $costCenterId = (new CostCenterResolver((int) $organization->id))->idForSource($proposal->source);

        return array_map(static function (array $line) use ($costCenterId): array {
            $line['cost_center_id'] ??= $costCenterId;

            return $line;
        }, $proposal->lineData());
    }

    /** Idempotenzschlüssel der Klärungsbuchung eines Bankumsatzes. */
    public function clearingKey(BankTransaction $transaction): string {
        return 'clearing:bank:' . $transaction->getKey();
    }

    /**
     * Buchungsstand je Bankumsatz (Feature 125, MVP-681).
     *
     * Drei Wege führen zu einer Buchung: die Zahlungszuordnung, eine bewusste
     * Klärungsbuchung und die interne Umbuchung. Alle drei werden gelesen —
     * die Bankseite speichert keinen eigenen Stand.
     *
     * @param  iterable<BankTransaction>  $transactions
     * @return array<int|string, array{state: string, entry: ?AccountingEntry, blockers: list<string>}>
     */
    public function bankTransactionStates(Organization $organization, iterable $transactions): array {
        $adapter = $this->registry->for(PostingSourceKind::Payment);
        $coupled = $this->transfers->coupledSources($organization);
        $base = $this->journal->baseCurrency($organization);

        $rows = [];
        $keys = [];
        foreach ($transactions as $transaction) {
            $rows[$transaction->getKey()] = $transaction;
            $keys[] = $this->clearingKey($transaction);
            $keys[] = $this->directKey($transaction);
            foreach ($transaction->allocations as $allocation) {
                $keys[] = $adapter->sourceKey($allocation);
            }
        }

        $entries = $this->journal->activeEntriesForSources($organization, $keys);
        $result = [];

        foreach ($rows as $id => $transaction) {
            // Klärungsbuchung oder Direktbuchung aufs Sachkonto (MVP-1557).
            $clearing = $entries[$this->clearingKey($transaction)] ?? $entries[$this->directKey($transaction)] ?? null;
            // Neben Zuordnungen trägt sie nur den Rest; der Stand ergibt sich dann aus allen Teilen.
            if ($clearing instanceof AccountingEntry && $transaction->allocations->isEmpty()) {
                $result[$id] = ['state' => $this->stateOf($clearing, null), 'entry' => $clearing, 'blockers' => []];

                continue;
            }

            $transfer = $coupled[$transaction->getMorphClass() . ':' . $transaction->getKey()] ?? null;
            if ($transfer !== null) {
                $result[$id] = ['state' => $this->stateOf($transfer->entry, null), 'entry' => $transfer->entry, 'blockers' => []];

                continue;
            }

            if ($transaction->allocations->isEmpty()) {
                $foreign = $this->foreignCurrencyBlocker($organization, $transaction, $base);
                if ($foreign !== null) {
                    // Beiseitegelegt heißt: von Hand gebucht oder bewusst nicht — dann gibt es hier nichts mehr zu melden.
                    if ($transaction->match_status->isOpen()) {
                        $result[$id] = ['state' => 'blocked', 'entry' => null, 'blockers' => [$foreign]];
                    }

                    continue;
                }
                $result[$id] = ['state' => 'open', 'entry' => null, 'blockers' => [(string) __('accounting.clearing.blocker.unassigned')]];

                continue;
            }

            $result[$id] = $this->aggregateAllocationStates($organization, $adapter, $transaction, $entries, $clearing);
        }

        return $result;
    }

    /**
     * Zustand eines Umsatzes über seine Zuordnungen — der schwächste zählt.
     *
     * Eine teilweise gebuchte Sammelbuchung ist nicht gebucht: Der Rest wäre
     * sonst unsichtbar.
     *
     * @param  array<string, AccountingEntry>  $entries
     * @return array{state: string, entry: ?AccountingEntry, blockers: list<string>}
     */
    private function aggregateAllocationStates(Organization $organization, PostingSourceAdapter $adapter, BankTransaction $transaction, array $entries, ?AccountingEntry $rest = null): array {
        $rank = ['blocked' => 0, 'open' => 1, 'ready' => 2, 'posted' => 3];
        $weakest = null;
        $entry = null;
        $blockers = [];

        foreach ($transaction->allocations as $allocation) {
            $found = $entries[$adapter->sourceKey($allocation)] ?? null;
            $proposal = $found === null ? $adapter->proposalFor($organization, $allocation) : null;
            $state = $this->stateOf($found, $proposal);

            if ($proposal instanceof PostingProposal) {
                $blockers = [...$blockers, ...$proposal->blockers];
            }

            if ($weakest === null || $rank[$state] < $rank[$weakest]) {
                $weakest = $state;
                $entry = $found;
            }
        }
        if ($rest instanceof AccountingEntry && ($weakest === null || $rank[$this->stateOf($rest, null)] < $rank[$weakest])) {
            $weakest = $this->stateOf($rest, null);
            $entry = $rest;
        }

        return [
            'state' => $weakest ?? 'open',
            'entry' => $entry,
            'blockers' => array_values(array_unique($blockers)),
        ];
    }

    /**
     * Buchungsstand je Quelle für die Bestandsseiten (Feature 125, MVP-681).
     *
     * Die Bank- und Kassenseiten bekommen ihren Stand **gelesen** — sie führen
     * keine eigene Statusspalte. Eine zweite Spalte wäre ein zweiter Bestand
     * und würde beim ersten Storno auseinanderlaufen.
     *
     * @param  iterable<Model>  $sources
     * @return array<int|string, array{state: string, entry: ?AccountingEntry, blockers: list<string>}>
     */
    public function statusFor(Organization $organization, PostingSourceKind $kind, iterable $sources, bool $resolveBlockers = false): array {
        $adapter = $this->registry->for($kind);
        $keyed = [];
        foreach ($sources as $source) {
            $keyed[(string) $source->getKey()] = $source;
        }

        $entries = $this->journal->activeEntriesForSources(
            $organization,
            array_values(array_map(fn (Model $source): string => $adapter->sourceKey($source), $keyed)),
        );

        $coupled = $this->transfers->coupledSources($organization);
        $result = [];

        foreach ($keyed as $id => $source) {
            // Ein gekoppelter Beleg ist über die interne Umbuchung gebucht.
            $transfer = $coupled[$source->getMorphClass() . ':' . $source->getKey()] ?? null;
            if ($transfer !== null) {
                $result[$id] = ['state' => $this->stateOf($transfer->entry, null), 'entry' => $transfer->entry, 'blockers' => []];

                continue;
            }

            $entry = $entries[$adapter->sourceKey($source)] ?? null;
            $proposal = null;

            // Der Vorschlag kostet Abfragen — er wird nur gebildet, wenn die
            // Seite die Blockergründe wirklich anzeigt.
            if ($entry === null && $resolveBlockers) {
                $proposal = $adapter->proposalFor($organization, $source);
            }

            $result[$id] = [
                'state' => $this->stateOf($entry, $proposal),
                'entry' => $entry,
                'blockers' => $proposal instanceof PostingProposal ? $proposal->blockers : $this->sovereigntyBlockers($organization, $entry),
            ];
        }

        return $result;
    }

    /**
     * Vorschlag als geprüften Entwurf anlegen (Status `ready`).
     *
     * @throws ValidationException bei Blockern
     */
    public function prepare(Organization $organization, PostingProposal $proposal, User $actor): AccountingEntry {
        if ($this->transfers->existingFor($organization, $proposal->source, null) !== null) {
            throw ValidationException::withMessages(['proposal' => [(string) __('accounting.inbox.blocker.coupled_transfer')]]);
        }
        if ($proposal->followsOpenItem) {
            // Im Stapel hat eine frühere Teilzahlung den Posten schon gemindert.
            $proposal = $this->registry->for($proposal->kind)->proposalFor($organization, $proposal->source);
        }
        if (! $proposal->isPostable()) {
            throw ValidationException::withMessages([
                'proposal' => $proposal->blockers === []
                    ? [(string) __('accounting.inbox.blocker.no_lines')]
                    : $proposal->blockers,
            ]);
        }

        $entry = $this->journal->draft($organization, [
            'booked_on' => $proposal->bookedOn,
            'document_on' => $proposal->documentOn,
            'memo' => $proposal->memo,
            'document_reference' => $proposal->documentReference,
            'source_type' => $proposal->source->getMorphClass(),
            'source_id' => (int) $proposal->source->getKey(),
            'source_key' => $proposal->sourceKey,
            'rule_version' => $proposal->ruleVersion,
            'snapshot' => $proposal->toSnapshot(),
            'lines' => $this->withCostCenter($organization, $proposal),
        ], $actor);

        return $entry->status->isMutable() ? $this->journal->markReady($entry) : $entry;
    }

    /**
     * Stapelverarbeitung: Jede Quelle wird einzeln behandelt; ein Blocker
     * stoppt nur seinen Vorgang, nicht den Lauf. Ein Stapel, der beim ersten
     * Problem abbricht, lässt den Rest der Arbeit liegen.
     *
     * @param  array<int, array{proposal?: PostingProposal|null, entry?: AccountingEntry|null}>  $batch
     * @return array{prepared: int, posted: int, failed: list<string>}
     */
    public function processBatch(Organization $organization, array $batch, User $actor, bool $post): array {
        $prepared = 0;
        $posted = 0;
        $failed = [];

        foreach ($batch as $item) {
            try {
                $entry = $item['entry'] ?? null;
                if ($entry === null && isset($item['proposal'])) {
                    $entry = $this->prepare($organization, $item['proposal'], $actor);
                    $prepared++;
                }

                if ($post && $entry instanceof AccountingEntry && $entry->status->isMutable()) {
                    $this->journal->post($entry, $actor);
                    $posted++;
                }
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $messages) {
                    foreach ((array) $messages as $message) {
                        $failed[] = (string) $message;
                    }
                }
            } catch (\RuntimeException $exception) {
                $failed[] = $exception->getMessage();
            }
        }

        return ['prepared' => $prepared, 'posted' => $posted, 'failed' => $failed];
    }

    /**
     * Warum sich der Beleg nicht an eine interne Umbuchung koppeln lässt: Er ist
     * schon gebucht, vorbereitet oder einem Beleg zugeordnet.
     */
    public function transferBlocker(Organization $organization, CashEntry|BankTransaction $source): ?string {
        $state = $source instanceof CashEntry
            ? $this->statusFor($organization, PostingSourceKind::CashEntry, [$source])[(string) $source->getKey()] ?? null
            : $this->bankTransactionStates($organization, [$source->loadMissing('allocations')])[$source->getKey()] ?? null;
        $free = $state !== null && $state['entry'] === null
            && ($source instanceof CashEntry || $source->allocations->isEmpty());

        return $free ? null : (string) __('accounting.transfer.error.source_booked');
    }

    /**
     * Belege der Gegenseite einer internen Umbuchung: gleicher Betrag,
     * Gegenrichtung, höchstens zehn Tage Abstand, weder gebucht noch zugeordnet.
     *
     * @return Collection<int, CashEntry|BankTransaction>
     */
    public function transferCounterparts(Organization $organization, CashEntry|BankTransaction $source): Collection {
        $amount = $this->transfers->amountOf($source);
        $out = $this->transfers->flowsOut($source);
        $day = CarbonImmutable::parse($source instanceof CashEntry ? $source->booked_on : $source->booking_date)->startOfDay();
        if ($amount === null || $out === null) {
            return collect();
        }

        $cash = CashEntry::query()
            ->where('organization_id', $organization->id)
            ->where('direction', $out ? CashEntry::DIRECTION_IN : CashEntry::DIRECTION_OUT)
            ->where('amount', $amount)
            ->whereBetween('booked_on', DateRange::days($day->subDays(self::TRANSFER_WINDOW_DAYS), $day->addDays(self::TRANSFER_WINDOW_DAYS)))
            ->with('register')
            ->orderBy('booked_on')
            ->limit(25)
            ->get();
        $bank = BankTransaction::query()
            ->where('organization_id', $organization->id)
            ->where('direction', ($out ? TransactionDirection::Credit : TransactionDirection::Debit)->value)
            ->where('amount', $amount)
            ->whereBetween('booking_date', DateRange::days($day->subDays(self::TRANSFER_WINDOW_DAYS), $day->addDays(self::TRANSFER_WINDOW_DAYS)))
            ->whereDoesntHave('allocations')
            ->with('allocations')
            ->orderBy('booking_date')
            ->limit(25)
            ->get();

        return collect([...$cash, ...$bank])
            ->reject(static fn (Model $candidate): bool => $candidate->is($source))
            ->filter(fn (CashEntry|BankTransaction $candidate): bool => $this->transferBlocker($organization, $candidate) === null)
            ->values();
    }

    public function fourEyesEnabled(): bool {
        return (bool) Setting::get(self::FOUR_EYES_KEY, false);
    }

    /** @return list<string> */
    private function sovereigntyBlockers(Organization $organization, ?AccountingEntry $entry): array {
        if ($entry === null) {
            return [];
        }

        return $this->sovereignty->allowsLocalPosting($organization, CarbonImmutable::parse($entry->booked_on))
            ? []
            : [(string) __('accounting.inbox.blocker.sovereignty')];
    }

    private function stateOf(?AccountingEntry $entry, ?PostingProposal $proposal): string {
        if ($entry?->status === AccountingEntryStatus::Posted || $entry?->status === AccountingEntryStatus::Reversed) {
            return 'posted';
        }
        if ($entry !== null) {
            return 'ready';
        }
        if ($proposal !== null && ! $proposal->isPostable()) {
            return 'blocked';
        }

        return 'open';
    }

    /**
     * Blockiertes zuerst — es ist die Arbeit, die jemand anfassen muss.
     *
     * @param  array<string, mixed>  $item
     */
    private function sortKey(array $item): string {
        $rank = match ($item['state']) {
            'blocked' => '0',
            'open' => '1',
            'ready' => '2',
            default => '3',
        };

        $proposal = $item['proposal'] ?? null;
        $entry = $item['entry'] ?? null;
        $date = $proposal?->bookedOn->toDateString() ?? $entry?->booked_on->toDateString() ?? '9999-12-31';

        return $rank . $date;
    }
}
