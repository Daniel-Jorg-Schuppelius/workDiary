<?php
/*
 * Created on   : Sun Jun 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevBookingService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Finance;

use App\Enums\Finance\{DatevBatchStatus, DatevTransmissionStatus};
use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Finance\{DatevBookingBatch, DatevBookingEvent, DatevBookingSource, PaymentAllocation};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Models\Travel\Expense;
use App\Services\Accounting\{ExchangeRateService, JournalService};
use App\Services\Accounting\Posting\Adapters\SalesInvoiceAdapter;
use App\Services\Billing\{BillingModeResolver, FinancialFormatsSupport};
use App\Services\Concerns\{AssertsValidatedTransition, ResolvesActorId};
use App\Services\Export\ExportRunner;
use App\Services\Finance\Datev\{DatevBookingAdapter, DatevBookingConfig, DatevBookingFieldResolver, DatevExchangeDifferences, DatevFiscalYear};
use App\Support\{MorphMap, Tz};
use App\Support\Query\DateRange;
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\{CryptoHelper, NumberHelper};
use CommonToolkit\ValueObjects\{Decimal, Money};
use DateTimeImmutable;
use Illuminate\Support\{Carbon, Collection};
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\ValidationException;

/**
 * DATEV-Buchungsstapel (Feature 045): stellt gestellte Rechnungen/Gutschriften
 * (optional Spesen) eines Zeitraums als prüfbaren DATEV-V700-Buchungsstapel
 * zusammen. Ablauf: collectBookingReady() → createDraft() → preflight() → finalize().
 *
 * Doppel-Übergabe-Schutz: Quellen in einem aktiven Stapel (Draft ODER exportiert)
 * sind gesperrt (MVP-334: Teilauswahl je Zeitraum); finalize() prüft zusätzlich
 * hart gegen fremde exportierte Stapel. Extern geführte Kunden (BillingMode
 * external) gehören NICHT in den Stapel (Preflight-Warnung).
 * Jeder Statuswechsel schreibt ein {@see DatevBookingEvent} (Hash-Kette, audit:verify).
 *
 * Storno: Ein Stornobeleg ist ein eigener Beleg mit negativem Betrag und steht
 * im Haben; seine Ursprungsrechnung bleibt ein regulärer Satz, auch wenn sie
 * vor der Übergabe storniert wurde. Ursprung und Stornobeleg ergeben so immer
 * null. Die Generalumkehr (MVP-334) gibt es nur für Stornos ohne Stornobeleg.
 *
 * Belegdatum: Jeder Satz trägt das Datum seines Belegs. Ein Stapel bleibt in
 * einem Wirtschaftsjahr ({@see DatevFiscalYear}), weil das Belegdatum der
 * Zeile nur Tag und Monat nennt.
 *
 * Fremdwährungsbelege gehen zum Monatskurs ihres Belegdatums in den Stapel
 * (Feature 187, MVP-2019); der Unterschied zur Zahlung folgt als eigene Zeile
 * ({@see DatevExchangeDifferences}).
 *
 * @phpstan-type BookingRow array{
 *   source_type: string,
 *   source_id: int,
 *   debtor_account: string,
 *   revenue_account: string,
 *   soll_haben: string,
 *   amount: float,
 *   document_amount: float|null,
 *   document_currency: string|null,
 *   exchange_rate: string|null,
 *   tax_rate: float,
 *   tax_key: ?string,
 *   automatic: bool,
 *   document_ref: string,
 *   text: string,
 *   date: string,
 *   reversed_on?: string,
 *   is_credit_note: bool,
 *   is_reversal: bool
 * }
 */
class DatevBookingService {
    use \App\Services\Concerns\AssignsSequentialNo;

    use AssertsValidatedTransition;
    use ResolvesActorId;

    public const string DISK = ExportRunner::DISK;

    /** Journal-Ereignisse der Übermittlung (MVP-1277), siehe {@see DatevTransmissionStatus::event()}. */
    public const array TRANSMISSION_EVENTS = ['transmitted', 'confirmed', 'rejected'];

    public const string BASE_PATH = 'exports/finance/datev';

    /** @var array<int, CurrencyCode> Buchwährung je Organisation */
    private array $baseCurrency = [];

    public function __construct(
        private readonly BillingModeResolver $billingModeResolver = new BillingModeResolver(),
        private readonly DatevBookingAdapter $adapter = new DatevBookingAdapter(),
        private readonly DatevExchangeDifferences $differences = new DatevExchangeDifferences(),
    ) {}

    /**
     * Sammelt buchungsreife Rechnungen (Pflicht), optional freigegebene Spesen
     * des Zeitraums sowie optional Storno-Nachreichungen (Generalumkehr) und
     * Kursdifferenzen aus Zahlungen des Zeitraums — jeweils nur Quellen, die noch
     * in keinem aktiven Stapel hängen und nicht extern geführt werden.
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @return Collection<int, Invoice|Expense|PaymentAllocation>
     */
    public function collectBookingReady(Organization $organization, array $period, bool $includeExpenses = false, bool $includeReversals = false, bool $includeExchangeDifferences = false): Collection {
        /** @var Collection<int, Invoice|Expense|PaymentAllocation> $result */
        $result = $this->collectInvoices($organization, $period);
        $invoiceIds = array_values($result->map(static fn ($invoice): int => (int) $invoice->getKey())->all());

        if ($includeExpenses) {
            $result = $result->concat($this->collectExpenses($organization, $period));
        }

        if ($includeReversals) {
            $result = $result->concat($this->collectReversals($organization, $period));
        }

        if ($includeExchangeDifferences) {
            $result = $result->concat($this->differences->collect($organization, $period, $invoiceIds));
            if ($includeReversals) {
                $result = $result->concat($this->differences->collectReversals($organization, $period));
            }
        }

        return $result->values();
    }

    /**
     * Buchungsreife Rechnungen: Status gestellt (issued) oder bezahlt (paid),
     * Belegdatum (issued_on) im Zeitraum, NICHT bereits in einem aktiven Stapel
     * und NICHT extern geführt. Ohne Stornobeleg stornierte Rechnungen bleiben
     * draußen.
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @return Collection<int, Invoice>
     */
    private function collectInvoices(Organization $organization, array $period): Collection {
        $query = Invoice::query()
            ->where('organization_id', $organization->id)
            // Per Stornobeleg storniert bleibt die Rechnung zu übergeben: Der Stornobeleg dreht sie zurück (wie im Journal, MVP-1545).
            // Teilbezahlt zählt mit: Später ganz bezahlt läge die Rechnung außerhalb des Zeitraums und ginge nie hinaus.
            ->where(fn ($query) => $query->whereIn('status', Invoice::ISSUED_STATUSES)
                ->orWhere(fn ($query) => $query->where('status', InvoiceStatus::Cancelled)->whereHas('cancellations')))
            // MVP-707: Altrechnungen wurden im Vorsystem gebucht — nie erneut übergeben.
            ->where('number_source', '!=', \App\Services\Invoicing\Import\InvoiceSpec::NUMBER_SOURCE)
            ->whereNotNull('issued_on')
            // Ging die Ursprungsrechnung schon per Generalumkehr zurück, stornierte ihr Stornobeleg sie ein zweites Mal.
            ->where(fn ($query) => $query->where('type', '!=', Invoice::TYPE_CANCELLATION)
                ->orWhereNull('parent_invoice_id')
                ->orWhereNotIn('parent_invoice_id', $this->reversalRows($organization)->select('datev_booking_sources.source_id')))
            ->withExists('cancellations')
            ->with('customer');

        $this->applyPeriod($query, 'issued_on', $period);
        $this->excludeAlreadyBooked($query, Invoice::class);

        return $query->orderBy('issued_on')->orderBy('id')->get()
            ->reject(fn(Invoice $invoice): bool => $this->isExternallyLed($invoice))
            ->values();
    }

