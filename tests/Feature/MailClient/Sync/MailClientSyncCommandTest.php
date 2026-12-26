<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientSyncCommandTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Sync;

use App\Enums\MailClient\MailAccountStatus;
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\{LicenseFlagOverride, Organization, User};
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan, Queue};
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * `mailclient:sync` (MVP-2038): reiht nur fällige, abrufbare Konten ein —
 * Grundtakt nach dem letzten Abruf, Backoff nach Fehlschlägen —, und nichts
 * für Organisationen, in denen das Modul aus ist.
 */
final class MailClientSyncCommandTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        FakeMailProvider::register();
        Queue::fake();
    }

    /** @param  array<string, mixed>  $attributes */
    private function account(array $attributes = [], ?User $owner = null): MailAccount {
        return MailAccount::factory()->personalOf($owner ?? $this->orgUser())->create($attributes);
    }

    /** @return list<int> */
    private function queuedAccounts(): array {
        $ids = Queue::pushed(SyncMailAccountJob::class)->map(static fn (SyncMailAccountJob $job): int => $job->accountId)->sort()->values()->all();

        return array_values($ids);
    }

    public function test_queues_due_accounts_only(): void {
        $never = $this->account(['last_synced_at' => null]);
        $stale = $this->account(['last_synced_at' => now()->subMinutes(10)]);
        // Abruf kurz nach dem letzten Takt: der Schlupf hält den Fünf-Minuten-Rhythmus.
        $slack = $this->account(['last_synced_at' => now()->subMinutes(4)->subSeconds(30)]);
        $fresh = $this->account(['last_synced_at' => now()->subMinutes(2)]);
        $this->account(['last_synced_at' => null, 'status' => MailAccountStatus::Paused]);
        $this->account(['last_synced_at' => null, 'status' => MailAccountStatus::Disconnected]);
        $this->account(['last_synced_at' => null, 'status' => MailAccountStatus::AuthFailed]);
        $this->account(['last_synced_at' => null, 'status' => MailAccountStatus::Pending]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:sync'));

        $this->assertSame([(int) $never->id, (int) $stale->id, (int) $slack->id], $this->queuedAccounts());
        $this->assertNotContains((int) $fresh->id, $this->queuedAccounts());
        Queue::assertPushed(SyncMailAccountJob::class, static fn (SyncMailAccountJob $job): bool => $job->requestedByUserId === null);
    }

    public function test_backoff_grows_with_consecutive_failures(): void {
        $old = now()->subDay();
        // Zwei Fehlschläge: 20 Minuten Abstand ab dem letzten Versuch.
        $waiting = $this->account(['last_synced_at' => $old, 'consecutive_failures' => 2, 'last_sync_error' => 'unavailable', 'updated_at' => now()->subMinutes(15)]);
        $retry = $this->account(['last_synced_at' => $old, 'consecutive_failures' => 2, 'last_sync_error' => 'unavailable', 'updated_at' => now()->subMinutes(25)]);
        // Viele Fehlschläge: höchstens eine Stunde.
        $capped = $this->account(['last_synced_at' => $old, 'consecutive_failures' => 12, 'last_sync_error' => 'rate_limited', 'updated_at' => now()->subMinutes(61)]);
        $cappedWaiting = $this->account(['last_synced_at' => $old, 'consecutive_failures' => 12, 'last_sync_error' => 'rate_limited', 'updated_at' => now()->subMinutes(45)]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:sync'));

        $this->assertSame([(int) $retry->id, (int) $capped->id], $this->queuedAccounts());
        $this->assertNotContains((int) $waiting->id, $this->queuedAccounts());
        $this->assertNotContains((int) $cappedWaiting->id, $this->queuedAccounts());
    }

    public function test_missing_provider_already_recorded_is_skipped(): void {
        $recorded = $this->account(['provider' => 'abgeschaltet', 'last_synced_at' => null, 'last_sync_error' => 'provider_unavailable']);
        $unrecorded = $this->account(['provider' => 'abgeschaltet', 'last_synced_at' => null]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:sync'));

        $this->assertSame([(int) $unrecorded->id], $this->queuedAccounts());
        $this->assertNotContains((int) $recorded->id, $this->queuedAccounts());
    }

    public function test_switched_off_module_queues_nothing_for_that_organization(): void {
        $off = Organization::factory()->create();
        $offAccount = $this->account(['last_synced_at' => null], User::factory()->user()->create(['organization_id' => $off->id]));
        LicenseFlagOverride::query()->create(['organization_id' => $off->id, 'flag' => 'module.mailclient', 'disabled_at' => now()]);
        $onAccount = $this->account(['last_synced_at' => null]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:sync'));

        $this->assertSame([(int) $onAccount->id], $this->queuedAccounts());
        $this->assertNotContains((int) $offAccount->id, $this->queuedAccounts());
    }

    public function test_organization_option_limits_the_run(): void {
        $other = Organization::factory()->create();
        $this->account(['last_synced_at' => null], User::factory()->user()->create(['organization_id' => $other->id]));
        $own = $this->account(['last_synced_at' => null]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:sync', ['--organization' => (string) $this->organization->id]));

        $this->assertSame([(int) $own->id], $this->queuedAccounts());
    }
}
