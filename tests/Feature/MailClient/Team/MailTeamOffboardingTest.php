<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTeamOffboardingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Team;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailRight};
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAccountMember, MailMessageHandling};
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Team\MailTeamOffboarding;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2043, Mitgliedsaustritt (Anschluss MVP-2045): Mitgliedschaften
 * an gemeinsamen Postfächern enden, Zuständigkeiten werden frei, die
 * Anbieter-Anmeldung der Person verfällt; Postfächer ohne Verwalter werden
 * gemeldet oder vorher übergeben. Persönliche Postfächer bleiben unberührt.
 */
final class MailTeamOffboardingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $anna;

    private User $ben;

    private MailTeamOffboarding $offboarding;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->anna = $this->orgUser(['name' => 'Anna Verwalterin']);
        $this->ben = $this->orgUser(['name' => 'Ben Austritt']);
        $this->offboarding = app(MailTeamOffboarding::class);
    }

    /** @param  array<string, bool>  $rights */
    private function join(MailAccount $account, User $user, array $rights): MailAccountMember {
        return MailAccountMember::query()->create(['mail_account_id' => $account->id, 'user_id' => $user->id] + $rights);
    }

    public function test_release_removes_shared_memberships_and_assignments_but_not_the_personal_mailbox(): void {
        $team = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create(['name' => 'Team Service']);
        $sales = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create(['name' => 'Team Vertrieb']);
        $personal = MailAccount::factory()->personalOf($this->ben)->create();
        $this->join($team, $this->ben, ['can_read' => true, 'can_edit' => true, 'can_send' => true]);
        $this->join($sales, $this->ben, ['can_read' => true]);
        $first = MailMessageHandling::factory()->create(['mail_account_id' => $team->id, 'assigned_user_id' => $this->ben->id, 'assigner_user_id' => $this->anna->id]);
        $second = MailMessageHandling::factory()->create(['mail_account_id' => $sales->id, 'assigned_user_id' => $this->ben->id]);
        $annas = MailMessageHandling::factory()->create(['mail_account_id' => $team->id, 'assigned_user_id' => $this->anna->id]);

        $result = $this->offboarding->release($this->ben);

        $this->assertSame(2, $result->removedMemberships);
        $this->assertSame(2, $result->releasedAssignments);
        $this->assertSame([], $result->unmanagedAccountIds);
        $this->assertSame([], $result->grantRevokedAccountIds);
        $this->assertNull($first->fresh()?->assigned_user_id);
        $this->assertNull($first->fresh()?->assigner_user_id);
        $this->assertNull($second->fresh()?->assigned_user_id);
        $this->assertSame((int) $this->anna->id, (int) $annas->fresh()?->assigned_user_id);
        $access = app(MailAccountAccess::class);
        $this->assertFalse($access->allows($this->ben, $team, MailRight::Read));
        $this->assertFalse($access->allows($this->ben, $sales, MailRight::Read));
        $this->assertTrue($access->allows($this->ben, $personal, MailRight::Read));
        $this->assertSame(2, MailAccountEvent::query()->where('event', MailAccountEventKind::MemberRemoved->value)->count());

        // Ein zweiter Lauf ändert nichts.
        $again = $this->offboarding->release($this->ben);
        $this->assertSame(0, $again->removedMemberships);
        $this->assertSame(0, $again->releasedAssignments);
    }

    public function test_sole_manager_is_reported_and_can_hand_over_manage_only(): void {
        $team = MailAccount::factory()->sharedBy($this->ben)->status(MailAccountStatus::Active)->create(['name' => 'Team Service']);
        $joint = MailAccount::factory()->sharedBy($this->ben)->status(MailAccountStatus::Active)->create(['name' => 'Team Einkauf']);
        $this->join($joint, $this->anna, ['can_read' => true, 'can_manage' => true]);
        // Ein deaktivierter Mitverwalter zählt nicht.
        $this->join($team, $this->orgUser(['deactivated_at' => now()->subDay()]), ['can_manage' => true]);

        $this->assertSame([$team->id], $this->offboarding->soleManagedAccounts($this->ben)->modelKeys());

        $carla = $this->orgUser(['name' => 'Carla Nachfolge']);
        $this->assertSame(1, $this->offboarding->handOver($this->ben, $carla, $this->anna));

        $successor = MailAccountMember::query()->where('mail_account_id', $team->id)->where('user_id', $carla->id)->firstOrFail();
        $this->assertTrue($successor->can_manage);
        $this->assertFalse($successor->can_read);
        $this->assertFalse(app(MailAccountAccess::class)->allows($carla, $team, MailRight::Read));
        $this->assertSame([], $this->offboarding->soleManagedAccounts($this->ben)->all());

        $result = $this->offboarding->release($this->ben);
        $this->assertSame([], $result->unmanagedAccountIds);
        $this->assertSame(2, $result->removedMemberships);
    }

    public function test_hand_over_extends_an_existing_membership(): void {
        $team = MailAccount::factory()->sharedBy($this->ben)->status(MailAccountStatus::Active)->create();
        $this->join($team, $this->anna, ['can_read' => true, 'can_send' => true]);

        $this->offboarding->handOver($this->ben, $this->anna, $this->anna);

        $member = MailAccountMember::query()->where('mail_account_id', $team->id)->where('user_id', $this->anna->id)->firstOrFail();
        $this->assertTrue($member->can_manage);
        $this->assertTrue($member->can_read);
        $this->assertTrue($member->can_send);
    }

    public function test_hand_over_needs_another_active_person(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->offboarding->handOver($this->ben, $this->orgUser(['deactivated_at' => now()->subDay()]), $this->anna);
    }

    public function test_release_without_hand_over_reports_unmanaged_mailbox(): void {
        $team = MailAccount::factory()->sharedBy($this->ben)->status(MailAccountStatus::Active)->create();

        $result = $this->offboarding->release($this->ben);

        $this->assertSame([(int) $team->id], $result->unmanagedAccountIds);
        $this->assertSame(0, MailAccountMember::query()->where('mail_account_id', $team->id)->count());
    }

    public function test_release_drops_the_provider_sign_in_of_the_person(): void {
        $team = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create();
        $this->join($team, $this->ben, ['can_read' => true, 'can_manage' => true]);
        $team->forceFill(['oauth_user_id' => $this->ben->id, 'oauth_access_token' => 'zugang', 'oauth_refresh_token' => 'erneuerung'])->save();

        $result = $this->offboarding->release($this->ben);

        $this->assertSame([(int) $team->id], $result->grantRevokedAccountIds);
        $fresh = $team->fresh();
        $this->assertNull($fresh?->oauth_user_id);
        $this->assertNull($fresh?->oauth_access_token);
        $this->assertSame(MailAccountStatus::AuthFailed, $fresh?->status);
    }
}