    /**
     * Freigegebene Spesen (Status approved/reimbursed), Belegdatum im Zeitraum,
     * nicht bereits in einem aktiven Stapel.
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @return Collection<int, Expense>
     */
    private function collectExpenses(Organization $organization, array $period): Collection {
        $query = Expense::query()
            ->where('organization_id', $organization->id)
            ->whereIn('status', ['approved', 'reimbursed'])
            ->with('category');

        $this->applyPeriod($query, 'date', $period);
        $this->excludeAlreadyBooked($query, Expense::class);

        return $query->orderBy('date')->orderBy('id')->get();
    }

    /**
     * Storno-Nachreichungen (MVP-334): ohne Stornobeleg stornierte Rechnungen,
     * die bereits in einem EXPORTIERTEN Stapel übergeben wurden (Original-Satz
     * vorhanden) und deren Generalumkehr-Satz noch in keinem aktiven Stapel
     * hängt. Zeitraum-Anker ist das Stornodatum (cancelled_at).
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @return Collection<int, Invoice>
     */
    private function collectReversals(Organization $organization, array $period): Collection {
        $query = Invoice::query()
            ->where('organization_id', $organization->id)
            ->where('status', InvoiceStatus::Cancelled)
            ->whereNotNull('cancelled_at')
            // Mit Stornobeleg dreht der die Rechnung zurück; die Generalumkehr stornierte sie doppelt.
            ->whereDoesntHave('cancellations')
            ->withExists('cancellations')
            ->with('customer');

        if (! empty($period['from'])) {
            $query->where('cancelled_at', '>=', Tz::dayBounds($period['from'], $period['from'], $organization)[0]);
        }
        if (! empty($period['to'])) {
            $query->where('cancelled_at', '<=', Tz::dayBounds($period['to'], $period['to'], $organization)[1]);
        }

        // Original muss übergeben worden sein (exportierter Stapel, kein GU-Satz) …
        $query->whereExists(function ($sub): void {
            $sub->from('datev_booking_sources')
                ->join('datev_booking_batches', 'datev_booking_batches.id', '=', 'datev_booking_sources.datev_booking_batch_id')
                ->whereColumn('datev_booking_sources.source_id', 'invoices.id')
                ->where('datev_booking_sources.source_type', MorphMap::alias(Invoice::class))
                ->where('datev_booking_sources.is_reversal', false)
                ->where('datev_booking_batches.status', DatevBatchStatus::Exported->value)
                ->whereNull('datev_booking_batches.deleted_at');
        });

        // … und der Generalumkehr-Satz darf noch in keinem aktiven Stapel hängen.
        $query->whereNotExists(function ($sub): void {
            $sub->from('datev_booking_sources')
                ->join('datev_booking_batches', 'datev_booking_batches.id', '=', 'datev_booking_sources.datev_booking_batch_id')
                ->whereColumn('datev_booking_sources.source_id', 'invoices.id')
                ->where('datev_booking_sources.source_type', MorphMap::alias(Invoice::class))
                ->where('datev_booking_sources.is_reversal', true)
                ->whereNull('datev_booking_batches.deleted_at');
        });

        return $query->orderBy('cancelled_at')->orderBy('id')->get();
    }

