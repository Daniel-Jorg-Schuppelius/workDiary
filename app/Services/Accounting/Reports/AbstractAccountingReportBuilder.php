<?php
/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AbstractAccountingReportBuilder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Enums\Finance\{AccountType, AccountingEntryStatus, OpenItemDirection, SettlementKind};
use App\Models\Accounting\{AccountingAccount, AccountingEntry, AccountingEntryLine, AccountingOpenItem, AccountingOpenItemSettlement, AccountingProfile};
use App\Models\Platform\Organization;
use App\Support\MorphMap;
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\{CurrencyCode, RoundingMode};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\{Decimal, Money};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\{Collection, Str};
use Illuminate\Support\Facades\DB;

/**
 * Gemeinsame Basis der Finanzberichte (Feature 125, MVP-676).
 *
 * Alle Berichte lesen **ausschließlich** festgeschriebene Buchungen
 * (`posted`/`reversed`) — ein Entwurf ist eine Absicht, keine Zahl. Damit
 * liefern Liste, Kennzahl und Export bei gleichen Filtern zwangsläufig
 * dieselbe Grundgesamtheit: Es gibt nur eine Quelle.
 */
abstract class AbstractAccountingReportBuilder {
    /** Zustände, die in eine Auswertung eingehen. */
    protected const array POSTED = [AccountingEntryStatus::Posted->value, AccountingEntryStatus::Reversed->value];

    /** Vergleichsmodi der Ergebnisberichte (Feature 142, MVP-709). */
    public const string COMPARE_NONE = 'none';

    public const string COMPARE_PREVIOUS_YEAR = 'previous_year';

    public const string COMPARE_PREVIOUS_MONTH = 'previous_month';

    public const string COMPARE_MONTHS = 'months';

    public const string COMPARE_BUDGET = 'budget';

    public const array COMPARE_MODES = [
        self::COMPARE_NONE,
        self::COMPARE_PREVIOUS_YEAR,
        self::COMPARE_PREVIOUS_MONTH,
        self::COMPARE_MONTHS,
        self::COMPARE_BUDGET,
    ];

    /**
     * Eröffnungsbuchungen samt ihrer Stornos und Neufassungen.
     *
     * @return list<int>
     */
    protected function openingEntryIds(Organization $organization): array {
        $ids = AccountingEntry::query()
            ->where('organization_id', $organization->id)
            ->where(static fn (Builder $query) => $query
                ->where('source_key', AccountingEntry::OPENING_BALANCE_KEY)
                ->orWhereLikeEscaped('source_key', AccountingEntry::OPENING_BALANCE_KEY . '#', 'prefix'))
            ->pluck('id')
            ->all();

        return $ids === [] ? [] : array_values(array_map(intval(...), [
            ...$ids,
            ...AccountingEntry::query()->where('organization_id', $organization->id)->whereIn('reverses_entry_id', $ids)->pluck('id')->all(),
        ]));
    }

