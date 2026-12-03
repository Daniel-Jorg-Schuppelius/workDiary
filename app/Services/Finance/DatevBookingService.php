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
use App\Models\Finance\{DatevBookingBatch, DatevBookingEvent, DatevBookingSource};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Models\Travel\Expense;
use App\Services\Accounting\Posting\Adapters\SalesInvoiceAdapter;
use App\Services\Billing\{BillingModeResolver, FinancialFormatsSupport};
use App\Services\Concerns\{AssertsValidatedTransition, ResolvesActorId};
use App\Services\Export\ExportRunner;
use App\Services\Finance\Datev\{DatevBookingAdapter, DatevBookingConfig, DatevBookingFieldResolver};
use App\Support\{MorphMap, Tz};
use App\Support\Query\DateRange;
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Helper\Data\{CryptoHelper, NumberHelper};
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
 * external) gehören NICHT in den Stapel (Preflight-Warnung). Storno (MVP-334):
 * bereits übergebene stornierte Rechnungen werden als Generalumkehr nachgereicht.
 * Jeder Statuswechsel schreibt ein {@see DatevBookingEvent} (Hash-Kette, audit:verify).
 *
 * @phpstan-type BookingRow array{
 *   source_type: string,
 *   source_id: int,
 *   debtor_account: string,
 *   revenue_account: string,
 *   soll_haben: string,
 *   amount: float,
 *   tax_rate: float,
 *   tax_key: ?string,
 *   automatic: bool,
 *   document_ref: string,
 *   text: string,
 *   date: string,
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

    public function __construct(
        private readonly BillingModeResolver $billingModeResolver = new BillingModeResolver(),
        private readonly DatevBookingAdapter $adapter = new DatevBookingAdapter(),
    ) {}

    /**
     * Sammelt buchungsreife Rechnungen (Pflicht), optional freigegebene Spesen
     * des Zeitraums sowie optional Storno-Nachreichungen (Generalumkehr) —
     * jeweils nur Quellen, die noch in keinem aktiven Stapel hängen und nicht
     * extern geführt werden.
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @return Collection<int, Invoice|Expense>
     */
    public function collectBookingReady(Organization $organization, array $period, bool $includeExpenses = false, bool $includeReversals = false): Collection {
        /** @var Collection<int, Invoice|Expense> $result */
        $result = $this->collectInvoices($organization, $period);

        if ($includeExpenses) {
            $result = $result->concat($this->collectExpenses($organization, $period));
        }

        if ($includeReversals) {
            $result = $result->concat($this->collectReversals($organization, $period));
        }

        return $result->values();
    }

    /**
     * Buchungsreife Rechnungen: Status gestellt (issued) oder bezahlt (paid),
     * Belegdatum (issued_on) im Zeitraum, nicht storniert, NICHT bereits in
     * einem aktiven Stapel und NICHT extern geführt.
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @return Collection<int, Invoice>
     */
    private function collectInvoices(Organization $organization, array $period): Collection {
        $query = Invoice::query()
            ->where('organization_id', $organization->id)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Paid])
            // MVP-707: Altrechnungen wurden im Vorsystem gebucht — nie erneut übergeben.
            ->where('number_source', '!=', \App\Services\Invoicing\Import\InvoiceSpec::NUMBER_SOURCE)
            ->whereNotNull('issued_on')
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
     * Storno-Nachreichungen (MVP-334): stornierte Rechnungen, die bereits in
     * einem EXPORTIERTEN Stapel übergeben wurden (Original-Satz vorhanden) und
     * deren Generalumkehr-Satz noch in keinem aktiven Stapel hängt. Zeitraum-
     * Anker ist das Stornodatum (cancelled_at).
     *
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @return Collection<int, Invoice>
     */
    private function collectReversals(Organization $organization, array $period): Collection {
        $query = Invoice::query()
            ->where('organization_id', $organization->id)
            ->where('status', InvoiceStatus::Cancelled)
            ->whereNotNull('cancelled_at')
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
     * BU-Schlüssel (Bruttobetrag). Gutschrift umgekehrt (Soll/Haben getauscht).
     * Stornierte Rechnungen (MVP-334) werden als Generalumkehr-Satz gebildet:
     * identische Konten/S-H wie das Original, das GU-Kennzeichen kehrt die
     * Buchung DATEV-seitig um.
     *
     * @param  Collection<int, Invoice|Expense>  $sources
     * @return list<BookingRow>
     */
    public function buildBookingRows(Collection $sources, DatevBookingConfig $config): array {
        $rows = [];

        foreach ($sources as $source) {
            if ($source instanceof Invoice) {
                // Phase 23 (MVP-243): Mischsatz-Belege werden nach dem
                // eingefrorenen tax_breakdown gesplittet — je Satz eine
                // Buchungszeile (statt nur Kopfsatz, Folge-Lücke 2).
                foreach ($this->invoiceRows($source, $config) as $row) {
                    $rows[] = $row;
                }

                continue;
            }
            $rows[] = $this->expenseRow($source, $config);
        }

        return $rows;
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
        $isReversal = $invoice->isCancelled();

        // Standardrechnung: Soll Debitor an Haben Erlös (S).
        // Gutschrift: Umkehrung ⇒ Haben Debitor an Soll Erlös (H).
        $sollHaben = $isCredit ? 'H' : 'S';
        // Ohne ausgewiesene Steuer entscheidet der Steuerfall über Konto und Schlüssel (MVP-1623).
        $zeroRated = ($invoice->tax_amount?->isZero() ?? true) ? $this->zeroRatedRevenue($invoice, $config) : null;

        return [
            'source_type' => MorphMap::alias(Invoice::class),
            'source_id' => (int) $invoice->id,
            'debtor_account' => $config->debtorAccountFor($invoice->customer),
            'revenue_account' => $zeroRated['account'] ?? $config->revenueAccountFor($taxRate),
            'soll_haben' => $sollHaben,
            'amount' => round(abs($gross), 2),
            'tax_rate' => $taxRate,
            'tax_key' => $zeroRated !== null ? $zeroRated['tax_key'] : $config->taxKeyFor($taxRate),
            'automatic' => $zeroRated['automatic'] ?? false,
            'document_ref' => (string) $invoice->number,
            'text' => $isReversal
                ? $this->clip(trim('Storno ' . $this->invoiceText($invoice)), 60)
                : $this->invoiceText($invoice),
            'date' => ($invoice->issued_on ?? Tz::day($invoice->created_at ?? now(), $invoice->organization))->toDateString(),
            'is_credit_note' => $isCredit,
            'is_reversal' => $isReversal,
        ];
    }

    /**
     * Spese als Aufwandsbuchung: Soll Aufwandskonto an Haben Debitorenkonto.
     * MVP-334: Aufwandskonto + Vorsteuer-BU kommen aus dem Kategorie-Mapping
     * ({@see DatevBookingConfig::expenseAccountFor()}); ohne Mapping greift die
     * bisherige Vereinfachung (Erlöskonto-Slot, Steuersatz-BU).
     *
     * @return BookingRow
     */
    private function expenseRow(Expense $expense, DatevBookingConfig $config): array {
        $taxRate = ($expense->tax_rate !== null ? (float) $expense->tax_rate->getNumericValue() : 0.0);
        $gross = ($expense->amount_gross?->toFloat() ?? 0.0);

        return [
            'source_type' => MorphMap::alias(Expense::class),
            'source_id' => (int) $expense->id,
            'debtor_account' => (string) ($config->debtorBase),
            'revenue_account' => $config->expenseAccountFor($expense),
            'soll_haben' => 'S',
            'amount' => round(abs($gross), 2),
            'tax_rate' => $taxRate,
            'tax_key' => $config->expenseTaxKeyFor($expense),
            'automatic' => false,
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
     * @param  Collection<int, Invoice|Expense>  $sources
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

            // Auf einem Automatikkonto rechnet DATEV selbst; dort fehlt der Schlüssel mit Absicht.
            if ($row['tax_key'] === null && ! $row['automatic']) {
                $warnings[] = (string) __('finance.datev.preflight.unknown_tax_key', [
                    'ref' => $row['document_ref'],
                    'rate' => NumberHelper::toGermanFormat($row['tax_rate'], 2, withThousandsSeparator: true),
                ]);
            }

            if (trim($row['debtor_account']) === '' || $row['debtor_account'] === '0') {
                $errors[] = (string) __('finance.datev.preflight.missing_debtor', ['ref' => $row['document_ref']]);
            }

            if (trim($row['revenue_account']) === '') {
                $errors[] = (string) __('finance.datev.preflight.missing_revenue', ['ref' => $row['document_ref']]);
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
     * @param  Collection<int, Invoice|Expense>  $sources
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
            $total += $this->signedRowAmount($row);
        }

        $actorId = $this->resolveActorId($actor);

        return DB::transaction(function () use ($organization, $period, $rows, $config, $total, $actorId): DatevBookingBatch {
            /** @var DatevBookingBatch $batch */
            $batch = DatevBookingBatch::query()->create([
                'organization_id' => $organization->id,
                'batch_no' => $this->nextBatchNo($organization),
                'period_from' => ! empty($period['from']) ? Carbon::parse($period['from'])->toDateString() : Tz::today($organization)->startOfMonth()->toDateString(),
                'period_to' => ! empty($period['to']) ? Carbon::parse($period['to'])->toDateString() : Tz::today($organization)->endOfMonth()->toDateString(),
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
                    'tax_key' => $row['tax_key'],
                    'document_ref' => $this->clip($row['document_ref'], 36),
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
        $fields = new DatevBookingFieldResolver((int) $batch->organization_id);

        // array_map statt Collection::map: der Adapter braucht den Skontobetrag als numeric-string.
        $rows = array_map(function (DatevBookingSource $s) use ($batch, $models, $fields): array {
            $model = $models[$s->source_type . ':' . $s->source_id] ?? null;
            $extra = $fields->forSource($model);

            return [
                'amount' => (float) $s->amount,
                'soll_haben' => (string) $s->soll_haben,
                'account' => (string) $s->debtor_account,
                'contra_account' => (string) $s->revenue_account,
                'tax_key' => $s->tax_key,
                'date' => new DateTimeImmutable($this->sourceDate($s, $batch)),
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
     * Signierter Zeilenbetrag für Kennzahlen: Gutschrift dreht das Vorzeichen,
     * Generalumkehr dreht es erneut (Storno einer Gutschrift ⇒ positiv).
     *
     * @param  array{amount: float, is_credit_note: bool, is_reversal: bool}  $row
     */
    private function signedRowAmount(array $row): float {
        $sign = $row['is_credit_note'] ? -1 : 1;
        $sign *= $row['is_reversal'] ? -1 : 1;

        return $sign * $row['amount'];
    }

    private function isExternallyLed(Invoice $invoice): bool {
        $customer = $invoice->customer;

        return $this->billingModeResolver->effectiveFor($customer)->isExternal();
    }

    /**
     * @param  Collection<int, Invoice|Expense>  $sources
     */
    private function countExternallyLedInvoices(Organization $organization, Collection $sources): int {
        // $sources ist bereits gefiltert; für den Preflight-Hinweis genügt ein
        // konservativer Zähler extern geführter Rechnungen der Org.
        unset($sources);

        return Invoice::query()
            ->where('organization_id', $organization->id)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Paid])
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

    private function sourceDate(DatevBookingSource $source, DatevBookingBatch $batch): string {
        return $batch->period_from->toDateString();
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

        return $models;
    }

    private function sourceText(DatevBookingSource $source, ?\Illuminate\Database\Eloquent\Model $model): string {
        if ($model instanceof Invoice) {
            return $this->invoiceText($model);
        }

        return (string) ($source->document_ref ?: 'Buchung');
    }

    private function invoiceText(Invoice $invoice): string {
        // Name wie auf dem Beleg, damit ein späterer Export denselben Buchungstext trägt (MVP-1624).
        $customer = $invoice->recipient()['name'];
        $label = $invoice->isCreditNote() ? 'Gutschrift' : 'Rechnung';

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
