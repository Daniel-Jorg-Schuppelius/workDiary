<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StockDeadlockRetryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Integration\ExternalConflictStatus;
use App\Enums\Inventory\{NegativeStockRequestStatus, OwnershipType, StockMovementType, StockState};
use App\Enums\Manufacturing\ManufacturingOrderStatus;
use App\Enums\Procurement\PurchaseOrderStatus;
use App\Enums\Project\ProjectStatus;
use App\Models\Approval\Approval;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Integration\PendingExternalConflict;
use App\Models\Inventory\{NegativeStockRequest, StockMovement, StockReservation, StockValuation, Warehouse};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Models\Material\{Material, MaterialUsage};
use App\Models\Platform\User;
use App\Models\Procedure\{ProcedureMaterialRequirement, ProcedureTemplateVersion};
use App\Models\Procurement\PurchaseOrder;
use App\Models\Project\Project;
use App\Models\Supplier\Supplier;
use App\Models\Time\Timesheet;
use App\Services\Inventory\{EnteredQuantity, InventoryConflictResolver, InventoryLedger, NegativeStockApproval, ReservationService, StockPosting, ValuationService};
use App\Services\Manufacturing\ManufacturingOrderService;
use App\Services\Material\MaterialUsageRecorder;
use App\Services\Procurement\{GoodsReceiptService, PurchaseOrderService};
use App\Support\ErrorText;
use Closure;
use Illuminate\Database\{DatabaseManager, DeadlockException, QueryException};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{DB, Event};
use PDOException;
use ReflectionClass;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;
use Throwable;

/**
 * MVP-1926: Verklemmt sich eine Lagerbuchung, läuft sie noch einmal — und der zweite Durchlauf bucht genau einmal, auch
 * wenn das übergebene Modell im ersten schon geändert war. Die Testtransaktion liegt außen; {@see outermost()} stellt
 * den Dienst deshalb als äußerste Transaktion nach.
 */
