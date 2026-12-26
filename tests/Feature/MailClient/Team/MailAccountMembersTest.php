<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountMembersTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Team;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailRight};
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAccountMember, MailFolder, MailMessage, MailMessageHandling};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Team\MailAccountMembers;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2043, Mitglieder: Rechte getrennt, nur „Verwalten“ pflegt sie,
 * nur aktive Personen der eigenen Organisation, mindestens ein Verwalter;
 * Entzug wirkt sofort und steht ohne Inhalt im Journal.
 */
final class MailAccountMembersTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $anna;

    private MailAccount $shared;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->anna = $this->orgUser(['name' => 'Anna Verwalterin']);
        $this->shared = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create(['name' => 'Team Service']);
    }

    /** @param  array<string, bool>  $rights */
    private function member(User $user, array $rights): MailAccountMember {
        return MailAccountMember::query()->create(['mail_account_id' => $this->shared->id, 'user_id' => $user->id] + $rights);
    }

    /** @return array<string, mixed> */
    private function rightsForm(bool $read, bool $edit = false, bool $send = false, bool $manage = false): array {
        return ['can_read' => $read ? '1' : '0', 'can_edit' => $edit ? '1' : '0', 'can_send' => $send ? '1' : '0', 'can_manage' => $manage ? '1' : '0'];
    }

    public function test_manager_adds_member_with_separate_rights_and_journal_has_no_content(): void {
        $ben = $this->orgUser(['name' => 'Ben Beispiel']);

        $this->actingAs($this->anna)
            ->post(route('mailclient.accounts.members.store', $this->shared), ['user' => $ben->sqid] + $this->rightsForm(true, false, true))
            ->assertRedirect()
            ->assertSessionHas('success');

        $member = MailAccountMember::query()->where('mail_account_id', $this->shared->id)->where('user_id', $ben->id)->firstOrFail();
        $this->assertTrue($member->can_read);
        $this->assertFalse($member->can_edit);
        $this->assertTrue($member->can_send);
        $this->assertFalse($member->can_manage);

        $event = MailAccountEvent::query()->where('mail_account_id', $this->shared->id)->where('event', MailAccountEventKind::MemberAdded->value)->latest('id')->firstOrFail();
        $this->assertSame((int) $this->anna->id, (int) $event->actor_user_id);
        $this->assertSame(['user_id' => (int) $ben->id, 'rights' => ['read', 'send']], $event->payload);
    }

    public function test_members_page_and_dialogs_need_manage(): void {
        $ben = $this->orgUser(['name' => 'Ben Beispiel']);
        $carla = $this->orgUser();
        $member = $this->member($ben, ['can_read' => true, 'can_edit' => true, 'can_send' => true]);

        $this->actingAs($this->anna)->get(route('mailclient.accounts.members.index', $this->shared))
            ->assertOk()
            ->assertSee('Ben Beispiel')
            ->assertSee(route('mailclient.accounts.members.create', $this->shared), false);
        $this->actingAs($this->anna)->get(route('mailclient.accounts.members.create', $this->shared))->assertOk()->assertSee($carla->sqid, false);
        $this->actingAs($this->anna)->get(route('mailclient.accounts.members.edit', [$this->shared, $member]))->assertOk();

        // Lesen, Bearbeiten, Senden ohne Verwalten: 403; ohne Mitgliedschaft: 404.
        $this->actingAs($ben)->get(route('mailclient.accounts.members.index', $this->shared))->assertForbidden();
        $this->actingAs($ben)->post(route('mailclient.accounts.members.store', $this->shared), ['user' => $carla->sqid] + $this->rightsForm(true))->assertForbidden();
        $this->actingAs($carla)->get(route('mailclient.accounts.members.index', $this->shared))->assertNotFound();
        $this->assertFalse(MailAccountMember::query()->where('mail_account_id', $this->shared->id)->where('user_id', $carla->id)->exists());
    }

    public function test_personal_mailbox_has_no_member_page(): void {
        $personal = MailAccount::factory()->personalOf($this->anna)->create();
        $ben = $this->orgUser();

        $this->actingAs($this->anna)->get(route('mailclient.accounts.members.index', $personal))->assertNotFound();
        $this->actingAs($this->anna)->post(route('mailclient.accounts.members.store', $personal), ['user' => $ben->sqid] + $this->rightsForm(true))->assertNotFound();

        $this->expectException(ValidationException::class);
        app(MailAccountMembers::class)->add($this->anna, $personal, $ben, [MailRight::Read]);
    }

    public function test_only_active_people_of_the_same_organization(): void {
        $foreign = User::factory()->user()->create(['organization_id' => Organization::factory()->create()->id]);
        $inactive = $this->orgUser(['deactivated_at' => now()->subDay()]);

        $this->actingAs($this->anna)
            ->post(route('mailclient.accounts.members.store', $this->shared), ['user' => $foreign->sqid] + $this->rightsForm(true))
            ->assertSessionHasErrors('user');
        $this->actingAs($this->anna)
            ->post(route('mailclient.accounts.members.store', $this->shared), ['user' => $inactive->sqid] + $this->rightsForm(true))
            ->assertSessionHasErrors('user');

        $this->assertSame(1, MailAccountMember::query()->where('mail_account_id', $this->shared->id)->count());
        $candidates = app(MailAccountMembers::class)->candidates($this->shared)->modelKeys();
        $this->assertNotContains($foreign->id, $candidates);
        $this->assertNotContains($inactive->id, $candidates);
        $this->assertNotContains($this->anna->id, $candidates);
    }

    public function test_rights_need_read_and_at_least_one(): void {
        $ben = $this->orgUser();

        $this->actingAs($this->anna)
            ->post(route('mailclient.accounts.members.store', $this->shared), ['user' => $ben->sqid] + $this->rightsForm(false))
            ->assertSessionHasErrors('rights');
        $this->actingAs($this->anna)
            ->post(route('mailclient.accounts.members.store', $this->shared), ['user' => $ben->sqid] + $this->rightsForm(false, false, true))
            ->assertSessionHasErrors('rights');
        $this->assertFalse(MailAccountMember::query()->where('user_id', $ben->id)->exists());

        // Verwalten allein ist erlaubt — es öffnet keinen Inhalt.
        $this->actingAs($this->anna)
            ->post(route('mailclient.accounts.members.store', $this->shared), ['user' => $ben->sqid] + $this->rightsForm(false, false, false, true))
            ->assertSessionHasNoErrors();
        $this->assertTrue(app(MailAccountAccess::class)->allows($ben, $this->shared, MailRight::Manage));
        $this->assertFalse(app(MailAccountAccess::class)->allows($ben, $this->shared, MailRight::Read));
    }

    public function test_last_manager_cannot_be_removed_or_demoted(): void {
        $own = MailAccountMember::query()->where('mail_account_id', $this->shared->id)->where('user_id', $this->anna->id)->firstOrFail();

        $this->actingAs($this->anna)->delete(route('mailclient.accounts.members.destroy', [$this->shared, $own]))->assertSessionHasErrors('member');
        $this->actingAs($this->anna)->put(route('mailclient.accounts.members.update', [$this->shared, $own]), $this->rightsForm(true, true, true))
            ->assertSessionHasErrors('rights');
        $this->assertTrue($own->refresh()->can_manage);

        // Ein deaktivierter zweiter Verwalter zählt nicht.
        $this->member($this->orgUser(['deactivated_at' => now()->subDay()]), ['can_manage' => true]);
        $this->actingAs($this->anna)->delete(route('mailclient.accounts.members.destroy', [$this->shared, $own]))->assertSessionHasErrors('member');

        $ben = $this->orgUser();
        $this->member($ben, ['can_read' => true, 'can_manage' => true]);
        $this->actingAs($this->anna)->put(route('mailclient.accounts.members.update', [$this->shared, $own]), $this->rightsForm(true, true, true))
            ->assertSessionHasNoErrors();
        $this->assertFalse($own->refresh()->can_manage);
    }

    public function test_removal_ends_access_immediately_and_releases_assignments(): void {
        $ben = $this->orgUser(['name' => 'Ben Beispiel']);
        $member = $this->member($ben, ['can_read' => true, 'can_edit' => true, 'can_send' => true]);
        $folder = MailFolder::factory()->create(['mail_account_id' => $this->shared->id]);
        $message = MailMessage::factory()->create(['mail_folder_id' => $folder->id, 'subject' => 'Vertrauliche Reklamation']);
        MailMessageHandling::factory()->create([
            'mail_account_id' => $this->shared->id,
            'stable_key' => $message->stable_key,
            'assigned_user_id' => $ben->id,
            'assigner_user_id' => $this->anna->id,
        ]);
        $this->actingAs($ben)->get(route('mailclient.messages.show', $message))->assertOk();

        $this->actingAs($this->anna)->delete(route('mailclient.accounts.members.destroy', [$this->shared, $member]))->assertSessionHasNoErrors();

        $this->assertFalse(app(MailAccountAccess::class)->allowsMessage($ben, $message, MailRight::Read));
        $this->actingAs($ben)->get(route('mailclient.messages.show', $message))->assertNotFound();
        $this->assertNull(MailMessageHandling::query()->where('stable_key', $message->stable_key)->value('assigned_user_id'));

        $removed = MailAccountEvent::query()->where('mail_account_id', $this->shared->id)->where('event', MailAccountEventKind::MemberRemoved->value)->firstOrFail();
        $this->assertSame((int) $ben->id, $removed->payload['user_id'] ?? null);
        $this->assertStringNotContainsString('Reklamation', (string) json_encode(MailAccountEvent::query()->pluck('payload')->all()));
    }

    public function test_withdrawing_read_releases_assignments_in_that_mailbox_only(): void {
        $ben = $this->orgUser();
        $member = $this->member($ben, ['can_read' => true, 'can_edit' => true]);
        $other = MailAccount::factory()->sharedBy($this->anna)->create();
        MailAccountMember::query()->create(['mail_account_id' => $other->id, 'user_id' => $ben->id, 'can_read' => true]);
        $here = MailMessageHandling::factory()->create(['mail_account_id' => $this->shared->id, 'assigned_user_id' => $ben->id]);
        $there = MailMessageHandling::factory()->create(['mail_account_id' => $other->id, 'assigned_user_id' => $ben->id]);

        app(MailAccountMembers::class)->update($this->anna, $member, [MailRight::Manage]);

        $this->assertNull($here->fresh()?->assigned_user_id);
        $this->assertSame((int) $ben->id, (int) $there->fresh()?->assigned_user_id);
        $changed = MailAccountEvent::query()->where('event', MailAccountEventKind::MemberChanged->value)->latest('id')->firstOrFail();
        $this->assertSame(['user_id' => (int) $ben->id, 'rights' => ['manage']], $changed->payload);
    }

    public function test_removing_the_grant_holder_drops_the_provider_sign_in(): void {
        $ben = $this->orgUser();
        $member = $this->member($ben, ['can_read' => true, 'can_manage' => true]);
        $this->shared->forceFill([
            'oauth_user_id' => $ben->id,
            'oauth_access_token' => 'zugang-ben',
            'oauth_refresh_token' => 'erneuerung-ben',
            'oauth_expires_at' => now()->addHour(),
        ])->save();

        $this->actingAs($this->anna)->get(route('mailclient.accounts.members.index', $this->shared))
            ->assertOk()
            ->assertSee(__('mailclient_team.members.badge.grant_holder'));
        $this->actingAs($this->anna)->delete(route('mailclient.accounts.members.destroy', [$this->shared, $member]))->assertSessionHasNoErrors();

        $account = $this->shared->fresh();
        $this->assertNotNull($account);
        $this->assertNull($account->oauth_user_id);
        $this->assertNull($account->oauth_access_token);
        $this->assertNull($account->oauth_refresh_token);
        $this->assertSame(MailAccountStatus::AuthFailed, $account->status);
        $event = MailAccountEvent::query()->where('mail_account_id', $this->shared->id)->where('event', MailAccountEventKind::AuthFailed->value)->firstOrFail();
        $this->assertSame(['error' => 'grant_holder_removed', 'user_id' => (int) $ben->id], $event->payload);
    }

    public function test_service_refuses_without_manage(): void {
        $ben = $this->orgUser();
        $this->member($ben, ['can_read' => true, 'can_edit' => true, 'can_send' => true]);

        $this->expectException(AuthorizationException::class);
        app(MailAccountMembers::class)->add($ben, $this->shared, $this->orgUser(), [MailRight::Read]);
    }

    public function test_member_of_another_account_cannot_be_reached_through_this_account(): void {
        $other = MailAccount::factory()->sharedBy($this->anna)->create();
        $foreignMember = MailAccountMember::query()->create(['mail_account_id' => $other->id, 'user_id' => $this->orgUser()->id, 'can_read' => true]);

        $this->actingAs($this->anna)->delete(route('mailclient.accounts.members.destroy', [$this->shared, $foreignMember]))->assertNotFound();
        $this->assertNotNull($foreignMember->fresh());
    }
}
