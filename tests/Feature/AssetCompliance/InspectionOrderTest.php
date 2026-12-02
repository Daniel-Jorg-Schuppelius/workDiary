<?php
/*
 * Created on   : Sun Sep 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InspectionOrderTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\AssetCompliance;

use App\Enums\AssetCompliance\{AssetInspectionOrderStatus, AssetInspectionScheduleStatus};
use App\Enums\Organization\TenantStatus;
use App\Mail\InspectionOrderMail;
use App\Models\Asset\Asset;
use App\Models\AssetCompliance\{AssetCalibrationCertificate, AssetComplianceProfile, AssetInspectionEvent, AssetInspectionOrder, AssetInspectionSchedule};
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\AssetCompliance\{AssetComplianceService, InspectionOrderService};
use Database\Seeders\AssetComplianceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Mail, Storage};
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** MVP-938: Prüfauftrag an einen Dienstleister — Angebot, Annahme, Ergebnisse, Übernahme. */
final class InspectionOrderTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private AssetInspectionSchedule $schedule;

    private Supplier $provider;

    protected function setUp(): void {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->seed(AssetComplianceCatalogSeeder::class);
        $asset = Asset::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Messschieber', 'asset_no' => 'M-1']);
        $profile = AssetComplianceProfile::query()->whereNull('organization_id')->where('code', 'uvv_general')->firstOrFail();
        $assignment = app(AssetComplianceService::class)->assign($profile, $asset, $this->admin);
        $this->schedule = AssetInspectionSchedule::query()->create([
            'organization_id' => $this->organization->id, 'asset_compliance_assignment_id' => $assignment->id, 'asset_id' => $asset->id,
            'due_on' => now()->addDays(10)->toDateString(), 'status' => AssetInspectionScheduleStatus::Planned->value,
        ]);
        $this->provider = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Kalibrierdienst GmbH']);
    }

    private function logout(): void {
        auth()->logout();
        app()->forgetInstance('currentOrganization');
    }

    public function test_order_runs_from_offer_to_inspection_record(): void {
        $this->actingAs($this->admin)->post(route('asset-compliance.orders.store'), [
            'title' => 'Kalibrierung 2026', 'supplier_id' => $this->provider->sqid, 'recipient_email' => 'labor@kalib.test', 'schedule_ids' => [$this->schedule->sqid],
        ])->assertRedirect();
        $order = AssetInspectionOrder::query()->sole();
        $this->assertSame(AssetInspectionScheduleStatus::Announced, $this->schedule->fresh()?->status);
        $token = null;
        Mail::assertQueued(InspectionOrderMail::class, function (InspectionOrderMail $mail) use (&$token): bool {
            $token = $mail->token;

            return true;
        });
        $this->logout();

        $this->get(route('inspection-order.public', $token))->assertOk()->assertSee('Messschieber');
        $this->post(route('inspection-order.public.report', $token), ['items' => []])->assertNotFound();
        $this->post(route('inspection-order.public.offer', $token), ['offer_amount' => '180', 'offer_planned_on' => now()->addDays(5)->toDateString()])->assertRedirect();
        $this->assertSame(AssetInspectionOrderStatus::Offered, $order->fresh()?->status);

        $this->actingAs($this->admin)->post(route('asset-compliance.orders.decide', $order), ['decision' => 'accept'])->assertSessionHas('success');
        $this->assertSame(AssetInspectionScheduleStatus::InProgress, $this->schedule->fresh()?->status, 'Angenommener Auftrag setzt den Termin in Arbeit (MVP-1620).');
        $this->logout();

        $item = $order->items()->sole();
        $this->post(route('inspection-order.public.report', $token), [
            'items' => [$item->sqid => ['result' => 'passed', 'performed_on' => now()->toDateString(), 'valid_until' => now()->addYear()->toDateString(), 'certificate_no' => 'K-4711']],
            'certificates' => [$item->sqid => UploadedFile::fake()->create('zertifikat.pdf', 20, 'application/pdf')],
        ])->assertRedirect();
        $this->assertSame(AssetInspectionOrderStatus::Reported, $order->fresh()?->status);
        $this->get(route('inspection-order.public', $token))->assertOk();

        // Stand, wie ihn eine zweite, gleichzeitige Übernahme geladen hätte (k3-4).
        $stale = $order->fresh();
        $this->actingAs($this->admin)->post(route('asset-compliance.orders.take-over', $order))->assertSessionHas('success');
        try {
            app(InspectionOrderService::class)->takeOver($stale, $this->admin);
            $this->fail('Die zweite Übernahme hätte unter der Sperre abgelehnt werden müssen.');
        } catch (ValidationException) {
            // erwartet
        }
        $event = AssetInspectionEvent::query()->sole();
        $this->assertSame('Kalibrierdienst GmbH', $event->external_inspector_name);
        $this->assertSame('K-4711', AssetCalibrationCertificate::query()->sole()->certificate_no);
        $this->assertSame(AssetInspectionScheduleStatus::Done, $this->schedule->fresh()?->status);
        $this->assertSame(AssetInspectionOrderStatus::Completed, $order->fresh()?->status);
        $this->logout();
        $this->get(route('inspection-order.public', $token))->assertNotFound();
    }

    public function test_index_lists_orders(): void {
        $this->actingAs($this->admin)->post(route('asset-compliance.orders.store'), [
            'title' => 'Kalibrierung 2026', 'supplier_id' => $this->provider->sqid, 'recipient_email' => 'labor@kalib.test', 'schedule_ids' => [$this->schedule->sqid],
        ])->assertRedirect();

        $this->actingAs($this->admin)->get(route('asset-compliance.orders.index'))
            ->assertOk()->assertSee('Kalibrierung 2026')->assertSee('Kalibrierdienst GmbH');
    }

    public function test_cancel_releases_schedules_and_rights(): void {
        $this->actingAs($this->admin)->post(route('asset-compliance.orders.store'), [
            'title' => 'x', 'supplier_id' => $this->provider->sqid, 'recipient_email' => 'labor@kalib.test', 'schedule_ids' => [$this->schedule->sqid],
        ]);
        $order = AssetInspectionOrder::query()->sole();
        $this->actingAs($this->admin)->post(route('asset-compliance.orders.cancel', $order))->assertSessionHas('success');
        $this->assertSame(AssetInspectionScheduleStatus::Planned, $this->schedule->fresh()?->status);

        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($user)->get(route('asset-compliance.orders.create'))->assertForbidden();
    }

    public function test_cancel_after_acceptance_releases_the_schedule_in_progress(): void {
        $this->actingAs($this->admin)->post(route('asset-compliance.orders.store'), [
            'title' => 'x', 'supplier_id' => $this->provider->sqid, 'recipient_email' => 'labor@kalib.test', 'schedule_ids' => [$this->schedule->sqid],
        ]);
        $order = AssetInspectionOrder::query()->sole();
        $order->forceFill(['status' => AssetInspectionOrderStatus::Offered, 'offer_amount' => '100', 'offer_planned_on' => now()->addDay()->toDateString()])->save();
        app(InspectionOrderService::class)->decide($order, true, $this->admin);
        $this->assertSame(AssetInspectionScheduleStatus::InProgress, $this->schedule->fresh()?->status);

        $this->actingAs($this->admin)->post(route('asset-compliance.orders.cancel', $order))->assertSessionHas('success');
        $this->assertSame(AssetInspectionScheduleStatus::Planned, $this->schedule->fresh()?->status);
    }

    /** Auftrag mit Angebot für einen Tag; `$accept` nimmt es an. */
    private function offeredOrder(string $plannedOn, bool $accept = true): AssetInspectionOrder {
        $order = app(InspectionOrderService::class)->create($this->organization, $this->provider, 'x', 'labor@kalib.test', [$this->schedule->id], $this->admin);
        app(InspectionOrderService::class)->offer($order, ['offer_amount' => '100', 'offer_planned_on' => $plannedOn]);

        return $accept ? app(InspectionOrderService::class)->decide($order, true, $this->admin) : $order;
    }

    /** MVP-1923: Der vereinbarte Tag steht am Prüftermin und schützt vor „Versäumt“. */
    public function test_accepted_date_reaches_the_schedule_and_keeps_it_open(): void {
        $this->travelTo('2027-03-01 09:00:00');
        $this->schedule->update(['due_on' => '2027-03-10']);
        $this->offeredOrder('2027-03-20');
        $this->assertSame('2027-03-20', $this->schedule->fresh()?->planned_on?->toDateString());

        $this->travelTo('2027-03-11 02:00:00');
        $this->assertSame(0, app(AssetComplianceService::class)->markMissedSchedules($this->organization));
        $this->travelTo('2027-03-20 02:00:00');
        $this->assertSame(0, app(AssetComplianceService::class)->markMissedSchedules($this->organization), 'Am vereinbarten Tag noch nicht versäumt.');
        $this->assertSame(AssetInspectionScheduleStatus::InProgress, $this->schedule->fresh()?->status);

        $this->travelTo('2027-03-21 02:00:00');
        $this->assertSame(1, app(AssetComplianceService::class)->markMissedSchedules($this->organization));
        $this->assertSame(AssetInspectionScheduleStatus::Missed, $this->schedule->fresh()?->status);
    }

    /** Altbestand: angenommen, bevor der Tag am Termin ankam. */
    public function test_deadline_run_respects_orders_accepted_before_the_fix(): void {
        $this->travelTo('2027-03-01 09:00:00');
        $this->schedule->update(['due_on' => '2027-03-10']);
        $this->offeredOrder('2027-03-20');
        $this->schedule->refresh()->update(['planned_on' => null]);

        $this->travelTo('2027-03-15 02:00:00');
        $this->assertSame(0, app(AssetComplianceService::class)->markMissedSchedules($this->organization));
        $this->travelTo('2027-03-21 02:00:00');
        $this->assertSame(1, app(AssetComplianceService::class)->markMissedSchedules($this->organization));
    }

    public function test_accepting_revives_a_schedule_that_was_missed_meanwhile(): void {
        $this->travelTo('2027-03-01 09:00:00');
        $this->schedule->update(['due_on' => '2027-03-10']);
        $order = $this->offeredOrder('2027-03-20', accept: false);
        $this->travelTo('2027-03-12 02:00:00');
        app(AssetComplianceService::class)->markMissedSchedules($this->organization);
        $this->assertSame(AssetInspectionScheduleStatus::Missed, $this->schedule->fresh()?->status);

        app(InspectionOrderService::class)->decide($order, true, $this->admin);

        $this->assertSame(AssetInspectionScheduleStatus::InProgress, $this->schedule->fresh()?->status);
        $this->assertSame('2027-03-20', $this->schedule->fresh()?->planned_on?->toDateString());
    }

    public function test_cancel_frees_a_missed_schedule_for_a_new_order(): void {
        $this->travelTo('2027-03-01 09:00:00');
        $this->schedule->update(['due_on' => '2027-03-10']);
        $order = $this->offeredOrder('2027-03-20');
        $this->travelTo('2027-03-25 02:00:00');
        app(AssetComplianceService::class)->markMissedSchedules($this->organization);
        $this->assertSame(AssetInspectionScheduleStatus::Missed, $this->schedule->fresh()?->status);

        $this->actingAs($this->admin)->post(route('asset-compliance.orders.cancel', $order))->assertSessionHas('success');
        $this->assertSame(AssetInspectionScheduleStatus::Planned, $this->schedule->fresh()?->status);
        $this->assertNull($this->schedule->fresh()?->planned_on, 'Der vereinbarte Tag gilt nicht mehr.');

        // Auch nach dem nächsten Fristenlauf lässt sich der Termin neu vergeben.
        app(AssetComplianceService::class)->markMissedSchedules($this->organization);
        $this->assertSame(AssetInspectionScheduleStatus::Missed, $this->schedule->fresh()?->status);
        $this->get(route('asset-compliance.orders.create'))->assertOk()->assertSee('Messschieber');
        app(InspectionOrderService::class)->create($this->organization, $this->provider, 'y', 'labor@kalib.test', [$this->schedule->id], $this->admin);
        $this->assertSame(AssetInspectionScheduleStatus::Announced, $this->schedule->fresh()?->status);
    }

    /** Ein von Hand geplanter Tag bleibt beim Storno eines nicht angenommenen Auftrags stehen. */
    public function test_cancel_before_acceptance_keeps_the_planned_day(): void {
        $this->travelTo('2027-03-01 09:00:00');
        $this->schedule->update(['planned_on' => '2027-03-20', 'due_on' => '2027-03-25']);
        $order = $this->offeredOrder('2027-03-20', accept: false);

        app(InspectionOrderService::class)->cancel($order, $this->admin);

        $this->assertSame('2027-03-20', $this->schedule->fresh()?->planned_on?->toDateString());
    }

    /** Sicherheitsaudit 2026-10-04, pub-3: der Link endet mit der Mandantensperre. */
    public function test_order_link_is_locked_for_a_suspended_tenant(): void {
        $this->actingAs($this->admin)->post(route('asset-compliance.orders.store'), [
            'title' => 'Kalibrierung 2026', 'supplier_id' => $this->provider->sqid, 'recipient_email' => 'labor@kalib.test', 'schedule_ids' => [$this->schedule->sqid],
        ])->assertRedirect();
        $token = null;
        Mail::assertQueued(InspectionOrderMail::class, function (InspectionOrderMail $mail) use (&$token): bool {
            $token = $mail->token;

            return true;
        });
        $this->logout();
        $this->get(route('inspection-order.public', $token))->assertOk();

        $this->organization->forceFill(['tenant_status' => TenantStatus::Suspended])->save();

        $this->get(route('inspection-order.public', $token))->assertStatus(423);
        $this->post(route('inspection-order.public.offer', $token), ['offer_amount' => '180', 'offer_planned_on' => now()->addDays(5)->toDateString()])->assertStatus(423);
    }
}