    /**
     * Soll-/Habensummen je Konto im Zeitraum — die einzige Aggregationsstelle
     * der Berichte. Mit `$costCenterId` zählen nur Zeilen dieser Kostenstelle
     * (Feature 142) — Zeilen ohne Kostenstelle bleiben dann außen vor.
     * `$movementsOnly` lässt den Startsaldo aus: Er ist Altbestand, keine Bewegung
     * des Zeitraums (Steuer der ersten Voranmeldung).
     *
     * @return array<int, array{debit: numeric-string, credit: numeric-string}>
     */
    protected function sumsByAccount(Organization $organization, ?CarbonImmutable $from, CarbonImmutable $to, ?int $accountId = null, ?int $costCenterId = null, bool $movementsOnly = false): array {
        $opening = $movementsOnly ? $this->openingEntryIds($organization) : [];
        $query = AccountingEntryLine::query()
            ->select('accounting_account_id')
            ->selectRaw('SUM(debit) as debit_sum')
            ->selectRaw('SUM(credit) as credit_sum')
            ->where('accounting_entry_lines.organization_id', $organization->id)
            ->whereExists(function ($sub) use ($from, $to): void {
                $sub->select(DB::raw(1))
                    ->from('accounting_entries')
                    ->whereColumn('accounting_entries.id', 'accounting_entry_lines.accounting_entry_id')
                    ->whereIn('accounting_entries.status', self::POSTED)
                    ->where('accounting_entries.booked_on', '<', DateRange::dayAfter($to));

                if ($from !== null) {
                    $sub->where('accounting_entries.booked_on', '>=', DateRange::day($from));
                }
            })
            ->groupBy('accounting_account_id');

        if ($accountId !== null) {
            $query->where('accounting_account_id', $accountId);
        }

        if ($costCenterId !== null) {
            $query->where('accounting_entry_lines.cost_center_id', $costCenterId);
        }

        if ($opening !== []) {
            $query->whereNotIn('accounting_entry_lines.accounting_entry_id', $opening);
        }

        // SQL-Aggregate kommen je Treiber als String oder float zurück; Decimal
        // kanonisiert sie ohne Float-Rechnung (Vollscan 2026-08-23, C1).
        $result = [];
        foreach ($query->get() as $row) {
            $result[(int) $row->accounting_account_id] = [
                'debit' => Decimal::of((string) $row->getAttribute('debit_sum'), 2)->getValue(),
                'credit' => Decimal::of((string) $row->getAttribute('credit_sum'), 2)->getValue(),
            ];
        }

        return $result;
    }

    /**
     * Vergleichszeitraum zu einem Modus: Vorjahr gleicher Zeitraum oder der
     * Vormonat (Monatsgrenzen bleiben Monatsgrenzen — der 31. Januar wird
     * zum 31. Dezember, der 31. März zum 28. Februar). Monatsraster und
     * Budget haben keinen zweiten Zeitraum.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    protected function comparisonRange(CarbonImmutable $from, CarbonImmutable $to, string $mode): ?array {
        return match ($mode) {
            self::COMPARE_PREVIOUS_YEAR => [$from->subYear(), $to->subYear()],
            self::COMPARE_PREVIOUS_MONTH => [
                $from->subMonthNoOverflow(),
                $to->isLastOfMonth() ? $to->subMonthNoOverflow()->endOfMonth()->startOfDay() : $to->subMonthNoOverflow(),
            ],
            default => null,
        };
    }

    /**
     * Abweichung absolut und in Prozent des Vergleichswerts; ohne
     * Vergleichswert gibt es keinen Prozentsatz (statt Division durch null).
     *
     * @param  numeric-string  $actual
     * @param  numeric-string  $compare
     * @return array{delta: numeric-string, delta_pct: numeric-string|null}
     */
    protected function deltaOf(string $actual, string $compare): array {
        $delta = NumberHelper::subtractPrecise($actual, $compare, 2);
        $pct = NumberHelper::isZeroPrecise($compare)
            ? null
            : NumberHelper::dividePrecise(NumberHelper::multiplyPrecise($delta, '100', 4), NumberHelper::absPrecise($compare), 1, RoundingMode::HalfUp);

        return ['delta' => $delta, 'delta_pct' => $pct];
    }

    /**
     * Betrag in der natürlichen Richtung der Kontoart: Erträge Haben − Soll,
     * Aufwendungen (und alles andere) Soll − Haben.
     *
     * @param  array{debit: numeric-string, credit: numeric-string}|null  $sums
     * @return numeric-string
     */
    protected function naturalAmount(AccountingAccount $account, ?array $sums): string {
        $debit = $sums['debit'] ?? '0.00';
        $credit = $sums['credit'] ?? '0.00';

        return $account->type === AccountType::Income
            ? NumberHelper::subtractPrecise($credit, $debit, 2)
            : NumberHelper::subtractPrecise($debit, $credit, 2);
    }

    /**
     * Ausgleiche, mit denen Geld floss ({@see SettlementKind::movesMoney()}), und
     * ihre Rückbuchungen. Schließt das Storno eines Belegs den offenen Rest
     * ({@see AccountingOpenItemSettlement::closesDocument()}) oder lebt dieser
     * wieder auf, fließt nichts.
     *
     * @return Collection<int, AccountingOpenItemSettlement>
     */
    protected function settlementsInPeriod(Organization $organization, CarbonImmutable $from, CarbonImmutable $to): Collection {
        return $this->moneySettlements($organization)
            ->whereBetween('booked_on', DateRange::days($from, $to))
            ->with(['openItem.entry.lines.account'])
            ->get();
    }

