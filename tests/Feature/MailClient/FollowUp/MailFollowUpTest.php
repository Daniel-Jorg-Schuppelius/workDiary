<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFollowUpTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\FollowUp;

use App\Enums\Communication\CommunicationVisibility;
use App\Enums\MailClient\MailAccountStatus;
use App\Enums\Task\{TaskPriority, TaskStatus};
use App\Enums\User\Permission;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailFolder, MailFollowUpLink, MailMessage, MailMessageBody};
use App\Models\Platform\{Organization, User};
use App\Models\Project\{Project, Task};
use App\Modules\ModuleRegistry;
use App\Services\Communication\WorkQueue\CommunicationFollowupWorkItemSource;
use App\Services\MailClient\FollowUp\MailFollowUpService;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Services\WorkQueue\WorkQueue;
use App\Support\Sqid;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\Feature\MailClient\Reading\ScriptedReadingMailProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2087: Eine Mail wird zu Aufgabe und privater Wiedervorlage,
 * erscheint mit Erinnerung im Arbeitsvorrat und lässt sich erledigen. Die
 * sichtbare Aufgabe öffnet die private Quellmail nicht; Betreff und Text
 * gehen nur auf ausdrückliche Wahl mit, der Merker nur mit Haken.
 */
final class MailFollowUpTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string MAIL_TEXT = "Guten Tag,\nbitte prüfen Sie die Rechnung bis Montag.";

    private ScriptedReadingMailProvider $provider;

    private User $anna;

    private User $ben;

    private Project $project;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        $this->provider = ScriptedReadingMailProvider::register();
        app(ModuleRegistry::class)->contribute(WorkItemSource::class, CommunicationFollowupWorkItemSource::class);
        $this->anna = $this->orgUser(['name' => 'Anna Postfach']);
        $this->ben = $this->orgUser(['name' => 'Ben Projekt']);
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispiel Bau GmbH']);
        $this->project = Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'name' => 'Umbau Halle']);
        $this->project->members()->attach([$this->anna->id, $this->ben->id]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function mail(?MailAccount $account = null, array $attributes = []): MailMessage {
        $account ??= MailAccount::factory()->personalOf($this->anna)->status(MailAccountStatus::Active)->create(['name' => 'Annas Postfach']);
        $message = MailMessage::factory()->create($attributes + [
            'mail_folder_id' => MailFolder::factory()->create(['mail_account_id' => $account->id])->id,
            'subject' => 'Rechnung 4711 prüfen',
            'from_address' => 'buchhaltung@example.test',
            'from_name' => 'Erika Beispiel',
            'is_read' => true,
        ]);
        MailMessageBody::factory()->create(['mail_message_id' => $message->id, 'body_text' => self::MAIL_TEXT]);

        return $message;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function store(User $user, MailMessage $message, string $kind, array $input): TestResponse {
        $defaults = $kind === MailFollowUpService::KIND_TASK
            ? [
                'project_id' => Sqid::encode(Project::class, $this->project->id),
                'due_date' => '2026-12-21',
                'priority' => TaskPriority::High->value,
                'assigned_user_id' => Sqid::encode(User::class, $user->id),
            ]
            : ['next_action_due_at' => '2026-12-19T09:00'];

        return $this->actingAs($user)
            ->from(route('mailclient.messages.show', $message))
            ->post(route('mailclient.messages.followup.store', ['message' => $message, 'kind' => $kind]), $input + $defaults);
    }

    /** @return array<string, WorkItem> Schlüssel → Vorgang */
    private function workQueue(User $viewer): array {
        $queue = app(WorkQueue::class);
        $queue->forget($viewer, $this->organization);
        $items = [];
        foreach ($queue->itemsFor($viewer, $this->organization) as $item) {
            $items[$item->key] = $item;
        }

        return $items;
    }

    private function onlyTask(): Task {
        return Task::query()->withoutGlobalScopes()->sole();
    }

    private function onlyNote(): CommunicationNote {
        return CommunicationNote::query()->withoutGlobalScopes()->sole();
    }

    public function test_mail_becomes_task_and_private_follow_up_with_reminder_and_both_can_be_completed(): void {
        $message = $this->mail();

        $this->actingAs($this->anna)->get(route('mailclient.messages.followup.create', ['message' => $message, 'kind' => 'task']))
            ->assertOk()
            ->assertSee('data-mail-followup-form', false)
            ->assertSee('Umbau Halle')
            ->assertDontSee('Rechnung 4711 prüfen');

        $this->store($this->anna, $message, 'task', [
            'title' => 'Rechnung freigeben',
            'assigned_user_id' => Sqid::encode(User::class, $this->ben->id),
        ])->assertRedirect(route('mailclient.messages.show', $message))->assertSessionHas('success');
        $this->store($this->anna, $message, 'note', ['title' => 'Zahlungseingang prüfen', 'note' => 'Eigene Gedanken'])
            ->assertRedirect(route('mailclient.messages.show', $message));

        $task = $this->onlyTask();
        $this->assertSame('Rechnung freigeben', $task->title);
        $this->assertNull($task->description);
        $this->assertSame((int) $this->project->id, (int) $task->project_id);
        $this->assertSame('2026-12-21', $task->due_date?->toDateString());
        $this->assertSame((int) $this->ben->id, (int) $task->assigned_to);
        $this->assertSame(TaskStatus::Open, $task->status);

        $note = $this->onlyNote();
        $this->assertSame(CommunicationVisibility::Private, $note->visibility);
        $this->assertSame('Zahlungseingang prüfen', $note->next_action);
        $this->assertSame('Eigene Gedanken', $note->body);
        $this->assertSame((int) $this->anna->id, (int) $note->next_action_user_id);
        $this->assertTrue($note->isOrganizationNote());
        $this->assertSame(2, MailFollowUpLink::query()->withoutGlobalScopes()->where('stable_key', $message->stable_key)->count());

        // Erinnerung im Tagesablauf: Arbeitsvorrat der Zuständigen, mit Fälligkeit.
        $benItems = $this->workQueue($this->ben);
        $this->assertArrayHasKey($task->getMorphClass() . ':' . $task->id, $benItems);
        $this->assertSame('2026-12-21', $benItems[$task->getMorphClass() . ':' . $task->id]->dueAt?->toDateString());
        $this->assertArrayNotHasKey($note->getMorphClass() . ':' . $note->id, $benItems, 'Private Wiedervorlage nur bei Anna');
        $annaItems = $this->workQueue($this->anna);
        $this->assertArrayHasKey($note->getMorphClass() . ':' . $note->id, $annaItems);
        $this->assertSame('Zahlungseingang prüfen', $annaItems[$note->getMorphClass() . ':' . $note->id]->title);
        $this->assertNotNull($annaItems[$note->getMorphClass() . ':' . $note->id]->dueAt);

        // An der Mail: beide verknüpft, mit Erledigen.
        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('data-mail-followup-panel', false)
            ->assertSee('data-mail-followup-task="' . $task->sqid . '"', false)
            ->assertSee('data-mail-followup-note="' . $note->sqid . '"', false)
            ->assertSee('Rechnung freigeben')
            ->assertSee('Zahlungseingang prüfen');

        $this->actingAs($this->ben)->patch(route('projects.tasks.complete', [$this->project, $task]))->assertRedirect();
        $this->actingAs($this->anna)->post(route('communication-notes.followup-complete', $note))->assertRedirect();

        $this->assertSame(TaskStatus::Done, $task->fresh()?->status);
        $this->assertNotNull($note->fresh()?->next_action_completed_at);
        $this->assertArrayNotHasKey($task->getMorphClass() . ':' . $task->id, $this->workQueue($this->ben));
        $this->assertArrayNotHasKey($note->getMorphClass() . ':' . $note->id, $this->workQueue($this->anna));
        $this->assertSame(0, MailFollowUpLink::query()->withoutGlobalScopes()->open()->count());
    }

    public function test_visible_task_grants_no_access_to_the_private_source_mail(): void {
        $message = $this->mail();
        $this->store($this->anna, $message, 'task', ['title' => 'Rechnung freigeben', 'assigned_user_id' => Sqid::encode(User::class, $this->ben->id)]);
        $task = $this->onlyTask();
        $this->assertTrue($this->ben->can('view', $task));

        $this->actingAs($this->ben)->get(route('mailclient.messages.show', $message))->assertNotFound();
        $this->actingAs($this->ben)->get(route('mailclient.messages.followup.create', ['message' => $message, 'kind' => 'task']))->assertNotFound();
        $this->store($this->ben, $message, 'task', ['title' => 'Eingeschleust'])->assertNotFound();
        $admin = $this->orgAdmin();
        $this->actingAs($admin)->get(route('mailclient.messages.show', $message))->assertNotFound();
        $this->assertTrue(app(MailFollowUpService::class)->linked($this->ben, $message)->isEmpty());
        $this->assertTrue(app(MailFollowUpService::class)->linked($admin, $message)->isEmpty());
        $this->assertSame(1, Task::query()->withoutGlobalScopes()->count());
        // Aus der Mail steht nichts an der Aufgabe.
        $this->assertStringNotContainsString('Rechnung 4711', $task->title . ' ' . $task->description);

        // Gegenprobe: Anna sieht die Verknüpfung.
        $this->assertCount(1, app(MailFollowUpService::class)->linked($this->anna, $message));
    }

    public function test_subject_and_text_go_along_only_when_released(): void {
        $message = $this->mail();

        $this->store($this->anna, $message, 'task', [])->assertSessionHasErrors('title');
        $this->assertSame(0, Task::query()->withoutGlobalScopes()->count());

        $this->store($this->anna, $message, 'task', ['take_subject' => '1'])->assertSessionHasNoErrors();
        $task = $this->onlyTask();
        $this->assertSame('Rechnung 4711 prüfen', $task->title);
        $this->assertNull($task->description, 'Text nur mit eigenem Haken');

        $this->store($this->anna, $message, 'note', ['title' => 'Nachfassen', 'take_text' => '1'])->assertSessionHasNoErrors();
        $note = $this->onlyNote();
        $this->assertSame('Nachfassen', $note->subject);
        $this->assertStringContainsString('bitte prüfen Sie die Rechnung', (string) $note->body);
        $this->assertStringNotContainsString('Rechnung 4711', (string) $note->subject);
        // Die Freigabe macht den Text zum Inhalt der privaten Notiz: im Audit bleibt er geschwärzt.
        $this->assertStringNotContainsString('bitte prüfen', (string) DB::table('audit_logs')->pluck('changes')->implode(' '));
    }

    public function test_flag_is_set_only_on_request_and_a_flag_alone_creates_nothing(): void {
        $message = $this->mail();
        $flagged = static fn (ScriptedReadingMailProvider $p): array => array_values(array_filter($p->flagCalls, static fn (array $c): bool => $c['flagged'] !== null));

        $this->store($this->anna, $message, 'note', ['title' => 'Ohne Merker'])->assertSessionHasNoErrors();
        $this->assertSame([], $flagged($this->provider));
        $this->assertFalse((bool) $message->fresh()?->is_flagged);

        $this->store($this->anna, $message, 'task', ['title' => 'Mit Merker', 'flag' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([['read' => null, 'flagged' => true]], $flagged($this->provider));

        // Markierte Mail ohne Nachverfolgung: angeboten, nicht angelegt.
        $other = $this->mail(attributes: ['is_flagged' => true, 'subject' => 'Nur markiert']);
        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $other))
            ->assertOk()
            ->assertSee('data-mail-followup-flagged', false)
            ->assertSee('data-mail-followup-create="mail_task"', false)
            ->assertSee(route('mailclient.messages.followup.create', ['message' => $other, 'kind' => 'note']), false);
        $this->assertSame(0, MailFollowUpLink::query()->withoutGlobalScopes()->where('stable_key', $other->stable_key)->count());

        // Gegenprobe: ohne Markierung und ohne Verknüpfung keine Karte.
        $plain = $this->mail(attributes: ['subject' => 'Unmarkiert']);
        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $plain))->assertOk()->assertDontSee('data-mail-followup-panel', false);
    }

    public function test_team_member_of_a_shared_mailbox_sees_the_task_but_not_a_private_follow_up(): void {
        $shared = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create(['name' => 'Team Einkauf']);
        MailAccountMember::query()->create(['mail_account_id' => $shared->id, 'user_id' => $this->ben->id, 'can_read' => true, 'can_edit' => true]);
        $message = $this->mail($shared);
        $this->store($this->anna, $message, 'task', ['title' => 'Bestellung prüfen'])->assertSessionHasNoErrors();
        $this->store($this->anna, $message, 'note', ['title' => 'Persönlich nachfassen'])->assertSessionHasNoErrors();

        $links = app(MailFollowUpService::class)->linked($this->ben, $message);
        $this->assertCount(1, $links);
        $this->assertInstanceOf(Task::class, $links->first()?->linkable);
        $this->actingAs($this->ben)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('Bestellung prüfen')
            ->assertDontSee('Persönlich nachfassen');
        $this->assertCount(2, app(MailFollowUpService::class)->linked($this->anna, $message), 'Gegenprobe: Anna sieht beide');
    }

    public function test_project_assignee_and_kind_are_checked(): void {
        $message = $this->mail();
        $outsider = $this->orgUser(['name' => 'Olaf Extern']);
        $this->store($this->anna, $message, 'task', ['title' => 'Falsch zugewiesen', 'assigned_user_id' => Sqid::encode(User::class, $outsider->id)])
            ->assertSessionHasErrors('assigned_user_id');

        $foreignOrg = Organization::factory()->create();
        $foreignProject = Project::factory()->create(['organization_id' => $foreignOrg->id]);
        $this->store($this->anna, $message, 'task', ['title' => 'Fremdes Projekt', 'project_id' => Sqid::encode(Project::class, $foreignProject->id)])->assertNotFound();

        $this->actingAs($this->anna)->get('/mail/messages/' . $message->sqid . '/followup/event')->assertNotFound();
        $this->assertSame(0, Task::query()->withoutGlobalScopes()->count());

        // Ohne Aufgabenrecht keine Aufgabe, die Wiedervorlage bleibt möglich.
        $noTasks = User::factory()->create(['organization_id' => $this->organization->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $noTasks->givePermissionTo([Permission::MailClientUse->value, Permission::CommunicationViewAny->value, Permission::CommunicationCreate->value]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $own = $this->mail(MailAccount::factory()->personalOf($noTasks)->status(MailAccountStatus::Active)->create());
        $this->actingAs($noTasks)->get(route('mailclient.messages.followup.create', ['message' => $own, 'kind' => 'task']))->assertForbidden();
        $this->actingAs($noTasks)->get(route('mailclient.messages.followup.create', ['message' => $own, 'kind' => 'note']))->assertOk();
    }

    public function test_link_is_unique_and_open_scope_follows_the_linked_object(): void {
        $message = $this->mail();
        $service = app(MailFollowUpService::class);
        $task = Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'status' => TaskStatus::Open]);

        $service->link($this->anna, $message, $task);
        $service->link($this->anna, $message, $task);
        $this->assertSame(1, MailFollowUpLink::query()->withoutGlobalScopes()->count());
        $this->assertSame(1, MailFollowUpLink::query()->withoutGlobalScopes()->open()->count());

        $task->update(['status' => TaskStatus::Done]);
        $this->assertSame(0, MailFollowUpLink::query()->withoutGlobalScopes()->open()->count());

        $this->expectException(AuthorizationException::class);
        $service->link($this->ben, $message, $task);
    }
}
