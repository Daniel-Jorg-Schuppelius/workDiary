<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSyncRequestTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Sync;

use App\Enums\MailClient\MailAccountStatus;
use App\Enums\User\UserRole;
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailAccountMember};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** „Jetzt abrufen“ (MVP-2038): nur mit Leserecht am Postfach, reiht den Auftrag ein und antwortet sofort. */
final class MailSyncRequestTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        Queue::fake();
    }

    public function test_member_queues_a_sync_in_her_name(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        $this->actingAs($anna);
        MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true]);

        $this->actingAs($ben)->from(route('mailclient.index'))
            ->post(route('mailclient.sync', $shared))
            ->assertRedirect(route('mailclient.index'))
            ->assertSessionHas('success', __('mailclient.mailbox.sync_queued'));

        Queue::assertPushed(SyncMailAccountJob::class, static fn (SyncMailAccountJob $job): bool => $job->accountId === (int) $shared->id && $job->requestedByUserId === (int) $ben->id);
    }

    public function test_without_membership_or_module_right_nothing_is_queued(): void {
        $anna = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->create();

        $this->actingAs($this->orgUser())->post(route('mailclient.sync', $account))->assertNotFound();
        $this->actingAs($this->orgAdmin())->post(route('mailclient.sync', $account))->assertNotFound();

        $support = $this->userWithRole(UserRole::Support->value);
        $supportAccount = MailAccount::factory()->personalOf($support)->create();
        $this->actingAs($support)->post(route('mailclient.sync', $supportAccount))->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_inactive_mailbox_is_not_queued(): void {
        $anna = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->status(MailAccountStatus::AuthFailed)->create();

        $this->actingAs($anna)->post(route('mailclient.sync', $account))
            ->assertRedirect(route('mailclient.index'))
            ->assertSessionHas('error');

        Queue::assertNothingPushed();
    }

    public function test_requests_are_throttled(): void {
        $anna = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->create();
        $this->actingAs($anna);

        for ($i = 0; $i < 6; $i++) {
            $this->post(route('mailclient.sync', $account))->assertRedirect();
        }
        $this->post(route('mailclient.sync', $account))->assertTooManyRequests();
    }
}