    /** @return Builder<AccountingOpenItemSettlement> */
    private function moneySettlements(Organization $organization): Builder {
        return AccountingOpenItemSettlement::query()
            ->where('organization_id', $organization->id)
            ->whereNotIn('kind', SettlementKind::withoutMoney())
            ->whereDoesntHave('reversedSettlement', fn (Builder $query) => $query->whereIn('kind', SettlementKind::withoutMoney()))
            ->whereNot(fn (Builder $query) => $query
                ->where('kind', SettlementKind::Reversal->value)
                ->where(fn (Builder $document) => $document
                    ->whereHas('reversedSettlement', fn (Builder $reversed) => $reversed->where('kind', SettlementKind::Reversal->value))
                    ->orWhere(fn (Builder $closing) => $closing
                        ->whereNull('reverses_settlement_id')
                        ->whereHas('entry', fn (Builder $entry) => $entry->whereNotNull('reverses_entry_id')))));
    }

    /**
     * Was vor jedem Ausgleich schon auf seinen Posten geflossen war. Damit
     * rechnet {@see flowShare()} den Anteil als Differenz zweier Stände — die
     * Anteile aller Teilzahlungen ergeben so genau den gebuchten Betrag.
     *
     * @param  Collection<int, AccountingOpenItemSettlement>  $settlements
     * @return array<int, Money>
     */
    private function paidBefore(Organization $organization, Collection $settlements, CarbonImmutable $to): array {
        $items = $settlements->pluck('accounting_open_item_id')->filter()->unique()->values()->all();
        if ($items === []) {
            return [];
        }

        $before = [];
        $running = [];
        $history = $this->moneySettlements($organization)
            ->whereIntegerInRaw('accounting_open_item_id', $items)
            ->where('booked_on', '<', DateRange::dayAfter($to))
            ->orderBy('booked_on')
            ->orderBy('id')
            ->get();

        foreach ($history as $settlement) {
            $item = (int) $settlement->accounting_open_item_id;
            $amount = $settlement->amount;
            if (! $amount instanceof Money) {
                continue;
            }

            $running[$item] ??= Money::zero($amount->getCurrency());
            $before[(int) $settlement->id] = $running[$item];
            $running[$item] = $settlement->kind === SettlementKind::Reversal ? $running[$item]->minus($amount) : $running[$item]->plus($amount);
        }

        return $before;
    }

    /**
     * Buchungen, deren eigene Zeilen zum Zahlungsstrom gehören: Sie berühren ein
     * Geld-, Kassen- oder Verrechnungskonto (Geldtransit) oder gleichen einen
     * Posten als Zahlung aus. Im zweiten Fall steht dort, was den Ausgleich
     * kürzt — Skonto einer Handbuchung, Gutschrift, Gebühr.
     *
     * Nicht dabei: Belege, die selbst einen offenen Posten erzeugen (sie zählen
     * anteilig mit dem Ausgleich), und die Startsalden.
     *
     * @param  Collection<int, AccountingOpenItemSettlement>  $settlements  {@see settlementsInPeriod()} desselben Zeitraums
     * @return Collection<int, AccountingEntry>
     */
    protected function cashEffectiveEntries(Organization $organization, CarbonImmutable $from, CarbonImmutable $to, Collection $settlements): Collection {
        $settling = $settlements->pluck('accounting_entry_id')->filter()->unique()->values()->all();
        $documents = AccountingOpenItem::query()->where('organization_id', $organization->id)->whereNotNull('accounting_entry_id')->select('accounting_entry_id');

        return AccountingEntry::query()
            ->where('organization_id', $organization->id)
            ->whereIn('status', self::POSTED)
            ->whereBetween('booked_on', DateRange::days($from, $to))
            ->where(fn (Builder $query) => $query
                ->whereIntegerInRaw('id', $settling)
                ->orWhereHas('lines.account', fn (Builder $account) => $account->where(fn (Builder $money) => $money
                    ->where('is_bank', true)->orWhere('is_cash', true)->orWhere('is_clearing', true))))
            // Zwei Unterabfragen statt eines ODER: Nur so liest MariaDB die Posten einmal.
            ->whereNotIn('id', clone $documents)
            ->where(fn (Builder $query) => $query->whereNull('reverses_entry_id')->orWhereNotIn('reverses_entry_id', clone $documents))
            ->with(['lines.account', 'reverses'])
            ->get()
            ->reject(static fn (AccountingEntry $entry): bool => $entry->isOpeningBalance() || $entry->reverses?->isOpeningBalance() === true)
            ->values();
    }

