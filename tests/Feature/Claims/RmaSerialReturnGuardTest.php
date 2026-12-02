<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RmaSerialReturnGuardTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Claims;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimRmaStatus};
use App\Enums\Inventory\{SerialSource, SerialStatus, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Claims\{ClaimCase, ClaimRmaReturn};
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockSerial, Warehouse};
use App\Models\Platform\User;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService};
use App\Services\Inventory\InventoryLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Der RMA-Wareneingang prüft die Seriennummer am gesperrt gelesenen Stand (MVP-1897): ein Stück, das auf Lager steht,
 * verschrottet ist oder für das schon ein offener Eingang gebucht ist, geht nicht noch einmal ein; eine gesperrte
 * Nummer bleibt über Rücknahme und Wiedereinlagerung gesperrt.
 */
final class RmaSerialReturnGuardTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private ClaimRmaService $rmas;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Umwälzpumpe']);
        $this->variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $this->article->id, 'sku' => 'UP-25']);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Hauptlager']);
        $this->rmas = app(ClaimRmaService::class);
    }

    private function serial(string $no, SerialStatus $status, ?string $blockedReason = null): StockSerial {
        return StockSerial::query()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $this->article->id,
            'article_variant_id' => $this->variant->id,
            'serial_no' => $no,
            'status' => $status->value,
            'source' => SerialSource::Purchased->value,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $status === SerialStatus::InStock ? $this->warehouse->id : null,
            'blocked_reason' => $blockedReason,
        ]);
    }

    private function announced(StockSerial $serial): ClaimRmaReturn {
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, [
            'title' => 'Pumpe läuft nicht an',
            'source' => 'manual',
            'priority' => 'normal',
            'severity' => 'minor',
            'customer_id' => $this->customer->id,
        ]);
        $this->assertInstanceOf(ClaimCase::class, $case);

        return $this->rmas->announce($case, [
            'article_id' => $this->article->id,
            'article_variant_id' => $this->variant->id,
            'stock_serial_id' => $serial->id,
            'serial_no' => $serial->serial_no,
            'qty' => '1',
        ]);
    }

    private function receive(ClaimRmaReturn $rma): ClaimRmaReturn {
        return $this->rmas->receive($rma, $this->admin, ['warehouse_id' => $this->warehouse->id, 'stock_state' => StockState::Quality]);
    }

    private function balance(StockState $state): string {
        return app(InventoryLedger::class)->balance($this->variant, $this->warehouse, $state);
    }

    /** Die Auslieferung führt den Status nicht: ein ausgeliefertes Stück steht „auf Lager“ und muss zurückkommen können. */
    public function test_a_serial_in_stock_is_received_as_a_return(): void {
        $serial = $this->serial('SN-UP-10', SerialStatus::InStock);
        $rma = $this->announced($serial);

        $this->actingAs($this->admin)->post(route('claims.rma.receive', $rma), ['stock_state' => 'quality', 'warehouse_id' => $this->warehouse->sqid])
            ->assertSessionMissing('error');

        $this->assertSame(['1.0000', '1.0000'], [$this->balance(StockState::Physical), $this->balance(StockState::Quality)]);
        $this->assertSame(SerialStatus::Returned, $serial->fresh()?->status);
    }

    public function test_a_scrapped_serial_is_not_received_as_a_return(): void {
        $rma = $this->announced($this->serial('SN-UP-11', SerialStatus::Scrapped));

        try {
            $this->receive($rma);
            $this->fail('Eine verschrottete Seriennummer ist als Rückläufer eingegangen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.serial.return_rejected.scrapped', ['serial' => 'SN-UP-11']), $e->getMessage());
        }
        $this->assertSame('0.0000', $this->balance(StockState::Physical));
    }

    public function test_a_second_return_of_the_same_serial_waits_for_the_decision_on_the_first(): void {
        $serial = $this->serial('SN-UP-12', SerialStatus::Shipped);
        $first = $this->announced($serial);
        // Zweite Akte, geladen bevor die erste eingeht: ihr Modell kennt die Seriennummer noch als „ausgeliefert“.
        $second = $this->announced($serial)->load('stockSerial');
        $this->assertSame(SerialStatus::Shipped, $second->stockSerial?->status);

        $this->receive($first);
        try {
            $this->receive($second);
            $this->fail('Dieselbe Seriennummer ist zweimal eingegangen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.serial.return_rejected.open_return', ['serial' => 'SN-UP-12', 'rma' => $first->rma_number]), $e->getMessage());
        }

        $this->assertSame(['1.0000', '1.0000'], [$this->balance(StockState::Physical), $this->balance(StockState::Quality)]);
        $this->assertSame(ClaimRmaStatus::Announced, $second->fresh()?->status);

        // Nach der Rücksendung an den Lieferanten ist das Stück wieder draußen: ein neuer Eingang ist möglich.
        $this->rmas->decideDisposition($first, $this->admin, ClaimRmaDisposition::ReturnToSupplier);
        $this->assertSame(['0.0000', '0.0000'], [$this->balance(StockState::Physical), $this->balance(StockState::Quality)]);
        $this->receive($second->fresh() ?? $second);
        $this->assertSame(['1.0000', '1.0000'], [$this->balance(StockState::Physical), $this->balance(StockState::Quality)]);
    }

    public function test_a_serial_scrapped_by_the_first_return_is_not_received_again(): void {
        $serial = $this->serial('SN-UP-13', SerialStatus::Shipped);
        $first = $this->announced($serial);
        $second = $this->announced($serial);

        $this->receive($first);
        $this->rmas->decideDisposition($first, $this->admin, ClaimRmaDisposition::Scrap);

        try {
            $this->receive($second);
            $this->fail('Eine verschrottete Seriennummer ist als Rückläufer eingegangen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.serial.return_rejected.scrapped', ['serial' => 'SN-UP-13']), $e->getMessage());
        }
        $this->assertSame('0.0000', $this->balance(StockState::Physical));
    }

    public function test_a_blocked_serial_stays_blocked_through_return_and_restock(): void {
        $serial = $this->serial('SN-UP-14', SerialStatus::Blocked, 'Rückruf R-1');
        $rma = $this->announced($serial);

        $this->receive($rma);
        $fresh = $serial->fresh();
        $this->assertSame([SerialStatus::Blocked, 'Rückruf R-1', $this->warehouse->id], [$fresh?->status, $fresh?->blocked_reason, $fresh?->warehouse_id]);
        $this->assertSame(['1.0000', '1.0000'], [$this->balance(StockState::Physical), $this->balance(StockState::Quality)]);

        // Ein zweiter Eingang derselben gesperrten Nummer bleibt abgewiesen.
        try {
            $this->receive($this->announced($serial));
            $this->fail('Dieselbe gesperrte Seriennummer ist zweimal eingegangen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.serial.return_rejected.open_return', ['serial' => 'SN-UP-14', 'rma' => $rma->rma_number]), $e->getMessage());
        }

        $this->rmas->decideDisposition($rma, $this->admin, ClaimRmaDisposition::Restock);
        $fresh = $serial->fresh();
        $this->assertSame([SerialStatus::Blocked, 'Rückruf R-1'], [$fresh?->status, $fresh?->blocked_reason]);
        $this->assertFalse($fresh->status->isShippable());
        $this->assertSame(['1.0000', '0.0000'], [$this->balance(StockState::Physical), $this->balance(StockState::Quality)]);
    }

    public function test_a_shipped_serial_is_returned_and_restocked_as_before(): void {
        $serial = $this->serial('SN-UP-15', SerialStatus::Shipped);
        $rma = $this->announced($serial);

        $this->receive($rma);
        $this->assertSame(SerialStatus::Returned, $serial->fresh()?->status);
        $this->rmas->decideDisposition($rma, $this->admin, ClaimRmaDisposition::Restock);
        $this->assertSame([SerialStatus::InStock, $this->warehouse->id], [$serial->fresh()?->status, $serial->fresh()?->warehouse_id]);
    }
}