    /**
     * Bildet die Buchungssätze aus den Quellen — testbar ohne DB-Persistenz.
     * Je Rechnung ein Debitor-Satz: Soll Debitorenkonto an Haben Erlöskonto +
     * BU-Schlüssel (Bruttobetrag). Ein negativer Betrag (Stornobeleg, Gutschrift,
     * negativer Anteil) dreht die Seite ({@see side()}).
     * Ohne Stornobeleg stornierte Rechnungen (MVP-334) werden als Generalumkehr-
     * Satz gebildet: identische Konten/S-H wie das Original, das GU-Kennzeichen
     * kehrt die Buchung DATEV-seitig um.
     *
     * @param  Collection<int, covariant Invoice|Expense|PaymentAllocation>  $sources
     * @return list<BookingRow>
     */
    public function buildBookingRows(Collection $sources, DatevBookingConfig $config): array {
        $rows = [];
        $payments = [];

        foreach ($sources as $source) {
            if ($source instanceof Invoice) {
                // Phase 23 (MVP-243): Mischsatz-Belege werden nach dem
                // eingefrorenen tax_breakdown gesplittet — je Satz eine
                // Buchungszeile (statt nur Kopfsatz, Folge-Lücke 2).
                foreach ($this->inBaseCurrency($source, $this->invoiceRows($source, $config)) as $row) {
                    $rows[] = $row;
                }

                continue;
            }
            if ($source instanceof PaymentAllocation) {
                $payments[] = $source;

                continue;
            }
            foreach ($this->inBaseCurrency($source, [$this->expenseRow($source, $config)]) as $row) {
                $rows[] = $row;
            }
        }

        // Erst nach den Rechnungen: Die Kursdifferenz braucht deren Betrag in Buchwährung.
        foreach ($payments as $payment) {
            $row = $payment->trashed() ? $this->reversedDifferenceRow($payment) : $this->differenceRow($payment, $rows, $config);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Beträge eines Fremdwährungsbelegs zum Monatskurs des Belegdatums
     * (§ 16 Abs. 6 UStG). Fehlt der Kurs, bleibt `exchange_rate` leer — dann
     * gibt es keinen Stapel mit diesem Beleg.
     *
     * @param  list<BookingRow>  $rows
     * @return list<BookingRow>
     */
    private function inBaseCurrency(Invoice|Expense $source, array $rows): array {
        $organization = $source->organization;
        if (! $organization instanceof Organization) {
            return $rows;
        }
        $this->baseCurrency[$organization->id] ??= app(JournalService::class)->baseCurrency($organization);
        if ($source->currency === $this->baseCurrency[$organization->id]) {
            return $rows;
        }

        $reversal = $source instanceof Invoice && $this->isGeneralReversal($source);
        if ($reversal) {
            // Die Generalumkehr trägt dieselben Beträge wie der übergebene Satz — auch wenn der noch nicht umgerechnet war.
            $rate = DatevBookingSource::query()
                ->where('source_type', $source->getMorphClass())
                ->where('source_id', $source->getKey())
                ->where('is_reversal', false)
                ->whereHas('batch', fn ($query) => $query->where('status', DatevBatchStatus::Exported->value))
                ->latest('id')
                ->value('exchange_rate');
            if ($rate === null) {
                return $rows;
            }
        } else {
            $on = $source instanceof Invoice ? ($source->issued_on ?? Tz::day($source->created_at ?? now(), $organization)) : $source->date;
            $rate = app(ExchangeRateService::class)->rateFor($organization, $source->currency, $on)?->rate->getValue();
        }

        return array_map(static fn (array $row): array => [
            ...$row,
            'amount' => $rate !== null ? Decimal::of((string) $row['amount'], 2)->dividedBy(Decimal::of((string) $rate, 6), 2)->toFloat() : $row['amount'],
            'document_amount' => $row['amount'],
            'document_currency' => $source->currency->value,
            'exchange_rate' => $rate !== null ? (string) $rate : null,
        ], $rows);
    }

    /**
     * Kursgewinn: Soll Debitor an Haben Ertragskonto; Kursverlust umgekehrt.
     *
     * @param  list<BookingRow>  $rows  Zeilen desselben Laufs
     * @return BookingRow|null null ohne Kursdifferenz
     */
    private function differenceRow(PaymentAllocation $payment, array $rows, DatevBookingConfig $config): ?array {
        $invoice = $payment->allocatable;
        if (! $invoice instanceof Invoice) {
            return null;
        }
        $own = array_values(array_filter($rows, static fn (array $row): bool => $row['source_id'] === (int) $invoice->id
            && MorphMap::is($row['source_type'], Invoice::class) && ! $row['is_reversal'] && $row['exchange_rate'] !== null));
        $handedOver = $own === [] ? $this->differences->handedOver($invoice) : [
            'amount' => Money::sum(array_map(static fn (array $row): Money => Money::of((string) $row['amount'], CurrencyCode::Euro, 2), $own), CurrencyCode::Euro)->getAmount(),
            'document_amount' => Money::sum(array_map(static fn (array $row): Money => Money::of((string) $row['document_amount'], CurrencyCode::Euro, 2), $own), CurrencyCode::Euro)->getAmount(),
            'debtor_account' => $own[0]['debtor_account'],
        ];
        if ($handedOver === null) {
            return null;
        }
        $difference = $this->differences->difference($payment, $handedOver);
        if (NumberHelper::isZeroPrecise($difference)) {
            return null;
        }
        $gain = NumberHelper::isPositivePrecise($difference);

        return [
            'source_type' => $payment->getMorphClass(),
            'source_id' => (int) $payment->id,
            'debtor_account' => $handedOver['debtor_account'],
            'revenue_account' => $gain ? $config->exchangeGainAccount : $config->exchangeLossAccount,
            'soll_haben' => $gain ? 'S' : 'H',
            'amount' => (float) NumberHelper::absPrecise($difference),
            'document_amount' => (float) $payment->document_amount,
            'document_currency' => $payment->document_currency?->value,
            'exchange_rate' => $payment->exchange_rate !== null ? (string) $payment->exchange_rate : null,
            'tax_rate' => 0.0,
            'tax_key' => null,
            // Ohne Steuerbezug (UStAE 16.4): der fehlende Schlüssel ist Absicht.
            'automatic' => true,
            'document_ref' => (string) $invoice->number,
            'text' => $this->differenceText($payment),
            'date' => ($payment->transaction->booking_date ?? Tz::today($payment->organization))->toDateString(),
            'is_credit_note' => ! $gain,
            'is_reversal' => false,
        ];
    }

    /** @return BookingRow|null */
    private function reversedDifferenceRow(PaymentAllocation $payment): ?array {
        $source = DatevBookingSource::query()
            ->where('source_type', $payment->getMorphClass())
            ->where('source_id', $payment->getKey())
            ->where('is_reversal', false)
            ->whereHas('batch', fn ($query) => $query->where('status', DatevBatchStatus::Exported->value))
            ->latest('id')
            ->first();

        return $source === null ? null : [
            'source_type' => (string) $source->source_type,
            'source_id' => (int) $source->source_id,
            'debtor_account' => (string) $source->debtor_account,
            'revenue_account' => (string) $source->revenue_account,
            'soll_haben' => (string) $source->soll_haben,
            'amount' => (float) $source->amount,
            'document_amount' => $source->document_amount !== null ? (float) $source->document_amount : null,
            'document_currency' => $source->document_currency?->value,
            'exchange_rate' => $source->exchange_rate !== null ? (string) $source->exchange_rate : null,
            'tax_rate' => 0.0,
            'tax_key' => null,
            'automatic' => true,
            'document_ref' => (string) $source->document_ref,
            'text' => $this->clip('Storno ' . $this->differenceText($payment), 60),
            'date' => ($source->document_on ?? $payment->transaction->booking_date ?? Tz::day($payment->deleted_at ?? now(), $payment->organization))->toDateString(),
            'reversed_on' => Tz::day($payment->deleted_at ?? now(), $payment->organization)->toDateString(),
            'is_credit_note' => $source->soll_haben === 'H',
            'is_reversal' => true,
        ];
    }

    private function differenceText(PaymentAllocation $payment): string {
        $amount = NumberHelper::toGermanFormat((float) $payment->document_amount, 2, withThousandsSeparator: true);

        return $this->clip(trim('Kursdifferenz Zahlung ' . $amount . ' ' . ($payment->document_currency->value ?? '')), 60);
    }

    /**
     * @return list<BookingRow>
     */
    private function invoiceRows(Invoice $invoice, DatevBookingConfig $config): array {
        $breakdown = (array) ($invoice->tax_breakdown ?? []);
        if (count($breakdown) <= 1) {
            return [$this->invoiceRow($invoice, $config)];
        }

        $base = $this->invoiceRow($invoice, $config);
        $zeroRated = $this->zeroRatedRevenue($invoice, $config);
        $rows = [];
        foreach ($breakdown as $slice) {
            $rate = (float) ($slice['rate'] ?? 0);
            $gross = round((float) ($slice['net'] ?? 0) + (float) ($slice['tax'] ?? 0), 2);
            if ($gross === 0.0) {
                continue;
            }
            // Ein Satz ohne Steuer (Reverse Charge mit Positionssatz, steuerfreier Anteil) bucht nach dem Steuerfall.
            $untaxed = $zeroRated !== null && round((float) ($slice['tax'] ?? 0), 2) === 0.0;
            $rows[] = [
                ...$base,
                'revenue_account' => $untaxed ? $zeroRated['account'] : $config->revenueAccountFor($rate),
                'soll_haben' => $this->side($invoice, $gross),
                'amount' => round(abs($gross), 2),
                'tax_rate' => $rate,
                'tax_key' => $untaxed ? $zeroRated['tax_key'] : $config->taxKeyFor($rate),
                'automatic' => $untaxed && $zeroRated['automatic'],
            ];
        }

        return $rows !== [] ? $rows : [$base];
    }

    /**
     * Konto und Schlüssel eines Umsatzes ohne Steuer nach dem Steuerfall des
     * Belegs (MVP-1623): dieselbe Kategorie wie der Journal-Weg
     * ({@see SalesInvoiceAdapter::zeroRatedCategory()}), Konten aus der Vorlage
     * des Kontenrahmens. Steuerfrei und Kleinunternehmer bleiben beim
     * eingestellten Konto (null).
     *
     * @return array{account: string, tax_key: ?string, automatic: bool}|null
     */
    private function zeroRatedRevenue(Invoice $invoice, DatevBookingConfig $config): ?array {
        $organization = $invoice->organization;
        $zeroRated = $organization instanceof Organization ? app(SalesInvoiceAdapter::class)->zeroRatedCategory($organization, $invoice) : null;

        return $zeroRated !== null ? $config->zeroRatedRevenue($zeroRated['category'], $zeroRated['domestic']) : null;
    }

    /**
     * @return BookingRow
     */
    private function invoiceRow(Invoice $invoice, DatevBookingConfig $config): array {
        $taxRate = $invoice->tax_rate !== null ? (float) $invoice->tax_rate->getNumericValue() : 0.0;
        $gross = $invoice->total?->toFloat() ?? 0.0;
        $isCredit = $invoice->isCreditNote();
        // Storno-Nachreichung (MVP-334): identischer Satz wie das Original,
        // die Umkehr übernimmt das Generalumkehr-Kennzeichen im Export.
        $isReversal = $this->isGeneralReversal($invoice);
        // Ohne ausgewiesene Steuer entscheidet der Steuerfall über Konto und Schlüssel (MVP-1623).
        $zeroRated = ($invoice->tax_amount?->isZero() ?? true) ? $this->zeroRatedRevenue($invoice, $config) : null;

        return [
            'source_type' => MorphMap::alias(Invoice::class),
            'source_id' => (int) $invoice->id,
            'debtor_account' => $config->debtorAccountFor($invoice->customer),
            'revenue_account' => $zeroRated['account'] ?? $config->revenueAccountFor($taxRate),
            'soll_haben' => $this->side($invoice, $gross),
            'amount' => round(abs($gross), 2),
            'document_amount' => null,
            'document_currency' => null,
            'exchange_rate' => null,
            'tax_rate' => $taxRate,
            'tax_key' => $zeroRated !== null ? $zeroRated['tax_key'] : $config->taxKeyFor($taxRate),
            'automatic' => $zeroRated['automatic'] ?? false,
            'document_ref' => (string) $invoice->number,
            'text' => $isReversal
                ? $this->clip(trim('Storno ' . $this->invoiceText($invoice)), 60)
                : $this->invoiceText($invoice),
            'date' => ($invoice->issued_on ?? Tz::day($invoice->created_at ?? now(), $invoice->organization))->toDateString(),
            ...($isReversal ? ['reversed_on' => Tz::day($invoice->cancelled_at ?? now(), $invoice->organization)->toDateString()] : []),
            'is_credit_note' => $isCredit,
            'is_reversal' => $isReversal,
        ];
    }

    /**
     * Seite des Debitorenkontos: Standard ist Soll Debitor an Haben Erlös (S).
     * Ein negativer Betrag (Stornobeleg, Gutschrift, negativer Anteil einer
     * Schlussrechnung) steht im Haben; eine Gutschrift mit positiv geführtem
     * Betrag bleibt eine Gutschrift.
     */
    private function side(Invoice $invoice, float $gross): string {
        $positiveCredit = $invoice->isCreditNote() && ($invoice->total?->toFloat() ?? 0.0) > 0;

        return ($positiveCredit ? $gross > 0 : $gross < 0) ? 'H' : 'S';
    }

    /** Mit Stornobeleg bleibt die stornierte Rechnung ein regulärer Satz; nur ohne ihn geht sie als Generalumkehr zurück. */
    private function isGeneralReversal(Invoice $invoice): bool {
        return $invoice->isCancelled() && ! ($invoice->getAttribute('cancellations_exists') ?? $invoice->cancellations()->exists());
    }

    /**
     * Spese als Aufwandsbuchung: Aufwandskonto im Soll mit Vorsteuerschlüssel
     * an die Verbindlichkeit gegenüber dem Mitarbeiter, wie im Journal. Die
     * Verbindlichkeit steht im Feld „Konto" (Haben), das Aufwandskonto als
     * Gegenkonto — dort liegt wie bei der Rechnung das besteuerte Konto.
     *
     * @return BookingRow
     */
    private function expenseRow(Expense $expense, DatevBookingConfig $config): array {
        $taxRate = ($expense->tax_rate !== null ? (float) $expense->tax_rate->getNumericValue() : 0.0);
        $gross = ($expense->amount_gross?->toFloat() ?? 0.0);

        return [
            'source_type' => MorphMap::alias(Expense::class),
            'source_id' => (int) $expense->id,
            'debtor_account' => $config->expensePayableAccount(),
            'revenue_account' => $config->expenseAccountFor($expense),
            'soll_haben' => $gross < 0 ? 'S' : 'H',
            'amount' => round(abs($gross), 2),
            'document_amount' => null,
            'document_currency' => null,
            'exchange_rate' => null,
            'tax_rate' => $taxRate,
            'tax_key' => $config->expenseTaxKeyFor($expense),
            // Ohne Vorsteuer fehlt der Schlüssel mit Absicht.
            'automatic' => $taxRate <= 0.0,
            'document_ref' => 'E-' . (int) $expense->id,
            'text' => $this->clip(trim((string) ($expense->vendor ?: $expense->description)) ?: 'Auslage', 60),
            'date' => $expense->date->toDateString(),
            'is_credit_note' => false,
            'is_reversal' => false,
        ];
    }

    /**
     * Preflight: prüft Stammdaten und Konsistenz vor der Finalisierung.
     * Liefert eine Liste von Fehlern (blockierend) und Warnungen (informativ).
     *
     * @param  Collection<int, covariant Invoice|Expense|PaymentAllocation>  $sources
     * @return array{errors: list<string>, warnings: list<string>, total: float, count: int}
     */
    public function preflight(Organization $organization, Collection $sources, DatevBookingConfig $config): array {
        $errors = [];
        $warnings = [];

        if (! $config->hasClientNumbers()) {
            $errors[] = (string) __('finance.datev.preflight.missing_client_numbers');
        }

        if ($sources->isEmpty()) {
            $errors[] = (string) __('finance.datev.preflight.no_sources');
        }

        $rows = $this->buildBookingRows($sources, $config);
        $total = 0.0;

        foreach ($rows as $row) {
            $total += $this->signedRowAmount($row);

            if ($this->lacksExchangeRate($row)) {
                $errors[] = $this->missingRateMessage($row);
            }

            // Auf einem Automatikkonto rechnet DATEV selbst; dort fehlt der Schlüssel mit Absicht.
            if ($row['tax_key'] === null && ! $row['automatic']) {
                $warnings[] = (string) __('finance.datev.preflight.unknown_tax_key', [
                    'ref' => $row['document_ref'],
                    'rate' => NumberHelper::toGermanFormat($row['tax_rate'], 2, withThousandsSeparator: true),
                ]);
            }

            if ($this->lacksExpenseAccount($row)) {
                $errors[] = (string) __('finance.datev.error.expense_account_missing', ['ref' => $row['document_ref']]);

                continue;
            }

            if (trim($row['debtor_account']) === '' || $row['debtor_account'] === '0') {
                $errors[] = (string) __('finance.datev.preflight.missing_debtor', ['ref' => $row['document_ref']]);
            }

            if (trim($row['revenue_account']) === '') {
                $errors[] = (string) __('finance.datev.preflight.missing_revenue', ['ref' => $row['document_ref']]);
            }
        }

        if ($rows !== []) {
            try {
                $this->settlePeriod($organization, [], $rows);
            } catch (DatevBookingException $e) {
                $errors[] = $e->getMessage();
            }
        }

        // Hoheits-Hinweis: extern geführte Kunden tauchen gar nicht erst auf —
        // wir warnen, falls solche Rechnungen im Zeitraum existieren.
        $externalCount = $this->countExternallyLedInvoices($organization, $sources);
        if ($externalCount > 0) {
            $warnings[] = (string) __('finance.datev.preflight.external_excluded', ['count' => $externalCount]);
        }

        return [
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'total' => round($total, 2),
            'count' => count($rows),
        ];
    }

    /**
     * Erzeugt einen Draft-Stapel und persistiert die Quellnachweise (Snapshots).
     * Verbraucht die Quellen NICHT — das geschieht erst bei finalize().
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @param  Collection<int, covariant Invoice|Expense|PaymentAllocation>  $sources
     *
     * @throws DatevBookingException
     */
    public function createDraft(
        Organization $organization,
        array $period,
        Collection $sources,
        DatevBookingConfig $config,
        ?User $actor = null,
    ): DatevBookingBatch {
        if ($sources->isEmpty()) {
            throw new DatevBookingException(
                'noSources',
                (string) __('finance.datev.error.no_sources'),
                ['organization_id' => $organization->id],
            );
        }

        $rows = $this->buildBookingRows($sources, $config);
        $total = 0.0;
        foreach ($rows as $row) {
            if ($this->lacksExchangeRate($row)) {
                throw new DatevBookingException('exchangeRateMissing', $this->missingRateMessage($row), ['source_type' => $row['source_type'], 'source_id' => $row['source_id']]);
            }
            if ($this->lacksExpenseAccount($row)) {
                throw new DatevBookingException('expenseAccountMissing', (string) __('finance.datev.error.expense_account_missing', ['ref' => $row['document_ref']]), ['source_id' => $row['source_id']]);
            }
            $total += $this->signedRowAmount($row);
        }
        if ($rows === []) {
            throw new DatevBookingException('noSources', (string) __('finance.datev.error.no_sources'), ['organization_id' => $organization->id]);
        }
        ['from' => $periodFrom, 'to' => $periodTo, 'rows' => $rows] = $this->settlePeriod($organization, $period, $rows);

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($organization, $periodFrom, $periodTo, $rows, $config, $total, $actorId): DatevBookingBatch {
            /** @var DatevBookingBatch $batch */
            $batch = DatevBookingBatch::query()->create([
                'organization_id' => $organization->id,
                'batch_no' => $this->nextBatchNo($organization),
                'period_from' => $periodFrom,
                'period_to' => $periodTo,
                'status' => DatevBatchStatus::Draft,
                'skr' => $config->skr->value,
                'advisor_number' => $config->advisorNumber,
                'client_number' => $config->clientNumber,
                'booking_count' => count($rows),
                'total_amount' => (string) round($total, 2),
                'finalized_locked' => $config->finalize,
                'selection_mode' => 'all',
                'created_by_user_id' => $actorId,
            ]);

            foreach ($rows as $row) {
                $batch->sources()->create([
                    'source_type' => $row['source_type'],
                    'source_id' => $row['source_id'],
                    'debtor_account' => $row['debtor_account'],
                    'revenue_account' => $row['revenue_account'],
                    'soll_haben' => $row['soll_haben'],
                    'amount' => (string) $row['amount'],
                    'document_amount' => $row['document_amount'] !== null ? (string) $row['document_amount'] : null,
                    'document_currency' => $row['document_currency'],
                    'exchange_rate' => $row['exchange_rate'],
                    'tax_key' => $row['tax_key'],
                    'document_ref' => $this->clip($row['document_ref'], 36),
                    'document_on' => $row['date'],
                    'is_reversal' => $row['is_reversal'],
                ]);
            }

            $this->recordEvent($batch, 'created', $actorId, [
                'status' => DatevBatchStatus::Draft->value,
                'booking_count' => count($rows),
                'total_amount' => (string) round($total, 2),
            ]);

            return $batch->refresh()->load('sources');
        });
    }

    /**
     * Teilauswahl (MVP-334): entfernt Quellsätze aus einem DRAFT-Stapel,
     * rechnet Kennzahlen neu und persistiert den Zuschnitt am Exportnachweis
     * (selection_mode = manual + Hash-Ketten-Event mit den entfernten Belegen).
     * Entfernte Quellen sind sofort wieder buchungsreif (Draft-Reservierung
     * entfällt mit der Quellzeile).
     *
     * @param  list<int>  $sourceIds  IDs der datev_booking_sources-Zeilen
     *
     * @throws DatevBookingException
     */
    public function removeSources(DatevBookingBatch $batch, array $sourceIds, ?User $actor = null): DatevBookingBatch {
        if ($batch->isFinal()) {
            throw new DatevBookingException(
                'alreadyFinalized',
                (string) __('finance.datev.error.already_finalized'),
                ['batch_id' => $batch->id],
            );
        }

        $batch->loadMissing('sources');
        $remove = $batch->sources->whereIn('id', array_map(intval(...), $sourceIds));

        if ($remove->isEmpty()) {
            throw new DatevBookingException(
                'noSelection',
                (string) __('finance.datev.error.no_selection'),
                ['batch_id' => $batch->id],
            );
        }

        if ($remove->count() >= $batch->sources->count()) {
            throw new DatevBookingException(
                'noSources',
                (string) __('finance.datev.error.selection_empty_batch'),
                ['batch_id' => $batch->id],
            );
        }

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($batch, $remove, $actorId): DatevBookingBatch {
            $removedRefs = [];
            foreach ($remove as $source) {
                $removedRefs[] = (string) $source->document_ref;
                $source->delete();
            }

            $remaining = $batch->sources()->get();
            $total = 0.0;
            foreach ($remaining as $source) {
                $sign = $source->soll_haben === 'H' ? -1 : 1;
                $sign *= $source->is_reversal ? -1 : 1;
                $total += $sign * (float) $source->amount;
            }

            $batch->fill([
                'booking_count' => $remaining->count(),
                'total_amount' => (string) round($total, 2),
                'selection_mode' => 'manual',
            ])->save();

            $this->recordEvent($batch, 'sources_removed', $actorId, [
                'removed_refs' => $removedRefs,
                'booking_count' => $remaining->count(),
                'total_amount' => (string) round($total, 2),
            ]);

            return $batch->refresh()->load('sources');
        });
    }

