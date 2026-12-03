<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LocalDayWriteTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\Asset\{AssetOwnership, MaintenanceIntervalKind};
use App\Enums\Finance\MandateStatus;
use App\Enums\Invoicing\InvoiceStatus;
use App\Enums\Numbering\NumberScope;
use App\Enums\Protocol\ProtocolType;
use App\Enums\TimeEntry\TimeEntryKind;
use App\Enums\WorkQueue\{WorkItemDueFilter, WorkItemUrgency};
use App\Http\Requests\Disposal\SaveDataMediaTreatmentRequest;
use App\Http\Requests\Finance\SaveSepaMandateRequest;
use App\Models\Asset\{Asset, MaintenancePlan};
use App\Models\Calendar\EventParticipant;
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Finance\{CashRegister, SepaMandate};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Models\Project\Project;
use App\Models\Protocol\Protocol;
use App\Models\Safety\MedicalCheckup;
use App\Models\Time\{TimeEntry, Timesheet};
use App\Services\Asset\MaintenancePlanService;
use App\Services\Invoicing\{BillableTimeAggregator, InvoiceGenerator, InvoiceIssueService, InvoiceSettlement, QuoteService};
use App\Services\Numbering\NumberSequenceService;
use App\Services\Timekeeping\TimeEntryEditPolicy;
use App\Services\UI\DateRangeContext;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Carbon, Collection};
use Illuminate\Support\Facades\Validator;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Anzeige, Vorbelegung und geschriebenes Datum nach dem Ortstag (MVP-1941), kurz nach Mitternacht gemessen: im Sommer
 * um 22:30 Uhr UTC (Berlin: 00:30 am 11. Juli), im Winter um 23:30 Uhr UTC (Berlin: 00:30 am Neujahrstag).
 */
