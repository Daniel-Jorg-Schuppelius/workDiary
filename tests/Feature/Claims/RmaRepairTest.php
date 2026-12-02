<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RmaRepairTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Claims;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimRmaStatus};
use App\Enums\CustomerPortal\PortalCapability;
use App\Enums\Inventory\{SerialSource, SerialStatus, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockMovement, StockSerial, StockValuation, Warehouse};
use App\Models\Platform\User;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService};
use App\Services\Inventory\{InventoryLedger, SerialService, ValuationService};
use App\Services\Manufacturing\DeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\{WithOrganization, WithPortalVisibility};
use Tests\TestCase;

/** „Reparatur“ lässt die Rücksendung offen; danach folgt genau eine Entscheidung, auch „Zurück an den Kunden“ (MVP-1902). */
final class RmaRepairTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPortalVisibility;

    private User $admin;

    private Customer $customer;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private StockSerial $serial;

    private ClaimRmaService $rmas;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR', 'serial_required' => true]);
        $this->variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $this->article->id, 'is_default' => true, 'option_signature' => 'default', 'sku' => 'MESS-3', 'currency' => 'EUR']);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->rmas = app(ClaimRmaService::class);

        // Zwei Stück zu 12,00; eines geht mit seiner Nummer an den Kunden.
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '2', '12.00');
        $this->serial = app(SerialService::class)->register($this->variant, 'MG-100', SerialSource::Purchased, $this->warehouse);
        app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '1', customer: $this->customer, serialIds: [$this->serial->id]);
    }

    private function received(StockState $state = StockState::Quality, ?StockSerial $serial = null, ?Customer $customer = null): ClaimRmaReturn {
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, [
            'title' => 'Messgerät zeigt falsch an', 'source' => 'manual', 'priority' => 'normal', 'severity' => 'minor', 'customer_id' => ($customer ?? $this->customer)->id,
        ]);
        $rma = $this->rmas->announce($case, ['article_id' => $this->article->id, 'article_variant_id' => $this->variant->id, 'stock_serial_id' => ($serial ?? $this->serial)->id, 'qty' => '1']);

        return $this->rmas->receive($rma, $this->admin, ['warehouse_id' => $this->warehouse->id, 'stock_state' => $state]);
    }

    private function decide(ClaimRmaReturn $rma, ClaimRmaDisposition $disposition, ?string $note = null): ClaimRmaReturn {
        return $this->rmas->decideDisposition($rma->fresh() ?? $rma, $this->admin, $disposition, $note);
    }

    /** @return array{string, string} physisch, Quarantäne */
    private function stock(StockState $state = StockState::Quality): array {
        $ledger = app(InventoryLedger::class);

        return [$ledger->balance($this->variant, $this->warehouse, StockState::Physical), $ledger->balance($this->variant, $this->warehouse, $state)];
    }

    private function bookQty(): string {
        return bcadd(StockValuation::query()->where('article_variant_id', $this->variant->id)->sole()->qty_on_hand, '0', 4);
    }

    public function test_repair_keeps_the_return_open_and_the_goods_in_quarantine(): void {
        $rma = $this->received();
        $movements = StockMovement::query()->count();

        $this->actingAs($this->admin)->post(route('claims.rma.disposition', $rma), ['disposition' => 'repair', 'disposition_note' => 'Sensor tauschen'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', __('claims.rma.flash.in_repair'));

        $rma->refresh();
        $this->assertSame([ClaimRmaStatus::InRepair, ClaimRmaDisposition::Repair, 'Sensor tauschen'], [$rma->status, $rma->disposition, $rma->disposition_note]);
        $this->assertSame([$movements, SerialStatus::Returned], [StockMovement::query()->count(), $this->serial->fresh()?->status]);
        $this->assertSame(['2.0000', '1.0000'], $this->stock());

        // Die Akte bietet die Folgeentscheidung an, aber nicht noch einmal „Reparatur“.
        $page = $this->actingAs($this->admin)->get(route('claims.show', $rma->claimCase))->assertOk()
            ->assertSee(__('enums.claims.claim_rma_status.in_repair'))
            ->assertSee('Sensor tauschen');
        // Nur im Dialog prüfen: „repair“ ist auch eine Maßnahmenart der Akte.
        $this->assertSame(1, preg_match('/<dialog[^>]*id="claim-rma-disposition-' . $rma->id . '".*?<\/dialog>/s', (string) $page->getContent(), $dialog));
        $this->assertStringContainsString('value="return_to_customer"', $dialog[0]);
        $this->assertStringNotContainsString('value="repair"', $dialog[0]);

        $this->actingAs($this->admin)->post(route('claims.rma.disposition', $rma), ['disposition' => 'repair'])
            ->assertSessionHasErrors(['disposition' => __('claims.rma.error.already_in_repair')]);

        // Der Kunde sieht den Zwischenstand.
        $this->allowPortal($this->customer, [PortalCapability::Claims->value]);
        $portalUser = User::factory()->kunde((int) $this->customer->id, (int) $this->organization->id)->create(['organization_id' => $this->organization->id]);
        $this->actingAs($portalUser, 'customer')->get(route('customer.claims.show', $rma->claimCase))->assertOk()->assertSee(__('enums.claims.claim_rma_status.in_repair'));
    }

    public function test_back_to_the_customer_takes_the_goods_out_and_marks_the_serial_as_shipped(): void {
        $rma = $this->received();
        $this->decide($rma, ClaimRmaDisposition::Repair);
        $this->assertSame('2.0000', $this->bookQty());

        $decided = $this->decide($rma, ClaimRmaDisposition::ReturnToCustomer, 'Sensor getauscht');

        $this->assertTrue($decided->stockBooked);
        $this->assertSame([ClaimRmaStatus::Completed, ClaimRmaDisposition::ReturnToCustomer], [$decided->status, $decided->disposition]);
        $this->assertSame(['1.0000', '0.0000'], $this->stock());
        // Bewerteter Abgang: das Stück verlässt das Buch zum Stückwert 12,00.
        $issue = StockMovement::query()->where('idempotency_key', 'claim-rma:' . $rma->id . ':rtc-stock')->sole();
        $this->assertSame(['-1.0000', '12.0000', $this->serial->id], [bcadd((string) $issue->qty_base, '0', 4), bcadd($issue->cost_unit?->getAmount() ?? '0', '0', 4), $issue->stock_serial_id]);
        $this->assertSame('1.0000', $this->bookQty());
        $serial = $this->serial->fresh();
        $this->assertSame([SerialStatus::Shipped, $this->customer->id, null], [$serial?->status, $serial?->customer_id, $serial?->warehouse_id]);
        $this->assertTrue(app(SerialService::class)->wasShippedTo($this->organization->id, 'MG-100', $this->customer));

        foreach (ClaimRmaDisposition::cases() as $again) {
            try {
                $this->decide($rma, $again);
                $this->fail('Nach der Folgeentscheidung gibt es keine weitere.');
            } catch (RuntimeException $e) {
                $this->assertSame(__('Über diese Rücksendung ist bereits entschieden.'), $e->getMessage());
            }
        }

        // Das Stück ist wieder beim Kunden und kann erneut zurückkommen.
        $this->received();
        $this->assertSame(['2.0000', '1.0000'], $this->stock());
    }

    public function test_damaged_goods_leave_only_the_quarantine_on_the_way_back_to_the_customer(): void {
        // „Beschädigt“ ist kein physischer Bestand: ausgebucht wird nur der Zustand.
        $rma = $this->received(StockState::Damaged);
        $this->assertSame(['1.0000', '1.0000'], $this->stock(StockState::Damaged));

        $this->decide($rma, ClaimRmaDisposition::Repair);
        $this->decide($rma, ClaimRmaDisposition::ReturnToCustomer);

        $this->assertSame(['1.0000', '0.0000'], $this->stock(StockState::Damaged));
        $this->assertSame(['1.0000', SerialStatus::Shipped], [$this->bookQty(), $this->serial->fresh()?->status]);
    }

    public function test_the_serial_goes_to_the_customer_of_the_case(): void {
        $reseller = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $rma = $this->received(customer: $reseller);
        $this->decide($rma, ClaimRmaDisposition::ReturnToCustomer);
        $this->assertSame([SerialStatus::Shipped, $reseller->id], [$this->serial->fresh()?->status, $this->serial->fresh()?->customer_id]);
    }

    /** @return array<string, array{ClaimRmaDisposition, SerialStatus, string}> */
    public static function followUps(): array {
        return [
            'einlagern' => [ClaimRmaDisposition::Restock, SerialStatus::InStock, '2.0000'],
            'verschrotten' => [ClaimRmaDisposition::Scrap, SerialStatus::Scrapped, '1.0000'],
            'entsorgen' => [ClaimRmaDisposition::Dispose, SerialStatus::Scrapped, '1.0000'],
            'Lieferant' => [ClaimRmaDisposition::ReturnToSupplier, SerialStatus::AtSupplier, '1.0000'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('followUps')]
    public function test_every_other_decision_is_possible_after_the_repair(ClaimRmaDisposition $disposition, SerialStatus $status, string $physical): void {
        $rma = $this->received();
        $this->decide($rma, ClaimRmaDisposition::Repair);
        $this->decide($rma, $disposition);

        $this->assertSame([$physical, '0.0000'], $this->stock());
        $this->assertSame([ClaimRmaStatus::Completed, $status], [$rma->fresh()?->status, $this->serial->fresh()?->status]);
        $this->assertSame($physical, $this->bookQty());
    }

    public function test_a_return_in_repair_counts_as_open_for_the_serial(): void {
        $rma = $this->received();
        $this->decide($rma, ClaimRmaDisposition::Repair);

        try {
            $this->received();
            $this->fail('Das Stück ist noch in Reparatur und geht kein zweites Mal ein.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.serial.return_rejected.open_return', ['serial' => 'MG-100', 'rma' => $rma->rma_number]), $e->getMessage());
        }
        $this->assertSame(['2.0000', '1.0000'], $this->stock());
    }

    public function test_a_blocked_serial_does_not_go_back_to_the_customer(): void {
        $rma = $this->received();
        app(SerialService::class)->block($this->serial, 'Rückruf R-9');

        $this->actingAs($this->admin)->post(route('claims.rma.disposition', $rma), ['disposition' => 'return_to_customer'])
            ->assertSessionHasErrors(['disposition' => __('inventory.serial.error.blocked_to_customer', ['serial' => 'MG-100', 'reason' => 'Rückruf R-9'])]);
        $this->assertSame([ClaimRmaStatus::Received, SerialStatus::Blocked], [$rma->fresh()?->status, $this->serial->fresh()?->status]);
        $this->assertSame(['2.0000', '1.0000'], $this->stock());

        app(SerialService::class)->unblock($this->serial);
        $this->decide($rma, ClaimRmaDisposition::ReturnToCustomer);
        $this->assertSame(SerialStatus::Shipped, $this->serial->fresh()?->status);
    }

    /** Altbestand: „Reparatur“ hatte abgeschlossen, die Ware liegt noch in Quarantäne. */
    public function test_the_command_reopens_old_repairs_with_goods_in_quarantine(): void {
        $stuck = $this->received();
        $stuck->forceFill(['status' => ClaimRmaStatus::Completed->value, 'disposition' => ClaimRmaDisposition::Repair->value])->save();
        // Ohne Lagerbezug gibt es nichts zu entscheiden.
        $case = $stuck->claimCase;
        $this->assertNotNull($case);
        $documented = $this->rmas->announce($case, ['serial_no' => 'unbekannt']);
        $documented->forceFill(['status' => ClaimRmaStatus::Completed->value, 'disposition' => ClaimRmaDisposition::Repair->value])->save();

        $this->artisan('claims:returns:reopen-repairs', ['--dry-run' => true])->expectsOutputToContain('würde wieder geöffnet')->assertExitCode(0);
        $this->assertSame(ClaimRmaStatus::Completed, $stuck->fresh()?->status);

        $movements = StockMovement::query()->count();
        $this->artisan('claims:returns:reopen-repairs')->expectsOutputToContain((string) $stuck->rma_number)->assertExitCode(0);
        $this->assertSame([ClaimRmaStatus::InRepair, ClaimRmaStatus::Completed, $movements], [$stuck->fresh()?->status, $documented->fresh()?->status, StockMovement::query()->count()]);
        $this->artisan('claims:returns:reopen-repairs')->expectsOutputToContain('Keine Rücksendung')->assertExitCode(0);

        $this->decide($stuck, ClaimRmaDisposition::Restock);
        $this->assertSame(['2.0000', '0.0000'], $this->stock());
        $this->artisan('claims:returns:reopen-repairs')->expectsOutputToContain('Keine Rücksendung')->assertExitCode(0);
    }

    public function test_a_repair_after_the_follow_up_decision_is_not_reopened(): void {
        $rma = $this->received();
        $this->decide($rma, ClaimRmaDisposition::Scrap);
        $this->assertFalse($this->rmas->reopenRepair($rma->refresh(), true));
        $this->assertSame(ClaimRmaStatus::Completed, $rma->fresh()?->status);
    }
}