    /**
     * Verwirft einen DRAFT-Stapel (SoftDelete) und gibt damit dessen Quellen
     * für den nächsten Lauf frei (MVP-334 — mehrere Stapel je Zeitraum).
     * Exportierte Stapel sind unlöschbar (Model-Guard greift zusätzlich).
     *
     * @throws DatevBookingException
     */
    public function discardDraft(DatevBookingBatch $batch, ?User $actor = null): void {
        if ($batch->isFinal()) {
            throw new DatevBookingException(
                'alreadyFinalized',
                (string) __('finance.datev.error.already_finalized'),
                ['batch_id' => $batch->id],
            );
        }

        $actorId = $this->resolveActorId($actor);

        DB::transaction(function () use ($batch, $actorId): void {
            $this->recordEvent($batch, 'discarded', $actorId, [
                'booking_count' => (int) $batch->booking_count,
            ]);
            $batch->delete();
        });
    }

    /**
     * Finalisiert einen Draft: erzeugt die DATEV-CSV, bildet SHA-256, legt die
     * Datei ab, markiert den Stapel als exported (unveränderlich) und schreibt
     * ein Hash-Event. Die Quellen sind über datev_booking_sources bereits
     * gegen erneute Übergabe geschützt.
     *
     * @throws DatevBookingException
     */
    public function finalize(DatevBookingBatch $batch, DatevBookingConfig $config, ?User $actor = null): DatevBookingBatch {
        if ($batch->isFinal()) {
            throw new DatevBookingException(
                'alreadyFinalized',
                (string) __('finance.datev.error.already_finalized'),
                ['batch_id' => $batch->id],
            );
        }

        FinancialFormatsSupport::ensureAvailable();

        $batch->loadMissing('sources');

        // Harter Doppel-Übergabe-Guard (MVP-334): keine Quelle dieses Stapels
        // darf bereits in einem ANDEREN exportierten Stapel hängen (Race bei
        // parallel angelegten Drafts vor der Draft-Reservierung).
        $this->assertSourcesNotExportedElsewhere($batch);

        // Quellbelege einmal laden: Buchungstext und Kanzlei-Felder
        // (Feature 135: Fälligkeit, Skonto, KOST1) kommen aus dem Beleg.
        $models = $this->sourceModels($batch);
        $this->assertNoDoubleReversal($batch, $models);
        $fields = new DatevBookingFieldResolver((int) $batch->organization_id);

        // array_map statt Collection::map: der Adapter braucht den Skontobetrag als numeric-string.
        $rows = array_map(function (DatevBookingSource $s) use ($batch, $models, $fields): array {
            $model = $models[$s->source_type . ':' . $s->source_id] ?? null;
            $extra = $fields->forSource($model, $s->exchange_rate !== null ? (string) $s->exchange_rate : null);

            return [
                'amount' => (float) $s->amount,
                'soll_haben' => (string) $s->soll_haben,
                'account' => (string) $s->debtor_account,
                'contra_account' => (string) $s->revenue_account,
                'tax_key' => $s->tax_key,
                'date' => new DateTimeImmutable($this->sourceDate($batch, $s, $model)),
                'document_ref' => (string) $s->document_ref,
                'text' => $this->sourceText($s, $model),
                'is_reversal' => (bool) $s->is_reversal,
                'cost_center1' => $extra['cost_center1'],
                'due_on' => $extra['due_on'],
                'discount_amount' => $extra['discount_amount'],
                'discount_type' => $extra['discount_type'],
            ];
        }, $batch->sources->all());

        $csv = $this->adapter->generate($batch, $config, array_values($rows));

        // Write→Read-Validierung (Kriterium 045): erzeugte Datei mit demselben
        // Toolkit wieder einlesen; bei Abweichung NICHT ablegen, sondern abbrechen.
        $roundtrip = $this->adapter->validateRoundtrip($csv, $config, (int) $batch->booking_count);
        if (! $roundtrip['ok']) {
            throw new DatevBookingException(
                'roundtripFailed',
                (string) __('finance.datev.error.roundtrip_failed', ['errors' => implode('; ', $roundtrip['errors'])]),
                ['batch_id' => $batch->id, 'roundtrip' => $roundtrip],
            );
        }

        $hash = CryptoHelper::hash($csv);

        $relativePath = sprintf(
            '%s/%d/%s/datev-buchungsstapel-%d-%s.csv',
            self::BASE_PATH,
            (int) $batch->organization_id,
            CarbonImmutable::now()->format('Y-m'),
            (int) $batch->batch_no,
            Tz::now()->format('Ymd_His'),
        );

        $disk = Storage::disk(self::DISK);
        if (! $disk->put($relativePath, $csv)) {
            throw new DatevBookingException(
                'storageFailed',
                (string) __('finance.datev.error.storage_failed'),
                ['batch_id' => $batch->id, 'path' => $relativePath],
            );
        }

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($batch, $relativePath, $hash, $actorId, $roundtrip): DatevBookingBatch {
            $batch->fill([
                'status' => DatevBatchStatus::Exported,
                'file_path' => $relativePath,
                'file_hash' => $hash,
                'finalized_at' => now(),
            ])->save();

            $this->recordEvent($batch, 'finalized', $actorId, [
                'status' => DatevBatchStatus::Exported->value,
                'file_hash' => $hash,
                'booking_count' => (int) $batch->booking_count,
                // Formatversion + Roundtrip-Beleg im revisionssicheren Nachweis.
                'format_type' => $roundtrip['format_type'],
                'format_version' => $roundtrip['version'],
                'roundtrip_ok' => $roundtrip['ok'],
            ]);

            // Feature-Nutzungszähler (036; Vollaudit 2026-07, N14).
            app(\App\Services\Metrics\OperationsMetricsService::class)->increment('finance.datev_export', (int) $batch->organization_id);

            return $batch->refresh();
        });
    }

    // ── intern ─────────────────────────────────────────────────────────

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<Invoice>|\Illuminate\Database\Eloquent\Builder<Expense>  $query
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     */
    private function applyPeriod($query, string $column, array $period): void {
        if (! empty($period['from'])) {
            $query->where($column, '>=', Carbon::parse($period['from'])->toDateString());
        }
        if (! empty($period['to'])) {
            $query->where($column, '<', DateRange::dayAfter(Carbon::parse($period['to'])));
        }
    }

    /**
     * Schließt Quellen aus, die bereits in einem AKTIVEN Stapel hängen —
     * Schutz gegen Doppel-Übergabe. Seit MVP-334 reservieren auch Drafts ihre
     * Quellen (mehrere Stapel je Zeitraum/Teilauswahl); ein verworfener Draft
     * (SoftDelete) bzw. entfernte Quellzeilen geben sie wieder frei.
     * Generalumkehr-Sätze (is_reversal) blockieren die Normal-Sammlung nicht.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Invoice>|\Illuminate\Database\Eloquent\Builder<Expense>  $query
     * @param  class-string  $sourceType
     */
    private function excludeAlreadyBooked($query, string $sourceType): void {
        $table = $query->getModel()->getTable();

        $query->whereNotExists(function ($sub) use ($sourceType, $table): void {
            $sub->from('datev_booking_sources')
                ->join('datev_booking_batches', 'datev_booking_batches.id', '=', 'datev_booking_sources.datev_booking_batch_id')
                ->whereColumn('datev_booking_sources.source_id', $table . '.id')
                ->where('datev_booking_sources.source_type', MorphMap::alias($sourceType))
                ->where('datev_booking_sources.is_reversal', false)
                ->whereIn('datev_booking_batches.status', [DatevBatchStatus::Draft->value, DatevBatchStatus::Exported->value])
                ->whereNull('datev_booking_batches.deleted_at');
        });
    }

    /**
     * Wirft, wenn eine Quelle des Stapels (gleiche Rolle: Original bzw.
     * Generalumkehr) bereits in einem ANDEREN exportierten Stapel hängt.
     *
     * @throws DatevBookingException
     */
    private function assertSourcesNotExportedElsewhere(DatevBookingBatch $batch): void {
        foreach ($batch->sources as $source) {
            $exists = DatevBookingSource::query()
                ->where('source_type', $source->source_type)
                ->where('source_id', $source->source_id)
                ->where('is_reversal', (bool) $source->is_reversal)
                ->where('datev_booking_batch_id', '!=', $batch->id)
                ->whereHas('batch', fn($q) => $q
                    ->where('organization_id', $batch->organization_id)
                    ->where('status', DatevBatchStatus::Exported->value))
                ->exists();

            if ($exists) {
                throw new DatevBookingException(
                    'sourceAlreadyExported',
                    (string) __('finance.datev.error.source_already_exported', ['ref' => (string) $source->document_ref]),
                    ['batch_id' => $batch->id, 'source_id' => $source->source_id],
                );
            }
        }
    }

    /**
     * Eine stornierte Rechnung geht genau einmal zurück: über ihren Stornobeleg
     * oder, ohne Stornobeleg, über die Generalumkehr. Beides zusammen stornierte
     * sie doppelt (Entwürfe aus der Zeit vor dieser Regel, parallele Läufe).
     *
     * @param  array<string, \Illuminate\Database\Eloquent\Model>  $models
     *
     * @throws DatevBookingException
     */
    private function assertNoDoubleReversal(DatevBookingBatch $batch, array $models): void {
        $alias = MorphMap::alias(Invoice::class);

        foreach ($batch->sources as $source) {
            $invoice = $models[$source->source_type . ':' . $source->source_id] ?? null;
            if (! $invoice instanceof Invoice) {
                continue;
            }

            // Gegenstück der Umkehr sind die Sätze der Stornobelege, Gegenstück des Stornobelegs die Umkehr seiner Ursprungsrechnung.
            $counterparts = match (true) {
                (bool) $source->is_reversal => $invoice->cancellations()->pluck('id')->all(),
                $invoice->type === Invoice::TYPE_CANCELLATION && $invoice->parent_invoice_id !== null => [(int) $invoice->parent_invoice_id],
                default => [],
            };
            if ($counterparts === []) {
                continue;
            }

            $exists = DatevBookingSource::query()
                ->where('source_type', $alias)
                ->whereIn('source_id', $counterparts)
                ->where('is_reversal', ! $source->is_reversal)
                ->whereHas('batch', fn ($q) => $q->where('organization_id', $batch->organization_id))
                ->exists();

            if ($exists) {
                throw new DatevBookingException(
                    'doubleReversal',
                    (string) __('finance.datev.error.double_reversal', ['ref' => (string) $source->document_ref]),
                    ['batch_id' => $batch->id, 'source_id' => $source->source_id],
                );
            }
        }
    }

    /** Generalumkehr-Sätze der Organisation in aktiven Stapeln (Entwurf oder exportiert). */
    private function reversalRows(Organization $organization): \Illuminate\Database\Query\Builder {
        return DB::table('datev_booking_sources')
            ->join('datev_booking_batches', 'datev_booking_batches.id', '=', 'datev_booking_sources.datev_booking_batch_id')
            ->where('datev_booking_sources.source_type', MorphMap::alias(Invoice::class))
            ->where('datev_booking_sources.is_reversal', true)
            ->where('datev_booking_batches.organization_id', $organization->id)
            ->whereNull('datev_booking_batches.deleted_at');
    }

    /** @param  BookingRow  $row */
    private function lacksExchangeRate(array $row): bool {
        return $row['document_currency'] !== null && $row['exchange_rate'] === null && ! MorphMap::is($row['source_type'], PaymentAllocation::class);
    }

    /** @param  BookingRow  $row */
    private function missingRateMessage(array $row): string {
        return (string) __('finance.datev.error.exchange_rate_missing', [
            'ref' => $row['document_ref'],
            'currency' => (string) $row['document_currency'],
            'month' => CarbonImmutable::parse($row['date'])->format('m/Y'),
        ]);
    }

    /**
     * Zeitraum des Stapels und Belegdatum der Umkehrzeilen. Eine Umkehr trägt
     * das Datum der ursprünglichen Buchung; liegt die in einem anderen
     * Wirtschaftsjahr als der Stapel, den Tag der Rücknahme. Zeitraum und
     * Belegdaten bleiben in einem Wirtschaftsjahr.
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @param  non-empty-list<BookingRow>  $rows
     * @return array{from: string, to: string, rows: list<BookingRow>}
     *
     * @throws DatevBookingException
     */
    private function settlePeriod(Organization $organization, array $period, array $rows): array {
        $from = ! empty($period['from']) ? Carbon::parse($period['from'])->toDateString() : null;
        $to = ! empty($period['to']) ? Carbon::parse($period['to'])->toDateString() : null;

        $regular = array_column(array_filter($rows, static fn (array $row): bool => ! isset($row['reversed_on'])), 'date');
        $anchor = $from ?? ($regular !== [] ? min($regular) : min(array_map(static fn (array $row): string => $row['reversed_on'] ?? $row['date'], $rows)));
        $fiscalYear = DatevFiscalYear::covering($organization, new DateTimeImmutable($anchor));

        $rows = array_map(static fn (array $row): array => isset($row['reversed_on']) && ! $fiscalYear->contains(new DateTimeImmutable($row['date']))
            ? [...$row, 'date' => $row['reversed_on']]
            : $row, $rows);

        $dates = array_column($rows, 'date');
        $earliest = min([...$dates, $from ?? $dates[0]]);
        $latest = max([...$dates, $to ?? $dates[0]]);
        $fiscalYear->assertCovers(new DateTimeImmutable($earliest), new DateTimeImmutable($latest));

        return ['from' => $from ?? min($earliest, $to ?? $earliest), 'to' => $to ?? max($latest, $from ?? $latest), 'rows' => $rows];
    }

    /** @param  BookingRow  $row */
    private function lacksExpenseAccount(array $row): bool {
        return MorphMap::is($row['source_type'], Expense::class) && (trim($row['debtor_account']) === '' || trim($row['revenue_account']) === '');
    }

    /**
     * Signierter Zeilenbetrag für Kennzahlen, dieselbe Regel wie beim Zuschnitt
     * ({@see removeSources()}): Haben mindert, die Generalumkehr dreht erneut.
     *
     * @param  array{amount: float, soll_haben: string, is_reversal: bool}  $row
     */
    private function signedRowAmount(array $row): float {
        $sign = $row['soll_haben'] === 'H' ? -1 : 1;
        $sign *= $row['is_reversal'] ? -1 : 1;

        return $sign * $row['amount'];
    }

    private function isExternallyLed(Invoice $invoice): bool {
        $customer = $invoice->customer;

        return $this->billingModeResolver->effectiveFor($customer)->isExternal();
    }

    /**
     * @param  Collection<int, covariant Invoice|Expense|PaymentAllocation>  $sources
     */
    private function countExternallyLedInvoices(Organization $organization, Collection $sources): int {
        // $sources ist bereits gefiltert; für den Preflight-Hinweis genügt ein
        // konservativer Zähler extern geführter Rechnungen der Org.
        unset($sources);

        return Invoice::query()
            ->where('organization_id', $organization->id)
            ->whereIn('status', Invoice::ISSUED_STATUSES)
            ->whereHas('customer', fn($q) => $q->where('billing_mode', '!=', 'workdiary')->whereNotNull('billing_mode'))
            ->count();
    }

    /**
     * Übermittlungsstand eines exportierten Stapels (MVP-1277) — aus dem
     * Journal gelesen, denn der Stapel selbst ist festgeschrieben.
     */
    public function transmissionStatus(DatevBookingBatch $batch): DatevTransmissionStatus {
        $events = $batch->relationLoaded('journal') ? $batch->journal : $batch->journal()->get();
        $last = $events->whereIn('event', self::TRANSMISSION_EVENTS)->sortBy('id')->last();

        return $last !== null ? DatevTransmissionStatus::from((string) $last->getAttribute('event')) : DatevTransmissionStatus::Open;
    }

    /**
     * Hält einen Übermittlungsschritt im Journal fest (MVP-1277). Die Sperre
     * auf den Stapel ordnet parallele Meldungen, bevor der Übergang geprüft wird.
     *
     * @throws ValidationException
     */
    public function recordTransmission(DatevBookingBatch $batch, DatevTransmissionStatus $to, ?string $note, ?User $actor = null): DatevBookingBatch {
        if (! $batch->isFinal()) {
            throw ValidationException::withMessages(['status' => (string) __('finance.datev.error.not_finalized')]);
        }
        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($batch, $to, $note, $actorId): DatevBookingBatch {
            $locked = DatevBookingBatch::query()->lockForUpdate()->findOrFail($batch->id);
            $from = $this->transmissionStatus($locked);
            $this->assertValidatedTransition($from, $to, 'finance.datev.error.transmission_transition');

            $note = trim((string) $note);
            $this->recordEvent($locked, (string) $to->event(), $actorId, array_filter([
                'from' => $from->value,
                'note' => $note !== '' ? $note : null,
            ], static fn (?string $value): bool => $value !== null));

            return $locked->load('journal');
        });
    }

    private function nextBatchNo(Organization $organization): int {
        // lockForUpdate über den Trait (Vollscan 2026-08-23, B18): ohne Sperre
        // vergaben zwei parallele Läufe dieselbe batch_no → 1062 (org+batch_no).
        return $this->nextNo(DatevBookingBatch::class, 'batch_no', 'organization_id', $organization->id);
    }

    private function sourceDate(DatevBookingBatch $batch, DatevBookingSource $source, ?\Illuminate\Database\Eloquent\Model $model): string {
        if ($source->document_on !== null) {
            return $source->document_on->toDateString();
        }

        // Entwürfe aus der Zeit vor der Spalte document_on: Datum aus dem Beleg.
        return match (true) {
            (bool) $source->is_reversal => $batch->period_from->toDateString(),
            $model instanceof PaymentAllocation && $model->transaction !== null => $model->transaction->booking_date->toDateString(),
            $model instanceof Invoice && $model->issued_on !== null => $model->issued_on->toDateString(),
            $model instanceof Expense => $model->date->toDateString(),
            default => $batch->period_from->toDateString(),
        };
    }

    /**
     * Quellbelege des Stapels, je Typ in einer Abfrage.
     *
     * @return array<string, \Illuminate\Database\Eloquent\Model>
     */
    private function sourceModels(DatevBookingBatch $batch): array {
        $models = [];
        foreach ([Invoice::class => ['customer'], Expense::class => []] as $class => $with) {
            $alias = MorphMap::alias($class);
            $ids = $batch->sources->where('source_type', $alias)->pluck('source_id')->map(intval(...))->all();
            if ($ids === []) {
                continue;
            }
            foreach ($class::query()->with($with)->whereIn('id', $ids)->get() as $model) {
                $models[$alias . ':' . $model->getKey()] = $model;
            }
        }
        $alias = MorphMap::alias(PaymentAllocation::class);
        $ids = $batch->sources->where('source_type', $alias)->pluck('source_id')->map(intval(...))->all();
        if ($ids !== []) {
            foreach (PaymentAllocation::withTrashed()->with('transaction')->whereIn('id', $ids)->get() as $payment) {
                $models[$alias . ':' . $payment->getKey()] = $payment;
            }
        }

        return $models;
    }

    private function sourceText(DatevBookingSource $source, ?\Illuminate\Database\Eloquent\Model $model): string {
        if ($model instanceof Invoice) {
            return $this->invoiceText($model);
        }
        if ($model instanceof PaymentAllocation) {
            return $source->is_reversal ? $this->clip('Storno ' . $this->differenceText($model), 60) : $this->differenceText($model);
        }

        return (string) ($source->document_ref ?: 'Buchung');
    }

    private function invoiceText(Invoice $invoice): string {
        // Name wie auf dem Beleg, damit ein späterer Export denselben Buchungstext trägt (MVP-1624).
        $customer = $invoice->recipient()['name'];
        $label = match ($invoice->type) {
            Invoice::TYPE_CREDIT_NOTE => 'Gutschrift',
            Invoice::TYPE_CANCELLATION => 'Stornobeleg',
            default => 'Rechnung',
        };

        return $this->clip(trim($label . ' ' . $customer), 60);
    }

    private function clip(string $value, int $max): string {
        $value = trim($value);

        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }

    /** @param  array<string, mixed>  $payload */
    private function recordEvent(DatevBookingBatch $batch, string $event, ?int $actorId, array $payload): DatevBookingEvent {
        /** @var DatevBookingEvent $entry */
        $entry = $batch->record($event, $payload, $actorId);

        return $entry;
    }
}
