<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDelegationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Rules;

use App\Enums\Calendar\CalendarShareLevel;
use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailRight};
use App\Models\Calendar\CalendarShare;
use App\Models\Delegation\WorkDelegation;
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAccountMember, MailMessageHandling};
use App\Models\Platform\User;
use App\Services\Calendar\Sharing\CalendarAccess;
use App\Services\MailClient\Delegation\Exceptions\MailDelegationRefusedException;
use App\Services\MailClient\Delegation\MailDelegations;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Team\{MailAccountMembers, MailMessageHandlings, MailTeamOffboarding};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2089, Vertretung: Postfach- und Kalendervertretung werden
 * ausdrücklich mit Frist erteilt, enden mit Ablauf des Tages oder sofort beim
 * Beenden, und eine Vertretung im Personalbereich gibt keine Rechte.
 */
final class MailDelegationTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $anna;

    private User $ben;

    private MailAccount $shared;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        $this->anna = $this->orgUser(['name' => 'Anna Leitung']);
        $this->ben = $this->orgUser(['name' => 'Ben Vertretung']);
        // Die Anlegerin wird erstes Mitglied mit allen Rechten.
        $this->shared = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create(['name' => 'Team Service', 'email_address' => 'team@example.test']);
    }

    private function reads(User $user, MailAccount $account): bool {
        return app(MailAccountAccess::class)->allows($user, $account, MailRight::Read);
    }

    private function assignable(User $user): bool {
        app(PermissionRegistrar::class)->setPermissionsTeamId((int) $this->organization->id);

        return app(MailMessageHandlings::class)->assignees($this->shared)->contains('id', $user->id);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return \Illuminate\Testing\TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function grant(array $input): \Illuminate\Testing\TestResponse {
        return $this->actingAs($this->anna)->post(route('mailclient.delegations.store'), $input + ['user' => $this->ben->sqid, 'valid_until' => '2026-12-23']);
    }

    public function test_mail_delegation_ends_with_its_day(): void {
        $this->grant(['type' => 'mail', 'account' => $this->shared->sqid, 'rights' => ['read', 'send']])
            ->assertRedirect(route('mailclient.delegations.index'))
            ->assertSessionHas('success');

        $member = MailAccountMember::query()->where('mail_account_id', $this->shared->id)->where('user_id', $this->ben->id)->sole();
        $this->assertTrue($member->can_read);
        $this->assertTrue($member->can_send);
        $this->assertFalse($member->can_edit);
        $this->assertFalse($member->can_manage, 'Eine Vertretung verwaltet nie.');
        // Ende des 23.12. in Ortszeit Berlin.
        $this->assertSame('2026-12-23 22:59:59', $member->valid_until?->utc()->format('Y-m-d H:i:s'));

        $this->assertTrue($this->reads($this->ben, $this->shared));
        $this->actingAs($this->ben)->get(route('mailclient.delegations.index'))
            ->assertOk()
            ->assertSee('data-mail-delegation-received="mail:' . $member->sqid . '"', false);

        $this->travelTo(CarbonImmutable::parse('2026-12-23 22:59:00'));
        $this->assertTrue($this->reads($this->ben, $this->shared));
        $this->assertTrue($this->assignable($this->ben));
        $this->travelTo(CarbonImmutable::parse('2026-12-23 23:00:01'));
        $this->assertFalse($this->reads($this->ben, $this->shared));
        $this->assertFalse($this->assignable($this->ben), 'Abgelaufene Vertretung steht nicht mehr zur Zuweisung.');
        $this->assertFalse(MailAccount::query()->accessibleTo($this->ben, MailRight::Read)->whereKey($this->shared->id)->exists());
        $this->actingAs($this->ben)->get(route('mailclient.accounts.rules.index', $this->shared))->assertNotFound();
    }

    public function test_calendar_delegation_ends_with_its_day(): void {
        $this->grant(['type' => 'calendar', 'level' => CalendarShareLevel::Read->value])->assertSessionHas('success');

        $share = CalendarShare::query()->withoutGlobalScopes()->where('owner_user_id', $this->anna->id)->where('grantee_user_id', $this->ben->id)->sole();
        $this->assertNotNull($share->valid_until);
        $this->assertSame(CalendarShareLevel::Read, app(CalendarAccess::class)->levelFrom($this->ben, (int) $this->anna->id));

        $this->travelTo(CarbonImmutable::parse('2026-12-24 08:00:00'));
        $this->assertNull(app(CalendarAccess::class)->levelFrom($this->ben, (int) $this->anna->id));
    }

    public function test_ending_takes_effect_immediately_for_both_sides(): void {
        $member = app(MailDelegations::class)->grantMail($this->anna, $this->shared, $this->ben, [MailRight::Read], CarbonImmutable::parse('2026-12-30 22:59:59'));
        $share = app(MailDelegations::class)->grantCalendar($this->anna, $this->ben, CalendarShareLevel::Availability, CarbonImmutable::parse('2026-12-30 22:59:59'));

        $this->actingAs($this->anna)->delete(route('mailclient.delegations.mail.destroy', $member))->assertSessionHas('success');
        $this->assertFalse($this->reads($this->ben, $this->shared));
        $this->assertNull(MailAccountMember::query()->find($member->id));

        // Die Vertretung gibt selbst zurück.
        $this->actingAs($this->ben)->delete(route('mailclient.delegations.calendar.destroy', $share))->assertSessionHas('success');
        $this->assertNull(app(CalendarAccess::class)->levelFrom($this->ben, (int) $this->anna->id));
    }

    public function test_hr_deputy_inherits_no_mail_or_calendar_rights(): void {
        $personal = MailAccount::factory()->personalOf($this->anna)->create(['email_address' => 'anna@example.test']);
        WorkDelegation::factory()->create([
            'organization_id' => $this->organization->id,
            'represented_user_id' => $this->anna->id,
            'deputy_user_id' => $this->ben->id,
        ]);

        $this->assertFalse($this->reads($this->ben, $personal));
        $this->assertFalse($this->reads($this->ben, $this->shared));
        $this->assertNull(app(CalendarAccess::class)->levelFrom($this->ben, (int) $this->anna->id));
        $this->actingAs($this->ben)->get(route('mailclient.delegations.index'))
            ->assertOk()
            ->assertSee('data-mail-delegation-hr-note', false)
            ->assertDontSee('data-mail-delegation-received=', false);
    }

    public function test_grants_are_explicit_and_bounded(): void {
        $personal = MailAccount::factory()->personalOf($this->anna)->create(['email_address' => 'anna@example.test']);
        $delegations = app(MailDelegations::class);

        try {
            $delegations->grantMail($this->anna, $personal, $this->ben, [MailRight::Read], CarbonImmutable::parse('2026-12-20 22:59:59'));
            $this->fail('Persönliches Postfach wurde vertreten.');
        } catch (MailDelegationRefusedException $e) {
            $this->assertSame('personal_account', $e->reason);
        }

        // Ohne Frist, mit vergangener oder zu langer Frist: abgewiesen.
        $this->grant(['type' => 'mail', 'account' => $this->shared->sqid, 'rights' => ['read'], 'valid_until' => ''])->assertSessionHasErrors('valid_until');
        $this->grant(['type' => 'mail', 'account' => $this->shared->sqid, 'rights' => ['read'], 'valid_until' => '2026-12-17'])->assertSessionHasErrors('valid_until');
        $this->grant(['type' => 'mail', 'account' => $this->shared->sqid, 'rights' => ['read'], 'valid_until' => '2028-01-01'])->assertSessionHasErrors('valid_until');
        // Verwalten ist kein wählbares Recht.
        $this->grant(['type' => 'mail', 'account' => $this->shared->sqid, 'rights' => ['read', 'manage']])->assertSessionHasErrors('rights.1');
        $this->assertFalse(MailAccountMember::query()->where('user_id', $this->ben->id)->exists());

        // Eine dauerhafte Mitgliedschaft wird nicht still befristet.
        MailAccountMember::query()->create(['mail_account_id' => $this->shared->id, 'user_id' => $this->ben->id, 'can_read' => true]);
        $this->grant(['type' => 'mail', 'account' => $this->shared->sqid, 'rights' => ['read']])->assertSessionHasErrors('user');
        $this->assertNull(MailAccountMember::query()->where('user_id', $this->ben->id)->value('valid_until'));
        // Unbefristetes ist nicht über die Vertretungsseite zu beenden.
        $permanent = MailAccountMember::query()->where('user_id', $this->ben->id)->sole();
        $this->actingAs($this->anna)->delete(route('mailclient.delegations.mail.destroy', $permanent))->assertNotFound();
    }

    public function test_expired_delegations_are_ended_and_release_their_assignments(): void {
        $member = app(MailDelegations::class)->grantMail($this->anna, $this->shared, $this->ben, [MailRight::Read, MailRight::Edit], CarbonImmutable::parse('2026-12-20 22:59:59'));
        app(MailDelegations::class)->grantCalendar($this->anna, $this->ben, CalendarShareLevel::Read, CarbonImmutable::parse('2026-12-20 22:59:59'));
        $handling = MailMessageHandling::factory()->create(['mail_account_id' => $this->shared->id, 'assigned_user_id' => $this->ben->id, 'assigner_user_id' => $this->anna->id]);
        $this->assertSame('2026-12-20 22:59:59', MailAccountEvent::query()->where('event', MailAccountEventKind::MemberAdded->value)->latest('id')->firstOrFail()->payload['valid_until'] ?? null);

        // Vor Ablauf zeigen Team-Seite und Freigaben die Frist; der Lauf lässt alles stehen.
        $this->actingAs($this->anna)->get(route('mailclient.accounts.members.index', $this->shared))->assertOk()
            ->assertSee(__('mailclient_team.members.badge.delegate_until', ['date' => $member->valid_until?->orgTz()->fdatetime()]));
        $this->actingAs($this->anna)->get(route('calendar.shares.index'))->assertOk()
            ->assertSee(__('calendar_sharing.shares.badge.until', ['date' => $member->valid_until?->orgTz()->fdatetime()]));
        $this->artisan('mailclient:end-delegations')->assertSuccessful();
        $this->assertNotNull(MailAccountMember::query()->find($member->id));

        $this->travelTo(CarbonImmutable::parse('2026-12-20 23:30:00'));
        $this->actingAs($this->anna)->get(route('mailclient.accounts.members.index', $this->shared))->assertOk()
            ->assertSee(__('mailclient_team.members.badge.delegate_expired'));
        $this->artisan('mailclient:end-delegations')->expectsOutputToContain('1 Postfach- und 1 Kalendervertretungen beendet.')->assertSuccessful();

        $this->assertNull(MailAccountMember::query()->find($member->id));
        $this->assertNull($handling->fresh()?->assigned_user_id, 'Die Zuweisung bleibt nicht bei der früheren Vertretung hängen.');
        $this->assertFalse(CalendarShare::query()->withoutGlobalScopes()->where('grantee_user_id', $this->ben->id)->exists());
        $removed = MailAccountEvent::query()->where('event', MailAccountEventKind::MemberRemoved->value)->latest('id')->firstOrFail();
        $this->assertSame((int) $this->ben->id, $removed->payload['user_id'] ?? null);
    }

    public function test_delegate_cannot_be_given_manage_but_becomes_permanent_as_successor(): void {
        $member = app(MailDelegations::class)->grantMail($this->anna, $this->shared, $this->ben, [MailRight::Read], CarbonImmutable::parse('2026-12-30 22:59:59'));

        try {
            app(MailAccountMembers::class)->update($this->anna, $member, [MailRight::Read, MailRight::Manage]);
            $this->fail('Eine Vertretung erhielt „Verwalten“.');
        } catch (ValidationException $e) {
            $this->assertSame(__('mailclient_team.error.delegate_manage'), $e->errors()['rights'][0] ?? null);
        }
        $this->assertFalse($member->fresh()?->can_manage);

        // Übernimmt die Vertretung beim Austritt das Verwalten, ist sie danach unbefristet.
        $this->assertSame(1, app(MailTeamOffboarding::class)->handOver($this->anna, $this->ben, $this->anna));
        $member = $member->fresh();
        $this->assertTrue($member?->can_manage);
        $this->assertNull($member?->valid_until);
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00:00'));
        $this->assertTrue($this->reads($this->ben, $this->shared));
    }
}
