<?php
/*
 * Created on   : Sun Aug 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentFeedTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Billing;

use App\Enums\Billing\{DocumentDirection, DocumentKind, DocumentOrigin};
use App\Enums\Expense\{ExpenseStatus, PaymentMethod};
use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Customer\Customer;
use App\Models\Finance\AccountingVoucher;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{PluginSetting, User};
use App\Models\Supplier\Supplier;
use App\Models\Travel\Expense;
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Models\LexofficeVoucher;
use App\Plugins\Lexoffice\Services\{LexofficeExpenseLinkProvider, VoucherTypes};
use App\Services\Billing\{DocumentFeedFilters, DocumentFeedQuery};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Belegfluss (Feature 105): eine Liste über sechs Quellen mit richtungs- und
 * vorzeichenrichtigen Kennzahlen.
 *
 * Kern der Prüfung ist, was die alte Belegliste falsch machte: sie addierte
 * Ausgangsrechnung, Eingangsrechnung und Gutschrift ohne Vorzeichen zu einer
 * einzigen Seitensumme.
 */
final class DocumentFeedTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private Supplier $supplier;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();

        PluginSetting::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => LexofficePlugin::ID,
            'enabled' => true,
            'settings' => ['api_key' => 'test-key'],
        ]);

        $this->customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Marina Seestern Werft',
        ]);
        $this->supplier = Supplier::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Haufe Service Center GmbH',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function voucher(array $attributes): LexofficeVoucher {
        return LexofficeVoucher::query()->create($attributes + [
            'organization_id' => $this->organization->id,
            'voucher_date' => '2026-08-10',
            'currency' => 'EUR',
            'archived' => false,
        ]);
    }

    /** orgaMAX-Beleg im allgemeinen Belegspiegel (MVP-1501). @param array<string, mixed> $attributes */
    private function orgamaxVoucher(array $attributes): AccountingVoucher {
        return AccountingVoucher::query()->create($attributes + [
            'organization_id' => $this->organization->id,
            'plugin_id' => DocumentOrigin::OrgaMax->value,
            'direction' => DocumentDirection::Outgoing->value,
            'document_kind' => DocumentKind::Invoice->value,
            'voucher_date' => '2026-08-10',
            'currency' => 'EUR',
            'archived' => false,
        ]);
    }

    private function filters(bool $allExpenses = false, ?User $as = null): DocumentFeedFilters {
        $user = $as ?? $this->admin;

        return new DocumentFeedFilters(
            organizationId: (int) $this->organization->id,
            userId: (int) $user->id,
            from: CarbonImmutable::parse('2026-01-01')->startOfDay(),
            to: CarbonImmutable::parse('2026-12-31')->endOfDay(),
            allExpenses: $allExpenses,
            sources: [
                'invoice' => true, 'quote' => true, 'voucher' => true,
                'incoming_einvoice' => true, 'expense' => true,
            ],
        );
    }

    /** MVP-1925: Ohne Belegdatum zählt der Ortstag der Anlage, im Sommer wie im Winter. */
    public function test_documents_created_after_midnight_belong_to_the_local_day(): void {
        $dates = [];
        foreach (['2026-07-01 22:30:00' => '2026-07-02', '2026-01-14 23:30:00' => '2026-01-15', '2026-07-01 21:30:00' => '2026-07-01'] as $utc => $local) {
            $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));
            $quote = \App\Models\Sales\Quote::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
            $dates[(string) $quote->number] = $local;
        }
        $this->travelBack();

        $rows = (new DocumentFeedQuery($this->filters()))->paginate(50, 'date', 'desc')->getCollection();
        foreach ($dates as $number => $local) {
            $row = $rows->firstWhere('number', $number);
            $this->assertSame($local, substr((string) $row?->doc_date, 0, 10), $number);
        }
    }

    /** Lokale Stornobelege und Korrekturrechnungen sind negativ gespeichert; ein zweites Minus zählte sie als Umsatz. */
    public function test_local_cancellations_and_credit_notes_take_the_revenue_back(): void {
        $invoice = fn (string $number, string $type, InvoiceStatus $status, string $on, string $total, ?Invoice $parent = null): Invoice => Invoice::create([
            'organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'number' => $number,
            'type' => $type, 'status' => $status, 'category' => Invoice::CATEGORY_SERVICE, 'parent_invoice_id' => $parent?->id,
            'issued_on' => $on, 'due_on' => $on, 'currency' => 'EUR', 'tax_rate' => '19.00', 'subtotal' => '0.00', 'tax_amount' => '0.00', 'total' => $total,
        ]);

        $cancelled = $invoice('RE-9101', Invoice::TYPE_INVOICE, InvoiceStatus::Cancelled, '2026-03-10', '1190.00');
        $invoice('ST-9101', Invoice::TYPE_CANCELLATION, InvoiceStatus::Issued, '2026-05-02', '-1190.00', $cancelled);
        $paid = $invoice('RE-9102', Invoice::TYPE_INVOICE, InvoiceStatus::Paid, '2026-03-11', '595.00');
        $invoice('G-9102', Invoice::TYPE_CREDIT_NOTE, InvoiceStatus::Paid, '2026-05-03', '-595.00', $paid);
        $invoice('RE-9103', Invoice::TYPE_INVOICE, InvoiceStatus::Cancelled, '2026-03-12', '238.00');

        $feed = new DocumentFeedQuery($this->filters());
        $totals = $feed->totals();

        $this->assertEqualsWithDelta(0.0, $totals[0]['revenue'], 0.001, 'Rechnung und Stornobeleg, Rechnung und Korrekturrechnung heben sich auf.');
        $this->assertEqualsWithDelta(0.0, $totals[0]['open'], 0.001, 'Ein Stornobeleg ist kein offener Posten.');
        $this->assertSame(0, $totals[0]['openCount']);

        $rows = $feed->paginate(50, 'date', 'desc')->getCollection()->keyBy('number');
        $this->assertSame([1, 1, 0], [(int) $rows['RE-9101']->sign, (int) $rows['ST-9101']->sign, (int) $rows['RE-9103']->sign]);
    }

    public function test_classification_maps_direction_and_sign(): void {
        $sales = VoucherTypes::classify('salesinvoice');
        $this->assertSame(DocumentDirection::Outgoing, $sales->direction);
        $this->assertSame(DocumentKind::Invoice, $sales->kind);
        $this->assertSame(1, $sales->sign());

        $this->assertSame(-1, VoucherTypes::sign('salescreditnote'));
        $this->assertSame(-1, VoucherTypes::sign('purchasecreditnote'));
        $this->assertSame(DocumentDirection::Incoming, VoucherTypes::classify('purchaseinvoice')->direction);

        // Angebote/Lieferscheine haben keinen Geldwert und dürfen nie in eine
        // Summe fließen — auch nicht mit +0-Betrag.
        $this->assertSame(0, VoucherTypes::sign('quotation'));
        $this->assertSame(0, VoucherTypes::sign('deliverynote'));
        $this->assertSame(0, VoucherTypes::sign('unbekannt'));
    }

    public function test_totals_separate_direction_and_apply_sign(): void {
        $this->voucher(['external_id' => 'v1', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'paid',
            'voucher_number' => 'RE/2026/9008', 'total_amount' => '1000.00']);
        $this->voucher(['external_id' => 'v2', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salescreditnote', 'voucher_status' => 'paid',
            'voucher_number' => 'GS/2026/0014', 'total_amount' => '100.00']);
        $this->voucher(['external_id' => 'v3', 'supplier_id' => $this->supplier->id,
            'voucher_type' => 'purchaseinvoice', 'voucher_status' => 'paid',
            'voucher_number' => 'ER-1', 'total_amount' => '39.15']);

        $totals = (new DocumentFeedQuery($this->filters()))->totals();

        $this->assertCount(1, $totals);
        $this->assertSame('EUR', $totals[0]['currency']);
        // 1000 − 100 Gutschrift; die Eingangsrechnung gehört NICHT dazu.
        $this->assertEqualsWithDelta(900.0, $totals[0]['revenue'], 0.001);
        $this->assertEqualsWithDelta(39.15, $totals[0]['expense'], 0.001);
        $this->assertEqualsWithDelta(860.85, $totals[0]['balance'], 0.001);
    }

    public function test_neutral_documents_are_counted_but_never_summed(): void {
        $this->voucher(['external_id' => 'v4', 'customer_id' => $this->customer->id,
            'voucher_type' => 'quotation', 'voucher_status' => 'open',
            'voucher_number' => 'AN-1', 'total_amount' => '5000.00']);

        $totals = (new DocumentFeedQuery($this->filters()))->totals();

        $this->assertEqualsWithDelta(0.0, $totals[0]['revenue'], 0.001);
        $this->assertSame(1, $totals[0]['neutralCount']);
    }

    public function test_draft_and_voided_vouchers_do_not_count(): void {
        $this->voucher(['external_id' => 'v5', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'draft',
            'voucher_number' => 'RE-DRAFT', 'total_amount' => '500.00']);
        $this->voucher(['external_id' => 'v6', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'voided',
            'voucher_number' => 'RE-VOID', 'total_amount' => '700.00']);

        $totals = (new DocumentFeedQuery($this->filters()))->totals();

        $this->assertEqualsWithDelta(0.0, $totals[0]['revenue'], 0.001);
    }

    public function test_local_invoice_and_mirrored_voucher_appear_once(): void {
        Invoice::query()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'number' => 'RE/2026/9008',
            'status' => InvoiceStatus::Issued,
            'type' => Invoice::TYPE_INVOICE,
            'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => '2026-08-10',
            'currency' => 'EUR',
            'total' => '1000.00',
        ]);
        $this->voucher(['external_id' => 'v7', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'open',
            'voucher_number' => 'RE/2026/9008', 'total_amount' => '1000.00']);

        $rows = (new DocumentFeedQuery($this->filters()))->paginate(30, 'date', 'desc');

        $matching = collect($rows->items())->filter(fn(object $row): bool => $row->number === 'RE/2026/9008');
        $this->assertCount(1, $matching, 'Übergebene Rechnung darf nur einmal erscheinen.');
        $this->assertSame('voucher', $matching->first()->source_type, 'Extern führt.');

        $totals = (new DocumentFeedQuery($this->filters()))->totals();
        $this->assertEqualsWithDelta(1000.0, $totals[0]['revenue'], 0.001);
    }

    public function test_expenses_are_reported_separately_from_external_cost(): void {
        Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->admin->id,
            'date' => '2026-08-05',
            'status' => ExpenseStatus::Approved,
            'payment_method' => PaymentMethod::PrivatePaid,
            'currency' => 'EUR',
            // Expense::saving() rechnet Brutto aus Netto — sonst gewinnt der
            // Zufallswert der Factory.
            'amount_net' => '25.00',
            'tax_rate' => '0',
        ]);
        $this->voucher(['external_id' => 'v8', 'supplier_id' => $this->supplier->id,
            'voucher_type' => 'purchaseinvoice', 'voucher_status' => 'paid',
            'voucher_number' => 'ER-2', 'total_amount' => '39.15']);

        $totals = (new DocumentFeedQuery($this->filters(allExpenses: true)))->totals();

        $this->assertEqualsWithDelta(39.15, $totals[0]['expense'], 0.001, 'Auslage gehört nicht in den externen Aufwand.');
        $this->assertEqualsWithDelta(25.0, $totals[0]['internal'], 0.001);
    }

    public function test_linked_expense_stops_counting_as_own_cost(): void {
        $expense = Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->admin->id,
            'date' => '2026-08-10',
            'status' => ExpenseStatus::Approved,
            'payment_method' => PaymentMethod::PrivatePaid,
            'currency' => 'EUR',
            'amount_net' => '39.15',
            'tax_rate' => '0',
        ]);
        $voucher = $this->voucher(['external_id' => 'v9', 'supplier_id' => $this->supplier->id,
            'voucher_type' => 'purchaseinvoice', 'voucher_status' => 'paid',
            'voucher_number' => 'ER-3', 'total_amount' => '39.15']);

        $links = new LexofficeExpenseLinkProvider();
        $this->assertTrue($links->suggestionsFor($expense)->contains('externalId', $voucher->external_id));

        $links->link($expense, (string) $voucher->sqid);

        $totals = (new DocumentFeedQuery($this->filters(allExpenses: true)))->totals();
        $this->assertEqualsWithDelta(39.15, $totals[0]['expense'], 0.001);
        $this->assertEqualsWithDelta(0.0, $totals[0]['internal'], 0.001, 'Verknüpfte Auslage zählt nicht doppelt.');
    }

    public function test_expense_scope_defaults_to_own_rows(): void {
        $other = $this->orgUser();
        Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $other->id,
            'date' => '2026-08-05',
            'status' => ExpenseStatus::Approved,
            'payment_method' => PaymentMethod::PrivatePaid,
            'currency' => 'EUR',
            'amount_net' => '80.00',
            'tax_rate' => '0',
        ]);

        $mine = (new DocumentFeedQuery($this->filters()))->totals();
        $this->assertEqualsWithDelta(0.0, $mine[0]['internal'] ?? 0.0, 0.001);

        $all = (new DocumentFeedQuery($this->filters(allExpenses: true)))->totals();
        $this->assertEqualsWithDelta(80.0, $all[0]['internal'], 0.001);
    }

    public function test_overdue_filter_and_column(): void {
        $this->voucher(['external_id' => 'v10', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'open',
            'voucher_number' => 'RE-OVERDUE', 'total_amount' => '90.00',
            'due_date' => '2026-01-15', 'open_amount' => '90.00']);
        $this->voucher(['external_id' => 'v11', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'paid',
            'voucher_number' => 'RE-PAID', 'total_amount' => '10.00',
            'due_date' => '2026-01-15']);

        $totals = (new DocumentFeedQuery($this->filters()))->totals();
        $this->assertEqualsWithDelta(90.0, $totals[0]['overdue'], 0.001);
        $this->assertSame(1, $totals[0]['overdueCount']);

        // Überfällig ist eine TEILMENGE von Offen — nicht daneben, sondern
        // darin. Die Kachel nennt deshalb beide Zahlen (7 von 12).
        $this->assertEqualsWithDelta(90.0, $totals[0]['open'], 0.001);
        $this->assertSame(1, $totals[0]['openCount']);

        $response = $this->actingAs($this->admin)
            ->withSession($this->range())
            ->get(route('billing.feed', ['overdue' => 1]));

        $response->assertOk()->assertSee('RE-OVERDUE')->assertDontSee('RE-PAID');
    }

    /**
     * Die Kachel darf nicht so aussehen, als stünden offen und überfällig
     * nebeneinander: der überfällige Betrag steckt im offenen.
     */
    public function test_the_overdue_tile_names_its_share_of_the_open_total(): void {
        // Zwei offene Rechnungen, davon eine überfällig.
        $this->voucher(['external_id' => 'v20', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'open',
            'voucher_number' => 'RE-LATE', 'total_amount' => '90.00',
            'due_date' => '2026-01-15', 'open_amount' => '90.00']);
        $this->voucher(['external_id' => 'v21', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'open',
            'voucher_number' => 'RE-SOON', 'total_amount' => '60.00',
            'due_date' => '2027-12-31', 'open_amount' => '60.00']);

        $totals = (new DocumentFeedQuery($this->filters()))->totals();

        $this->assertEqualsWithDelta(150.0, $totals[0]['open'], 0.001);
        $this->assertSame(2, $totals[0]['openCount']);
        $this->assertEqualsWithDelta(90.0, $totals[0]['overdue'], 0.001);
        $this->assertSame(1, $totals[0]['overdueCount']);

        $this->actingAs($this->admin)
            ->withSession($this->range())
            ->get(route('billing.feed'))
            ->assertOk()
            ->assertSee(__('billing.feed.kpi.overdue'))
            ->assertSee(__('billing.feed.kpi.overdue_count', ['count' => 1, 'total' => 2]));
    }

    public function test_feed_page_renders_with_tabs(): void {
        $this->voucher(['external_id' => 'v12', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'open',
            'voucher_number' => 'RE/2026/9009', 'total_amount' => '90.00']);

        $this->actingAs($this->admin)
            ->withSession($this->range())
            ->get(route('billing.feed'))
            ->assertOk()
            ->assertSee(__('billing.feed.tab.outgoing'))
            ->assertSee(__('billing.feed.tab.incoming'))
            ->assertSee('RE/2026/9009');
    }

    public function test_project_filter_keeps_only_documents_of_the_project(): void {
        $project = \App\Models\Project\Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        $other = \App\Models\Project\Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        foreach ([['R-PROJ-1', $project], ['R-PROJ-2', $other]] as [$number, $owner]) {
            \App\Models\Invoicing\Invoice::query()->create([
                'organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'project_id' => $owner->id,
                'number' => $number, 'status' => \App\Enums\Invoicing\InvoiceStatus::Issued, 'currency' => 'EUR', 'issued_on' => '2026-08-10',
            ]);
        }
        $this->voucher(['external_id' => 'v-proj', 'customer_id' => $this->customer->id, 'voucher_type' => 'salesinvoice',
            'voucher_status' => 'open', 'voucher_number' => 'RE/OHNE/1', 'total_amount' => '10.00']);

        $this->actingAs($this->admin)
            ->withSession($this->range())
            ->get(route('billing.feed', ['project' => $project->sqid]))
            ->assertOk()
            ->assertSee('R-PROJ-1')
            ->assertDontSee('R-PROJ-2')
            ->assertDontSee('RE/OHNE/1');
    }

    public function test_incoming_tab_hides_outgoing_documents(): void {
        $this->voucher(['external_id' => 'v13', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'open',
            'voucher_number' => 'RE-OUT', 'total_amount' => '90.00']);
        $this->voucher(['external_id' => 'v14', 'supplier_id' => $this->supplier->id,
            'voucher_type' => 'purchaseinvoice', 'voucher_status' => 'open',
            'voucher_number' => 'ER-IN', 'total_amount' => '39.15']);

        $this->actingAs($this->admin)
            ->withSession($this->range())
            ->get(route('billing.feed', ['tab' => 'incoming']))
            ->assertOk()
            ->assertSee('ER-IN')
            ->assertDontSee('RE-OUT');
    }

    public function test_orgamax_invoices_appear_with_origin_and_sign(): void {
        $this->orgamaxVoucher(['external_id' => 'om-1', 'customer_id' => $this->customer->id,
            'voucher_number' => 'OM-100', 'voucher_state' => 'open',
            'total_amount' => '119.00', 'open_amount' => '119.00']);
        // Entwurf und Storno sind nicht geldwirksam.
        $this->orgamaxVoucher(['external_id' => 'om-2', 'voucher_number' => 'OM-101',
            'voucher_state' => 'draft', 'total_amount' => '500.00']);
        $this->orgamaxVoucher(['external_id' => 'om-3', 'voucher_number' => 'OM-102',
            'voucher_state' => 'cancelled', 'total_amount' => '700.00']);
        // Eine Wiederholungs-Vorlage ist kein Beleg.
        $this->orgamaxVoucher(['external_id' => 'om-4', 'voucher_number' => 'OM-VORLAGE',
            'direction' => DocumentDirection::Neutral->value, 'document_kind' => DocumentKind::RecurringTemplate->value,
            'voucher_state' => 'draft', 'total_amount' => '900.00']);

        $rows = collect((new DocumentFeedQuery($this->filters()))->paginate(30, 'date', 'desc')->items());

        $this->assertNull($rows->firstWhere('number', 'OM-VORLAGE'), 'Vorlagen gehören nicht in die Belegliste.');
        $row = $rows->firstWhere('number', 'OM-100');
        $this->assertNotNull($row);
        $this->assertSame(DocumentOrigin::OrgaMax->value, $row->origin);
        $this->assertSame(DocumentDirection::Outgoing->value, $row->direction);
        $this->assertSame(DocumentKind::Invoice->value, $row->kind);
        $this->assertSame('open', $row->state);
        $this->assertSame('Marina Seestern Werft', $row->contact_name);

        $totals = (new DocumentFeedQuery($this->filters()))->totals();
        $this->assertEqualsWithDelta(119.0, $totals[0]['revenue'], 0.001, 'Nur der gültige Beleg zählt.');
    }

    public function test_orgamax_deposit_invoice_is_a_down_payment_and_filterable_by_origin(): void {
        $this->orgamaxVoucher(['external_id' => 'om-5', 'voucher_number' => 'OM-ABSCHLAG',
            'document_kind' => DocumentKind::DownPayment->value, 'voucher_state' => 'open',
            'total_amount' => '238.00', 'open_amount' => '100.00']);
        $this->voucher(['external_id' => 'v9', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'open',
            'voucher_number' => 'LX-1', 'total_amount' => '50.00']);

        $filters = new DocumentFeedFilters(
            organizationId: (int) $this->organization->id,
            userId: (int) $this->admin->id,
            from: CarbonImmutable::parse('2026-01-01')->startOfDay(),
            to: CarbonImmutable::parse('2026-12-31')->endOfDay(),
            origin: DocumentOrigin::OrgaMax,
            sources: [
                'invoice' => true, 'quote' => true, 'voucher' => true,
                'incoming_einvoice' => true, 'expense' => true,
            ],
        );

        $rows = collect((new DocumentFeedQuery($filters))->paginate(30, 'date', 'desc')->items());

        $this->assertCount(1, $rows, 'Der Herkunftsfilter blendet Lexoffice aus.');
        $this->assertSame(DocumentKind::DownPayment->value, $rows->first()->kind);
        $this->assertEqualsWithDelta(100.0, (float) $rows->first()->open_amount, 0.001, 'Teilzahlung lässt den Rest offen.');
    }

    public function test_invoice_transferred_to_orgamax_appears_only_once(): void {
        Invoice::query()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'number' => 'RE/2026/2220',
            'status' => InvoiceStatus::Issued,
            'type' => Invoice::TYPE_INVOICE,
            'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => '2026-08-10',
            'currency' => 'EUR',
            'total' => '300.00',
        ]);
        $this->orgamaxVoucher(['external_id' => 'om-6', 'customer_id' => $this->customer->id,
            'voucher_number' => 'RE/2026/2220', 'voucher_state' => 'open',
            'total_amount' => '300.00', 'open_amount' => '300.00']);

        $rows = collect((new DocumentFeedQuery($this->filters()))->paginate(30, 'date', 'desc')->items())
            ->filter(fn (object $row): bool => $row->number === 'RE/2026/2220');

        $this->assertCount(1, $rows, 'Übergebene Rechnung darf nur einmal erscheinen.');
        $this->assertSame([DocumentOrigin::OrgaMax->value, 'voucher'], [$rows->first()->origin, $rows->first()->source_type], 'Extern führt.');
        $this->assertEqualsWithDelta(300.0, (new DocumentFeedQuery($this->filters()))->totals()[0]['revenue'], 0.001);
    }

    public function test_legacy_routes_redirect_into_the_feed(): void {
        $this->actingAs($this->admin)->get(route('invoices.index'))
            ->assertRedirect(route('billing.feed', ['tab' => 'outgoing']));
        $this->actingAs($this->admin)->get(route('quotes.index'))
            ->assertRedirect(route('billing.feed', ['tab' => 'quotes']));
        $this->actingAs($this->admin)->get(route('lexoffice.vouchers.index'))
            ->assertRedirect(route('billing.feed', ['origin' => 'lexoffice']));
    }

    /**
     * MVP-722 (Vollscan 2026-08-23, A13): Kennzahlen, Tab-Zähler und die
     * Gesamtzahl der Seite stammen aus EINER Aggregation. Vorher materialisierte
     * jede der drei Fragen die UNION erneut — vier Läufe je Seitenaufruf.
     */
    public function test_metrics_tab_counts_and_page_total_come_from_one_aggregation(): void {
        $this->voucher(['external_id' => 'v1', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'paid',
            'voucher_number' => 'RE/2026/9008', 'total_amount' => '1000.00']);
        $this->voucher(['external_id' => 'v2', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salescreditnote', 'voucher_status' => 'paid',
            'voucher_number' => 'GS/2026/0014', 'total_amount' => '100.00']);
        $this->voucher(['external_id' => 'v3', 'supplier_id' => $this->supplier->id,
            'voucher_type' => 'purchaseinvoice', 'voucher_status' => 'paid',
            'voucher_number' => 'ER-1', 'total_amount' => '39.15']);

        $feed = new DocumentFeedQuery($this->filters());

        $queries = 0;
        \Illuminate\Support\Facades\DB::listen(static function () use (&$queries): void {
            $queries++;
        });

        $page = $feed->paginate(30, 'date', 'desc');
        $totals = $feed->totals();
        $counts = $feed->tabCounts();

        $this->assertSame(2, $queries, 'Genau zwei Läufe: die Aggregation und die Seite selbst.');

        $this->assertSame(3, $page->total(), 'Die Gesamtzahl kommt aus der Aggregation, nicht aus einer Zähl-Abfrage.');
        $this->assertCount(3, $page->items());

        // Werte identisch zur früheren Drei-Abfragen-Variante.
        $this->assertEqualsWithDelta(900.0, $totals[0]['revenue'], 0.001);
        $this->assertEqualsWithDelta(39.15, $totals[0]['expense'], 0.001);
        $this->assertEqualsWithDelta(860.85, $totals[0]['balance'], 0.001);

        $this->assertSame(1, $counts['outgoing:invoice'] ?? 0);
        $this->assertSame(1, $counts['outgoing:credit_note'] ?? 0);
        $this->assertSame(1, $counts['incoming:invoice'] ?? 0);
        $this->assertSame(0, $counts['overdue']);
    }

    /** Ein Tab schränkt die Kennzahlen ein, die Tab-Zähler aber nicht. */
    public function test_tab_filter_narrows_metrics_but_not_the_tab_counters(): void {
        $this->voucher(['external_id' => 'v1', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'paid',
            'voucher_number' => 'RE/2026/9008', 'total_amount' => '1000.00']);
        $this->voucher(['external_id' => 'v3', 'supplier_id' => $this->supplier->id,
            'voucher_type' => 'purchaseinvoice', 'voucher_status' => 'paid',
            'voucher_number' => 'ER-1', 'total_amount' => '39.15']);

        $base = $this->filters();
        $outgoing = new DocumentFeedQuery(new DocumentFeedFilters(
            organizationId: $base->organizationId,
            userId: $base->userId,
            from: $base->from,
            to: $base->to,
            kinds: [DocumentKind::Invoice],
            directions: [DocumentDirection::Outgoing],
            sources: $base->sources,
        ));

        $totals = $outgoing->totals();
        $this->assertEqualsWithDelta(1000.0, $totals[0]['revenue'], 0.001);
        $this->assertEqualsWithDelta(0.0, $totals[0]['expense'], 0.001, 'Der Tab blendet die Eingangsrechnung aus.');
        $this->assertSame(1, $outgoing->paginate(30, 'date', 'desc')->total());

        $counts = $outgoing->tabCounts();
        $this->assertSame(1, $counts['outgoing:invoice'] ?? 0);
        $this->assertSame(1, $counts['incoming:invoice'] ?? 0, 'Tab-Zähler zählen über den Tab hinaus.');
    }

    /**
     * Gespiegelte Belege anderer Buchhaltungsprogramme (sevDesk …) tragen im
     * Feed dieselbe Zeilenart wie Lexoffice-Belege; ihr Link und ihre Mahnung
     * dürfen nie auf einen Lexoffice-Beleg mit gleicher ID zeigen (MVP-1041).
     */
    public function test_mirrored_voucher_of_another_program_never_links_to_lexoffice(): void {
        $lexoffice = $this->voucher(['external_id' => 'v-lex', 'customer_id' => $this->customer->id,
            'voucher_type' => 'salesinvoice', 'voucher_status' => 'open', 'voucher_number' => 'RE-LEX', 'total_amount' => '10.00']);
        $mirrored = (new \App\Models\Finance\AccountingVoucher)->forceFill([
            'id' => $lexoffice->id,
            'organization_id' => $this->organization->id, 'plugin_id' => DocumentOrigin::SevDesk->value, 'external_id' => 'sd-1',
            'customer_id' => $this->customer->id, 'voucher_type' => 'invoice', 'voucher_state' => 'open', 'direction' => 'outgoing',
            'document_kind' => 'invoice', 'voucher_number' => 'SD-OVERDUE', 'voucher_date' => '2026-02-01', 'due_date' => '2026-02-15',
            'total_amount' => '50.00', 'open_amount' => '50.00', 'currency' => 'EUR', 'archived' => false,
        ]);
        // Gleiche ID in beiden Tabellen — sonst fiele der Fehler nicht auf.
        $mirrored->save();

        $response = $this->actingAs($this->admin)->withSession($this->range())->get(route('billing.feed'));

        $response->assertOk()->assertSee('SD-OVERDUE')->assertSee('RE-LEX');
        $lexKey = \App\Support\Sqid::encode(LexofficeVoucher::class, (int) $lexoffice->id);
        // Der Lexoffice-Beleg selbst verlinkt einmal auf seine Vorschau, der sevDesk-Beleg nie.
        $this->assertSame(1, substr_count($response->getContent(), route('lexoffice.vouchers.preview', $lexKey)));
        $this->assertStringNotContainsString(route('lexoffice.vouchers.dunning', $lexKey), $response->getContent());
    }

    /** @return array<string, string> */
    private function range(): array {
        return [
            'ui.daterange.preset' => 'custom',
            'ui.daterange.from' => '2026-01-01',
            'ui.daterange.to' => '2026-12-31',
        ];
    }
}