final class StockDeadlockRetryTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string DEADLOCK = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';

    private User $admin;

    private Warehouse $warehouse;

    private Article $article;

    private ArticleVariant $variant;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2030-01-16 10:00:00'));
        $this->setUpOrganization(['timezone' => 'UTC']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id, 'is_default' => true]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'stockable' => true, 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $this->article->id, 'is_default' => true, 'option_signature' => 'default', 'currency' => 'EUR']);
    }

    /** `DB::transaction()` verhält sich, als läge außen keine Transaktion: die äußerste wiederholt nach einer Verklemmung. */
    private function outermost(): void {
        $real = app('db');
        $proxy = new class(app(), app('db.factory')) extends DatabaseManager {
            private int $depth = 0;

            public function transaction(Closure $callback, int $attempts = 1): mixed {
                $connection = $this->connection();
                for ($attempt = 1; ; $attempt++) {
                    $connection->beginTransaction();
                    $this->depth++;
                    try {
                        $result = $callback($connection);
                        $connection->commit();

                        return $result;
                    } catch (Throwable $e) {
                        $connection->rollBack();
                        if ($this->depth > 1 || ! $e instanceof DeadlockException || $attempt >= $attempts) {
                            throw $e;
                        }
                    } finally {
                        $this->depth--;
                    }
                }
            }
        };
        foreach ((new ReflectionClass(DatabaseManager::class))->getProperties() as $property) {
            if (! $property->isStatic()) {
                $property->setValue($proxy, $property->getValue($real));
            }
        }
        DB::swap($proxy);
    }

    /** Verklemmung beim ersten Ereignis (oder bei jedem). */
    private function deadlockOn(string $event, string $model, bool $always = false, ?Closure $when = null): void {
        $thrown = false;
        Event::listen("eloquent.{$event}: {$model}", function (mixed $subject) use (&$thrown, $always, $when): void {
            if (($thrown && ! $always) || ($when !== null && ! $when($subject))) {
                return;
            }
            $thrown = true;

            throw new DeadlockException(self::DEADLOCK);
        });
    }

    private function physical(): string {
        return app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical);
    }

    public function test_a_receipt_is_booked_once_after_a_deadlock(): void {
        $this->outermost();
        $this->deadlockOn('created', StockMovement::class);

        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');

        $this->assertSame(['10.0000', 1], [$this->physical(), StockMovement::query()->count()]);
        $this->assertSame('10.0000', bcadd((string) StockValuation::query()->sole()->qty_on_hand, '0', 4));
    }

    public function test_the_goods_receipt_still_moves_the_order_status_in_the_second_run(): void {
        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, Supplier::factory()->create(['organization_id' => $this->organization->id]), $this->warehouse);
        $line = $orders->addLine($order, $this->article, '4', ['variant' => $this->variant, 'unit_price' => '2']);
        $orders->submit($order);
        $this->outermost();
        // Der Status ist am geladenen Modell schon gesetzt, wenn die Verklemmung eintritt.
        $this->deadlockOn('saved', PurchaseOrder::class);

        app(GoodsReceiptService::class)->receive($line->fresh() ?? $line, '4');

        $this->assertSame([PurchaseOrderStatus::Received, '4.0000', '4.0000'], [$order->fresh()?->status, $line->fresh()?->received_qty?->getNumericValue(), $this->physical()]);
    }

    public function test_a_changed_material_usage_is_saved_and_booked_in_the_second_run(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        [$timesheet, $usage] = $this->usage('3');
        $this->outermost();
        $this->deadlockOn('created', StockMovement::class);

        app(MaterialUsageRecorder::class)->update($usage, ['quantity' => '5', 'unit' => 'Stk', 'description' => 'Dose'], $this->admin);

        $this->assertSame(['5.0000', '5.000'], [$this->physical(), $usage->fresh()?->quantity?->getNumericValue()]);

        // Löschen des Zettels: die Verklemmung kommt, nachdem das Modell „gelöscht“ ist.
        $this->deadlockOn('deleted', Timesheet::class);
        app(MaterialUsageRecorder::class)->deleteTimesheet($timesheet, $this->admin);
        $this->assertSame([false, '10.0000'], [Timesheet::query()->whereKey($timesheet->id)->exists(), $this->physical()]);
    }

    public function test_a_deleted_material_usage_is_gone_after_the_second_run(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        [, $usage] = $this->usage('3');
        $this->outermost();
        $this->deadlockOn('deleted', MaterialUsage::class);

        app(MaterialUsageRecorder::class)->delete($usage, $this->admin);

        $this->assertSame([false, '10.0000'], [MaterialUsage::query()->whereKey($usage->id)->exists(), $this->physical()]);
    }

    public function test_a_deadlock_under_a_material_usage_is_no_input_error(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $this->deadlockOn('created', StockMovement::class, always: true);

        $this->expectException(DeadlockException::class);
        $this->usage('3');
    }

    public function test_the_compensation_closes_the_case_in_the_second_run(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $issue = app(ValuationService::class)->issue($this->variant, $this->warehouse, '4')->first();
        $conflict = PendingExternalConflict::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => 'jtl', 'conflict_type' => PendingExternalConflict::TYPE_INVENTORY_OUTBOX,
            'referenceable_type' => $issue->getMorphClass(), 'referenceable_id' => $issue->id, 'local_snapshot' => [], 'remote_snapshot' => [], 'status' => ExternalConflictStatus::Open,
        ]);
        $this->outermost();
        $this->deadlockOn('saved', PendingExternalConflict::class);

        app(InventoryConflictResolver::class)->compensate($conflict, $this->admin->id);

        $this->assertSame(['10.0000', ExternalConflictStatus::Compensated], [$this->physical(), $conflict->fresh()?->status]);
    }

    public function test_a_case_closed_meanwhile_is_not_compensated_with_a_stale_model(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $issue = app(ValuationService::class)->issue($this->variant, $this->warehouse, '4')->first();
        $conflict = PendingExternalConflict::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => 'jtl', 'conflict_type' => PendingExternalConflict::TYPE_INVENTORY_OUTBOX,
            'referenceable_type' => $issue->getMorphClass(), 'referenceable_id' => $issue->id, 'local_snapshot' => [], 'remote_snapshot' => [], 'status' => ExternalConflictStatus::Open,
        ]);
        $stale = PendingExternalConflict::query()->findOrFail($conflict->id);
        app(InventoryConflictResolver::class)->keepLocal($conflict, $this->admin->id);

        try {
            app(InventoryConflictResolver::class)->compensate($stale, $this->admin->id);
            $this->fail('Ein abgeschlossener Fall wurde gegengebucht.');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('inventory.conflict.error.already_resolved'), $e->getMessage());
        }
        $this->assertSame('6.0000', $this->physical());
    }

    public function test_the_approval_of_a_negative_issue_books_once_in_the_second_run(): void {
        $requester = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $approvals = app(NegativeStockApproval::class);
        $request = $approvals->request($this->variant, $this->warehouse, EnteredQuantity::of($this->variant, '2', null), OwnershipType::Own, $requester);
        $step = Approval::query()->where('approvable_id', $request->id)->where('approvable_type', $request->getMorphClass())->sole();
        $this->outermost();
        $this->deadlockOn('saved', NegativeStockRequest::class);

        $approvals->decide($step, $this->admin, 'approved', 'dringend', null);

        $this->assertSame(['-2.0000', NegativeStockRequestStatus::Approved, 'approved'], [$this->physical(), $request->fresh()?->status, $step->fresh()?->decision]);
    }

    public function test_a_release_reserves_once_and_is_released_in_the_second_run(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $order = $this->draftOrder('3');
        $this->outermost();
        $this->deadlockOn('saved', ManufacturingOrder::class, when: static fn (ManufacturingOrder $saved): bool => $saved->status === ManufacturingOrderStatus::Released);

        app(ManufacturingOrderService::class)->release($order);

        $fresh = $order->fresh();
        $this->assertSame([ManufacturingOrderStatus::Released, 1], [$fresh?->status, $fresh?->materials()->count()]);
        $this->assertSame(['6.0000'], StockReservation::query()->pluck('quantity')->map(static fn ($qty): string => bcadd((string) $qty, '0', 4))->all());
        $this->assertSame('4.0000', app(InventoryLedger::class)->available($this->variant, $this->warehouse));
    }

    public function test_a_second_release_with_a_stale_order_is_refused(): void {
        $order = $this->draftOrder('3');
        $stale = ManufacturingOrder::query()->findOrFail($order->id);
        app(ManufacturingOrderService::class)->release($order);

        try {
            app(ManufacturingOrderService::class)->release($stale);
            $this->fail('Der Auftrag wurde zweimal freigegeben.');
        } catch (\RuntimeException) {
        }
        $this->assertSame(1, $order->materials()->count());
    }

    public function test_a_reservation_is_fulfilled_once_in_the_second_run(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $reservation = app(ReservationService::class)->reserve($this->variant, $this->warehouse, '4');
        $this->outermost();
        $this->deadlockOn('saved', StockReservation::class);

        app(ReservationService::class)->fulfill($reservation, '4');

        $this->assertSame(['6.0000', '4.0000'], [$this->physical(), bcadd((string) $reservation->fresh()?->consumed_qty, '0', 4)]);
    }

    public function test_an_endless_deadlock_ends_in_a_readable_message_and_books_nothing(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $this->deadlockOn('created', StockMovement::class, always: true);

        $this->actingAs($this->admin)->post(route('inventory.movements.store'), [
            'warehouse' => $this->warehouse->sqid, 'variant' => $this->variant->sqid, 'movement' => 'issue', 'qty' => '1', 'ownership' => 'own',
        ])->assertSessionHas('error', __('errors.busy'));

        $this->assertSame('10.0000', $this->physical());
        $this->assertStringNotContainsString('SQLSTATE', (string) __('errors.busy'));
    }

    /** Ohne Fangstelle im Controller fängt die Ausnahmebehandlung — auch für die API. */
    public function test_an_uncaught_deadlock_is_reported_as_busy(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        [$timesheet, $usage] = $this->usage('3');
        $this->deadlockOn('created', StockMovement::class, always: true);

        $url = route('projects.timesheets.materials.destroy', [$timesheet->project, $timesheet, $usage]);
        $this->actingAs($this->admin)->from('/')->delete($url)->assertRedirect('/')->assertSessionHas('error', __('errors.busy'));
        $this->actingAs($this->admin)->deleteJson($url)->assertStatus(503)->assertJson(['message' => __('errors.busy')])->assertHeader('Retry-After', '1');
        $this->assertSame('7.0000', $this->physical());
    }

    public function test_only_a_duplicate_key_counts_as_already_booked(): void {
        $posting = fn (): StockPosting => new StockPosting($this->variant, $this->warehouse, StockState::Physical, '5.0000', StockMovementType::Receipt, idempotencyKey: 'probe:1');
        $first = app(InventoryLedger::class)->post($posting());
        $again = app(InventoryLedger::class)->post($posting());
        $this->assertSame([$first->id, false], [$again->id, $again->wasRecentlyCreated]);

        // Die Buchung des anderen wird erst sichtbar, während diese schon schreibt — und die Datenbank meldet eine Verklemmung.
        $inner = new PDOException(self::DEADLOCK);
        Event::listen('eloquent.creating: ' . StockMovement::class, function () use ($inner): void {
            StockMovement::withoutEvents(fn () => app(InventoryLedger::class)->post(new StockPosting($this->variant, $this->warehouse, StockState::Physical, '1.0000', StockMovementType::Receipt, idempotencyKey: 'probe:2')));

            throw new QueryException('sqlite', 'insert into stock_movements', [], $inner);
        });

        try {
            app(InventoryLedger::class)->post(new StockPosting($this->variant, $this->warehouse, StockState::Physical, '1.0000', StockMovementType::Receipt, idempotencyKey: 'probe:2'));
            $this->fail('Die Verklemmung galt als „schon gebucht“.');
        } catch (PDOException $e) {
            $this->assertSame(__('errors.busy'), ErrorText::for($e));
        }
    }

    public function test_losing_the_race_for_the_key_returns_the_other_booking(): void {
        $other = null;
        Event::listen('eloquent.creating: ' . StockMovement::class, function () use (&$other): void {
            $other ??= StockMovement::withoutEvents(fn () => app(InventoryLedger::class)->post(new StockPosting($this->variant, $this->warehouse, StockState::Physical, '1.0000', StockMovementType::Receipt, idempotencyKey: 'probe:3')));
        });

        $movement = app(InventoryLedger::class)->post(new StockPosting($this->variant, $this->warehouse, StockState::Physical, '1.0000', StockMovementType::Receipt, idempotencyKey: 'probe:3'));

        $this->assertSame([$other?->id, '1.0000'], [$movement->id, $this->physical()]);
    }

    /** @return array{0: Timesheet, 1: MaterialUsage} */
    private function usage(string $qty): array {
        $project = Project::create(['organization_id' => $this->organization->id, 'name' => 'Außendienst', 'status' => ProjectStatus::Active->value, 'created_by' => $this->admin->id]);
        /** @var Timesheet $timesheet */
        $timesheet = $project->timesheets()->create(['organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'work_date' => Carbon::parse('2030-01-15')]);
        $material = Material::create(['organization_id' => $this->organization->id, 'article_id' => $this->article->id, 'name' => 'Dose ' . Str::random(4), 'unit' => 'Stk', 'default_unit_price' => 3.5, 'is_active' => true]);

        return [$timesheet, app(MaterialUsageRecorder::class)->record($timesheet, ['material_id' => $material->id, 'description' => 'Dose', 'quantity' => $qty, 'unit' => 'Stk'], $this->admin)];
    }

    private function draftOrder(string $qty): ManufacturingOrder {
        $version = ProcedureTemplateVersion::factory()->create();
        ProcedureMaterialRequirement::factory()->perUnit('2')->create(['procedure_template_version_id' => $version->id, 'article_id' => $this->article->id]);
        $product = Article::factory()->create(['organization_id' => $this->organization->id, 'default_procedure_template_version_id' => $version->id]);
        ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $product->id, 'is_default' => true, 'option_signature' => 'default']);

        return app(ManufacturingOrderService::class)->createDraft($this->organization, $product, null, $qty, 'Stk', ['warehouse_id' => $this->warehouse->id]);
    }
}
