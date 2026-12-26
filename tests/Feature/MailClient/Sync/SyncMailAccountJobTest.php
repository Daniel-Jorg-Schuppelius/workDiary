<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SyncMailAccountJobTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Sync;

use App\Enums\MailClient\{MailAccountStatus, MailFolderRole};
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailMessage};
use App\Models\Platform\LicenseFlagOverride;
use App\Services\MailClient\Dto\{FolderChanges, MailAddress, RemoteFolder, RemoteMessageHeader};
use App\Services\MailClient\Exceptions\{MailAuthException, MailProviderUnavailableException, MailRateLimitedException};
use App\Services\MailClient\MailSyncService;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\{Cache, Queue};
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * Abgleich im Hintergrund (MVP-2038): Der Auftrag ruft den Abgleichsdienst,
 * läuft je Konto nicht doppelt, versucht Drosselung und Ausfall später erneut
 * und gibt bei abgelehnter Anmeldung auf. Abrufe gegen den Testanbieter.
 */
final class SyncMailAccountJobTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private FakeMailProvider $fake;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->fake = FakeMailProvider::register()->withFolders(new RemoteFolder('INBOX', 'Posteingang', 'INBOX', MailFolderRole::Inbox));
    }

    private function page(string ...$remoteIds): FolderChanges {
        return new FolderChanges(
            upserts: array_values(array_map(static fn (string $id): RemoteMessageHeader => new RemoteMessageHeader(
                remoteId: $id,
                internetMessageId: $id . '@example.test',
                subject: 'Nachricht ' . $id,
                from: new MailAddress('absender@example.test'),
                receivedAt: CarbonImmutable::parse('2026-12-16 09:00:00'),
            ), $remoteIds)),
            checkpoint: ['cursor' => implode(',', $remoteIds)],
            isComplete: true,
        );
    }

    public function test_job_runs_the_sync_service(): void {
        $account = MailAccount::factory()->personalOf($this->orgUser())->create();
        $this->fake->queue('INBOX', $this->page('1', '2'));

        SyncMailAccountJob::dispatch((int) $account->id);

        $this->assertSame(['INBOX'], array_column($this->fake->syncCalls, 'folder'));
        $this->assertSame(2, MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->count());
        $this->assertNotNull($account->refresh()->last_synced_at);
        $this->assertSame((int) $account->organization_id, (new SyncMailAccountJob((int) $account->id))->organizationId());
    }

    public function test_job_does_not_run_twice_for_one_account(): void {
        $account = MailAccount::factory()->personalOf($this->orgUser())->create();
        $job = new SyncMailAccountJob((int) $account->id);
        $lock = Cache::lock((new WithoutOverlapping('mailclient-sync:' . $account->id))->getLockKey($job), 60);
        $this->assertTrue($lock->get());

        SyncMailAccountJob::dispatch((int) $account->id);
        $this->assertSame([], $this->fake->syncCalls);

        $lock->release();
        SyncMailAccountJob::dispatch((int) $account->id);
        $this->assertCount(1, $this->fake->syncCalls);
    }

    public function test_only_one_job_per_account_waits_in_the_queue(): void {
        Queue::fake();
        $account = MailAccount::factory()->personalOf($this->orgUser())->create();
        $other = MailAccount::factory()->personalOf($this->orgUser())->create();

        SyncMailAccountJob::dispatch((int) $account->id);
        SyncMailAccountJob::dispatch((int) $account->id, (int) $account->owner_user_id);
        SyncMailAccountJob::dispatch((int) $other->id);

        Queue::assertPushed(SyncMailAccountJob::class, 2);
    }

    public function test_throttling_and_outage_are_retried_later(): void {
        $account = MailAccount::factory()->personalOf($this->orgUser())->create();

        $this->fake->queue('INBOX', new MailRateLimitedException(120));
        $job = (new SyncMailAccountJob((int) $account->id))->withFakeQueueInteractions();
        $job->handle(app(MailSyncService::class));
        $job->assertReleased(30);

        $this->fake->queue('INBOX', new MailProviderUnavailableException('Zeitüberschreitung'));
        $job = (new SyncMailAccountJob((int) $account->id))->withFakeQueueInteractions();
        $job->handle(app(MailSyncService::class));
        $job->assertReleased(30);
        $this->assertSame(2, (int) $account->refresh()->consecutive_failures);
    }

    public function test_rejected_sign_in_is_not_retried(): void {
        $account = MailAccount::factory()->personalOf($this->orgUser())->create();
        $this->fake->queue('INBOX', new MailAuthException('Anmeldung abgelehnt'));

        $job = (new SyncMailAccountJob((int) $account->id))->withFakeQueueInteractions();
        $job->handle(app(MailSyncService::class));

        $job->assertNotReleased();
        $this->assertSame(MailAccountStatus::AuthFailed, $account->refresh()->status);
    }

    public function test_revoked_membership_of_the_requesting_person_stops_the_job(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        $this->actingAs($anna);
        $member = MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true]);
        $member->delete();

        $job = (new SyncMailAccountJob((int) $shared->id, (int) $ben->id))->withFakeQueueInteractions();
        $job->handle(app(MailSyncService::class));

        $this->assertSame([], $this->fake->syncCalls);
        $job->assertNotReleased();
    }

    public function test_switched_off_module_ends_the_job_without_effect(): void {
        $account = MailAccount::factory()->personalOf($this->orgUser())->create();
        LicenseFlagOverride::query()->create(['organization_id' => $account->organization_id, 'flag' => 'module.mailclient', 'disabled_at' => now()]);
        $this->fake->queue('INBOX', $this->page('1'));

        SyncMailAccountJob::dispatch((int) $account->id);

        $this->assertSame([], $this->fake->syncCalls);
        $this->assertNull($account->refresh()->last_synced_at);
    }
}