    /**
     * Zahlungen auf einem OPOS-Konto, die keinen Posten ausgleichen. Nennt die
     * Buchung ihren Beleg und ist der gebucht, zählt er anteilig mit — so die
     * Auszahlung einer Gutschrift, die keinen Posten führt. Sonst ist der Erlös-
     * und Steueranteil unbekannt (Beleg nicht gebucht, Altrechnung, Startsaldo)
     * und die Zahlung ein Klärungsfall.
     *
     * @param  Collection<int, AccountingEntry>  $entries
     * @param  Collection<int, AccountingOpenItemSettlement>  $settlements
     * @return array{documents: list<array{entry: AccountingEntry, part: Money, whole: Money, reversal: bool}>, unknown: list<string>}
     */
    protected function paymentsWithoutItem(Collection $entries, Collection $settlements, ?AccountType $only = null): array {
        $unknown = [];
        foreach ($settlements as $settlement) {
            $item = $settlement->openItem;
            if ($item?->entry?->isOpeningBalance() === true && ($only === null || $item->account?->type === $only)) {
                $unknown[] = $this->paymentLabel($settlement->entry, $settlement->amount);
            }
        }

        $matched = AccountingOpenItemSettlement::query()->whereIntegerInRaw('accounting_entry_id', $entries->pluck('id')->all())->pluck('accounting_entry_id')->flip();
        $payments = $entries->filter(static fn (AccountingEntry $entry): bool => ! $matched->has($entry->id)
            && $entry->lines->contains(static fn (AccountingEntryLine $line): bool => $line->account?->is_open_item === true));
        $posted = $this->paidEntries($payments);

        $documents = [];
        foreach ($payments as $entry) {
            foreach ($entry->lines as $line) {
                $type = $line->account?->type;
                if ($line->account?->is_open_item !== true || ($only !== null && $type !== $only)) {
                    continue;
                }
                $part = $line->signedAmount();
                if ($part->isZero()) {
                    continue;
                }

                $document = $posted[$this->paidSource($entry)] ?? null;
                $whole = Money::sum($document?->lines
                    ->filter(static fn (AccountingEntryLine $other): bool => $other->account?->is_open_item === true && $other->account->type === $type)
                    ->map(static fn (AccountingEntryLine $other): Money => $other->signedAmount())
                    ->all() ?? [], $part->getCurrency());
                if ($document instanceof AccountingEntry && ! $whole->isZero()) {
                    $documents[] = ['entry' => $document, 'part' => $part->abs(), 'whole' => $whole->abs(), 'reversal' => $part->isNegative() === $whole->isNegative()];
                } elseif ($entry->reverses_entry_id === null && $entry->status !== AccountingEntryStatus::Reversed) {
                    $unknown[] = $this->paymentLabel($entry, $part->abs());
                }
            }
        }

        return ['documents' => $documents, 'unknown' => $unknown];
    }

