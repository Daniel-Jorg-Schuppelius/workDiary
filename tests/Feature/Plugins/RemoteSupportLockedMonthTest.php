<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RemoteSupportLockedMonthTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Enums\Asset\AssetClass;
use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\TimeApproval\MonthClosureStatus;
use App\Models\Asset\Asset;
use App\Models\Customer\Customer;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Platform\User;
use App\Models\Time\{MonthClosure, TimeEntry};
use App\Plugins\RemoteSupport\Api\AnyDeskClient;
use App\Plugins\RemoteSupport\Providers\RemoteSession;
use App\Plugins\RemoteSupport\RemoteSupportPlugin;
use App\Plugins\RemoteSupport\Services\{RemoteDeviceRegistry, RemoteSessionImporter};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Monatssperre im Fernwartungs-Import: eine Sitzung im freigegebenen Monat wird nicht gebucht, sondern steht im Eingang. */
class RemoteSupportLockedMonthTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string REMOTE_ID = '139711290';

    private User $owner;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $this->owner = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->organization->forceFill(['owner_id' => $this->owner->id])->save();

        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $asset = Asset::factory()->create([
            'organization_id' => $this->organization->id,
            'asset_class' => AssetClass::Device->value,
            'customer_id' => $customer->id,
            'name' => 'DATEV',
        ]);
        (new RemoteDeviceRegistry)->setRemoteId($asset, AnyDeskClient::ID, self::REMOTE_ID);
    }

    private function lockJuly(): MonthClosure {
        return MonthClosure::query()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->owner->id,
            'period_year' => 2026,
            'period_month' => 7,
            'status' => MonthClosureStatus::Locked,
            'days_total' => 31,
            'days_with_attendance' => 0,
            'days_closed' => 0,
        ]);
    }

    private function remoteSession(): RemoteSession {
        return new RemoteSession(
            provider: AnyDeskClient::ID,
            sessionId: 'sess-1',
            remoteId: self::REMOTE_ID,
            startedAt: CarbonImmutable::parse('2026-07-20 10:00:00', 'UTC'),
            endedAt: CarbonImmutable::parse('2026-07-20 10:30:00', 'UTC'),
            note: 'Update eingespielt',
        );
    }

    /** @return array{created: int, linked: int, skipped: int, unmatched: int, pending: int} */
    private function import(): array {
        return (new RemoteSessionImporter)->importSessions(
            $this->organization,
            ['default_billable' => true, 'default_user_id' => null],
            [$this->remoteSession()],
        );
    }

    /** @return Collection<int, IntegrationInboxItem> */
    private function cases(): Collection {
        return IntegrationInboxItem::query()
            ->where('plugin_id', RemoteSupportPlugin::ID)
            ->where('case_type', IntegrationInboxItem::CASE_CONFLICT)
            ->get();
    }

    public function test_session_in_a_locked_month_is_not_booked_and_reported_once(): void {
        $closure = $this->lockJuly();

        $first = $this->import();
        $this->import();

        $this->assertSame(0, $first['created']);
        $this->assertSame(1, $first['skipped']);
        $this->assertSame(0, TimeEntry::query()->withoutGlobalScopes()->count());
        $case = $this->cases()->sole();
        $this->assertSame(RemoteSupportPlugin::ID . '-locked-month:' . AnyDeskClient::ID . ':sess-1', $case->dedupe_key);
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_CREATED, $case->remote_snapshot['reason'] ?? null);
        $this->assertSame(IntegrationInboxStatus::Open, $case->status);

        $closure->update(['status' => MonthClosureStatus::Reopened]);
        $third = $this->import();

        $this->assertSame(1, $third['created']);
        $entry = TimeEntry::query()->withoutGlobalScopes()->sole();
        $this->assertSame(30, (int) $entry->minutes);
        $this->assertSame(IntegrationInboxStatus::ResolvedCreated, $case->fresh()?->status);
    }

    public function test_session_in_an_open_month_is_booked_without_a_case(): void {
        $result = $this->import();

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, TimeEntry::query()->withoutGlobalScopes()->count());
        $this->assertCount(0, $this->cases());
    }
}
