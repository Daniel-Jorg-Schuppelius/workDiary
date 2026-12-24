<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeRequestRetentionTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Enums\Customer\PortalChangeRequestStatus;
use App\Models\Approval\Approval;
use App\Models\Customer\{Customer, PortalChangeRequest};
use App\Models\Privacy\RetentionProposal;
use App\Services\Retention\RetentionScanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Aufbewahrung der Änderungsmeldungen aus dem Kundenportal (Feature 218,
 * MVP-2101): abgeschlossene Meldungen gehen nach der Frist der Geschäftsbriefe
 * samt ihren Genehmigungsschritten; offene und junge bleiben.
 */
final class PortalChangeRequestRetentionTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Gärtnerei Lindenblatt']);
    }

    private function request(PortalChangeRequestStatus $status, ?int $closedYearsAgo): PortalChangeRequest {
        $request = PortalChangeRequest::factory()->forCustomer($this->customer)->create();
        $request->forceFill([
            'status' => $status,
            'closed_at' => $closedYearsAgo !== null ? now()->subYears($closedYearsAgo) : null,
            'created_at' => now()->subYears(8),
        ])->save();

        return $request;
    }

    private function approval(PortalChangeRequest $request): Approval {
        return Approval::query()->create([
            'organization_id' => $this->organization->id,
            'approvable_type' => $request->getMorphClass(),
            'approvable_id' => $request->id,
            'step' => 1,
            'approver_rule' => ['type' => 'permission', 'value' => 'portal.changes.decide'],
        ]);
    }

    public function test_closed_requests_go_after_the_period_with_their_approvals(): void {
        $old = $this->request(PortalChangeRequestStatus::Adopted, 7);
        $oldApproval = $this->approval($old);
        $fresh = $this->request(PortalChangeRequestStatus::Rejected, 2);
        $freshApproval = $this->approval($fresh);
        $open = $this->request(PortalChangeRequestStatus::Confirmed, null);
        $foreign = PortalChangeRequest::factory()->create(['status' => PortalChangeRequestStatus::Withdrawn, 'closed_at' => now()->subYears(9)]);

        $scan = app(RetentionScanService::class);
        $scan->scan($this->organization);
        $proposals = RetentionProposal::query()->where('area', 'portal_change_requests')->get();
        $this->assertCount(1, $proposals);
        $proposal = $proposals->firstOrFail();
        $this->assertSame((int) $old->id, (int) $proposal->subject_id);

        $admin = $this->orgAdmin();
        $scan->approve($proposal, $admin);
        $scan->purge($proposal->refresh(), $admin);

        $this->assertNull(PortalChangeRequest::query()->withoutGlobalScopes()->find($old->id));
        $this->assertNull(Approval::query()->withoutGlobalScopes()->find($oldApproval->id));
        $this->assertNotNull(PortalChangeRequest::query()->withoutGlobalScopes()->find($fresh->id));
        $this->assertNotNull(Approval::query()->withoutGlobalScopes()->find($freshApproval->id));
        $this->assertNotNull(PortalChangeRequest::query()->withoutGlobalScopes()->find($open->id));
        $this->assertNotNull(PortalChangeRequest::query()->withoutGlobalScopes()->find($foreign->id));
    }

    public function test_the_area_has_a_label_and_a_period(): void {
        $this->assertSame(6, config('retention.areas.portal_change_requests.years.DE'));
        $this->assertNotSame('privacy.retention_area.portal_change_requests', __('privacy.retention_area.portal_change_requests'));
    }
}