    /**
     * Der Zahlungsstrom eines Zeitraums, Buchung für Buchung mit ihrem Anteil:
     * Geldbuchungen ganz ({@see cashEffectiveEntries()}), Belege im Verhältnis
     * ihres Ausgleichs ({@see settlementsInPeriod()}, {@see paymentsWithoutItem()}),
     * eine Rückbuchung negativ. EÜR, vereinnahmte Umsatzsteuer und Kennziffern
     * lesen dieselbe Auswahl; den Betrag einer Zeile liefert {@see flowShare()}.
     *
     * @param  OpenItemDirection|null  $direction  nur Belege dieser Postenseite; Geldbuchungen immer
     * @return array{entries: list<array{entry: AccountingEntry, part: ?Money, whole: ?Money, reversal: bool, before?: ?Money}>, unclear: list<string>}
     */
    protected function moneyFlow(Organization $organization, CarbonImmutable $from, CarbonImmutable $to, ?OpenItemDirection $direction = null): array {
        $settlements = $this->settlementsInPeriod($organization, $from, $to);
        $paidBefore = $this->paidBefore($organization, $settlements, $to);
        $cashEntries = $this->cashEffectiveEntries($organization, $from, $to, $settlements);

        $entries = $cashEntries->map(static fn (AccountingEntry $entry): array => ['entry' => $entry, 'part' => null, 'whole' => null, 'reversal' => false])->all();
        $unclear = [];

        foreach ($settlements as $settlement) {
            $item = $settlement->openItem;
            if (! $item instanceof AccountingOpenItem) {
                $unclear[] = (string) __('accounting.reports.unclear.settlement_without_item', ['id' => (string) $settlement->id]);

                continue;
            }
            if ($direction !== null && $item->direction !== $direction) {
                continue;
            }

            $entry = $item->entry;
            $original = $item->original_amount;
            if ($entry === null || $original === null || $original->isZero()) {
                $unclear[] = (string) __('accounting.reports.unclear.settlement_without_source', ['id' => (string) $settlement->id]);

                continue;
            }
            // Der Startsaldo trägt alle Konten; seine Zeilen gehören nicht zu diesem Posten.
            if ($entry->isOpeningBalance()) {
                continue;
            }

            $entries[] = [
                'entry' => $entry,
                'part' => $settlement->amount ?? Money::zero($item->currency),
                'whole' => $original,
                'reversal' => $settlement->kind === SettlementKind::Reversal,
                'before' => $paidBefore[(int) $settlement->id] ?? null,
            ];
        }

        ['documents' => $documents, 'unknown' => $withoutDocument] = $this->paymentsWithoutItem($cashEntries, $settlements, match ($direction) {
            OpenItemDirection::Receivable => AccountType::Asset,
            OpenItemDirection::Payable => AccountType::Liability,
            null => null,
        });
        array_push($entries, ...$documents);

        if ($withoutDocument !== []) {
            $unclear[] = $this->paymentsWithoutDocumentMessage($withoutDocument);
        }
        array_push($unclear, ...$this->openClearingMessages($organization, $to));

        return ['entries' => array_values($entries), 'unclear' => $unclear];
    }

    /**
     * Betrag einer Zeile im Zahlungsstrom: ganz bei einer Geldbuchung, sonst
     * im Verhältnis des Ausgleichs ({@see moneyFlow()}).
     *
     * @param  numeric-string  $amount
     * @param  array{part: ?Money, whole: ?Money, reversal: bool, before?: ?Money}  $flow
     * @return numeric-string
     */
    protected function flowShare(string $amount, array $flow): string {
        $before = $flow['before'] ?? null;
        if ($before instanceof Money && $flow['part'] instanceof Money && $flow['whole'] instanceof Money) {
            $after = $flow['reversal'] ? $before->minus($flow['part']) : $before->plus($flow['part']);

            return NumberHelper::subtractPrecise($this->proRata($amount, $after, $flow['whole']), $this->proRata($amount, $before, $flow['whole']), 2);
        }

        $share = $flow['part'] instanceof Money && $flow['whole'] instanceof Money ? $this->proRata($amount, $flow['part'], $flow['whole']) : $amount;

        return $flow['reversal'] ? NumberHelper::negatePrecise($share) : $share;
    }

    /** Beleg, den eine Zahlungsbuchung nennt; ihr Storno nennt ihn über das Original. */
    private function paidSource(AccountingEntry $entry): string {
        $snapshot = ($entry->reverses ?? $entry)->snapshot;
        $class = is_array($snapshot) && is_string($snapshot['settles_source_type'] ?? null) ? MorphMap::classFor($snapshot['settles_source_type']) : null;

        return $class === null ? '' : MorphMap::alias($class) . ':' . (int) ($snapshot['settles_source_id'] ?? 0);
    }

