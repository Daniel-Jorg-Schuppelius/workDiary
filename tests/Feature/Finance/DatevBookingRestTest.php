<?php
/*
 * Created on   : Sun Jul 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevBookingRestTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Finance;

use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Customer\Customer;
use App\Models\Finance\DatevBookingBatch;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Models\Travel\{Expense, ExpenseCategory};
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Finance\Datev\{DatevBookingConfig, DatevMasterDataExporter};
use App\Services\Finance\{DatevBookingException, DatevBookingService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * DATEV-Buchungsstapel-Rest (MVP-334, Bauturbo A15): Teilauswahl/mehrere
 * Stapel je Zeitraum (Draft-Reservierung, Zuschnitt am Nachweis), Storno-
 * Übergabe mit Generalumkehr-Kennzeichen, differenzierte Aufwands-/Vorsteuer-
 * konten je Spesenkategorie und Sachkonten-Beistellung (EXTF Kategorie 20).
 */
class DatevBookingRestTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht verfügbar.');
        }
        $this->setUpOrganization([
            'settings' => ['datev' => ['advisor_number' => 12345, 'client_number' => 1, 'skr' => 'skr03', 'debtor_base' => 10000]],
        ]);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Acme GmbH']);
    }

    private function config(): DatevBookingConfig {
        return DatevBookingConfig::forOrganization($this->organization->refresh());
    }

    private function service(): DatevBookingService {
        return app(DatevBookingService::class);
    }

    private function makeInvoice(string $number, InvoiceStatus $status = InvoiceStatus::Issued): Invoice {
        return Invoice::create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'number' => $number,
            'status' => $status,
            'type' => Invoice::TYPE_INVOICE,
            'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => '2026-05-15',
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'subtotal' => '100.00',
            'tax_amount' => '19.00',
            'total' => '119.00',
        ]);
    }

    /** @return array{from: string, to: string} */
    private function period(): array {
        return ['from' => '2026-05-01', 'to' => '2026-05-31'];
    }

    /** @return list<array<int, string>> CSV-Zeilen (UTF-8, geparst) */
    private function csvLines(string $csv): array {
        $lines = preg_split('/\r?\n/', trim($csv));

        return array_map(
            static fn (string $line): array => str_getcsv(mb_convert_encoding($line, 'UTF-8', 'ISO-8859-1'), ';', '"', '\\'),
            $lines,
        );
    }

    public function test_remove_sources_reshapes_draft_and_frees_invoice(): void {
        $this->makeInvoice('RE-A');
        $this->makeInvoice('RE-B');
        $this->makeInvoice('RE-C');

        $sources = $this->service()->collectBookingReady($this->organization, $this->period());
        $batch = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);
        $this->assertSame(3, (int) $batch->booking_count);
        $this->assertSame('all', $batch->selection_mode);

        $removeId = (int) $batch->sources->firstWhere('document_ref', 'RE-A')->id;
        $batch = $this->service()->removeSources($batch, [$removeId], $this->admin);

        // Zuschnitt persistiert: Kennzahlen neu, selection_mode=manual, Event mit Belegen.
        $this->assertSame(2, (int) $batch->booking_count);
        $this->assertSame('238.00', (string) $batch->total_amount);
        $this->assertSame('manual', $batch->selection_mode);
        $event = $batch->journal()->where('event', 'sources_removed')->firstOrFail();
        $this->assertSame(['RE-A'], data_get($event->payload, 'removed_refs'));

        // Entfernte Quelle ist sofort wieder buchungsreif (zweiter Stapel je Zeitraum).
        $again = $this->service()->collectBookingReady($this->organization, $this->period());
        $this->assertSame(['RE-A'], $again->pluck('number')->all());

        // Finalisierung exportiert exakt die verbliebene Auswahl.
        $batch = $this->service()->finalize($batch, $this->config(), $this->admin);
        $csv = (string) \Illuminate\Support\Facades\Storage::disk(DatevBookingService::DISK)->get((string) $batch->file_path);
        $this->assertStringContainsString('RE-B', $csv);
        $this->assertStringContainsString('RE-C', $csv);
        $this->assertStringNotContainsString('RE-A', $csv);
    }

    public function test_draft_reserves_sources_and_discard_frees_them(): void {
        $this->makeInvoice('RE-RESERVED');

        $sources = $this->service()->collectBookingReady($this->organization, $this->period());
        $batch = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);

        // Draft reserviert: dieselbe Quelle erscheint nicht mehr im Sammellauf.
        $this->assertCount(0, $this->service()->collectBookingReady($this->organization, $this->period()));

        // Verwerfen gibt die Quelle wieder frei (SoftDelete + Event).
        $this->service()->discardDraft($batch, $this->admin);
        $this->assertSoftDeleted('datev_booking_batches', ['id' => $batch->id]);
        $this->assertCount(1, $this->service()->collectBookingReady($this->organization, $this->period()));
    }

    public function test_remove_all_sources_is_rejected(): void {
        $this->makeInvoice('RE-ONLY');
        $sources = $this->service()->collectBookingReady($this->organization, $this->period());
        $batch = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);

        $this->expectException(DatevBookingException::class);
        $this->service()->removeSources($batch, $batch->sources->pluck('id')->all(), $this->admin);
    }

    public function test_expense_category_mapping_drives_account_and_tax_key(): void {
        $category = ExpenseCategory::factory()->create(['organization_id' => $this->organization->id, 'label' => 'Reisekosten']);
        $this->organization->update([
            'settings' => array_replace((array) $this->organization->settings, [
                'datev' => [
                    'advisor_number' => 12345,
                    'client_number' => 1,
                    'expense_accounts' => [
                        (string) $category->id => ['account' => '4980', 'tax_key' => '9'],
                    ],
                ],
            ]),
        ]);
        Expense::factory()->approved()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->admin->id,
            'expense_category_id' => $category->id,
            'date' => '2026-05-10',
            'amount_net' => '100.00',
            'tax_rate' => '19.00',
            'tax_amount' => '19.00',
            'amount_gross' => '119.00',
            'reimbursed_at' => null,
        ]);

        $sources = $this->service()->collectBookingReady($this->organization, $this->period(), includeExpenses: true);
        $rows = $this->service()->buildBookingRows($sources, $this->config());

        $this->assertCount(1, $rows);
        // Kategorie-Mapping: Aufwandskonto + Vorsteuer-BU statt vereinfachter Abbildung.
        $this->assertSame('4980', $rows[0]['revenue_account']);
        $this->assertSame('9', $rows[0]['tax_key']);
        // Aufwand im Soll: Die Verbindlichkeit gegenüber dem Mitarbeiter (SKR03 1740) steht im Haben.
        $this->assertSame(['1740', 'H'], [$rows[0]['debtor_account'], $rows[0]['soll_haben']]);

        // Und im EXTF-Output: Konto 1740 H an Gegenkonto 4980 mit Vorsteuerschlüssel, Belegdatum der Auslage.
        $batch = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);
        $this->assertSame('-119.00', (string) $batch->total_amount);
        $batch = $this->service()->finalize($batch, $this->config(), $this->admin);
        $line = $this->csvLines((string) Storage::disk(DatevBookingService::DISK)->get((string) $batch->file_path))[2];
        $this->assertSame(['119,00', 'H', '1740', '4980', '9', '1005'], [$line[0], $line[1], $line[6], $line[7], $line[8], $line[9]]);
    }

    public function test_cancelled_exported_invoice_is_resubmitted_with_general_reversal(): void {
        $this->travelTo('2026-06-10 12:00:00');
        $invoice = $this->makeInvoice('RE-STORNO');

        // Erst regulär übergeben (exportierter Stapel) …
        $sources = $this->service()->collectBookingReady($this->organization, $this->period());
        $first = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);
        $this->service()->finalize($first, $this->config(), $this->admin);

        // … dann stornieren.
        $invoice->refresh()->cancel('Kunde reklamiert', $this->admin->id);

        // Ohne Storno-Option bleibt der Sammellauf leer.
        $this->assertCount(0, $this->service()->collectBookingReady($this->organization, $this->period()));

        // Mit Storno-Option wird der Beleg als Generalumkehr nachgereicht
        // (Zeitraum-Anker = Stornodatum).
        $reversalPeriod = ['from' => '2026-06-01', 'to' => '2026-06-30'];
        $reversals = $this->service()->collectBookingReady($this->organization, $reversalPeriod, includeReversals: true);
        $this->assertSame(['RE-STORNO'], $reversals->pluck('number')->all());

        $batch = $this->service()->createDraft($this->organization, $reversalPeriod, $reversals, $this->config(), $this->admin);
        $source = $batch->sources->firstOrFail();
        $this->assertTrue((bool) $source->is_reversal);
        // Konten/S-H wie das Original — die Umkehr erledigt das GU-Kennzeichen.
        $this->assertSame('S', (string) $source->soll_haben);

        $batch = $this->service()->finalize($batch, $this->config(), $this->admin);
        $csv = (string) \Illuminate\Support\Facades\Storage::disk(DatevBookingService::DISK)->get((string) $batch->file_path);
        $lines = $this->csvLines($csv);
        $guIndex = array_search('Generalumkehr (GU)', $lines[1], true);
        $this->assertIsInt($guIndex);
        $this->assertSame('1', $lines[2][$guIndex]);
        // Die Umkehr trägt das Datum der ursprünglichen Buchung, der Kopf deckt es.
        $this->assertSame('1505', $lines[2][9]);
        $this->assertSame(['20260101', '20260515', '20260630'], [$lines[0][12], $lines[0][14], $lines[0][15]]);
        $this->assertEqualsWithDelta(0.0, $this->handedOverSum(), 0.001);

        // Idempotenz: der Generalumkehr-Satz wird nicht erneut eingesammelt.
        $this->assertCount(0, $this->service()->collectBookingReady($this->organization, $reversalPeriod, includeReversals: true));

        // Ein später ausgestellter Stornobeleg storniert die schon umgekehrte Rechnung nicht ein zweites Mal.
        $this->cancelWithDocument($invoice, 'ST-SPAET', '2026-06-11');
        $this->assertCount(0, $this->service()->collectBookingReady($this->organization, $reversalPeriod, includeReversals: true));
    }

    public function test_general_reversal_of_an_earlier_fiscal_year_is_dated_on_the_cancellation_day(): void {
        $this->travelTo('2026-06-10 12:00:00');
        $invoice = $this->makeInvoice('RE-VORJAHR');
        $this->exportedRows();

        $this->travelTo('2027-02-10 12:00:00');
        $invoice->refresh()->cancel('Kunde reklamiert', $this->admin->id);

        $period = ['from' => '2027-02-01', 'to' => '2027-02-28'];
        $reversals = $this->service()->collectBookingReady($this->organization, $period, includeReversals: true);
        $draft = $this->service()->createDraft($this->organization, $period, $reversals, $this->config(), $this->admin);
        $batch = $this->service()->finalize($draft, $this->config(), $this->admin);
        $lines = $this->csvLines((string) Storage::disk(DatevBookingService::DISK)->get((string) $batch->file_path));

        // Das Belegdatum nennt nur Tag und Monat: Der 15.05. läge im Stapel 2027 im falschen Jahr.
        $this->assertSame('1002', $lines[2][9]);
        $this->assertSame(['20270101', '20270201', '20270228'], [$lines[0][12], $lines[0][14], $lines[0][15]]);
    }

    public function test_finalize_blocks_source_already_exported_elsewhere(): void {
        $this->makeInvoice('RE-RACE');
        $sources = $this->service()->collectBookingReady($this->organization, $this->period());

        // Zwei Drafts mit derselben Quelle (Race vor der Draft-Reservierung).
        $first = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);
        $second = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);

        $this->service()->finalize($first, $this->config(), $this->admin);

        $this->expectException(DatevBookingException::class);
        $this->service()->finalize($second, $this->config(), $this->admin);
    }

    public function test_gl_account_export_produces_category20_extf(): void {
        $category = ExpenseCategory::factory()->create(['organization_id' => $this->organization->id, 'label' => 'Reisekosten; Kfz']);
        $this->organization->update([
            'settings' => array_replace((array) $this->organization->settings, [
                'datev' => [
                    'advisor_number' => 12345,
                    'client_number' => 1,
                    'revenue_account' => '8400',
                    'revenue_account_tax_free' => '8125',
                    'expense_accounts' => [
                        (string) $category->id => ['account' => '4980', 'tax_key' => '9'],
                    ],
                ],
            ]),
        ]);

        $result = app(DatevMasterDataExporter::class)->generateGlAccounts($this->organization, $this->config());

        $this->assertSame(3, $result['count']);
        $lines = $this->csvLines($result['csv']);
        // Golden-Header: EXTF, Kategorie 20 (Kontenbeschriftungen), Formatversion 3.
        $meta = mb_convert_encoding((string) preg_split('/\r?\n/', trim($result['csv']))[0], 'UTF-8', 'ISO-8859-1');
        $this->assertStringStartsWith('EXTF;700;20;', $meta);
        $this->assertStringContainsString('"Kontenbeschriftungen";3;', $meta);

        $accounts = array_column(array_slice($lines, 2), 1, 0);
        $this->assertSame('Erlöse', $accounts['8400']);
        $this->assertSame('Erlöse steuerfrei', $accounts['8125']);
        $this->assertSame('Reisekosten; Kfz', $accounts['4980']);
    }

    public function test_gl_account_export_route_downloads_and_audits(): void {
        $response = $this->actingAs($this->admin)->post(route('finance.datev.gl-accounts.export'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertSame(
            1,
            \App\Models\Audit\AuditLog::query()->where('event', 'finance.datev.gl_accounts_exported')->count(),
        );
    }

    public function test_remove_sources_route_is_org_scoped(): void {
        $other = Organization::factory()->create();
        $foreign = \App\Models\Finance\DatevBookingBatch::factory()->create(['organization_id' => $other->id]);

        $this->actingAs($this->admin)
            ->post(route('finance.datev.sources.remove', $foreign->sqid), ['sources' => [1]])
            ->assertNotFound();
    }

    /** @return list<array<int, string>> Zeilen des festgeschriebenen Stapels */
    private function exportedRows(bool $includeExpenses = false): array {
        $sources = $this->service()->collectBookingReady($this->organization, $this->period(), includeExpenses: $includeExpenses);
        $draft = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);
        $batch = $this->service()->finalize($draft, $this->config(), $this->admin);

        return $this->csvLines((string) \Illuminate\Support\Facades\Storage::disk(DatevBookingService::DISK)->get((string) $batch->file_path));
    }

    public function test_a_partially_paid_invoice_is_handed_over(): void {
        $invoice = $this->makeInvoice('RE-TEIL', InvoiceStatus::PartiallyPaid);

        $this->assertSame(
            [(int) $invoice->id],
            $this->service()->collectBookingReady($this->organization, $this->period())->map(static fn ($source): int => (int) $source->id)->all(),
            'Eine teilbezahlte Rechnung gehört in den Stapel ihres Belegmonats.',
        );
    }

    public function test_an_invoice_with_two_tax_rates_is_handed_over_with_one_row_per_rate(): void {
        Invoice::create([
            'organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'number' => 'RE-MISCH',
            'status' => InvoiceStatus::Issued, 'type' => Invoice::TYPE_INVOICE, 'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => '2026-05-15', 'currency' => 'EUR', 'tax_rate' => '19.00',
            'subtotal' => '200.00', 'tax_amount' => '26.00', 'total' => '226.00',
            'tax_breakdown' => [['rate' => '19.00', 'net' => '100.00', 'tax' => '19.00'], ['rate' => '7.00', 'net' => '100.00', 'tax' => '7.00']],
        ]);

        $rows = $this->exportedRows();

        $this->assertSame(['119,00', '107,00'], [$rows[2][0], $rows[3][0]], 'Je Steuersatz ein Buchungssatz desselben Belegs.');
    }

    public function test_the_exported_row_carries_the_invoice_date(): void {
        $this->makeInvoice('RE-DATUM');

        $this->assertSame('1505', $this->exportedRows()[2][9], 'Belegdatum TTMM der Rechnung vom 15.05.');
    }

    public function test_a_cancellation_document_is_not_exported_as_a_second_sale(): void {
        Invoice::create([
            'organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'number' => 'ST-1',
            'status' => InvoiceStatus::Issued, 'type' => Invoice::TYPE_CANCELLATION, 'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => '2026-05-16', 'currency' => 'EUR', 'tax_rate' => '19.00',
            'subtotal' => '-100.00', 'tax_amount' => '-19.00', 'total' => '-119.00',
        ]);

        $rows = $this->service()->buildBookingRows($this->service()->collectBookingReady($this->organization, $this->period()), $this->config());

        $this->assertCount(1, $rows);
        $this->assertSame(['H', 119.0], [$rows[0]['soll_haben'], (float) $rows[0]['amount']]);
    }

    public function test_an_expense_is_debited_to_its_expense_account(): void {
        $category = ExpenseCategory::factory()->create(['organization_id' => $this->organization->id, 'label' => 'Reisekosten']);
        $this->organization->update(['settings' => array_replace((array) $this->organization->settings, [
            'datev' => ['advisor_number' => 12345, 'client_number' => 1, 'expense_accounts' => [(string) $category->id => ['account' => '4980', 'tax_key' => '9']]],
        ])]);
        Expense::factory()->approved()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'expense_category_id' => $category->id, 'date' => '2026-05-10',
            'amount_net' => '100.00', 'tax_rate' => '19.00', 'tax_amount' => '19.00', 'amount_gross' => '119.00', 'reimbursed_at' => null,
        ]);

        $row = $this->exportedRows(includeExpenses: true)[2];

        // Spalte 2 (S/H) gilt für Spalte 7 (Konto): Aufwand im Soll = Konto 4980 mit S oder Gegenkonto 4980 mit H.
        $this->assertTrue(($row[6] === '4980' && $row[1] === 'S') || ($row[7] === '4980' && $row[1] === 'H'), 'Konto ' . $row[6] . ' ' . $row[1] . ' an ' . $row[7]);
    }

    public function test_an_expense_without_category_mapping_is_not_exported_as_a_sale(): void {
        Expense::factory()->approved()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'date' => '2026-05-10',
            'amount_net' => '100.00', 'tax_rate' => '19.00', 'tax_amount' => '19.00', 'amount_gross' => '119.00', 'reimbursed_at' => null,
        ]);

        $rows = $this->service()->buildBookingRows($this->service()->collectBookingReady($this->organization, $this->period(), includeExpenses: true), $this->config());

        $this->assertNotSame([(string) $this->config()->revenueAccount, '3'], [(string) ($rows[0]['revenue_account'] ?? ''), (string) ($rows[0]['tax_key'] ?? '')], 'Eine Auslage ist kein Erlös mit 19 % Umsatzsteuer.');
    }

    /** Storniert die Rechnung mit einem ausgestellten Stornobeleg (negative Beträge). */
    private function cancelWithDocument(Invoice $original, string $number, string $issuedOn = '2026-05-16'): Invoice {
        Invoice::query()->whereKey($original->id)->update(['status' => InvoiceStatus::Cancelled->value, 'cancelled_at' => $issuedOn . ' 10:00:00']);

        return Invoice::create([
            'organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'number' => $number,
            'parent_invoice_id' => $original->id,
            'status' => InvoiceStatus::Issued, 'type' => Invoice::TYPE_CANCELLATION, 'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => $issuedOn, 'currency' => 'EUR', 'tax_rate' => '19.00',
            'subtotal' => '-100.00', 'tax_amount' => '-19.00', 'total' => '-119.00',
        ]);
    }

    /** Saldo aller festgeschriebenen Zeilen: Soll zählt positiv, Haben negativ, die Generalumkehr dreht. */
    private function handedOverSum(): float {
        $sum = 0.0;
        foreach (DatevBookingBatch::query()->where('organization_id', $this->organization->id)->whereNotNull('file_path')->get() as $batch) {
            $lines = $this->csvLines((string) Storage::disk(DatevBookingService::DISK)->get((string) $batch->file_path));
            $guIndex = (int) array_search('Generalumkehr (GU)', $lines[1], true);
            foreach (array_slice($lines, 2) as $line) {
                $sum += ($line[1] === 'H' ? -1 : 1) * ($line[$guIndex] === '1' ? -1 : 1) * (float) str_replace(',', '.', $line[0]);
            }
        }

        return $sum;
    }

    public function test_an_invoice_cancelled_before_handover_and_its_cancellation_document_add_up_to_zero(): void {
        $this->cancelWithDocument($this->makeInvoice('RE-NIE'), 'ST-NIE');

        $sources = $this->service()->collectBookingReady($this->organization, $this->period(), includeReversals: true);
        $this->assertSame(['RE-NIE', 'ST-NIE'], $sources->pluck('number')->all());

        $draft = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);
        $this->assertSame('0.00', (string) $draft->total_amount);
        $this->assertSame([['S', false], ['H', false]], $draft->sources->sortBy('id')->map(fn ($source): array => [(string) $source->soll_haben, (bool) $source->is_reversal])->values()->all());

        $this->service()->finalize($draft, $this->config(), $this->admin);
        $this->assertEqualsWithDelta(0.0, $this->handedOverSum(), 0.001);
    }

    /** @return array<string, array{bool}> */
    public static function reversalOption(): array {
        return ['ohne Generalumkehr-Option' => [false], 'mit Generalumkehr-Option' => [true]];
    }

    #[DataProvider('reversalOption')]
    public function test_a_handed_over_invoice_and_its_cancellation_document_add_up_to_zero(bool $includeReversals): void {
        $original = $this->makeInvoice('RE-WEG');
        $this->exportedRows();
        $this->cancelWithDocument($original, 'ST-WEG');

        $sources = $this->service()->collectBookingReady($this->organization, $this->period(), includeReversals: $includeReversals);
        $this->assertSame(['ST-WEG'], $sources->pluck('number')->all(), 'Der Stornobeleg dreht die Rechnung zurück; eine Generalumkehr daneben stornierte sie doppelt.');

        $draft = $this->service()->createDraft($this->organization, $this->period(), $sources, $this->config(), $this->admin);
        $this->assertSame('-119.00', (string) $draft->total_amount);
        $batch = $this->service()->finalize($draft, $this->config(), $this->admin);

        $line = $this->csvLines((string) Storage::disk(DatevBookingService::DISK)->get((string) $batch->file_path))[2];
        $this->assertSame(['119,00', 'H', '1605'], [$line[0], $line[1], $line[9]]);
        $this->assertEqualsWithDelta(0.0, $this->handedOverSum(), 0.001);
        $this->assertCount(0, $this->service()->collectBookingReady($this->organization, $this->period(), includeReversals: true));
    }

    public function test_finalize_rejects_a_cancellation_document_next_to_a_general_reversal(): void {
        $this->travelTo('2026-06-10 12:00:00');
        $invoice = $this->makeInvoice('RE-DOPPELT');
        $this->exportedRows();
        $invoice->refresh()->cancel('Kunde reklamiert', $this->admin->id);

        $period = ['from' => '2026-06-01', 'to' => '2026-06-30'];
        $reversal = $this->service()->createDraft($this->organization, $period, $this->service()->collectBookingReady($this->organization, $period, includeReversals: true), $this->config(), $this->admin);
        $this->service()->finalize($reversal, $this->config(), $this->admin);

        $document = $this->cancelWithDocument($invoice, 'ST-DOPPELT', '2026-06-11');
        $draft = $this->service()->createDraft($this->organization, $period, collect([$document]), $this->config(), $this->admin);

        $this->expectException(DatevBookingException::class);
        $this->expectExceptionMessage(__('finance.datev.error.double_reversal', ['ref' => 'ST-DOPPELT']));
        $this->service()->finalize($draft, $this->config(), $this->admin);
    }

    public function test_negative_tax_rate_shares_are_credited(): void {
        Invoice::create([
            'organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'number' => 'RE-ANTEIL',
            'status' => InvoiceStatus::Issued, 'type' => Invoice::TYPE_INVOICE, 'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => '2026-05-20', 'currency' => 'EUR', 'tax_rate' => '19.00',
            'subtotal' => '900.00', 'tax_amount' => '183.00', 'total' => '1083.00',
            'tax_breakdown' => [['rate' => '19.00', 'net' => '1000.00', 'tax' => '190.00'], ['rate' => '7.00', 'net' => '-100.00', 'tax' => '-7.00']],
        ]);

        $sources = $this->service()->collectBookingReady($this->organization, $this->period());
        $rows = $this->service()->buildBookingRows($sources, $this->config());

        $this->assertSame([['S', 1190.0], ['H', 107.0]], array_map(static fn (array $row): array => [$row['soll_haben'], (float) $row['amount']], $rows));
        $this->assertSame(1083.0, $this->service()->preflight($this->organization, $sources, $this->config())['total']);
    }

    public function test_an_expense_without_category_mapping_uses_the_expense_rule_of_the_chart(): void {
        Expense::factory()->approved()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'date' => '2026-05-10',
            'amount_net' => '100.00', 'tax_rate' => '19.00', 'tax_amount' => '19.00', 'amount_gross' => '119.00', 'reimbursed_at' => null,
        ]);
        $sources = $this->service()->collectBookingReady($this->organization, $this->period(), includeExpenses: true);

        $row = $this->service()->buildBookingRows($sources, $this->config())[0];
        $this->assertSame(['1740', '4900', 'H', '9'], [$row['debtor_account'], $row['revenue_account'], $row['soll_haben'], $row['tax_key']]);

        // Eingestellte Konten gehen der Regel des Kontenrahmens vor.
        $this->organization->update(['settings' => array_replace((array) $this->organization->settings, [
            'datev' => ['advisor_number' => 12345, 'client_number' => 1, 'expense_default_account' => '4910', 'expense_payable_account' => '1590'],
        ])]);
        $row = $this->service()->buildBookingRows($sources, $this->config())[0];
        $this->assertSame(['1590', '4910'], [$row['debtor_account'], $row['revenue_account']]);
    }

    public function test_the_header_carries_fiscal_year_start_account_length_and_period(): void {
        $settings = (array) $this->organization->settings;
        $settings['datev']['account_length'] = 5;
        $this->organization->update(['settings' => $settings]);
        $this->makeInvoice('RE-KOPF');

        $header = $this->exportedRows()[0];

        $this->assertSame(['20260101', '5', '20260501', '20260531'], [$header[12], $header[13], $header[14], $header[15]]);
    }

    public function test_a_period_across_the_fiscal_year_is_rejected(): void {
        $this->makeInvoice('RE-JAHR');
        $period = ['from' => '2026-05-01', 'to' => '2027-01-31'];
        $sources = $this->service()->collectBookingReady($this->organization, $period);

        $this->expectException(DatevBookingException::class);
        $this->expectExceptionMessage(__('finance.datev.error.fiscal_year_crossed', ['from' => '01.05.2026', 'to' => '31.01.2027', 'start' => '01.01.2026', 'end' => '31.12.2026']));
        $this->service()->createDraft($this->organization, $period, $sources, $this->config(), $this->admin);
    }
}