final class LocalDayWriteTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SUMMER = '2027-07-10 22:30:00';

    private const string WINTER = '2027-12-31 23:30:00';

    private User $admin;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-01 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->admin = $this->orgAdmin();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'currency' => 'EUR', 'payment_terms_days' => 14]);
    }

    public function test_the_local_day_of_a_point_in_time(): void {
        $this->assertSame('2027-07-11 00:00:00 UTC', Tz::day(Carbon::parse(self::SUMMER))->format('Y-m-d H:i:s e'));
        $this->assertSame('2028-01-01', Tz::day(CarbonImmutable::parse(self::WINTER))->toDateString());
        $this->assertSame('2027-07-10', Tz::day(Carbon::parse(self::SUMMER), new Organization(['timezone' => 'America/New_York']))->toDateString());
        $at = Carbon::parse(self::SUMMER);
        Tz::day($at);
        $this->assertSame(self::SUMMER, $at->toDateTimeString(), 'Der übergebene Zeitpunkt bleibt, wie er ist.');
    }

    /** Nummer und Belegdatum tragen denselben Tag — in der Neujahrsnacht also dasselbe Jahr. */
    public function test_number_and_date_share_the_local_day(): void {
        $this->travelTo(self::WINTER);

        $numbers = app(NumberSequenceService::class);
        $this->assertStringContainsString('2028', $numbers->next($this->organization->id, NumberScope::Quote));
        $this->assertStringContainsString('2028', $numbers->next($this->organization, NumberScope::Contract));
        $this->assertStringContainsString('2028', $numbers->peekNext($this->organization, NumberScope::Invoice));
        // Eine Organisation in New York ist noch im alten Jahr, auch wenn eine andere gebunden ist.
        $west = Organization::factory()->create(['timezone' => 'America/New_York']);
        $this->assertStringContainsString('2027', $numbers->next($west->id, NumberScope::Quote));

        $invoice = app(InvoiceGenerator::class)->emptyDraft($this->customer);
        $invoice->items()->create(['organization_id' => $this->organization->id, 'description' => 'Leistung', 'quantity' => '1', 'unit' => 'h', 'unit_price' => '100.00', 'position' => 1]);
        app(InvoiceIssueService::class)->issue($invoice->refresh());
        $invoice->refresh();

        $this->assertStringContainsString('2028', (string) $invoice->number);
        $this->assertSame(['2028-01-01', '2028-01-15', '2028-01-01'], [$invoice->issued_on?->toDateString(), $invoice->due_on?->toDateString(), $invoice->tax_context['resolved_on'] ?? null]);
    }

    public function test_dates_written_at_night_carry_the_local_day(): void {
        $invoice = Invoice::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'status' => InvoiceStatus::Issued, 'issued_on' => '2027-07-01', 'due_on' => '2027-07-15', 'subtotal' => '0.00', 'tax_amount' => '0.00', 'total' => '0.00']);
        $asset = Asset::factory()->create(['organization_id' => $this->organization->id]);
        $plan = MaintenancePlan::factory()->create(['organization_id' => $this->organization->id, 'asset_id' => $asset->id, 'subject_id' => $asset->id, 'interval_kind' => MaintenanceIntervalKind::Days->value, 'interval_value' => 10, 'next_due_on' => '2027-07-11']);

        $this->travelTo(self::SUMMER);
        app(InvoiceSettlement::class)->sync($invoice);
        app(MaintenancePlanService::class)->markCompleted($plan, $this->admin);

        $this->assertSame('2027-07-11', $invoice->refresh()->paid_on?->toDateString());
        $this->assertSame('2027-07-21', $plan->refresh()->next_due_on?->toDateString());
        $this->assertSame('2027-08-10', QuoteService::defaultValidUntil()->toDateString());
    }

    /** Eine Buchung um 00:30 Uhr steht mit ihrem Ortstag auf der Rechnung, nicht mit dem Vortag. */
    public function test_the_service_date_of_a_night_entry(): void {
        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        $entry = TimeEntry::factory()->create([
            'organization_id' => $this->organization->id, 'project_id' => $project->id, 'user_id' => $this->admin->id, 'kind' => TimeEntryKind::Work->value,
            'date' => '2027-07-11', 'started_at' => self::SUMMER, 'ended_at' => '2027-07-10 23:30:00', 'minutes' => 60,
        ]);

        $block = app(BillableTimeAggregator::class)->aggregate(new Collection([$entry->refresh()]), $this->organization)->first();

        $this->assertSame(['2027-07-11', '2027-07-11'], [$block?->firstStart?->toDateString(), $block?->lastEnd?->toDateString()]);
    }

    public function test_the_today_page_and_the_global_range_show_the_local_day(): void {
        foreach ([self::SUMMER => '2027-07-11', self::WINTER => '2028-01-01'] as $now => $day) {
            $this->travelTo($now);
            $response = $this->actingAs($this->admin)->get(route('today.show', ['date' => null]))->assertOk();
            $this->assertSame($day, $response->viewData('day')->toDateString());
            $this->assertTrue($response->viewData('isToday'));

            $range = app(DateRangeContext::class);
            $range->set(DateRangeContext::PRESET_TODAY);
            $this->assertSame($day, $range->current()['from']->toDateString());
            $range->set(DateRangeContext::PRESET_THIS_MONTH);
            $this->assertSame(substr($day, 0, 8) . '01', $range->current()['from']->toDateString());
        }
    }

    public function test_a_stopwatch_started_at_night_lands_on_the_sheet_of_the_local_day(): void {
        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        $this->travelTo(self::SUMMER);

        $this->actingAs($this->admin)->post(route('stopwatch.start'), ['project_id' => $project->sqid])->assertSessionHasNoErrors();

        $entry = TimeEntry::query()->latest('id')->firstOrFail();
        $this->assertSame(['2027-07-11', '2027-07-11'], [$entry->date?->toDateString(), Timesheet::query()->findOrFail($entry->timesheet_id)->work_date->toDateString()]);
    }

    /** Die Vorbelegung nennt heute, und die Prüfung nimmt es an. */
    public function test_a_dialog_offers_today_and_accepts_it(): void {
        $register = CashRegister::query()->create(['organization_id' => $this->organization->id, 'name' => 'Barkasse', 'currency' => 'EUR', 'opening_balance' => '0.00', 'opened_on' => '2027-07-01']);
        $this->travelTo(self::SUMMER);

        $this->actingAs($this->admin)->get(route('cash-registers.close-form', $register))->assertOk()->assertSee('value="2027-07-11"', false);
        $this->actingAs($this->admin)->post(route('cash-registers.close', $register), ['closing_date' => '2027-07-11', 'counted_balance' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('cash-registers.close', $register), ['closing_date' => '2027-07-12', 'counted_balance' => '0'])->assertSessionHasErrors('closing_date');

        $rules = ['signed_on' => (new SaveSepaMandateRequest)->rules()['signed_on']];
        $this->assertTrue(Validator::make(['signed_on' => '2027-07-11'], $rules)->passes());
        $this->assertFalse(Validator::make(['signed_on' => '2027-07-12'], $rules)->passes());
    }

    /** Die PHP-Gegenstücke der Fristen: am Tag selbst noch nicht vorbei, kurz nach Mitternacht schon. */
    public function test_deadlines_in_php_follow_the_local_day(): void {
        $checkup = new MedicalCheckup;
        $checkup->forceFill(['next_due_on' => '2027-07-10']);
        $document = new Document;
        $document->forceFill(['valid_until' => '2027-07-10', 'status' => 'active']);
        $participant = new EventParticipant;
        $participant->forceFill(['certificate_issued_at' => '2026-07-10', 'certificate_expires_at' => '2027-07-10']);
        $mandate = new SepaMandate;
        $mandate->forceFill(['status' => MandateStatus::Active->value, 'signed_on' => '2024-07-10']);
        $entry = new TimeEntry;
        $entry->forceFill(['date' => '2027-07-03']);
        $policy = app(TimeEntryEditPolicy::class);
        config(['timesheet.edit_window.days' => 7]);
        $state = fn (): array => [$checkup->isDueOverdue(), $document->isExpired(), $participant->hasValidCertificate(), $mandate->isUsable(), $policy->isWithinWindow($entry)];

        $this->travelTo('2027-07-10 12:00:00');
        $this->assertSame([false, false, true, true, true], $state(), 'Am 10. selbst gilt alles noch.');
        $this->travelTo(self::SUMMER);
        $this->assertSame([true, true, false, false, false], $state(), 'Am 11. nachts ist der 10. vorbei.');
    }

    /** Zeitfelder: Vorbelegt und eingegeben wird Ortszeit, gespeichert UTC. */
    public function test_time_inputs_are_local_time(): void {
        $asset = Asset::factory()->create(['organization_id' => $this->organization->id, 'owned_by' => AssetOwnership::Organization->value]);
        $this->travelTo(self::SUMMER);
        $this->actingAs($this->admin)->post(route('protocols.store'), [
            'subject_kind' => 'asset', 'subject_id' => $asset->id, 'type' => ProtocolType::Service->value, 'title' => 'Nachtdienst', 'occurred_at' => '2027-07-11T00:30',
        ])->assertSessionHasNoErrors();

        $protocol = Protocol::query()->latest('id')->firstOrFail();
        $this->assertSame(self::SUMMER, $protocol->occurred_at?->toDateTimeString());
        $this->actingAs($this->admin)->get(route('protocols.edit', $protocol))->assertOk()->assertSee('value="2027-07-11T00:30"', false);

        $request = SaveDataMediaTreatmentRequest::create('/', 'POST', ['treated_at' => '2027-07-11T00:30']);
        $treatedAt = (fn (): mixed => [$this->prepareForValidation(), $this->input('treated_at')][1])->call($request);
        $this->assertSame(self::SUMMER, $treatedAt);
    }

    /** Arbeitsvorrat: Es zählt der Kalendertag, für Daten wie für Zeitpunkte in Ortszeit. */
    public function test_the_work_queue_counts_calendar_days(): void {
        $this->travelTo(self::SUMMER);
        $now = Tz::now();

        $this->assertSame(WorkItemUrgency::Overdue, WorkItemUrgency::for(CarbonImmutable::parse('2027-07-10'), $now));
        $this->assertSame(WorkItemUrgency::DueSoon, WorkItemUrgency::for(CarbonImmutable::parse('2027-07-11'), $now));
        $this->assertTrue(WorkItemDueFilter::Today->matches(CarbonImmutable::parse('2027-07-11'), $now));
        $this->assertTrue(WorkItemDueFilter::Today->matches(CarbonImmutable::parse('2027-07-10 22:10:00')->setTimezone('Europe/Berlin'), $now));
        $this->assertTrue(WorkItemDueFilter::Overdue->matches(CarbonImmutable::parse('2027-07-10 21:50:00')->setTimezone('Europe/Berlin'), $now));
        // Westlich von UTC: Ein reines Datum bleibt dieser Tag.
        $west = CarbonImmutable::now('America/New_York');
        $this->assertSame('2027-07-10', $west->toDateString());
        $this->assertTrue(WorkItemDueFilter::Today->matches(CarbonImmutable::parse('2027-07-10'), $west));
    }
}
