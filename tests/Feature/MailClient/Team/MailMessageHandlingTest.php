<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageHandlingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Team;

use App\Enums\MailClient\{MailAccountStatus, MailHandlingStatus};
use App\Enums\Notification\NotificationEvent;
use App\Enums\User\Permission;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailFolder, MailMessage, MailMessageHandling};
use App\Models\Platform\User;
use App\Services\MailClient\Team\MailMessageHandlings;
use App\Support\{CarbonFmt, Tz};
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2043, Bearbeitung: Zuständigkeit nur an Mitglieder mit Lesen,
 * Stand offen/erledigt unabhängig von gelesen, gleichzeitige Bearbeitung
 * überschreibt nicht still, ein reines Leserecht ändert nichts.
 */
final class MailMessageHandlingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $anna;

    private User $ben;

    private User $lea;

    private MailAccount $shared;

    private MailFolder $inbox;

    private MailMessage $message;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->anna = $this->orgUser(['name' => 'Anna Verwalterin']);
        $this->ben = $this->orgUser(['name' => 'Ben Bearbeiter']);
        $this->lea = $this->orgUser(['name' => 'Lea Leserin']);
        $this->shared = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create(['name' => 'Team Service', 'last_synced_at' => now()]);
        MailAccountMember::query()->create(['mail_account_id' => $this->shared->id, 'user_id' => $this->ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);
        MailAccountMember::query()->create(['mail_account_id' => $this->shared->id, 'user_id' => $this->lea->id, 'can_read' => true]);
        $this->inbox = MailFolder::factory()->create(['mail_account_id' => $this->shared->id]);
        $this->message = MailMessage::factory()->create(['mail_folder_id' => $this->inbox->id, 'subject' => 'Vertrauliche Reklamation', 'is_read' => false]);
    }

    private function handling(): ?MailMessageHandling {
        return MailMessageHandling::query()->where('mail_account_id', $this->shared->id)->where('stable_key', $this->message->stable_key)->first();
    }

    public function test_member_with_edit_assigns_and_assignee_is_notified_without_content(): void {
        $this->actingAs($this->ben)
            ->post(route('mailclient.messages.handling.assign', $this->message), ['assignee' => $this->lea->sqid, 'expected' => ''])
            ->assertRedirect(route('mailclient.messages.show', $this->message))
            ->assertSessionHas('success');

        $handling = $this->handling();
        $this->assertNotNull($handling);
        $this->assertSame((int) $this->lea->id, (int) $handling->assigned_user_id);
        $this->assertSame((int) $this->ben->id, (int) $handling->assigner_user_id);
        $this->assertSame('2026-12-17 10:00:00', $handling->assigned_at?->format('Y-m-d H:i:s'));

        $this->assertSame(1, $this->lea->notifications()->count());
        $notification = $this->lea->notifications()->firstOrFail();
        $this->assertSame(NotificationEvent::MailClientAssigned->value, $notification->data['event']);
        $this->assertSame(route('mailclient.handlings.show', $handling), $notification->data['url']);
        $serialized = (string) json_encode($notification->data);
        $this->assertStringContainsString('Team Service', $serialized);
        $this->assertStringNotContainsString('Reklamation', $serialized);
        $this->assertStringNotContainsString((string) $this->message->from_address, $serialized);
        // Wer sich selbst zuweist, bekommt keine Benachrichtigung; andere auch nicht.
        $this->assertSame(0, $this->anna->notifications()->count());
        $this->assertSame(0, $this->ben->notifications()->count());
    }

    public function test_self_assignment_sends_no_notification_and_people_without_module_are_not_assignable(): void {
        $this->actingAs($this->ben)->post(route('mailclient.messages.handling.assign', $this->message), ['assignee' => $this->ben->sqid]);
        $this->assertSame(0, $this->ben->notifications()->count());
        $this->assertSame((int) $this->ben->id, (int) $this->handling()?->assigned_user_id);

        $withoutModule = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->assertFalse($withoutModule->can(Permission::MailClientUse->value));
        MailAccountMember::query()->create(['mail_account_id' => $this->shared->id, 'user_id' => $withoutModule->id, 'can_read' => true]);

        $this->actingAs($this->ben)
            ->post(route('mailclient.messages.handling.assign', $this->message), ['assignee' => $withoutModule->sqid])
            ->assertSessionHasErrors('assignee');
        $this->assertNotContains($withoutModule->id, app(MailMessageHandlings::class)->assignees($this->shared)->modelKeys());
        $this->assertSame(0, $withoutModule->notifications()->count());
    }

    public function test_read_only_member_can_neither_assign_nor_complete(): void {
        $this->actingAs($this->lea)->get(route('mailclient.messages.handling.edit', $this->message))->assertForbidden();
        $this->actingAs($this->lea)->post(route('mailclient.messages.handling.assign', $this->message), ['assignee' => $this->lea->sqid])->assertForbidden();
        $this->actingAs($this->lea)->post(route('mailclient.messages.handling.status', $this->message), ['status' => 'done'])->assertForbidden();
        $this->assertNull($this->handling());

        $this->expectException(AuthorizationException::class);
        app(MailMessageHandlings::class)->assign($this->lea, $this->message, $this->lea);
    }

    public function test_non_member_gets_not_found(): void {
        $carla = $this->orgUser();

        $this->actingAs($carla)->get(route('mailclient.messages.handling.edit', $this->message))->assertNotFound();
        $this->actingAs($carla)->post(route('mailclient.messages.handling.assign', $this->message), ['assignee' => $carla->sqid])->assertNotFound();
        $this->actingAs($carla)->post(route('mailclient.messages.handling.status', $this->message), ['status' => 'done'])->assertNotFound();
    }

    public function test_only_reading_members_can_be_assigned(): void {
        $outsider = $this->orgUser();
        $manageOnly = $this->orgUser();
        MailAccountMember::query()->create(['mail_account_id' => $this->shared->id, 'user_id' => $manageOnly->id, 'can_read' => false, 'can_manage' => true]);

        foreach ([$outsider, $manageOnly] as $candidate) {
            $this->actingAs($this->ben)
                ->post(route('mailclient.messages.handling.assign', $this->message), ['assignee' => $candidate->sqid])
                ->assertSessionHasErrors('assignee');
        }
        $this->assertNull($this->handling()?->assigned_user_id);

        $names = app(MailMessageHandlings::class)->assignees($this->shared)->pluck('name')->all();
        $this->assertSame(['Anna Verwalterin', 'Ben Bearbeiter', 'Lea Leserin'], $names);
        $this->actingAs($this->ben)->get(route('mailclient.messages.handling.edit', $this->message))
            ->assertOk()
            ->assertSee($this->lea->sqid, false)
            ->assertDontSee($manageOnly->sqid, false);
    }

    public function test_concurrent_assignment_by_two_people_does_not_overwrite_silently(): void {
        // Beide öffnen den Dialog, solange niemand zuständig ist.
        $this->actingAs($this->anna)->get(route('mailclient.messages.handling.edit', $this->message))->assertOk();
        $this->actingAs($this->ben)->get(route('mailclient.messages.handling.edit', $this->message))->assertOk();

        $this->actingAs($this->anna)
            ->post(route('mailclient.messages.handling.assign', $this->message), ['assignee' => $this->anna->sqid, 'expected' => ''])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->ben)
            ->post(route('mailclient.messages.handling.assign', $this->message), ['assignee' => $this->ben->sqid, 'expected' => ''])
            ->assertSessionHasErrors(['assignee' => __('mailclient_team.error.stale_assignee', ['name' => 'Anna Verwalterin'])]);

        $this->assertSame((int) $this->anna->id, (int) $this->handling()?->assigned_user_id);
        $this->assertSame(1, MailMessageHandling::query()->where('stable_key', $this->message->stable_key)->count());

        // Mit dem aktuellen Stand gelingt die Übernahme.
        $this->actingAs($this->ben)
            ->post(route('mailclient.messages.handling.assign', $this->message), ['assignee' => $this->ben->sqid, 'expected' => $this->anna->sqid])
            ->assertSessionHasNoErrors();
        $this->assertSame((int) $this->ben->id, (int) $this->handling()?->assigned_user_id);
    }

    public function test_status_is_independent_of_read_state_and_idempotent(): void {
        $this->actingAs($this->anna)->post(route('mailclient.messages.handling.status', $this->message), ['status' => 'done'])->assertSessionHasNoErrors();
        $this->actingAs($this->ben)->post(route('mailclient.messages.handling.status', $this->message), ['status' => 'done'])->assertSessionHasNoErrors();

        $handling = $this->handling();
        $this->assertNotNull($handling);
        $this->assertSame(MailHandlingStatus::Done, $handling->handling_status);
        $this->assertSame((int) $this->anna->id, (int) $handling->handled_by);
        $this->assertFalse((bool) $this->message->fresh()?->is_read);

        $this->actingAs($this->ben)->post(route('mailclient.messages.handling.status', $this->message), ['status' => 'open'])->assertSessionHasNoErrors();
        $handling = $this->handling();
        $this->assertNotNull($handling);
        $this->assertSame(MailHandlingStatus::Open, $handling->handling_status);
        $this->assertNull($handling->handled_by);
        $this->assertNull($handling->handled_at);

        $this->actingAs($this->ben)->post(route('mailclient.messages.handling.status', $this->message), ['status' => 'archived'])->assertSessionHasErrors('status');
    }

    public function test_message_page_shows_panel_with_actions_only_for_editors(): void {
        app(MailMessageHandlings::class)->assign($this->anna, $this->message, $this->ben);

        $this->actingAs($this->ben)->get(route('mailclient.messages.show', $this->message))
            ->assertOk()
            ->assertSee('data-mail-handling', false)
            ->assertSee(__('mailclient_team.panel.assigned_by', ['name' => 'Anna Verwalterin', 'at' => CarbonFmt::fdatetime(Tz::now())]))
            ->assertSee(route('mailclient.messages.handling.status', $this->message), false);

        $this->actingAs($this->lea)->get(route('mailclient.messages.show', $this->message))
            ->assertOk()
            ->assertSee('Ben Bearbeiter')
            ->assertDontSee(route('mailclient.messages.handling.status', $this->message), false)
            ->assertDontSee(route('mailclient.messages.handling.edit', $this->message), false);
    }

    public function test_personal_mailbox_has_no_team_handling(): void {
        $personal = MailAccount::factory()->personalOf($this->ben)->create(['last_synced_at' => now()]);
        $folder = MailFolder::factory()->create(['mail_account_id' => $personal->id]);
        $own = MailMessage::factory()->create(['mail_folder_id' => $folder->id]);

        $this->actingAs($this->ben)->get(route('mailclient.messages.show', $own))->assertOk()->assertDontSee('data-mail-handling', false);
        $this->actingAs($this->ben)->post(route('mailclient.messages.handling.status', $own), ['status' => 'done'])->assertNotFound();
        $this->actingAs($this->ben)->get(route('mailclient.index', ['account' => $personal->sqid]))->assertOk()->assertDontSee('data-mail-handling-cell', false);
    }

    public function test_mailbox_list_shows_assignee_without_a_query_per_row(): void {
        app(MailMessageHandlings::class)->assign($this->anna, $this->message, $this->lea);
        $query = ['account' => $this->shared->sqid, 'folder' => $this->inbox->sqid, 'from' => '2026-12-01', 'to' => '2026-12-31'];

        // Erster Aufruf wärmt Rechte- und Einstellungs-Caches an.
        $this->actingAs($this->ben)->get(route('mailclient.index', $query))->assertOk()->assertSee('Lea Leserin');
        DB::enableQueryLog();
        $this->actingAs($this->ben)->get(route('mailclient.index', $query))->assertOk();
        $few = count(DB::getQueryLog());
        DB::flushQueryLog();

        foreach (range(1, 4) as $i) {
            $other = MailMessage::factory()->create(['mail_folder_id' => $this->inbox->id]);
            app(MailMessageHandlings::class)->assign($this->anna, $other, $i % 2 === 0 ? $this->anna : $this->ben);
        }
        DB::flushQueryLog();
        $this->actingAs($this->ben)->get(route('mailclient.index', $query))->assertOk()->assertSee('data-mail-handling-cell', false);
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($few, $many);
    }

    public function test_link_follows_the_message_after_a_move_and_reports_when_it_is_gone(): void {
        $handling = app(MailMessageHandlings::class)->assign($this->anna, $this->message, $this->ben);
        $this->actingAs($this->ben)->get(route('mailclient.handlings.show', $handling))->assertRedirect(route('mailclient.messages.show', $this->message));

        // Verschoben: neue Zeile mit demselben stabilen Schlüssel, die alte ist weg.
        $archive = MailFolder::factory()->create(['mail_account_id' => $this->shared->id, 'remote_id' => 'Archiv']);
        $moved = MailMessage::factory()->create(['mail_folder_id' => $archive->id, 'stable_key' => $this->message->stable_key, 'thread_key' => $this->message->thread_key]);
        $this->message->forceFill(['remote_deleted_at' => now()])->save();
        $this->actingAs($this->ben)->get(route('mailclient.handlings.show', $handling))->assertRedirect(route('mailclient.messages.show', $moved));

        $moved->forceFill(['remote_deleted_at' => now()])->save();
        $this->actingAs($this->ben)->get(route('mailclient.handlings.show', $handling))->assertRedirect()->assertSessionHas('warning');

        $this->actingAs($this->orgUser())->get(route('mailclient.handlings.show', $handling))->assertNotFound();
    }

    public function test_assignment_rejects_a_stale_expectation_in_the_service(): void {
        $handlings = app(MailMessageHandlings::class);
        $handlings->assign($this->anna, $this->message, $this->anna, null);

        try {
            $handlings->assign($this->ben, $this->message, $this->ben, null);
            $this->fail('Überholter Stand muss abgewiesen werden.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assignee', $e->errors());
        }
        $this->assertSame((int) $this->anna->id, (int) $this->handling()?->assigned_user_id);
    }
}
