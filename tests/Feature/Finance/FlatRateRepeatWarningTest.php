<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FlatRateRepeatWarningTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Finance\{BillingMode, TransferChannel, TransferStatus, TransferTarget};
use App\Enums\Project\ProjectStatus;
use App\Enums\TimeEntry\TimeEntryKind;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Finance\BillingTransfer;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\TimeEntry;
use App\Services\Finance\{BillingPositionBuilder, BillingTransferService};
use App\Services\Invoicing\InvoiceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1850: Die Pauschale gilt je Auftrag und Abrechnung. Kommen zu einem
 * schon abgerechneten Auftrag Zeiten nach, entsteht erneut eine Pauschale —
 * die Vorschau des Rechnungslaufs und die Übergabe warnen davor, sperren
 * aber nicht.
 */
final class FlatRateRepeatWarningTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array PERIOD = ['from' => '2030-04-01', 'to' => '2030-04-30'];

    private User $accountant;

    private Customer $customer;

    private Project $project;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->travelTo('2030-04-20');
        $this->accountant = $this->orgAdmin(['hourly_rate' => null]);
        $this->actingAs($this->accountant);
        $this->customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'hourly_rate' => '90.00',
            'currency' => 'EUR',
            'billing_mode' => BillingMode::Workdiary,
        ]);
        $this->project = Project::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'name' => 'Heizungswartung',
            'status' => ProjectStatus::Active->value,
            'hourly_rate' => null,
            'is_default' => false,
        ]);
    }

    public function test_first_run_of_an_order_has_no_warning(): void {
        $this->flatRule();
        $order = $this->order('Wartung Kessel 2');
        $this->entry($order, '2030-04-02 08:00', '2030-04-02 09:00');
        $this->entry($order, '2030-04-03 08:00', '2030-04-03 09:00');

        $preview = app(InvoiceGenerator::class)->previewTimeEntries($this->customer, null, self::PERIOD);

        $this->assertSame([], $preview['warnings']['flat_repeats']);
        $this->assertCount(1, $preview['lines']);
    }

    public function test_late_time_of_a_billed_order_warns_in_the_preview_and_stays_billable(): void {
        $this->flatRule();
        $order = $this->order('Wartung Kessel 2');
        $this->entry($order, '2030-04-02 08:00', '2030-04-02 09:00');
        $generator = app(InvoiceGenerator::class);
        $generator->fromTimeEntries($this->customer, null, self::PERIOD);
        $late = $this->entry($order, '2030-04-10 08:00', '2030-04-10 08:30');

        $preview = $generator->previewTimeEntries($this->customer, null, self::PERIOD);

        $this->assertSame(['Wartung Kessel 2'], $preview['warnings']['flat_repeats']);
        // Die Regel bleibt: Der Nachzügler ergibt wieder eine Pauschale zum vollen Preis.
        $this->assertCount(1, $preview['lines']);
        $this->assertTrue($preview['lines'][0]['flat']);
        $this->assertSame(250.0, $preview['lines'][0]['amount']);
        $this->assertSame([(int) $late->id], $preview['lines'][0]['entry_ids']);

        $this->post(route('invoices.preview'), ['customer_id' => $this->customer->sqid, 'from' => '2030-04-01', 'to' => '2030-04-30'])
            ->assertOk()
            ->assertSee(trans_choice('invoicing.flat_repeat.preview', 1, ['count' => 1, 'orders' => 'Wartung Kessel 2']));

        $invoice = $generator->fromTimeEntries($this->customer, null, self::PERIOD);
        $this->assertEqualsWithDelta(250.0, $invoice->items()->firstOrFail()->netAmount()->toFloat(), 0.001);
    }

    public function test_other_orders_and_times_without_order_do_not_warn(): void {
        $this->flatRule();
        $this->entry($this->order('Wartung Kessel 1'), '2030-04-02 08:00', '2030-04-02 09:00');
        $this->entry(null, '2030-04-02 10:00', '2030-04-02 11:00');
        $generator = app(InvoiceGenerator::class);
        $generator->fromTimeEntries($this->customer, null, self::PERIOD);
        $this->entry($this->order('Wartung Kessel 2'), '2030-04-10 08:00', '2030-04-10 09:00');
        $this->entry(null, '2030-04-11 10:00', '2030-04-11 11:00');

        $preview = $generator->previewTimeEntries($this->customer, null, self::PERIOD);

        $this->assertSame([], $preview['warnings']['flat_repeats']);
        $this->assertCount(2, $preview['lines']);
    }

    public function test_billed_times_of_another_activity_kind_do_not_warn(): void {
        $this->flatRule();
        $order = $this->order('Wartung Kessel 2');
        $this->entry($order, '2030-04-02 08:00', '2030-04-02 09:00', TimeEntryKind::Travel);
        $generator = app(InvoiceGenerator::class);
        $generator->fromTimeEntries($this->customer, null, self::PERIOD);
        $this->entry($order, '2030-04-10 08:00', '2030-04-10 09:00');

        $this->assertSame([], $generator->previewTimeEntries($this->customer, null, self::PERIOD)['warnings']['flat_repeats']);
    }

    public function test_hourly_service_bills_late_times_without_warning(): void {
        $this->flatRule(unit: 'Std.', price: null);
        $order = $this->order('Wartung Kessel 2');
        $this->entry($order, '2030-04-02 08:00', '2030-04-02 09:00');
        $generator = app(InvoiceGenerator::class);
        $generator->fromTimeEntries($this->customer, null, self::PERIOD);
        $this->entry($order, '2030-04-10 08:00', '2030-04-10 09:00');

        $this->assertSame([], $generator->previewTimeEntries($this->customer, null, self::PERIOD)['warnings']['flat_repeats']);
    }

    public function test_transfer_names_the_order_and_can_still_be_confirmed(): void {
        $this->flatRule();
        $order = $this->order('Wartung Kessel 2');
        $this->entry($order, '2030-04-02 08:00', '2030-04-02 09:00');
        app(InvoiceGenerator::class)->fromTimeEntries($this->customer, null, self::PERIOD);
        $this->entry($order, '2030-04-10 08:00', '2030-04-10 08:30');
        $transfer = $this->transfer();
        $warning = trans_choice('invoicing.flat_repeat.transfer', 1, ['count' => 1, 'orders' => 'Wartung Kessel 2']);

        $this->assertSame(['Wartung Kessel 2'], app(BillingPositionBuilder::class)->repeatedFlatRateOrders($transfer));
        $this->get(route('finance.transfers.show', $transfer))->assertOk()
            ->assertSee(__('invoicing.flat_repeat.title'))
            ->assertSee($warning);

        $this->post(route('finance.transfers.confirm', $transfer))->assertSessionHas('warning', static fn (mixed $value): bool => str_contains((string) $value, $warning));
        $this->assertSame(TransferStatus::Confirmed, $transfer->refresh()->status);
        $this->assertSame(250.0, (float) $transfer->positions()->firstOrFail()->amount);
    }

    public function test_transfer_without_billed_times_shows_no_warning(): void {
        $this->flatRule();
        $this->entry($this->order('Wartung Kessel 2'), '2030-04-02 08:00', '2030-04-02 09:00');
        $transfer = $this->transfer();

        $this->assertSame([], app(BillingPositionBuilder::class)->repeatedFlatRateOrders($transfer));
        $this->get(route('finance.transfers.show', $transfer))->assertOk()
            ->assertDontSee(__('invoicing.flat_repeat.title'));
    }

    private function flatRule(string $unit = 'Pauschale', ?float $price = 250.0): void {
        $this->project->billingRules()->create([
            'organization_id' => $this->organization->id,
            'applies_to_kind' => null,
            'item_type' => 'service',
            'unit_name' => $unit,
            'net_unit_price' => $price,
        ]);
    }

    private function order(string $title): DiaryEntry {
        return DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->accountant->id,
            'project_id' => $this->project->id,
            'customer_id' => $this->customer->id,
            'title' => $title,
        ]);
    }

    private function entry(?DiaryEntry $order, string $start, string $end, TimeEntryKind $kind = TimeEntryKind::Work): TimeEntry {
        $from = CarbonImmutable::parse($start);
        $to = CarbonImmutable::parse($end);

        return TimeEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'project_id' => $this->project->id,
            'diary_entry_id' => $order?->id,
            'user_id' => $this->accountant->id,
            'date' => $from->toDateString(),
            'started_at' => $from,
            'ended_at' => $to,
            'minutes' => (int) $from->diffInMinutes($to),
            'kind' => $kind->value,
            'billable' => true,
            'exported' => false,
            'description' => 'Kessel geprüft',
        ]);
    }

    private function transfer(): BillingTransfer {
        return app(BillingTransferService::class)->createDraft(
            $this->customer,
            TransferChannel::Time,
            TransferTarget::File,
            self::PERIOD,
            null,
            $this->accountant,
        );
    }
}
