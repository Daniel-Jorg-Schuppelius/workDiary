<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RentalLifecycleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Rental;

use App\Enums\Asset\AssetBlockReason;
use App\Enums\Rental\{RentalCaseAssetStatus, RentalCaseStatus, RentalChargeKind, RentalChargeStatus, RentalDepositStatus, RentalRateCardStatus, RentalReturnFollowUp};
use App\Exceptions\{AssetNotUsableException, RentalConflictException};
use App\Models\Asset\Asset;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Rental\{RentalCase, RentalProfile, RentalRateCard, RentalReservation};
use App\Services\Asset\{AssetBlockService, AssetUsageGuard};
use App\Services\Rental\{RentalAvailabilityService, RentalBillingService, RentalCaseService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\{WithOrganization, WithPortalVisibility};
use Tests\TestCase;

/**
 * Feature 073 (MVP-258–269): Verleihakte mit Nummernkreis und
 * Konditionen-Snapshot (D10), Verfügbarkeit mit Puffern und Konflikten,
 * gemeinsames Sperrmodell mit Ausnahmefreigabe (D12), Übergabe/Rücknahme
 * mit Folgeentscheidungen (Sperre/Claims), Verlängerung/Tausch/Überfällig,
 * Faktura-Übergabe mit Beleghoheit und Kaution als eigener Finanzvorgang.
 */
final class RentalLifecycleTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPortalVisibility;

    private User $admin;

    private Customer $customer;

    private Asset $asset;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        // Portal-Bereichsfreigaben (MVP-511): Bestandstests laufen im Kompat-Vollumfang.
        $this->allowPortal($this->customer);
        $this->asset = Asset::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Minibagger']);
        RentalProfile::query()->create([
            'organization_id' => $this->organization->id,
            'asset_id' => $this->asset->id,
            'is_rentable' => true,
            'group_code' => 'bagger',
            'buffer_after_hours' => 4,
        ]);
    }

    private function rateCard(): RentalRateCard {
        $card = RentalRateCard::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Standard',
            'version' => 1,
            'status' => RentalRateCardStatus::Active->value,
            'created_by' => $this->admin->id,
        ]);
        $card->items()->createMany([
            ['organization_id' => $this->organization->id, 'kind' => 'daily_rate', 'label' => 'Tagessatz Bagger', 'group_code' => 'bagger', 'amount' => '100.00', 'unit' => 'day'],
            ['organization_id' => $this->organization->id, 'kind' => 'cleaning', 'label' => 'Endreinigung', 'amount' => '50.00', 'unit' => 'flat'],
        ]);

        return $card;
    }

    /** @param array<string, mixed> $overrides */
    private function openCase(array $overrides = [], ?array $assetIds = null): RentalCase {
        return app(RentalCaseService::class)->open($this->organization, $this->admin, array_merge([
            'customer_id' => $this->customer->id,
            'starts_at' => now()->addDay()->setTime(8, 0),
            'ends_at' => now()->addDays(3)->setTime(17, 0),
        ], $overrides), $assetIds ?? [$this->asset->id]);
    }

    /** Vollscan 2026-10-21: Kopfdaten einer offenen Akte lassen sich bearbeiten; Leihobjekte bleiben unberührt. */
    public function test_open_case_can_be_edited_in_the_dialog(): void {
        $case = $this->openCase(['handover_location' => 'Hof']);

        $this->actingAs($this->admin)->get(route('rental.show', $case))->assertOk()
            ->assertSee(route('rental.edit', $case), false);
        $this->get(route('rental.edit', $case) . '?dialog=1')->assertOk()
            ->assertSee(__('Verleihakte bearbeiten'))
            ->assertSee('value="Hof"', false)
            ->assertDontSee('asset_ids[]', false);

        $this->put(route('rental.update', $case), [
            'customer_id' => $this->customer->sqid,
            'starts_at' => $case->starts_at->orgTz()->format('Y-m-d\TH:i'),
            'ends_at' => $case->ends_at->orgTz()->format('Y-m-d\TH:i'),
            'handover_location' => 'Baustelle Nord',
        ])->assertRedirect();
        $this->assertSame('Baustelle Nord', $case->fresh()?->handover_location);
        $this->assertSame(1, $case->fresh()?->caseAssets()->count());
    }

    public function test_case_gets_number_and_freezes_rate_card_snapshot(): void {
        $card = $this->rateCard();
        $case = $this->openCase(['rental_rate_card_id' => $card->id]);

        $this->assertMatchesRegularExpression('/^VER-\d{4}-\d{4}$/', $case->number);
        $this->assertSame(RentalCaseStatus::Draft, $case->status);
        $this->assertSame(1, (int) data_get($case->terms_snapshot, 'version'));
        $this->assertCount(2, (array) data_get($case->terms_snapshot, 'items'));

        // D10: spätere Preisänderungen bewerten die Akte nicht um.
        $card->items()->update(['amount' => '999.00']);
        $this->assertSame('100.00', (string) data_get($case->fresh()->terms_snapshot, 'items.0.amount'));
    }

    /** MVP-1924: Am Fälligkeitstag ist die Prüfung noch nicht überfällig — nach dem Ortstag der Organisation. */
    public function test_inspection_due_today_does_not_block_the_rental(): void {
        $this->organization->update(['timezone' => 'Europe/Berlin']);
        RentalProfile::query()->where('asset_id', $this->asset->id)->update(['requires_inspection' => true]);
        $this->asset->update(['next_inspection_on' => '2027-07-10']);
        $availability = app(RentalAvailabilityService::class);
        $check = fn (): bool => $availability->isAvailable($this->asset->fresh(), now()->addHour(), now()->addHours(5));

        $this->travelTo('2027-07-10 10:00:00');
        $this->assertTrue($check(), 'Am Fälligkeitstag noch verleihbar.');
        // 23:30 Uhr UTC am 10. ist in Berlin schon der 11.
        $this->travelTo('2027-07-10 23:30:00');
        $this->assertFalse($check());
        $this->travelTo('2027-07-11 10:00:00');
        $this->assertFalse($check());
    }

    /** MVP-1924: Die Spur einer abgelehnten Übergabe, Reservierung oder eines Tauschs übersteht die Ablehnung. */
    public function test_rejected_use_of_a_blocked_asset_leaves_an_audit_trail(): void {
        $service = app(RentalCaseService::class);
        $case = $this->openCase();
        $service->reserve($case, $this->admin);
        $draft = $this->openCase(['starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addDay()]);
        $replacement = Asset::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Ersatzbagger']);
        RentalProfile::query()->create(['organization_id' => $this->organization->id, 'asset_id' => $replacement->id, 'is_rentable' => true]);
        foreach ([$this->asset, $replacement] as $asset) {
            app(AssetBlockService::class)->block($asset, AssetBlockReason::InspectionOverdue, $this->admin);
        }
        $trail = fn (): int => \App\Models\Audit\AuditLog::query()->where('event', 'asset.useBlockedByGuard')->count();
        $attempts = [
            fn () => $service->handover($case->fresh(), $this->asset, $this->admin),
            fn () => $service->reserve($draft->fresh(), $this->admin),
            fn () => $service->swapAsset($case->fresh(), $case->caseAssets()->firstOrFail(), $replacement, $this->admin),
        ];

        foreach ($attempts as $index => $attempt) {
            try {
                $attempt();
                $this->fail('Ablehnung erwartet.');
            } catch (AssetNotUsableException) {
                $this->assertSame($index + 1, $trail());
            }
        }
        $this->assertSame(0, $case->fresh()->caseAssets()->where('status', RentalCaseAssetStatus::HandedOver->value)->count());
    }

    public function test_reservation_blocks_availability_including_buffers(): void {
        $case = $this->openCase();
        app(RentalCaseService::class)->reserve($case, $this->admin);

        $this->assertSame(RentalCaseStatus::Reserved, $case->fresh()->status);
        $this->assertDatabaseHas('rental_reservations', [
            'rental_case_id' => $case->id,
            'asset_id' => $this->asset->id,
            'buffer_after_hours' => 4,
        ]);

        // Direkt anschließender Zeitraum kollidiert wegen des 4h-Puffers.
        $availability = app(RentalAvailabilityService::class);
        $conflict = $availability->findConflict(
            $this->asset,
            $case->ends_at->copy()->addHour(),
            $case->ends_at->copy()->addHours(6),
        );
        $this->assertNotNull($conflict);

        // Nach dem Pufferfenster ist das Gerät wieder frei.
        $this->assertTrue($availability->isAvailable(
            $this->asset,
            $case->ends_at->copy()->addHours(5),
            $case->ends_at->copy()->addHours(10),
        ));
    }

    public function test_double_booking_is_rejected(): void {
        $first = $this->openCase();
        app(RentalCaseService::class)->reserve($first, $this->admin);

        $second = $this->openCase();
        $this->expectException(RentalConflictException::class);
        app(RentalCaseService::class)->reserve($second, $this->admin);
    }

    public function test_shared_asset_block_prevents_rental_and_exception_releases_it(): void {
        $blocks = app(AssetBlockService::class);
        $block = $blocks->block($this->asset, AssetBlockReason::Safety, $this->admin, 'Bremse defekt gemeldet');

        $case = $this->openCase();
        try {
            app(RentalCaseService::class)->reserve($case, $this->admin);
            $this->fail('Gesperrtes Asset darf nicht reserviert werden.');
        } catch (AssetNotUsableException $e) {
            $this->assertNotNull($e->block);
        }

        // D12: befristete, begründete Ausnahmefreigabe je Kontext.
        try {
            $blocks->grantException($block, $this->admin, 'rental', 'kurz', now()->addDay());
            $this->fail('Zu kurze Begründung darf nicht akzeptiert werden.');
        } catch (\InvalidArgumentException) {
            // erwartet (< 20 Zeichen)
        }

        $blocks->grantException($block, $this->admin, 'rental', 'Freigabe nach Rücksprache mit Sicherheitsfachkraft.', now()->addDays(7));
        app(RentalCaseService::class)->reserve($case->fresh(), $this->admin);
        $this->assertSame(RentalCaseStatus::Reserved, $case->fresh()->status);

        // Die Ausnahme gilt NUR für den Verleih-Kontext.
        $this->assertFalse(app(AssetUsageGuard::class)->isUsable($this->asset, 'dispatch'));
    }

    public function test_overdue_inspection_blocks_rentable_asset_with_inspection_gate(): void {
        RentalProfile::query()->where('asset_id', $this->asset->id)->update(['requires_inspection' => true]);
        $this->asset->forceFill(['next_inspection_on' => now()->subDay()->toDateString()])->save();

        $case = $this->openCase();
        $this->expectException(AssetNotUsableException::class);
        app(RentalCaseService::class)->reserve($case, $this->admin);
    }

    public function test_handover_and_return_with_block_follow_up(): void {
        $case = $this->openCase();
        $service = app(RentalCaseService::class);
        $service->reserve($case, $this->admin);

        $report = $service->handover($case->fresh(), $this->asset, $this->admin, [
            'condition' => 'good',
            'meter_value' => '120.5',
            'signature_name' => 'Max Kunde',
            'accessory_items' => [['label' => 'Ladegerät', 'quantity' => 1]],
        ]);
        $this->assertSame(RentalCaseStatus::HandedOver, $case->fresh()->status);
        $this->assertDatabaseHas('rental_accessory_items', [
            'report_id' => $report->id,
            'label' => 'Ladegerät',
        ]);

        $service->returnAsset($case->fresh(), $this->asset, $this->admin, [
            'condition' => 'damaged',
            'damages' => 'Hydraulikschlauch beschädigt',
            'follow_up' => RentalReturnFollowUp::Repair->value,
            'follow_up_note' => 'Schlauch muss vor dem nächsten Einsatz getauscht werden.',
        ]);

        $fresh = $case->fresh();
        $this->assertSame(RentalCaseStatus::Returned, $fresh->status);
        $this->assertNotNull($fresh->actual_return_at);

        // Folgeentscheidung Reparatur → Sperre im gemeinsamen Modell (D12)
        // mit Quelle = Rücknahmeprotokoll.
        $this->assertDatabaseHas('asset_blocks', [
            'asset_id' => $this->asset->id,
            'reason' => AssetBlockReason::RentalDamage->value,
        ]);
        $this->assertFalse(app(AssetUsageGuard::class)->isUsable($this->asset, 'rental'));
    }

    public function test_return_with_claim_follow_up_opens_linked_claim_case(): void {
        $case = $this->openCase();
        $service = app(RentalCaseService::class);
        $service->reserve($case, $this->admin);
        $service->handover($case->fresh(), $this->asset, $this->admin, ['condition' => 'good']);

        $service->returnAsset($case->fresh(), $this->asset, $this->admin, [
            'condition' => 'damaged',
            'damages' => 'Kratzer und gebrochene Abdeckung',
            'follow_up' => RentalReturnFollowUp::Claim->value,
            'follow_up_note' => 'Kunde bestreitet den Schaden — Streitfall.',
        ]);

        $claim = \App\Models\Claims\ClaimCase::query()->where('asset_id', $this->asset->id)->first();
        $this->assertNotNull($claim);
        $this->assertDatabaseHas('claim_case_links', [
            'claim_case_id' => $claim->id,
            'linkable_type' => $case->getMorphClass(),
            'linkable_id' => $case->id,
        ]);
    }

    public function test_extension_checks_follow_up_bookings_and_swap_hands_over_remaining_period(): void {
        $case = $this->openCase();
        $service = app(RentalCaseService::class);
        $service->reserve($case, $this->admin);

        // Folgebelegung direkt nach dem Puffer.
        RentalReservation::query()->create([
            'organization_id' => $this->organization->id,
            'asset_id' => $this->asset->id,
            'kind' => 'hard',
            'status' => 'active',
            'starts_at' => $case->ends_at->copy()->addHours(5),
            'ends_at' => $case->ends_at->copy()->addDays(2),
        ]);

        try {
            $service->extend($case->fresh(), $this->admin, $case->ends_at->copy()->addDays(2));
            $this->fail('Verlängerung in eine Folgebelegung darf nicht möglich sein.');
        } catch (RentalConflictException) {
            // erwartet
        }

        // Tauschgerät: Ersatz übernimmt den Restzeitraum.
        $replacement = Asset::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Minibagger 2']);
        RentalProfile::query()->create([
            'organization_id' => $this->organization->id,
            'asset_id' => $replacement->id,
            'is_rentable' => true,
        ]);

        $current = $case->caseAssets()->firstOrFail();
        $service->swapAsset($case->fresh(), $current, $replacement, $this->admin, 'Hydraulikproblem');

        $this->assertSame(RentalCaseAssetStatus::Swapped, $current->fresh()->status);
        $this->assertDatabaseHas('rental_case_assets', [
            'rental_case_id' => $case->id,
            'asset_id' => $replacement->id,
        ]);
        $this->assertSame(
            0,
            RentalReservation::query()->where('asset_id', $this->asset->id)->active()
                ->get()->filter(fn ($r) => $r->rental_case_id === $case->id)->count(),
        );
    }

    public function test_overdue_scanner_flags_case_and_notifies_once(): void {
        \Illuminate\Support\Facades\Notification::fake();
        // Betroffene Person = Akten-Verantwortlicher (notify_affected).
        $responsible = User::factory()->create(['organization_id' => $this->organization->id]);
        $case = $this->openCase([
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDay(),
            'responsible_user_id' => $responsible->id,
        ]);
        $service = app(RentalCaseService::class);
        $service->reserve($case, $this->admin);
        $service->handover($case->fresh(), $this->asset, $this->admin, ['condition' => 'good']);

        $service->escalateOverdue($this->organization);
        $this->assertSame(RentalCaseStatus::Overdue, $case->fresh()->status);
        $this->assertDatabaseHas('notification_dispatch_log', [
            'event' => \App\Enums\Notification\NotificationEvent::RentalReturnOverdue->value,
            'subject_id' => $case->id,
        ]);

        // Idempotent: zweiter Lauf erzeugt keinen weiteren Initial-Eintrag.
        $service->escalateOverdue($this->organization);
        $this->assertSame(1, \App\Models\Notification\NotificationDispatchLog::query()
            ->where('event', \App\Enums\Notification\NotificationEvent::RentalReturnOverdue->value)
            ->where('subject_id', $case->id)
            ->where('stage', \App\Models\Notification\NotificationDispatchLog::STAGE_INITIAL)
            ->count());

        // Verlängerung holt die Akte aus der Überfälligkeit.
        $service->extend($case->fresh(), $this->admin, now()->addDay());
        $this->assertSame(RentalCaseStatus::HandedOver, $case->fresh()->status);
    }

    public function test_charge_suggestions_come_from_snapshot_and_damage_requires_reason(): void {
        $card = $this->rateCard();
        $case = $this->openCase(['rental_rate_card_id' => $card->id]);
        $billing = app(RentalBillingService::class);

        $suggestions = $billing->suggestCharges($case);
        $kinds = array_column($suggestions, 'kind');
        $this->assertContains('daily_rate', $kinds);
        $this->assertContains('cleaning', $kinds);
        $daily = collect($suggestions)->firstWhere('kind', 'daily_rate');
        $this->assertGreaterThanOrEqual(2, $daily['quantity']);

        $this->expectException(\InvalidArgumentException::class);
        $billing->addCharge($case, $this->admin, [
            'kind' => RentalChargeKind::Damage->value,
            'label' => 'Kratzer',
            'quantity' => 1,
            'unit' => 'flat',
            'unit_price' => 120,
        ]);
    }

    public function test_local_invoicing_marks_charges_and_links_items(): void {
        $case = $this->openCase();
        $billing = app(RentalBillingService::class);

        $charge = $billing->addCharge($case, $this->admin, [
            'kind' => RentalChargeKind::DailyRate->value,
            'label' => 'Tagessatz',
            'quantity' => 3,
            'unit' => 'day',
            'unit_price' => 100,
        ]);
        $this->assertSame('300.00', (string) $charge->amount);

        // Ohne Freigabe keine Übergabe.
        try {
            $billing->invoiceReleasedCharges($case, $this->admin);
            $this->fail('Ohne freigegebene Positionen darf keine Rechnung entstehen.');
        } catch (\RuntimeException) {
            // erwartet
        }

        $billing->releaseCharge($charge, $this->admin);
        $invoice = $billing->invoiceReleasedCharges($case, $this->admin);

        $this->assertNotNull($invoice);
        $this->assertSame(RentalChargeStatus::Invoiced, $charge->fresh()->status);
        $this->assertSame($invoice->id, (int) $charge->fresh()->invoice_id);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id,
            'rental_charge_id' => $charge->id,
        ]);

        // Löschen der Position gibt den Quellposten wieder frei (Hook).
        $invoice->items()->first()->delete();
        $this->assertSame(RentalChargeStatus::Released, $charge->fresh()->status);
    }

    public function test_external_billing_sovereignty_transfers_without_local_invoice(): void {
        $this->customer->forceFill(['billing_mode' => \App\Enums\Finance\BillingMode::Lexoffice->value])->save();
        $case = $this->openCase();
        $billing = app(RentalBillingService::class);

        $charge = $billing->addCharge($case, $this->admin, [
            'kind' => RentalChargeKind::FlatRate->value,
            'label' => 'Wochenendpauschale',
            'quantity' => 1,
            'unit' => 'flat',
            'unit_price' => 250,
        ]);
        $billing->releaseCharge($charge, $this->admin);

        $invoice = $billing->invoiceReleasedCharges($case, $this->admin);
        $this->assertNull($invoice);
        $this->assertSame(RentalChargeStatus::Transferred, $charge->fresh()->status);
        $this->assertSame(0, \App\Models\Invoicing\Invoice::query()->count());

        $billing->recordExternalReference($charge->fresh(), 'RE-2026-0815');
        $this->assertSame('RE-2026-0815', $charge->fresh()->external_reference);
    }

    public function test_deposit_is_own_financial_transaction_with_mandatory_retention_reason(): void {
        $case = $this->openCase(['deposit_amount' => '150.00']);
        $billing = app(RentalBillingService::class);

        $deposit = $billing->requestDeposit($case, $this->admin, 150.0);
        $billing->markDepositReceived($deposit, $this->admin);

        try {
            $billing->settleDeposit($deposit->fresh(), $this->admin, 50.0, null);
            $this->fail('Einbehalt ohne Begründung darf nicht möglich sein.');
        } catch (\InvalidArgumentException) {
            // erwartet
        }

        $billing->settleDeposit($deposit->fresh(), $this->admin, 50.0, 'Reinigungskosten wegen starker Verschmutzung.');
        $this->assertSame(RentalDepositStatus::PartiallyRetained, $deposit->fresh()->status);

        // D10: Kaution erzeugt KEINE Mietposition.
        $this->assertSame(0, $case->charges()->count());
    }

    /** MVP-1620: eine angeforderte, nicht gezahlte Kaution lässt sich mit Begründung erlassen. */
    public function test_requested_deposit_can_be_waived_with_reason(): void {
        $case = $this->openCase(['deposit_amount' => '80.00']);
        $deposit = app(RentalBillingService::class)->requestDeposit($case, $this->admin, 80.0);

        $this->actingAs($this->admin)->get(route('rental.show', $case))->assertOk()->assertSee(__('rental.deposit.waive'));
        $this->actingAs($this->admin)->post(route('rental.deposits.waive', $deposit), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post(route('rental.deposits.waive', $deposit), ['reason' => 'Stammkunde, Kaution entfällt.'])
            ->assertSessionHas('status', __('rental.deposit.flash.waived'));

        $this->assertSame(RentalDepositStatus::Waived, $deposit->fresh()?->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'rental.depositWaived']);
        $this->actingAs($this->admin)->post(route('rental.deposits.waive', $deposit), ['reason' => 'nochmal'])->assertSessionHasErrors('deposit');
        $this->actingAs($this->admin)->post(route('rental.deposits.receive', $deposit))->assertSessionHasErrors('deposit');
    }

    public function test_role_separation_finance_vs_handover(): void {
        $case = $this->openCase();
        app(RentalCaseService::class)->reserve($case, $this->admin);

        // Teamleitung: darf übergeben, aber keine Positionen freigeben.
        $lead = $this->userWithRole(\App\Enums\User\UserRole::Teamleitung->value);
        $this->actingAs($lead)->post(route('rental.handover', $case), [
            'asset_id' => $this->asset->sqid,
            'condition' => 'good',
        ])->assertRedirect();

        $billing = app(RentalBillingService::class);
        $charge = $billing->addCharge($case, $this->admin, [
            'kind' => RentalChargeKind::DailyRate->value,
            'label' => 'Tagessatz',
            'quantity' => 1,
            'unit' => 'day',
            'unit_price' => 100,
        ]);
        $this->actingAs($lead)->post(route('rental.charges.release', $charge))->assertForbidden();

        // Buchhaltung: gibt frei, protokolliert aber keine Übergaben.
        $accounting = $this->userWithRole(\App\Enums\User\UserRole::Buchhaltung->value);
        $this->actingAs($accounting)->post(route('rental.charges.release', $charge))->assertRedirect();
        $this->assertSame(RentalChargeStatus::Released, $charge->fresh()->status);
        $this->actingAs($accounting)->post(route('rental.return', $case), [
            'asset_id' => $this->asset->sqid,
            'condition' => 'good',
            'follow_up' => 'none',
        ])->assertForbidden();
    }

    public function test_portal_shows_only_own_rentals_and_confirms_handover(): void {
        $case = $this->openCase();
        $service = app(RentalCaseService::class);
        $service->reserve($case, $this->admin);
        $report = $service->handover($case->fresh(), $this->asset, $this->admin, ['condition' => 'good']);

        $otherCustomer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $foreignAsset = Asset::factory()->create(['organization_id' => $this->organization->id]);
        RentalProfile::query()->create([
            'organization_id' => $this->organization->id,
            'asset_id' => $foreignAsset->id,
            'is_rentable' => true,
        ]);
        $foreignCase = $this->openCase(['customer_id' => $otherCustomer->id], [$foreignAsset->id]);

        $portalUser = User::factory()
            ->kunde((int) $this->customer->id, (int) $this->organization->id)
            ->create(['organization_id' => $this->organization->id]);

        $this->actingAs($portalUser, 'customer')->get(route('customer.rentals.index'))
            ->assertOk()
            ->assertSee($case->number)
            ->assertDontSee($foreignCase->number);

        $this->actingAs($portalUser, 'customer')->get(route('customer.rentals.show', $foreignCase))->assertNotFound();

        $this->actingAs($portalUser, 'customer')
            ->post(route('customer.rentals.confirm', [$case, $report]))
            ->assertRedirect();
        $this->assertNotNull($report->fresh()->portal_confirmed_at);
    }

    public function test_rate_card_versions_are_immutable_after_activation(): void {
        $this->actingAs($this->admin)->post(route('rental.rates.store'), ['name' => 'Standard'])->assertRedirect();
        $card = RentalRateCard::query()->where('name', 'Standard')->firstOrFail();

        $this->actingAs($this->admin)->post(route('rental.rates.items.store', $card), [
            'kind' => 'daily_rate',
            'label' => 'Tagessatz',
            'amount' => 80,
            'unit' => 'day',
        ])->assertRedirect();

        $this->actingAs($this->admin)->post(route('rental.rates.activate', $card))->assertRedirect();
        $this->assertSame(RentalRateCardStatus::Active, $card->fresh()->status);

        // Aktive Version ist unveränderlich.
        $this->actingAs($this->admin)->post(route('rental.rates.items.store', $card), [
            'kind' => 'cleaning', 'label' => 'Reinigung', 'amount' => 30, 'unit' => 'flat',
        ])->assertSessionHasErrors();

        // Neue Version übernimmt Positionen und löst die aktive beim Aktivieren ab.
        $this->actingAs($this->admin)->post(route('rental.rates.store'), ['name' => 'Standard'])->assertRedirect();
        $v2 = RentalRateCard::query()->where('name', 'Standard')->where('version', 2)->firstOrFail();
        $this->assertSame(1, $v2->items()->count());
        $this->actingAs($this->admin)->post(route('rental.rates.activate', $v2))->assertRedirect();
        $this->assertSame(RentalRateCardStatus::Retired, $card->fresh()->status);
    }

    /** UI-Fuzz 2026-09-21: Kaution, Tarifbetrag und Reservierungsnotiz ließen mehr zu als die Spalte fasst (1264/1406). */
    public function test_values_beyond_their_columns_are_field_errors(): void {
        Exceptions::fake();
        $cases = RentalCase::query()->count();
        $reservations = RentalReservation::query()->count();
        $this->actingAs($this->admin)->post(route('rental.rates.store'), ['name' => 'Standard'])->assertRedirect();
        $card = RentalRateCard::query()->where('name', 'Standard')->firstOrFail();

        $this->actingAs($this->admin)->post(route('rental.rates.items.store', $card), [
            'kind' => 'daily_rate', 'label' => 'Tagessatz', 'amount' => '999999999999.00', 'unit' => 'day',
        ])->assertSessionHasErrors('amount');
        $this->actingAs($this->admin)->post(route('rental.store'), [
            'customer_id' => $this->customer->sqid,
            'starts_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'asset_ids' => [$this->asset->sqid],
            'deposit_amount' => '999999999999.00',
        ])->assertSessionHasErrors('deposit_amount');
        $this->actingAs($this->admin)->post(route('rental.reservations.store'), [
            'asset_id' => $this->asset->sqid,
            'kind' => 'maintenance',
            'starts_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(4)->format('Y-m-d\TH:i'),
            'note' => str_repeat('Notiz ', 50),
        ])->assertSessionHasErrors('note');

        $this->assertSame(0, $card->items()->count());
        $this->assertSame($cases, RentalCase::query()->count());
        $this->assertSame($reservations, RentalReservation::query()->count());
        Exceptions::assertNothingReported();
    }

    /** MVP-823: Formularzeiten sind Ortszeit, gespeichert wird UTC — Überfälligkeit und Abrechnung vergleichen mit UTC-now. */
    public function test_case_times_are_stored_in_utc(): void {
        $this->organization->update(['timezone' => 'Europe/Berlin']);

        $this->actingAs($this->admin)->post(route('rental.store'), [
            'customer_id' => $this->customer->sqid,
            'starts_at' => '2030-07-10T08:00',
            'ends_at' => '2030-07-12T18:00',
            'asset_ids' => [$this->asset->sqid],
        ])->assertRedirect();

        $case = RentalCase::query()->latest('id')->firstOrFail();
        $this->assertSame('2030-07-10 06:00:00', $case->getRawOriginal('starts_at'));
        $this->assertSame('2030-07-12 16:00:00', $case->getRawOriginal('ends_at'));
    }

    public function test_case_can_be_created_via_http_with_sqids(): void {
        $this->actingAs($this->admin)->post(route('rental.store'), [
            'customer_id' => $this->customer->sqid,
            'starts_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'asset_ids' => [$this->asset->sqid],
        ])->assertRedirect();

        $this->assertDatabaseHas('rental_cases', [
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
        ]);
        $this->assertDatabaseHas('rental_case_assets', ['asset_id' => $this->asset->id]);
    }

    public function test_module_gating_blocks_without_license(): void {
        $freeOrg = \App\Models\Platform\Organization::factory()->free()->create();
        app(PermissionRegistrar::class)->setPermissionsTeamId($freeOrg->id);
        $freeAdmin = User::factory()->admin()->create(['organization_id' => $freeOrg->id]);

        $this->actingAs($freeAdmin)->get(route('rental.index'))->assertStatus(423);
    }

    /** UI-Fuzz 2026-09-21: nach einem Validierungsfehler war old('accessories') ein Array — die Seite warf 500. */
    public function test_profile_form_survives_validation_error_with_accessories(): void {
        $this->actingAs($this->admin)
            ->from(route('rental.profiles.index'))
            ->post(route('rental.profiles.store'), [
                'asset_id' => $this->asset->sqid,
                'accessories' => "Schaufel 60 cm\nTieflöffel",
                'buffer_before_hours' => 9999,
            ])
            ->assertSessionHasErrors('buffer_before_hours');

        $this->actingAs($this->admin)->get(route('rental.profiles.index'))
            ->assertOk()
            ->assertSee('Tieflöffel');
    }

    /** Das Zubehörfeld bleibt im Browser meist leer und kommt dann als null an. */
    public function test_profile_can_be_stored_with_an_empty_accessories_field(): void {
        $asset = Asset::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Rüttelplatte']);

        $this->actingAs($this->admin)->from(route('rental.profiles.index'))
            ->post(route('rental.profiles.store'), [
                'asset_id' => $asset->sqid,
                'buffer_before_hours' => 0,
                'buffer_after_hours' => 0,
                'is_rentable' => '1',
                'accessories' => '',
                'notes' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('rental.profiles.index'));

        $this->assertEmpty(RentalProfile::query()->where('asset_id', $asset->id)->sole()->accessories);
    }

    public function test_profile_list_offers_the_edit_dialog(): void {
        $profile = RentalProfile::query()->where('asset_id', $this->asset->id)->sole();

        $this->actingAs($this->admin)->get(route('rental.profiles.index'))
            ->assertOk()
            ->assertSee(route('rental.profiles.edit', $profile), false);

        $this->actingAs($this->admin)->get(route('rental.profiles.edit', $profile))
            ->assertOk()
            ->assertSee(route('rental.profiles.update', $profile), false)
            ->assertSee('Minibagger')
            ->assertSee('value="bagger"', false);
    }

    public function test_profile_update_saves_what_the_dialog_sends(): void {
        $profile = RentalProfile::query()->where('asset_id', $this->asset->id)->sole();
        $card = $this->rateCard();

        // Wie der Dialog sendet: Asset als Sqid, jede Checkbox mit ihrem 0-Feld davor.
        $this->actingAs($this->admin)->from(route('rental.profiles.index'))
            ->put(route('rental.profiles.update', $profile), [
                'asset_id' => $this->asset->sqid,
                'group_code' => 'minibagger',
                'default_rate_card_id' => $card->sqid,
                'buffer_before_hours' => 2,
                'buffer_after_hours' => 6,
                'is_rentable' => '0',
                'portal_bookable' => '1',
                'requires_inspection' => '1',
                'accessories' => "Schaufel 60 cm\nTieflöffel",
                'notes' => 'Nur mit Einweisung.',
            ])
            ->assertRedirect(route('rental.profiles.index'))
            ->assertSessionHas('status', __('Verleihprofil aktualisiert.'));

        $profile->refresh();
        $this->assertSame('minibagger', $profile->group_code);
        $this->assertSame((int) $card->id, (int) $profile->default_rate_card_id);
        $this->assertSame(2, $profile->buffer_before_hours);
        $this->assertSame(6, $profile->buffer_after_hours);
        $this->assertFalse($profile->is_rentable);
        $this->assertTrue($profile->portal_bookable);
        $this->assertTrue($profile->requires_inspection);
        $this->assertSame(['Schaufel 60 cm', 'Tieflöffel'], $profile->accessories);
        $this->assertSame('Nur mit Einweisung.', $profile->notes);
        $this->assertSame((int) $this->asset->id, (int) $profile->asset_id);
    }

    /** Geleerte Felder des Dialogs: Zubehör und Preisliste lassen sich wieder entfernen. */
    public function test_profile_update_clears_emptied_fields(): void {
        $profile = RentalProfile::query()->where('asset_id', $this->asset->id)->sole();
        $profile->forceFill(['accessories' => ['Tieflöffel'], 'default_rate_card_id' => $this->rateCard()->id, 'notes' => 'alt'])->save();

        $this->actingAs($this->admin)->from(route('rental.profiles.index'))
            ->put(route('rental.profiles.update', $profile), [
                'asset_id' => $this->asset->sqid,
                'group_code' => '',
                'default_rate_card_id' => '',
                'buffer_before_hours' => 0,
                'buffer_after_hours' => 0,
                'is_rentable' => '1',
                'portal_bookable' => '0',
                'requires_inspection' => '0',
                'accessories' => '',
                'notes' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('rental.profiles.index'));

        $profile->refresh();
        $this->assertNull($profile->group_code);
        $this->assertNull($profile->default_rate_card_id);
        $this->assertEmpty($profile->accessories);
        $this->assertNull($profile->notes);
    }

    /** Die Pufferspalten nehmen kein NULL: ein geleertes Feld warf einen Serverfehler. */
    public function test_profile_update_reads_an_emptied_buffer_as_zero(): void {
        $profile = RentalProfile::query()->where('asset_id', $this->asset->id)->sole();
        $this->assertSame(4, $profile->buffer_after_hours);

        $this->actingAs($this->admin)->from(route('rental.profiles.index'))
            ->put(route('rental.profiles.update', $profile), [
                'asset_id' => $this->asset->sqid,
                'buffer_before_hours' => '',
                'buffer_after_hours' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('rental.profiles.index'));

        $this->assertSame(0, $profile->refresh()->buffer_before_hours);
        $this->assertSame(0, $profile->buffer_after_hours);
    }

    public function test_profile_edit_needs_the_manage_right_and_the_own_organization(): void {
        $profile = RentalProfile::query()->where('asset_id', $this->asset->id)->sole();
        // Buchhaltung liest den Verleih, pflegt ihn aber nicht.
        $reader = $this->userWithRole(\App\Enums\User\UserRole::Buchhaltung->value);
        $payload = ['asset_id' => $this->asset->sqid, 'group_code' => 'fremd'];

        $this->actingAs($reader)->get(route('rental.profiles.index'))
            ->assertOk()
            ->assertDontSee(route('rental.profiles.edit', $profile), false);
        $this->actingAs($reader)->get(route('rental.profiles.edit', $profile))->assertForbidden();
        $this->actingAs($reader)->put(route('rental.profiles.update', $profile), $payload)->assertForbidden();

        $otherOrg = \App\Models\Platform\Organization::factory()->create();
        $otherAsset = Asset::factory()->create(['organization_id' => $otherOrg->id]);
        $foreign = RentalProfile::query()->create(['organization_id' => $otherOrg->id, 'asset_id' => $otherAsset->id, 'group_code' => 'kran']);

        $this->actingAs($this->admin)->get(route('rental.profiles.edit', $foreign))->assertNotFound();
        $this->actingAs($this->admin)->put(route('rental.profiles.update', $foreign), $payload)->assertNotFound();
        $this->assertSame('kran', $foreign->refresh()->group_code);
    }
}
