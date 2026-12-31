<?php
/*
 * Created on   : Thu Dec 31 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TransferPoolTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Finance;

use App\Enums\Finance\{TransferChannel, TransferStatus, TransferTarget};
use App\Enums\Project\ProjectStatus;
use App\Enums\TimeEntry\TimeEntryKind;
use App\Models\Customer\Customer;
use App\Models\Finance\BillingTransfer;
use App\Models\Material\MaterialUsage;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\{TimeEntry, Timesheet};
use App\Services\Finance\{BillingTransferService, TransferPool};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\{BuildsPolicyActors, WithGlobalDateRange, WithOrganization};
use Tests\TestCase;

/**
 * Übergabe-Vorrat und Sammelanlage (MVP-2123–2126): der Vorrat zählt, was ein
 * Entwurf bekäme; die Sammelanlage legt je Kunde und Kanal einen Entwurf an;
 * „Offene Zeiten“ führt zur Übergabe und kennzeichnet gehaltene Zeiten.
 */
class TransferPoolTest extends TestCase {
    use BuildsPolicyActors;
    use RefreshDatabase;
    use WithGlobalDateRange;
    use WithOrganization;

    private User $accountant;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->session($this->dateRangeSession('2030-04-01', '2030-04-30'));
        $this->accountant = User::factory()->buchhaltung()->create(['organization_id' => $this->organization->id]);
    }

    /** @return array{0: Customer, 1: Project} */
    private function customerWithProject(string $name): array {
        $customer = Customer::create([
            'organization_id' => $this->organization->id,
            'name' => $name,
            'currency' => 'EUR',
            'hourly_rate' => '90.00',
            'created_by' => $this->accountant->id,
        ]);
        $project = Project::create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'name' => 'Projekt ' . $name,
            'status' => ProjectStatus::Active->value,
            'created_by' => $this->accountant->id,
        ]);

        return [$customer, $project];
    }

    /** @param array<string, mixed> $overrides */
    private function timeEntry(Project $project, array $overrides = []): TimeEntry {
        return TimeEntry::create(array_merge([
            'organization_id' => $this->organization->id,
            'project_id' => $project->id,
            'user_id' => $this->accountant->id,
            'date' => '2030-04-10',
            'minutes' => 120,
            'kind' => TimeEntryKind::Work->value,
            'billable' => true,
            'exported' => false,
            'hourly_rate' => '90.00',
        ], $overrides));
    }

    private function materialUsage(Project $project, string $workDate = '2030-04-12'): MaterialUsage {
        $timesheet = Timesheet::create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->accountant->id,
            'project_id' => $project->id,
            'work_date' => $workDate,
            'kind' => \App\Enums\Timesheet\TimesheetKind::Project,
            'status' => \App\Enums\Timesheet\TimesheetStatus::Draft,
        ]);

        return MaterialUsage::create([
            'organization_id' => $this->organization->id,
            'timesheet_id' => $timesheet->id,
            'description' => 'Kabel',
            'quantity' => '3.000',
            'unit' => 'Stk',
            'unit_price' => '10.0000',
            'billed' => false,
        ]);
    }

    /** @return array<string, array<string, mixed>> Zeilen des Vorrats nach „Kunde:Kanal“ */
    private function poolRows(array $query = []): array {
        $response = $this->actingAs($this->accountant)
            ->get(route('finance.transfers.index', array_merge(['view' => 'pool'], $query)))
            ->assertOk();
        $rows = [];
        foreach ($response->viewData('pool')['rows'] as $row) {
            $rows[$row['customer']->name . ':' . $row['channel']->value] = $row;
        }

        return $rows;
    }

    public function test_pool_lists_only_customers_with_open_positions(): void {
        [, $openProject] = $this->customerWithProject('Nordwind');
        [, $billedProject] = $this->customerWithProject('Südhang');
        $this->customerWithProject('Leerlauf');
        $this->timeEntry($openProject);
        $this->timeEntry($openProject, ['billable' => false]);
        $this->timeEntry($billedProject, ['exported' => true]);
        $this->materialUsage($openProject);

        $rows = $this->poolRows();

        $this->assertSame(['Nordwind:material', 'Nordwind:time'], array_keys($rows));
        $this->assertSame(1, $rows['Nordwind:time']['count']);
        $this->assertSame(2.0, $rows['Nordwind:time']['quantity']);
        $this->assertSame(1, $rows['Nordwind:material']['count']);
        $this->assertSame(30.0, $rows['Nordwind:material']['amount']);
        $this->assertTrue($rows['Nordwind:time']['selectable']);
    }

    public function test_pool_counts_what_a_draft_collects(): void {
        [$customer, $project] = $this->customerWithProject('Nordwind');
        $this->timeEntry($project);
        $this->timeEntry($project, ['date' => '2030-04-11']);
        $this->materialUsage($project);
        // Eine bestätigte Übergabe hält ihre Quellen: Die dritte Zeit zählt nicht mehr.
        $held = $this->timeEntry($project, ['date' => '2030-04-12']);
        $service = app(BillingTransferService::class);
        $service->confirm($service->createDraft($customer, TransferChannel::Time, TransferTarget::File, [], [(int) $held->id], $this->accountant), $this->accountant);

        $rows = $this->poolRows();
        $period = ['from' => '2030-04-01', 'to' => '2030-04-30'];

        foreach ([TransferChannel::Time, TransferChannel::Material] as $channel) {
            $draft = $service->createDraft($customer, $channel, TransferTarget::File, $period, null, $this->accountant);
            $this->assertSame($draft->position_count, $rows['Nordwind:' . $channel->value]['count'], $channel->value);
        }
        $this->assertSame(2, $rows['Nordwind:time']['count']);
    }

    public function test_pool_follows_the_header_period_and_reports_what_lies_outside(): void {
        [, $project] = $this->customerWithProject('Nordwind');
        $this->timeEntry($project);
        $this->timeEntry($project, ['date' => '2030-02-03']);

        $response = $this->actingAs($this->accountant)->get(route('finance.transfers.index', ['view' => 'pool']))->assertOk();
        $this->assertSame(1, $response->viewData('pool')['rows'][0]['count']);
        $this->assertSame(1, $response->viewData('pool')['outside']);

        $all = $this->actingAs($this->accountant)->get(route('finance.transfers.index', ['view' => 'pool', 'all' => 1]))->assertOk();
        $this->assertSame(2, $all->viewData('pool')['rows'][0]['count']);
        $this->assertSame(0, $all->viewData('pool')['outside']);
        $this->assertSame('2030-02-03', $all->viewData('pool')['rows'][0]['oldest']->toDateString());
    }

    public function test_bulk_store_creates_one_draft_per_customer_and_channel(): void {
        [$first, $firstProject] = $this->customerWithProject('Nordwind');
        [$second, $secondProject] = $this->customerWithProject('Südhang');
        $this->timeEntry($firstProject);
        $this->timeEntry($firstProject, ['date' => '2030-02-03']);
        $this->materialUsage($firstProject);
        $this->timeEntry($secondProject);

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.bulk-store'), [
                'ids' => [$first->sqid . ':time', $first->sqid . ':material', $second->sqid . ':time'],
                'from' => '2030-04-01',
                'to' => '2030-04-30',
            ])
            ->assertRedirect(route('finance.transfers.index', ['status' => 'draft']))
            ->assertSessionHas('success');

        $drafts = BillingTransfer::query()->orderBy('id')->get();
        $this->assertCount(3, $drafts);
        $this->assertTrue($drafts->every(fn (BillingTransfer $t): bool => $t->status === TransferStatus::Draft));
        // Der Zeitraum des Vorrats grenzt die Quellen ein: die Zeit aus dem Februar bleibt offen.
        $time = $drafts->first(fn (BillingTransfer $t): bool => $t->customer_id === $first->id && $t->channel === TransferChannel::Time);
        $this->assertSame(1, $time->position_count);
        $this->assertSame('2030-04-30', $time->period_to->toDateString());
    }

    public function test_bulk_store_skips_customers_with_an_open_draft(): void {
        [$customer, $project] = $this->customerWithProject('Nordwind');
        $this->timeEntry($project);
        app(BillingTransferService::class)->createDraft($customer, TransferChannel::Time, TransferTarget::File, [], null, $this->accountant);

        $rows = $this->poolRows();
        $this->assertFalse($rows['Nordwind:time']['selectable']);
        $this->assertNotNull($rows['Nordwind:time']['draft']);

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.bulk-store'), ['ids' => [$customer->sqid . ':time']])
            ->assertRedirect(route('finance.transfers.index', ['view' => 'pool']))
            ->assertSessionHas('warning');

        $this->assertSame(1, BillingTransfer::query()->count());
    }

    public function test_bulk_store_requires_the_channel_permission(): void {
        [$customer, $project] = $this->customerWithProject('Nordwind');
        $this->timeEntry($project);
        // Geschäftsführung sieht die Übergaben, darf aber keinen Kanal übergeben.
        $viewer = User::factory()->geschaeftsfuehrung()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($viewer)->get(route('finance.transfers.index', ['view' => 'pool']))->assertOk();
        $this->actingAs($viewer)
            ->post(route('finance.transfers.bulk-store'), ['ids' => [$customer->sqid . ':time']])
            ->assertForbidden();
        $this->assertSame(0, BillingTransfer::query()->count());
    }

    public function test_bulk_store_ignores_customers_of_another_organization(): void {
        $foreign = Customer::factory()->create(['organization_id' => \App\Models\Platform\Organization::factory()->create()->id]);

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.bulk-store'), ['ids' => [$foreign->sqid . ':time']])
            ->assertRedirect(route('finance.transfers.index', ['view' => 'pool']));

        $this->assertSame(0, BillingTransfer::query()->withoutGlobalScopes()->count());
    }

    public function test_create_dialog_shows_open_counts_and_takes_the_prefill(): void {
        [$customer, $project] = $this->customerWithProject('Nordwind');
        $this->customerWithProject('Leerlauf');
        $this->timeEntry($project);
        $this->timeEntry($project, ['date' => '2030-02-03']);

        $this->actingAs($this->accountant)
            ->get(route('finance.transfers.create', ['customer' => $customer->sqid, 'channel' => 'material', 'from' => '2030-04-01', 'to' => '2030-04-30']))
            ->assertOk()
            ->assertViewHas('openCounts', [$customer->id => ['time' => 2]])
            ->assertViewHas('prefill', ['channel' => 'material', 'from' => '2030-04-01', 'to' => '2030-04-30'])
            ->assertSeeInOrder([__('finance.pool.dialog.with_open'), 'Nordwind', __('finance.pool.dialog.without_open'), 'Leerlauf']);
    }

    public function test_open_times_lead_to_the_transfer_and_mark_held_entries(): void {
        [$customer, $project] = $this->customerWithProject('Nordwind');
        $this->timeEntry($project);
        $held = $this->timeEntry($project, ['date' => '2030-04-11']);
        $service = app(BillingTransferService::class);
        $transfer = $service->confirm($service->createDraft($customer, TransferChannel::Time, TransferTarget::File, [], [(int) $held->id], $this->accountant), $this->accountant);

        $response = $this->actingAs($this->accountant)
            ->get(route('finance.open-times.index', ['customer' => $customer->sqid]))
            ->assertOk()
            ->assertSee(__('finance.open_times.badge.in_transfer'))
            ->assertSee(route('finance.transfers.show', $transfer), false);

        $this->assertSame([(int) $held->id], array_keys($response->viewData('heldByTransfer')));
        $this->assertSame(['channel' => 'time', 'from' => '2030-04-01', 'to' => '2030-04-30'], $response->viewData('transferQuery'));
        $response->assertSee(e(route('finance.transfers.create', ['channel' => 'time', 'from' => '2030-04-01', 'to' => '2030-04-30', 'customer' => $customer->sqid])), false);

        $this->actingAs($this->accountant)
            ->get(route('finance.transfers.show', $transfer))
            ->assertOk()
            ->assertSee(e(route('finance.open-times.index', ['customer' => $customer->sqid, 'all' => 1])), false);
    }

    public function test_pool_leaves_out_what_a_confirmed_transfer_holds(): void {
        [$customer, $project] = $this->customerWithProject('Nordwind');
        $this->timeEntry($project);
        $service = app(BillingTransferService::class);
        $service->confirm($service->createDraft($customer, TransferChannel::Time, TransferTarget::File, [], null, $this->accountant), $this->accountant);

        $this->assertSame([], app(TransferPool::class)->rows(TransferPool::CHANNELS));
    }

    public function test_pool_filters_by_the_target_of_the_billing_route(): void {
        [$external, $externalProject] = $this->customerWithProject('Nordwind');
        [, $localProject] = $this->customerWithProject('Südhang');
        $external->forceFill(['billing_mode' => \App\Enums\Finance\BillingMode::Lexoffice->value])->save();
        $this->timeEntry($externalProject);
        $this->timeEntry($localProject);

        $this->assertSame(['Nordwind:time', 'Südhang:time'], array_keys($this->poolRows()));
        $this->assertSame(['Nordwind:time'], array_keys($this->poolRows(['target' => TransferTarget::Lexoffice->value])));
        $this->assertSame(['Südhang:time'], array_keys($this->poolRows(['target' => TransferTarget::File->value])));
    }

    public function test_time_of_a_ledger_managed_customer_never_goes_into_a_transfer(): void {
        [$customer, $project] = $this->customerWithProject('Nordwind');
        \App\Models\Billing\CustomerBillingAgreement::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'mode' => 'account',
            'active' => true,
        ]);
        $this->timeEntry($project);
        $this->materialUsage($project);

        $this->assertSame(['Nordwind:material'], array_keys($this->poolRows()));

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.store'), ['customer_id' => $customer->sqid, 'channel' => 'time', 'target' => 'file'])
            ->assertSessionHasErrors(['from' => __('finance.error.ledger_managed')]);
        $this->assertSame(0, BillingTransfer::query()->count());

        $material = app(BillingTransferService::class)->createDraft($customer->fresh(), TransferChannel::Material, TransferTarget::File, [], null, $this->accountant);
        $this->assertSame(1, $material->position_count);
    }

    public function test_selected_open_times_become_one_draft_per_customer(): void {
        [$first, $firstProject] = $this->customerWithProject('Nordwind');
        [$second, $secondProject] = $this->customerWithProject('Südhang');
        $picked = $this->timeEntry($firstProject);
        $this->timeEntry($firstProject, ['date' => '2030-04-11']);
        $other = $this->timeEntry($secondProject);
        $nonBillable = $this->timeEntry($secondProject, ['billable' => false]);

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.from-entries'), ['ids' => [$picked->sqid, $other->sqid, $nonBillable->sqid]])
            ->assertRedirect(route('finance.transfers.index', ['status' => 'draft']));

        $drafts = BillingTransfer::query()->with('items')->orderBy('customer_id')->get();
        $this->assertSame([$first->id, $second->id], $drafts->pluck('customer_id')->all());
        $this->assertSame([(int) $picked->id], $drafts[0]->items->pluck('source_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame([(int) $other->id], $drafts[1]->items->pluck('source_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertNull($drafts[0]->period_from);
    }

    public function test_a_selection_of_one_customer_opens_its_draft(): void {
        [, $project] = $this->customerWithProject('Nordwind');
        $picked = $this->timeEntry($project);

        $response = $this->actingAs($this->accountant)->post(route('finance.transfers.from-entries'), ['ids' => [$picked->sqid]]);

        $response->assertRedirect(route('finance.transfers.show', BillingTransfer::query()->sole()));

        // Die Liste bietet die Auswahl an; ohne Kanalrecht gibt es sie nicht.
        $this->actingAs($this->accountant)->get(route('finance.open-times.index', ['all' => 1]))
            ->assertOk()->assertSee(__('finance.pool.action.transfer_selected'));
        $viewer = User::factory()->geschaeftsfuehrung()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($viewer)->post(route('finance.transfers.from-entries'), ['ids' => [$picked->sqid]])->assertForbidden();
    }

    public function test_bulk_confirm_confirms_drafts_and_leaves_the_rest(): void {
        [$first, $firstProject] = $this->customerWithProject('Nordwind');
        [$second, $secondProject] = $this->customerWithProject('Südhang');
        $this->timeEntry($firstProject);
        $this->timeEntry($secondProject);
        $service = app(BillingTransferService::class);
        $a = $service->createDraft($first, TransferChannel::Time, TransferTarget::File, [], null, $this->accountant);
        $b = $service->createDraft($second, TransferChannel::Time, TransferTarget::File, [], null, $this->accountant);
        $voided = $service->void($service->createDraft($second, TransferChannel::Time, TransferTarget::File, [], null, $this->accountant), $this->accountant);

        $this->actingAs($this->accountant)->get(route('finance.transfers.index'))
            ->assertOk()->assertSee(__('finance.pool.action.confirm_drafts'));

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.bulk-confirm'), ['ids' => [$a->sqid, $b->sqid, $voided->sqid]])
            ->assertRedirect(route('finance.transfers.index', ['status' => 'confirmed']))
            ->assertSessionHas('success');

        $this->assertSame(TransferStatus::Confirmed, $a->fresh()->status);
        $this->assertSame(TransferStatus::Confirmed, $b->fresh()->status);
        $this->assertSame($voided->status, $voided->fresh()->status);
        $this->assertGreaterThan(0, $a->fresh()->positions()->count());
    }

    public function test_bulk_confirm_requires_the_channel_permission(): void {
        [$customer, $project] = $this->customerWithProject('Nordwind');
        $this->timeEntry($project);
        $draft = app(BillingTransferService::class)->createDraft($customer, TransferChannel::Time, TransferTarget::File, [], null, $this->accountant);
        $viewer = User::factory()->geschaeftsfuehrung()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($viewer)->post(route('finance.transfers.bulk-confirm'), ['ids' => [$draft->sqid]])->assertForbidden();
        $this->assertSame(TransferStatus::Draft, $draft->fresh()->status);
    }
}