    /**
     * Gültige Buchungen der Belege, die diese Zahlungen nennen.
     *
     * @param  Collection<int, AccountingEntry>  $payments
     * @return array<string, AccountingEntry> nach `<Typ>:<ID>`
     */
    private function paidEntries(Collection $payments): array {
        $found = [];
        foreach ($payments->map(fn (AccountingEntry $entry): string => $this->paidSource($entry))->filter()->unique()->groupBy(static fn (string $source): string => Str::before($source, ':')) as $type => $sources) {
            $documents = AccountingEntry::query()
                ->whereIn('organization_id', $payments->pluck('organization_id')->unique()->all())
                ->where('status', AccountingEntryStatus::Posted->value)
                ->whereNull('reverses_entry_id')
                ->where('source_type', $type)
                ->whereIntegerInRaw('source_id', $sources->map(static fn (string $source): int => (int) Str::after($source, ':'))->all())
                ->with('lines.account')
                ->orderBy('id')
                ->get();
            foreach ($documents as $document) {
                $found[$type . ':' . $document->source_id] = $document;
            }
        }

        return $found;
    }

    private function paymentLabel(?AccountingEntry $entry, ?Money $amount): string {
        $name = match (true) {
            $entry?->document_reference !== null => $entry->document_reference,
            $entry?->journal_no !== null => '#' . $entry->journal_no,
            default => '—',
        };

        return $amount instanceof Money ? $name . ' (' . $amount->format() . ')' : $name;
    }

    /**
     * Verrechnungs- und Klärungskonten mit Restsaldo. Was dort ohne Zuordnung
     * geparkt ist, hat noch kein Erfolgs- oder Steuerkonto.
     *
     * @return list<array{account: AccountingAccount, balance: numeric-string}>
     */
    protected function openClearingBalances(Organization $organization, CarbonImmutable $to): array {
        $accounts = AccountingAccount::query()
            ->where('organization_id', $organization->id)
            ->where('is_clearing', true)
            ->orderBy('number')
            ->get();
        if ($accounts->isEmpty()) {
            return [];
        }

        $sums = $this->sumsByAccount($organization, null, $to);
        $open = [];
        foreach ($accounts as $account) {
            $balance = NumberHelper::subtractPrecise($sums[$account->id]['debit'] ?? '0.00', $sums[$account->id]['credit'] ?? '0.00', 2);
            if (! NumberHelper::isZeroPrecise($balance)) {
                $open[] = ['account' => $account, 'balance' => $balance];
            }
        }

        return $open;
    }

    /** @return list<string> */
    protected function openClearingMessages(Organization $organization, CarbonImmutable $to): array {
        $currency = AccountingProfile::query()->where('organization_id', $organization->id)->first()->base_currency ?? CurrencyCode::Euro;

        return array_map(static fn (array $row): string => (string) __('accounting.reports.unclear.open_clearing', [
            'account' => $row['account']->displayLabel(),
            'amount' => Money::of($row['balance'], $currency, 2)->format(),
        ]), $this->openClearingBalances($organization, $to));
    }

    /** @param  list<string>  $payments  {@see paymentsWithoutItem()} */
    protected function paymentsWithoutDocumentMessage(array $payments): string {
        return (string) trans_choice('accounting.reports.unclear.payments_without_document', count($payments), [
            'items' => implode('; ', array_slice($payments, 0, 10)) . (count($payments) > 10 ? '; …' : ''),
        ]);
    }

    /**
     * Anteil eines Betrags im Verhältnis Ausgleich zu Ursprungsbetrag: erst
     * multipliziert, dann geteilt, einmal kaufmännisch gerundet — ein vorab
     * gerundeter Quotient würde bei Teilzahlungen Cent verschieben
     * (Vollscan 2026-08-23, C1).
     *
     * @param  numeric-string  $amount
     * @return numeric-string
     */
    protected function proRata(string $amount, Money $part, Money $whole): string {
        return NumberHelper::dividePrecise(
            NumberHelper::multiplyPrecise($amount, $part->getAmount(), 4),
            $whole->getAmount(),
            2,
            RoundingMode::HalfUp,
        );
    }
}
