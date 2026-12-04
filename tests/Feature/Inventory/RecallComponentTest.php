<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecallComponentTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\SerialStatus;
use App\Mail\RecallNoticeMail;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Inventory\{Recall, RecallItem, StockDelivery, StockSerial, Warehouse};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Models\Platform\User;
use App\Services\Inventory\{RecallPortalNotices, RecallService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** MVP-1928: der Rückruf eines Bauteils nennt die Geräte, in denen es verbaut ist, sperrt ihren Bestand und sagt warum. */
final class RecallComponentTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Warehouse $warehouse;

    private ArticleVariant $part;

    private ArticleVariant $device;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2030-03-20 09:00:00'));
        $this->setUpOrganization(['timezone' => 'UTC']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Hauptlager']);
        $this->part = $this->variant('Netzteil', 'NT-1');
        $this->device = $this->variant('Messgerät', 'MG-1');
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Alpha GmbH', 'email' => 'einkauf@alpha.test']);
    }

    private function variant(string $name, string $sku): ArticleVariant {
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'name' => $name, 'base_unit' => 'Stk']);

        return ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $article->id, 'sku' => $sku]);
    }

    private function order(string $number, string $good = '1'): ManufacturingOrder {
        $order = ManufacturingOrder::factory()->create(['organization_id' => $this->organization->id, 'number' => $number, 'article_id' => $this->device->article_id, 'article_variant_id' => $this->device->id]);
        $order->reports()->create(['produced_qty' => $good, 'good_qty' => $good, 'scrap_qty' => '0', 'rework_qty' => '0', 'reported_at' => now()]);

        return $order;
    }

    private function delivery(ManufacturingOrder $order, string $at = '2030-03-10 10:00:00', string $name = 'Messgerät'): StockDelivery {
        return StockDelivery::query()->create([
            'organization_id' => $this->organization->id, 'manufacturing_order_id' => $order->id, 'article_variant_id' => $this->device->id,
            'warehouse_id' => $this->warehouse->id, 'customer_id' => $this->customer->id, 'quantity' => '1', 'unit' => 'Stk', 'name_snapshot' => $name,
            'stock_status' => 'delivered', 'facturation_status' => 'pending', 'delivered_at' => Carbon::parse($at),
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function serial(ArticleVariant $variant, string $no, SerialStatus $status, array $attributes = []): StockSerial {
        return StockSerial::factory()->create($attributes + [
            'organization_id' => $this->organization->id, 'article_id' => $variant->article_id, 'article_variant_id' => $variant->id,
            'serial_no' => $no, 'status' => $status->value, 'warehouse_id' => $status === SerialStatus::InStock ? $this->warehouse->id : null,
        ]);
    }

    private function installed(string $no, ManufacturingOrder $in): StockSerial {
        return $this->serial($this->part, $no, SerialStatus::Installed, ['installed_manufacturing_order_id' => $in->id]);
    }

    private function shipped(string $no, ManufacturingOrder $from, ?StockDelivery $delivery = null): StockSerial {
        $delivery ??= $this->delivery($from);

        return $this->serial($this->device, $no, SerialStatus::Shipped, ['manufacturing_order_id' => $from->id, 'stock_delivery_id' => $delivery->id, 'customer_id' => $this->customer->id]);
    }

    /** @param array<string, mixed> $data */
    private function recall(array $data = []): Recall {
        return app(RecallService::class)->create($this->part, $data + ['kind' => 'safety', 'title' => 'Brandgefahr', 'reason' => 'Netzteil überhitzt.', 'is_blocking_stock' => true], $this->admin);
    }

    public function test_the_devices_of_an_installed_part_are_named_blocked_and_explained(): void {
        $order = $this->order('FA-10', '2');
        $this->installed('NT-100', $order);
        $shipped = $this->shipped('MG-100', $order);
        $inStock = $this->serial($this->device, 'MG-101', SerialStatus::InStock, ['manufacturing_order_id' => $order->id]);
        $clean = $this->order('FA-11');
        $this->installed('NT-999', $clean);
        $this->shipped('MG-110', $clean);
        $untouched = $this->serial($this->device, 'MG-111', SerialStatus::InStock, ['manufacturing_order_id' => $clean->id]);
        $recall = $this->recall(['serial_numbers' => ['NT-100']]);
        $why = 'Aus Auftrag FA-10; dort ist Bauteil Netzteil (NT-1), Nummer NT-100, verbaut.';

        $this->actingAs($this->admin)->get(route('recalls.show', $recall))->assertOk()
            ->assertSee('MG-100')->assertSee('MG-101')->assertSee($why)->assertSee(__('recall.preview.in_stock', ['place' => 'Hauptlager']))
            ->assertDontSee('MG-110')->assertDontSee('MG-111');

        $this->actingAs($this->admin)->post(route('recalls.transition', $recall), ['status' => 'active'])->assertSessionHas('success');

        $item = RecallItem::query()->sole();
        $this->assertSame([$shipped->id, $this->customer->id, $shipped->stock_delivery_id], [$item->stock_serial_id, $item->customer_id, $item->stock_delivery_id]);
        $this->assertSame([$why], RecallItem::describeComponents($item->components ?? []));
        $this->assertSame([SerialStatus::Blocked, SerialStatus::InStock], [$inStock->fresh()?->status, $untouched->fresh()?->status]);
        $this->assertSame($recall->number, $inStock->fresh()?->blocked_reason);
        $this->actingAs($this->admin)->get(route('recalls.show', $recall))->assertOk()->assertSee('MG-100')->assertSee($why);

        // Der Grund ist festgeschrieben, auch wenn das Bauteil danach ausgebaut wird.
        StockSerial::query()->where('serial_no', 'NT-100')->update(['installed_manufacturing_order_id' => null, 'status' => SerialStatus::InStock->value]);
        $this->actingAs($this->admin)->get(route('recalls.show', $recall))->assertSee($why);

        $this->actingAs($this->admin)->post(route('recalls.transition', $recall), ['status' => 'cancelled'])->assertSessionHas('success');
        $this->assertSame(SerialStatus::InStock, $inStock->fresh()?->status);
    }

    /** MVP-1966: Auch über das Bauteil gesperrte Geräte gehen an den Rückruf über, der sie weiter hält. */
    public function test_a_device_stays_blocked_while_another_recall_of_its_part_is_open(): void {
        $order = $this->order('FA-12');
        $this->installed('NT-120', $order);
        $device = $this->serial($this->device, 'MG-120', SerialStatus::InStock, ['manufacturing_order_id' => $order->id]);
        $service = app(RecallService::class);
        $first = $service->activate($this->recall(['serial_numbers' => ['NT-120']]), $this->admin);
        $other = $service->activate($this->recall(['serial_numbers' => ['NT-999']]), $this->admin);
        $second = $service->activate($this->recall(['serial_numbers' => ['NT-120']]), $this->admin);
        $this->assertSame($first->number, $device->fresh()?->blocked_reason);

        $service->cancel($first->fresh(), $this->admin);
        $this->assertSame($second->number, $device->fresh()?->blocked_reason);

        $service->cancel($other->fresh(), $this->admin);
        $service->cancel($second->fresh(), $this->admin);
        $this->assertSame(SerialStatus::InStock, $device->fresh()?->status);
    }

    public function test_an_order_with_one_device_says_that_the_device_contains_the_part(): void {
        $order = $this->order('FA-20');
        $this->installed('NT-200', $order);
        $this->installed('NT-201', $order);
        $this->shipped('MG-200', $order);

        $recall = app(RecallService::class)->activate($this->recall(), $this->admin);

        $this->assertSame(['Enthält Bauteil Netzteil (NT-1), Nummer NT-200, NT-201 (Auftrag FA-20).'], RecallItem::describeComponents($recall->items()->sole()->components ?? []));
    }

    public function test_devices_without_numbers_are_found_through_their_order(): void {
        $order = $this->order('FA-30', '5');
        $this->installed('NT-300', $order);
        $delivery = $this->delivery($order);
        // Auslieferung aus demselben Auftrag, aber ein Stück eines anderen: nicht betroffen.
        $other = $this->order('FA-31');
        $this->shipped('MG-310', $other, $this->delivery($order, '2030-03-11 10:00:00'));

        $recall = app(RecallService::class)->activate($this->recall(), $this->admin);

        $item = $recall->items()->sole();
        $this->assertSame([$delivery->id, null, '1.0000'], [$item->stock_delivery_id, $item->stock_serial_id, $item->quantity]);
    }

    public function test_a_device_that_is_itself_a_part_leads_to_the_next_device(): void {
        $module = $this->order('FA-40');
        $this->installed('NT-400', $module);
        $machine = $this->order('FA-41');
        $this->serial($this->device, 'MG-400', SerialStatus::Installed, ['manufacturing_order_id' => $module->id, 'installed_manufacturing_order_id' => $machine->id]);
        $outer = $this->variant('Anlage', 'AN-1');
        $delivery = $this->delivery($machine, name: 'Anlage');
        $serial = $this->serial($outer, 'AN-400', SerialStatus::Shipped, ['manufacturing_order_id' => $machine->id, 'stock_delivery_id' => $delivery->id, 'customer_id' => $this->customer->id]);

        $recall = app(RecallService::class)->activate($this->recall(), $this->admin);

        $item = $recall->items()->sole();
        $this->assertSame([$serial->id, ['Enthält Bauteil Messgerät (MG-1), Nummer MG-400 (Auftrag FA-41).']], [$item->stock_serial_id, RecallItem::describeComponents($item->components ?? [])]);
    }

    public function test_only_installed_numbers_count_and_the_delivery_period_applies(): void {
        $order = $this->order('FA-50', '3');
        // Verschrottet, ausgebaut oder nur im Lager: kein Gerät.
        $this->serial($this->part, 'NT-500', SerialStatus::Scrapped, ['installed_manufacturing_order_id' => $order->id]);
        $this->serial($this->part, 'NT-501', SerialStatus::InStock);
        $this->shipped('MG-500', $order);
        $this->assertSame(0, app(RecallService::class)->activate($this->recall(), $this->admin)->items()->count());

        // Ein gesperrtes, aber verbautes Bauteil zählt.
        $this->serial($this->part, 'NT-502', SerialStatus::Blocked, ['installed_manufacturing_order_id' => $order->id, 'blocked_from_status' => SerialStatus::Installed->value]);
        $late = $this->shipped('MG-501', $order, $this->delivery($order, '2030-03-15 23:30:00'));
        $recall = app(RecallService::class)->activate($this->recall(['delivered_from' => '2030-03-11', 'delivered_until' => '2030-03-15']), $this->admin);

        $this->assertSame([$late->id], $recall->items()->pluck('stock_serial_id')->all());
    }

    public function test_customers_read_the_device_and_the_part(): void {
        Mail::fake();
        $order = $this->order('FA-60');
        $this->installed('NT-600', $order);
        $this->shipped('MG-600', $order);
        $recall = app(RecallService::class)->activate($this->recall(['customer_message' => 'Bitte ausschalten.']), $this->admin);

        $this->assertSame(1, app(RecallService::class)->sendNotices($recall, $this->admin)['sent']);

        Mail::assertQueued(RecallNoticeMail::class, function (RecallNoticeMail $mail): bool {
            $text = (string) ($mail->content()->with['text'] ?? '');

            return str_contains($text, 'wir rufen folgendes Produkt zurück: Messgerät.') && str_contains($text, 'Grund ist das enthaltene Bauteil Netzteil (NT-1).') && str_contains($text, 'MG-600') && ! str_contains($text, 'FA-60');
        });
        $notice = app(RecallPortalNotices::class)->portalNotices($this->organization, $this->customer);
        $this->assertStringContainsString('Messgerät', json_encode($notice, JSON_UNESCAPED_UNICODE) ?: '');
    }

    public function test_a_part_that_was_only_installed_can_be_recalled(): void {
        $this->installed('NT-700', $this->order('FA-70'));

        $this->actingAs($this->admin)->get(route('recalls.create'))->assertOk()->assertSee($this->part->sqid);
    }
}
