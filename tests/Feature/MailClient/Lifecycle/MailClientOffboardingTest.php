<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientOffboardingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Lifecycle;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailDispatchStatus, MailRight};
use App\Models\Invoicing\TextBlock;
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAccountMember, MailDispatch, MailDraft, MailDraftAttachment, MailFolder, MailInvitationLink, MailMessage, MailMessageBody, MailMessageHandling, MailRule, MailTemplateAttachment};
use App\Models\Platform\User;
use App\Services\MailClient\Compose\MailDraftFiles;
use App\Services\MailClient\Lifecycle\{MailAccountLifecycle, MailClientOffboardingStep};
use App\Services\MailClient\MailAccountAccess;
use App\Services\Org\UserOffboardingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2045, Austritt: Persönliche Postfächer werden getrennt und
 * bereinigt; an gemeinsamen endet die Mitgliedschaft samt Entwürfen,
 * wartenden Aufträgen und Zuständigkeiten. Verwaltet die Person ein
 * gemeinsames Postfach allein, wird es übergeben oder bleibt pausiert.
 */
final class MailClientOffboardingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SECRET = 'Geheim-Passwort-8814';

    private User $admin;

    private User $anna;

    private User $ben;

    private User $carla;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        FakeMailProvider::register();
        Storage::fake(MailDraftFiles::DISK);
        $this->admin = $this->orgAdmin();
        $this->anna = $this->orgUser(['name' => 'Anna Bleibt']);
        $this->ben = $this->orgUser(['name' => 'Ben Geht']);
        $this->carla = $this->orgUser(['name' => 'Carla Folgt']);
    }

    /** Frischer Stand der Person nach dem Austritt. */
    private function left(User $member): User {
        return User::query()->withoutGlobalScopes()->findOrFail($member->id);
    }

    /** @param  array<string, mixed>  $extra */
    private function offboard(User $member, string $leftAt, array $extra = []): void {
        $this->actingAs($this->admin)->post(route('org.members.offboard', $member), ['left_at' => $leftAt] + $extra)->assertRedirect();
    }

    /** @param  array<string, bool>  $rights */
    private function join(MailAccount $account, User $user, array $rights): MailAccountMember {
        return MailAccountMember::query()->create(['mail_account_id' => $account->id, 'user_id' => $user->id] + $rights);
    }

    public function test_exit_disconnects_and_cleans_personal_mailboxes_and_leaves_shared_ones(): void {
        $personal = MailAccount::factory()->personalOf($this->ben)->status(MailAccountStatus::Active)->create([
            'password' => self::SECRET, 'oauth_access_token' => 'zugang-' . self::SECRET,
        ]);
        $message = MailMessage::factory()->create(['mail_folder_id' => MailFolder::factory()->create(['mail_account_id' => $personal->id])->id]);
        MailMessageBody::factory()->create(['mail_message_id' => $message->id]);
        $draft = MailDraft::factory()->create(['mail_account_id' => $personal->id]);
        $file = MailDraftAttachment::factory()->create(['mail_draft_id' => $draft->id]);
        Storage::disk(MailDraftFiles::DISK)->put((string) $file->storage_path, 'pdf');
        MailDispatch::factory()->create(['mail_account_id' => $personal->id]);

        $team = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create(['name' => 'Team Service']);
        $this->join($team, $this->ben, ['can_read' => true, 'can_edit' => true, 'can_send' => true]);
        $bensDraft = MailDraft::factory()->create(['mail_account_id' => $team->id, 'author_user_id' => $this->ben->id]);
        $annasDraft = MailDraft::factory()->create(['mail_account_id' => $team->id, 'author_user_id' => $this->anna->id]);
        $bensDispatch = MailDispatch::factory()->create(['mail_account_id' => $team->id, 'user_id' => $this->ben->id]);
        $annasDispatch = MailDispatch::factory()->create(['mail_account_id' => $team->id, 'user_id' => $this->anna->id]);
        $handling = MailMessageHandling::factory()->create(['mail_account_id' => $team->id, 'assigned_user_id' => $this->ben->id]);

        $this->offboard($this->ben, now()->toDateString());

        $this->assertTrue($this->left($this->ben)->isDeactivated());
        $personal->refresh();
        $this->assertSame(MailAccountStatus::Disconnected, $personal->status);
        $this->assertNull($personal->password);
        $this->assertNull($personal->oauth_access_token);
        $this->assertSame(0, MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $personal->id)->count());
        $this->assertSame(0, MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $personal->id)->count());
        $this->assertSame(0, MailDraft::query()->withoutGlobalScopes()->where('mail_account_id', $personal->id)->count());
        $this->assertSame(0, MailDispatch::query()->withoutGlobalScopes()->where('mail_account_id', $personal->id)->count());
        Storage::disk(MailDraftFiles::DISK)->assertMissing((string) $file->storage_path);
        $disconnected = MailAccountEvent::query()->where('mail_account_id', $personal->id)->where('event', MailAccountEventKind::Disconnected->value)->sole();
        $this->assertSame(MailAccountLifecycle::CAUSE_OFFBOARDING, $disconnected->payloadData()['cause'] ?? null);

        $this->assertNull(MailAccountMember::query()->where('mail_account_id', $team->id)->where('user_id', $this->ben->id)->first());
        $this->assertNull($bensDraft->fresh());
        $this->assertNotNull($annasDraft->fresh());
        $this->assertSame(MailDispatchStatus::Cancelled, $bensDispatch->refresh()->status);
        $this->assertSame(MailAccountLifecycle::CANCEL_SENDER_REMOVED, $bensDispatch->error_code);
        $this->assertSame(MailDispatchStatus::Queued, $annasDispatch->refresh()->status);
        $this->assertNull($handling->refresh()->assigned_user_id);
        $this->assertSame(MailAccountStatus::Active, $team->refresh()->status);

        // Ein zweiter Lauf ändert nichts.
        app(MailClientOffboardingStep::class)->onExit($this->left($this->ben));
        $this->assertSame(1, MailAccountEvent::query()->where('mail_account_id', $personal->id)->where('event', MailAccountEventKind::Disconnected->value)->count());
    }

    public function test_exit_removes_personal_rules_templates_and_invitation_links(): void {
        $personal = MailAccount::factory()->personalOf($this->ben)->status(MailAccountStatus::Active)->create();
        $bensRule = MailRule::factory()->create(['mail_account_id' => $personal->id, 'owner_user_id' => $this->ben->id]);
        $annasRule = MailRule::factory()->create(['mail_account_id' => MailAccount::factory()->personalOf($this->anna)->create()->id, 'owner_user_id' => $this->anna->id]);
        $bensTemplate = TextBlock::factory()->create(['organization_id' => $this->ben->organization_id, 'owner_user_id' => $this->ben->id, 'key' => 'mail_ben']);
        $file = MailTemplateAttachment::factory()->create(['text_block_id' => $bensTemplate->id]);
        Storage::disk(MailDraftFiles::DISK)->put($file->storage_path, 'pdf');
        $sharedTemplate = TextBlock::factory()->create(['organization_id' => $this->ben->organization_id, 'key' => 'mail_shared']);
        $bensLink = MailInvitationLink::factory()->create(['attendee_user_id' => $this->ben->id]);
        $annasLink = MailInvitationLink::factory()->create(['attendee_user_id' => $this->anna->id]);

        $this->offboard($this->ben, now()->toDateString());

        $this->assertNull(MailRule::query()->withoutGlobalScopes()->find($bensRule->id));
        $this->assertNotNull(MailRule::query()->withoutGlobalScopes()->find($annasRule->id));
        $this->assertNull(TextBlock::query()->withoutGlobalScopes()->find($bensTemplate->id));
        $this->assertNull(MailTemplateAttachment::query()->withoutGlobalScopes()->find($file->id));
        Storage::disk(MailDraftFiles::DISK)->assertMissing($file->storage_path);
        $this->assertNotNull(TextBlock::query()->withoutGlobalScopes()->find($sharedTemplate->id), 'gemeinsame Vorlagen bleiben');
        $this->assertNull(MailInvitationLink::query()->withoutGlobalScopes()->find($bensLink->id));
        $this->assertNotNull(MailInvitationLink::query()->withoutGlobalScopes()->find($annasLink->id));
    }

    public function test_sole_managed_mailbox_is_handed_over_on_immediate_exit(): void {
        $team = MailAccount::factory()->sharedBy($this->ben)->status(MailAccountStatus::Active)->create(['name' => 'Team Einkauf', 'email_address' => 'einkauf@example.test']);

        $this->actingAs($this->admin)->get(route('org.members.offboard.dialog', $this->ben))->assertOk()
            ->assertSee(trans_choice('mailclient_lifecycle.offboarding.handover', 1, ['count' => 1]))
            ->assertSee('name="handovers[mailclient_shared]"', false)
            ->assertDontSee('einkauf@example.test');

        $this->offboard($this->ben, now()->toDateString(), ['handovers' => ['mailclient_shared' => $this->carla->sqid]]);

        $team->refresh();
        $this->assertSame(MailAccountStatus::Active, $team->status);
        $successor = MailAccountMember::query()->where('mail_account_id', $team->id)->where('user_id', $this->carla->id)->sole();
        $this->assertTrue($successor->can_manage);
        $this->assertFalse($successor->can_read);
        $this->assertNull(MailAccountMember::query()->where('mail_account_id', $team->id)->where('user_id', $this->ben->id)->first());
        $causes = MailAccountEvent::query()->where('mail_account_id', $team->id)
            ->whereIn('event', [MailAccountEventKind::Paused->value, MailAccountEventKind::Resumed->value])->orderBy('id')->get()
            ->map(static fn (MailAccountEvent $event): ?string => $event->payloadData()['cause'] ?? null)->all();
        $this->assertSame([MailAccountLifecycle::CAUSE_OFFBOARDING, MailAccountLifecycle::CAUSE_HANDOVER], $causes);
    }

    public function test_without_a_choice_the_mailbox_stays_paused_and_can_be_handed_over_later(): void {
        $team = MailAccount::factory()->sharedBy($this->ben)->status(MailAccountStatus::Active)->create();

        $this->offboard($this->ben, now()->toDateString());

        $this->assertSame(MailAccountStatus::Paused, $team->refresh()->status);
        $this->assertFalse(app(MailAccountAccess::class)->allows($this->left($this->ben), $team, MailRight::Manage));
        $offboarding = app(UserOffboardingService::class);
        $this->assertSame([['key' => 'mailclient_shared', 'label' => trans_choice('mailclient_lifecycle.offboarding.handover', 1, ['count' => 1])]], array_values(array_filter(
            $offboarding->handovers($this->left($this->ben)),
            static fn (array $section): bool => $section['key'] === 'mailclient_shared',
        )));

        $result = $offboarding->handOver($this->left($this->ben), ['mailclient_shared' => $this->carla], $this->admin);

        $this->assertSame(1, $result['mailclient_shared']['count']);
        $this->assertSame(MailAccountStatus::Active, $team->refresh()->status);
        $this->assertTrue(app(MailAccountAccess::class)->allows($this->carla, $team, MailRight::Manage));
        $this->assertNull(MailAccountMember::query()->where('mail_account_id', $team->id)->where('user_id', $this->ben->id)->first());
    }

    public function test_paused_by_hand_after_exit_stays_paused_after_hand_over(): void {
        $team = MailAccount::factory()->sharedBy($this->ben)->status(MailAccountStatus::Active)->create();
        $this->offboard($this->ben, now()->toDateString());
        // Jemand anders hat den Abruf seither angefasst: die Übergabe setzt ihn nicht eigenmächtig fort.
        $team->record(MailAccountEventKind::Resumed, [], $this->admin);
        $team->record(MailAccountEventKind::Paused, [], $this->admin);

        app(UserOffboardingService::class)->handOver($this->left($this->ben), ['mailclient_shared' => $this->carla], $this->admin);

        $this->assertSame(MailAccountStatus::Paused, $team->refresh()->status);
    }

    public function test_future_exit_hands_over_first_and_ends_the_membership_at_the_exit(): void {
        $team = MailAccount::factory()->sharedBy($this->ben)->status(MailAccountStatus::Active)->create();

        $this->offboard($this->ben, now()->addMonth()->toDateString(), ['handovers' => ['mailclient_shared' => $this->carla->sqid]]);

        $this->assertFalse($this->left($this->ben)->isDeactivated());
        $this->assertTrue(app(MailAccountAccess::class)->allows($this->carla, $team, MailRight::Manage));
        $this->assertTrue(app(MailAccountAccess::class)->allows($this->ben, $team, MailRight::Manage));

        Carbon::setTestNow('2027-01-19 10:00:00');
        app(UserOffboardingService::class)->runDue();

        $this->assertTrue($this->left($this->ben)->isDeactivated());
        $this->assertNull(MailAccountMember::query()->where('mail_account_id', $team->id)->where('user_id', $this->ben->id)->first());
        $this->assertSame(MailAccountStatus::Active, $team->refresh()->status);
    }

    public function test_exit_of_the_grant_holder_requires_a_new_sign_in(): void {
        $team = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create([
            'oauth_user_id' => $this->ben->id, 'oauth_access_token' => 'zugang-' . self::SECRET, 'oauth_refresh_token' => 'erneuerung-' . self::SECRET,
        ]);
        $this->join($team, $this->ben, ['can_read' => true, 'can_manage' => true]);

        $this->offboard($this->ben, now()->toDateString());

        $team->refresh();
        $this->assertSame(MailAccountStatus::AuthFailed, $team->status);
        $this->assertNull($team->oauth_access_token);
        $this->assertNull($team->oauth_refresh_token);
        $this->assertNull($team->oauth_user_id);
    }
}
