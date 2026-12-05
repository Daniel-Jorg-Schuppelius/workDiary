<?php
/*
 * Created on   : Sat May 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AssetServiceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Asset;

use App\Enums\Asset\{AssetClass, AssetOwnership, AssetStatus};
use App\Exceptions\AssetValidationException;
use App\Models\Asset\Asset;
use App\Models\Audit\AuditLog;
use App\Models\Customer\Customer;
use App\Models\Platform\{Organization, User};
use App\Services\Asset\AssetService;
use App\Support\{MorphMap, Tz};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetServiceTest extends TestCase {
    use RefreshDatabase;

    private AssetService $service;

    private Organization $org;

    private User $actor;

    protected function setUp(): void {
        parent::setUp();

        $this->service = app(AssetService::class);
        $this->org = Organization::factory()->create();
        $this->actor = User::factory()->geschaeftsfuehrung()->create([
            'organization_id' => $this->org->id,
        ]);

        $this->actingAs($this->actor);
    }

    public function test_create_generates_asset_number_and_writes_audit(): void {
        $asset = $this->service->create($this->actor, [
            'asset_class' => AssetClass::Device->value,
            'name' => 'Core Router',
            'owned_by' => AssetOwnership::Organization->value,
            'status' => AssetStatus::Active->value,
        ]);

        $this->assertStringStartsWith('AS-' . Tz::today()->format('Y') . '-', $asset->asset_no);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'asset.created',
            'auditable_type' => MorphMap::stableKey(Asset::class),
            'auditable_id' => $asset->id,
        ]);
    }

    public function test_create_requires_customer_for_customer_owned_asset(): void {
        $this->expectException(AssetValidationException::class);

        $this->service->create($this->actor, [
            'asset_class' => AssetClass::Device->value,
            'name' => 'Customer Firewall',
            'owned_by' => AssetOwnership::Customer->value,
            'status' => AssetStatus::Active->value,
        ]);
    }

    public function test_update_with_another_customer_records_ownership_history(): void {
        $asset = Asset::factory()->create([
            'organization_id' => $this->org->id,
            'owned_by' => AssetOwnership::Organization->value,
            'customer_id' => null,
        ]);
        $customer = Customer::factory()->create(['organization_id' => $this->org->id]);

        $updated = $this->service->update($asset, $this->actor, [
            'owned_by' => AssetOwnership::Customer->value,
            'customer_id' => $customer->id,
            'ownership_note' => 'Verkauft',
        ]);

        $this->assertSame(AssetOwnership::Customer, $updated->owned_by);
        $this->assertSame($customer->id, $updated->customer_id);
        $this->assertDatabaseHas('asset_ownership_changes', [
            'asset_id' => $asset->id,
            'from_ownership' => 'org',
            'to_ownership' => 'customer',
            'to_customer_id' => $customer->id,
            'note' => 'Verkauft',
        ]);
        $this->assertNotNull(AuditLog::query()->where('event', 'asset.ownership_changed')->latest('id')->first());
    }
    public function test_decommission_requires_valid_transition_and_date(): void {
        $asset = Asset::factory()->create([
            'organization_id' => $this->org->id,
            'status' => AssetStatus::Active->value,
        ]);

        $result = $this->service->decommission($asset, $this->actor, Tz::today()->toDateString());

        $this->assertSame(AssetStatus::Decommissioned, $result->status);
        $this->assertNotNull($result->decommissioned_on);
    }
}
