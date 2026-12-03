<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialDeliveryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Manufacturing;

use App\Enums\Inventory\{ScanAction, SerialSource, SerialStatus, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Inventory\{RecallItem, StockDelivery, StockMovement, StockSerial, Warehouse};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Models\Platform\{Organization, User};
use App\Services\Claims\PortalReturnService;
use App\Services\Inventory\{InventoryLedger, RecallService, ScanActionService, SerialService, ValuationService};
use App\Services\Manufacturing\DeliveryService;
use App\Services\Shipping\ParcelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Die Auslieferung führt den Serienstatus (MVP-1901): Auswahl, Pflicht, Prüfung im Dienst, Nacherfassen. */
final class SerialDeliveryTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private ManufacturingOrder $order;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Regelpumpe', 'serial_required' => true, 'manufacturable' => true, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = $this->variant($this->article, 'RP-1');
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Hauptlager']);
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '5', '10.00');
        $this->order = ManufacturingOrder::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $this->article->id, 'article_variant_id' => $this->variant->id,
            'warehouse_id' => $this->warehouse->id, 'customer_id' => $this->customer->id, 'status' => 'in_progress', 'number' => 'FA-7',
        ]);
    }

    private function variant(Article $article, string $sku): ArticleVariant {
        return ArticleVariant::factory()->create(['organization_id' => $article->organization_id, 'article_id' => $article->id, 'is_default' => true, 'option_signature' => 'default', 'sku' => $sku, 'currency' => 'EUR']);
    }

    private function serial(string $no, SerialStatus $status = SerialStatus::InStock, ?Warehouse $warehouse = null, ?ArticleVariant $variant = null): StockSerial {
        $variant ??= $this->variant;

        return StockSerial::factory()->create([
            'organization_id' => $variant->organization_id, 'article_id' => $variant->article_id, 'article_variant_id' => $variant->id,
            'serial_no' => $no, 'status' => $status->value, 'warehouse_id' => ($warehouse ?? $this->warehouse)->id,
        ]);
    }

    /** @param list<StockSerial> $serials */
    private function deliver(string $qty, array $serials = [], string $numbers = ''): \Illuminate\Testing\TestResponse {
        return $this->actingAs($this->admin)->from(route('manufacturing-orders.show', $this->order))->call('POST', route('manufacturing-orders.deliver', $this->order), [
            'quantity' => $qty, 'serials' => array_map(static fn (StockSerial $s): string => $s->sqid, $serials), 'serial_numbers' => $numbers,
        ]);
    }

    private function physical(?Warehouse $warehouse = null): string {
        return app(InventoryLedger::class)->balance($this->variant, $warehouse ?? $this->warehouse, StockState::Physical);
    }

    private function assertNothingDelivered(): void {
        $this->assertSame(0, StockDelivery::query()->count());
        $this->assertSame('5.0000', $this->physical());
        $this->assertSame(0, StockSerial::query()->where('status', SerialStatus::Shipped->value)->count());
    }

    public function test_the_dialog_offers_only_deliverable_numbers_of_this_variant_and_warehouse(): void {
        $this->serial('RP-FREI');
        $this->serial('RP-GESPERRT', SerialStatus::Blocked);
        $this->serial('RP-ANDERSWO', SerialStatus::InStock, Warehouse::factory()->create(['organization_id' => $this->organization->id]));
        $this->serial('AN-FREMD', variant: $this->variant(Article::factory()->create(['organization_id' => $this->organization->id]), 'AN-1'));

        $this->actingAs($this->admin)->get(route('manufacturing-orders.show', $this->order))->assertOk()
            ->assertSee(route('manufacturing-orders.deliver.form', $this->order), false);
        $this->actingAs($this->admin)->get(route('manufacturing-orders.deliver.form', $this->order))->assertOk()
            ->assertSee('RP-FREI')->assertDontSee('RP-GESPERRT')->assertDontSee('RP-ANDERSWO')->assertDontSee('AN-FREMD')
            ->assertSee(__('inventory.serial.issue.hint_required'))
            ->assertDontSee('alert-warning', false);

        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($user)->get(route('manufacturing-orders.deliver.form', $this->order))->assertForbidden();
    }

    public function test_a_delivery_sets_the_numbers_to_shipped_and_the_readers_work(): void {
        $a = $this->serial('RP-A');
        $b = $this->serial('RP-B');
        $stays = $this->serial('RP-C');

        $this->deliver('2', [$a], 'RP-B')->assertSessionHasNoErrors()->assertSessionHas('success');

        $delivery = StockDelivery::query()->sole();
        foreach ([$a, $b] as $serial) {
            $fresh = $serial->fresh();
            $this->assertSame([SerialStatus::Shipped, $this->customer->id, $delivery->id, null], [$fresh?->status, $fresh?->customer_id, $fresh?->stock_delivery_id, $fresh?->warehouse_id]);
            $this->assertNotNull($fresh?->shipped_at);
        }
        $this->assertSame(SerialStatus::InStock, $stays->fresh()?->status);
        $this->assertSame('3.0000', $this->physical());

        // Garantieprüfung, Packstücke, Portal und Rückruf lesen genau diese Felder.
        $this->assertTrue(app(SerialService::class)->wasShippedTo($this->organization->id, 'RP-A', $this->customer));
        $this->assertFalse(app(SerialService::class)->wasShippedTo($this->organization->id, 'RP-C', $this->customer));
        $this->assertSame(['RP-A', 'RP-B'], app(ParcelService::class)->assignableSerials($delivery)->pluck('serial_no')->all());

        $portalUser = User::factory()->kunde((int) $this->customer->id, (int) $this->organization->id)->create(['organization_id' => $this->organization->id]);
        $data = ['delivery_id' => $delivery->id, 'title' => 'Pumpe steht', 'description' => 'Seit gestern ohne Funktion.', 'quantity' => '1'];
        $result = app(PortalReturnService::class)->submit($portalUser, $this->customer, $data + ['serial_no' => 'RP-A']);
        $this->assertSame($a->id, $result['rma']->stock_serial_id);
        try {
            app(PortalReturnService::class)->submit($portalUser, $this->customer, $data + ['serial_no' => 'RP-C']);
            $this->fail('Eine Nummer aus dem Lager gehört nicht zur Auslieferung.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('serial_no', $e->errors());
        }

        $recalls = app(RecallService::class);
        $recall = $recalls->create($this->variant, ['kind' => 'safety', 'title' => 'Dichtung', 'reason' => 'Dichtung fehlerhaft.', 'serial_numbers' => ['RP-B'], 'is_blocking_stock' => false], $this->admin);
        $this->assertSame([$delivery->id], $recalls->affectedDeliveries($recall)->pluck('id')->all());
        $recalls->activate($recall, $this->admin);
        $this->assertSame([$b->id, $this->customer->id], [RecallItem::query()->sole()->stock_serial_id, RecallItem::query()->sole()->customer_id]);
    }

    public function test_a_required_number_is_never_left_out(): void {
        $a = $this->serial('RP-A');
        $b = $this->serial('RP-B');

        $this->deliver('2')->assertSessionHasErrors(['quantity' => trans_choice('inventory.serial.issue.error.too_few', 0, ['chosen' => 0, 'qty' => '2'])]);
        $this->deliver('2', [$a])->assertSessionHasErrors(['quantity' => trans_choice('inventory.serial.issue.error.too_few', 1, ['chosen' => 1, 'qty' => '2'])]);
        $this->deliver('1', [$a, $b])->assertSessionHasErrors(['quantity' => trans_choice('inventory.serial.issue.error.too_many', 2, ['chosen' => 2, 'qty' => '1'])]);
        $this->deliver('1.5', [$a])->assertSessionHasErrors(['quantity' => __('inventory.serial.issue.error.whole_qty')]);
        $this->assertNothingDelivered();
    }

    public function test_unknown_and_foreign_ids_are_an_error_instead_of_being_skipped(): void {
        $a = $this->serial('RP-A');
        $other = Organization::factory()->create();
        $foreignVariant = $this->variant(Article::factory()->create(['organization_id' => $other->id]), 'X-1');
        $foreign = $this->serial('RP-FREMD', SerialStatus::InStock, Warehouse::factory()->create(['organization_id' => $other->id]), $foreignVariant);
        $sibling = $this->serial('AN-1', variant: $this->variant(Article::factory()->create(['organization_id' => $this->organization->id]), 'AN-1'));
        $elsewhere = $this->serial('RP-WEG', SerialStatus::InStock, Warehouse::factory()->create(['organization_id' => $this->organization->id]));
        $blocked = $this->serial('RP-SPERRE', SerialStatus::Blocked);

        $this->deliver('2', [$a, $foreign])->assertSessionHasErrors(['quantity' => __('inventory.serial.issue.error.unknown')]);
        $this->deliver('2', [$a, $sibling])->assertSessionHasErrors(['quantity' => __('inventory.serial.issue.error.not_here', ['serial' => 'AN-1', 'warehouse' => 'Hauptlager'])]);
        $this->deliver('2', [$a, $elsewhere])->assertSessionHasErrors(['quantity' => __('inventory.serial.issue.error.not_here', ['serial' => 'RP-WEG', 'warehouse' => 'Hauptlager'])]);
        $this->deliver('2', [$a, $blocked])->assertSessionHasErrors(['quantity' => __('inventory.serial.issue.error.status', ['serial' => 'RP-SPERRE', 'status' => SerialStatus::Blocked->label()])]);
        $this->deliver('2', [$a], 'RP-FREMD')->assertSessionHasErrors('serial_numbers');
        $this->actingAs($this->admin)->call('POST', route('manufacturing-orders.deliver', $this->order), ['quantity' => '1', 'serials' => ['kein-sqid!']])->assertSessionHasErrors('serials');
        // Rohe Zahlen gelten nicht als Sqid.
        $this->actingAs($this->admin)->call('POST', route('manufacturing-orders.deliver', $this->order), ['quantity' => '1', 'serials' => [(string) $a->id]])->assertSessionHasErrors();

        // Auch der Dienst selbst prüft, nicht nur die Oberfläche.
        foreach ([[$a->id, 999999], [$a->id, $foreign->id], [$a->id, $sibling->id], [$a->id, $blocked->id]] as $ids) {
            try {
                app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '2', $this->order, $this->customer, serialIds: $ids);
                $this->fail('Eine nicht passende Seriennummer wurde ausgeliefert.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertNothingDelivered();
    }

    public function test_a_second_delivery_of_the_same_number_is_refused(): void {
        $a = $this->serial('RP-A');
        $this->deliver('1', [$a])->assertSessionHasNoErrors();

        $this->deliver('1', [$a])->assertSessionHasErrors(['quantity' => __('inventory.serial.issue.error.not_here', ['serial' => 'RP-A', 'warehouse' => 'Hauptlager'])]);
        $this->assertSame([1, '4.0000'], [StockDelivery::query()->count(), $this->physical()]);
    }

    public function test_numbers_are_optional_for_articles_without_the_duty(): void {
        $this->article->update(['serial_required' => false]);
        $a = $this->serial('RP-A');
        $b = $this->serial('RP-B');

        $this->deliver('1.5', [$a, $b])->assertSessionHasErrors(['quantity' => trans_choice('inventory.serial.issue.error.too_many', 2, ['chosen' => 2, 'qty' => '1,5'])]);
        $this->deliver('1', [])->assertSessionHasNoErrors();
        $this->deliver('2', [$a])->assertSessionHasNoErrors();
        $this->assertSame([SerialStatus::Shipped, SerialStatus::InStock], [$a->fresh()?->status, $b->fresh()?->status]);
        $this->assertSame('2.0000', $this->physical());
    }

    /** Altware: fünf Stück im Lager, aber nur eine Nummer erfasst. Die Meldung nennt den Weg, und der Weg führt ans Ziel. */
    public function test_goods_without_recorded_numbers_are_captured_and_then_delivered(): void {
        $a = $this->serial('RP-A');

        $this->deliver('2', [$a])->assertSessionHasErrors(['quantity' => trans_choice('inventory.serial.issue.error.missing', 1, ['available' => 1, 'qty' => '2', 'warehouse' => 'Hauptlager'])]);
        $this->assertStringContainsString(__('inventory.serial.action.capture'), __('inventory.serial.issue.error.missing'));

        $form = ['variant' => $this->variant->sqid, 'warehouse' => $this->warehouse->sqid];
        $this->actingAs($this->admin)->get(route('serials.capture.form', $form))->assertOk()
            ->assertSee('value="' . $this->variant->sqid . '" selected', false)
            ->assertSee('value="' . $this->warehouse->sqid . '" selected', false);
        $this->actingAs($this->admin)->post(route('serials.capture'), $form + ['serial_numbers' => "RP-NEU-1\r\n\r\n RP-NEU-2 \nRP-NEU-1"])
            ->assertSessionHasNoErrors()->assertSessionHas('success', trans_choice('inventory.serial.flash.captured', 2, ['warehouse' => 'Hauptlager']));
        $new = StockSerial::query()->where('serial_no', 'RP-NEU-2')->sole();
        $this->assertSame([SerialStatus::InStock, SerialSource::Manufactured, $this->warehouse->id], [$new->status, $new->source, $new->warehouse_id]);
        // Nacherfassen bewegt keinen Bestand.
        $this->assertSame('5.0000', $this->physical());

        $this->deliver('2', [$a], 'RP-NEU-1')->assertSessionHasNoErrors();
        $this->assertSame('3.0000', $this->physical());
    }

    public function test_capturing_moves_a_known_number_here_and_refuses_what_is_not_here(): void {
        $other = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $serials = app(SerialService::class);
        $moved = $this->serial('RP-UM', SerialStatus::InStock, $other);
        $fromSupplier = $this->serial('RP-LIEF', SerialStatus::AtSupplier, $other);
        $serials->capture($this->variant, $this->warehouse, ['RP-UM', 'RP-LIEF'], SerialSource::Purchased);
        $this->assertSame([SerialStatus::InStock, $this->warehouse->id], [$moved->fresh()?->status, $moved->fresh()?->warehouse_id]);
        $this->assertSame([SerialStatus::InStock, $this->warehouse->id], [$fromSupplier->fresh()?->status, $fromSupplier->fresh()?->warehouse_id]);

        $this->serial('RP-HIER');
        $this->serial('RP-KUNDE', SerialStatus::Shipped);
        $this->serial('RP-SPERRE', SerialStatus::Blocked);
        $this->serial('RP-SCHROTT', SerialStatus::Scrapped);
        $sibling = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $this->article->id, 'option_signature' => 'gross', 'sku' => 'RP-2']);
        $this->serial('RP-GROSS', variant: $sibling);
        foreach (['RP-HIER', 'RP-KUNDE', 'RP-SPERRE', 'RP-SCHROTT', 'RP-GROSS'] as $no) {
            try {
                $serials->capture($this->variant, $this->warehouse, [$no], SerialSource::Purchased);
                $this->fail($no . ' wurde nacherfasst.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($no, $e->getMessage());
            }
        }

        // Mehr Nummern als Stücke im Lager.
        $before = StockSerial::query()->count();
        $this->actingAs($this->admin)->post(route('serials.capture'), ['variant' => $this->variant->sqid, 'warehouse' => $this->warehouse->sqid, 'serial_numbers' => implode("\n", ['N1', 'N2', 'N3', 'N4', 'N5', 'N6'])])
            ->assertSessionHasErrors(['serial_numbers' => trans_choice('inventory.serial.capture.error.exceeds_stock', 6, ['stock' => '5', 'warehouse' => 'Hauptlager'])]);
        $this->assertSame($before, StockSerial::query()->count());

        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($user)->get(route('serials.capture.form'))->assertForbidden();
        $this->actingAs($user)->post(route('serials.capture'), [])->assertForbidden();
    }

    /** MVP-1934: „1 Seriennummern“ gab es in jeder Sprache. */
    public function test_the_messages_know_the_singular(): void {
        foreach (['de' => ['1 Seriennummer ', '2 Seriennummern '], 'en' => ['1 serial number ', '2 serial numbers '], 'fr' => ['1 numéro ', '2 numéros '], 'es' => ['1 número ', '2 números '], 'it' => ['1 numero ', '2 numeri ']] as $locale => [$one, $many]) {
            foreach (['inventory.serial.flash.captured', 'inventory.serial.issue.error.too_many', 'inventory.serial.issue.error.too_few'] as $key) {
                $this->assertStringContainsString($one, trans_choice($key, 1, ['chosen' => 1, 'qty' => '3', 'warehouse' => 'Halle'], $locale), $locale . ' ' . $key);
                $this->assertStringContainsString($many, trans_choice($key, 2, ['chosen' => 2, 'qty' => '3', 'warehouse' => 'Halle'], $locale), $locale . ' ' . $key);
            }
            foreach (['inventory.serial.issue.error.missing', 'inventory.serial.capture.error.exceeds_stock', 'inventory.serial.issue.surplus'] as $key) {
                $this->assertNotSame(
                    trans_choice($key, 1, ['available' => 'x', 'serials' => 'x', 'qty' => '3', 'stock' => '0', 'warehouse' => 'Halle'], $locale),
                    str_replace('2', '1', trans_choice($key, 2, ['available' => 'x', 'serials' => 'x', 'qty' => '3', 'stock' => '0', 'warehouse' => 'Halle'], $locale)),
                    $locale . ' ' . $key,
                );
            }
        }
    }

    /** Früher ausgelieferte Stücke stehen weiter „auf Lager“: der Dialog sagt, dass Nummern überzählig sind. */
    public function test_the_dialog_names_surplus_numbers_of_earlier_deliveries(): void {
        foreach (range(1, 7) as $i) {
            $this->serial('RP-' . $i);
        }

        $this->actingAs($this->admin)->get(route('manufacturing-orders.deliver.form', $this->order))->assertOk()
            ->assertSee(trans_choice('inventory.serial.issue.surplus', 7, ['serials' => 7, 'stock' => '5']));
    }

    public function test_a_restocked_number_is_free_again_and_takes_a_new_parcel(): void {
        $a = $this->serial('RP-A');
        $this->deliver('1', [$a]);
        $first = StockDelivery::query()->sole();
        $parcels = app(ParcelService::class);
        $parcels->save($first, null, $this->admin, ['weight_grams' => 500, 'length_cm' => null, 'width_cm' => null, 'height_cm' => null, 'serials' => [$a->id]]);

        // Wiedereinlagerung löst die Bindung an Kunde und Auslieferung.
        $serials = app(SerialService::class);
        $serials->returnSerial($a, $this->warehouse);
        $this->assertSame($this->customer->id, $a->fresh()?->customer_id);
        $serials->restock($a, $this->warehouse);
        $this->assertSame([null, null, null], [$a->fresh()?->customer_id, $a->fresh()?->stock_delivery_id, $a->fresh()?->shipped_at]);
        $this->assertFalse($serials->wasShippedTo($this->organization->id, 'RP-A', $this->customer));

        $this->deliver('1', [$a->refresh()])->assertSessionHasNoErrors();
        $second = StockDelivery::query()->latest('id')->firstOrFail();
        $this->assertSame(['RP-A'], $parcels->assignableSerials($second)->pluck('serial_no')->all());
        $this->assertCount(0, $parcels->assignableSerials($first));
        $parcel = $parcels->save($second, null, $this->admin, ['weight_grams' => 500, 'length_cm' => null, 'width_cm' => null, 'height_cm' => null, 'serials' => [$a->id]]);
        $this->assertSame([$a->id], $parcel->serials()->pluck('stock_serials.id')->all());
    }

    public function test_a_scanned_number_moves_with_its_transfer(): void {
        $a = $this->serial('RP-A');
        $b = $this->serial('RP-B');
        $target = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $scans = app(ScanActionService::class);

        $scans->book('RP-A', ScanAction::Transfer, $this->warehouse, '1', ['target' => $target]);
        $this->assertSame([$target->id, SerialStatus::InStock], [$a->fresh()?->warehouse_id, $a->fresh()?->status]);
        $this->assertSame(['4.0000', '1.0000'], [$this->physical(), $this->physical($target)]);

        // Eine Nummer steht für ein Stück: bei mehr Stück bleibt offen, welche mitgehen.
        $scans->book('RP-B', ScanAction::Transfer, $this->warehouse, '2', ['target' => $target]);
        $this->assertSame($this->warehouse->id, $b->fresh()?->warehouse_id);
    }

    /** Sperrfolge Seriennummer → Bestand: SQLite kennt keine Zeilensperren, belegt ist die Reihenfolge der Zugriffe. */
    public function test_numbers_are_read_before_stock(): void {
        $a = $this->serial('RP-A');
        $tables = [];
        DB::listen(function ($query) use (&$tables): void {
            foreach (['stock_serials', 'stock_movements', 'stock_valuations'] as $table) {
                if (preg_match('/(from|into|update) ["`]' . $table . '["`]/', $query->sql) === 1) {
                    $tables[] = $table;
                }
            }
        });
        app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '1', $this->order, $this->customer, serialIds: [$a->id]);

        $first = array_values(array_unique($tables));
        $this->assertSame(['stock_serials', 'stock_movements', 'stock_valuations'], $first);
        $this->assertSame(1, StockMovement::query()->where('qty_base', '<', 0)->count());
    }
}
