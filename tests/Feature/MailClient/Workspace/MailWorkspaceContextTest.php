<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailWorkspaceContextTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Workspace;

use App\Enums\User\{Permission, UserRole};
use App\Models\Communication\CommunicationNote;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailFolder, MailMessage};
use App\Models\Platform\{LicenseFlagOverride, Organization, User};
use App\Models\Project\Task;
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\MailClient\Workspace\MailWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Kontextaktionen an der Nachricht (MVP-2083): Termin, Aufgabe, Notiz und
 * Kontakt über die vorhandenen Dialoge der Zielmodule, als Folgedialog auf
 * der Mail; nichts aus der Mail wird übernommen, kein Zugriff ohne Mitgliedschaft.
 */
final class MailWorkspaceContextTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function messageIn(MailAccount $account, array $message = []): MailMessage {
        $folder = MailFolder::factory()->create(['mail_account_id' => $account->id]);

        return MailMessage::factory()->create($message + [
            'mail_folder_id' => $folder->id,
            'subject' => 'Rückfrage Wartungsvertrag',
            'from_address' => 'einkauf@example.test',
            'from_name' => 'Max Mustermann',
            'snippet' => 'Bitte rufen Sie mich zurück',
        ]);
    }

    private function messageOf(User $owner): MailMessage {
        return $this->messageIn(MailAccount::factory()->personalOf($owner)->create(['name' => 'Eigenes Postfach']));
    }

    private function userWith(Permission ...$permissions): User {
        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $user->givePermissionTo(array_map(static fn (Permission $p): string => $p->value, $permissions));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh() ?? $user;
    }

    /** @return array<string, list<string>> Abschnitt → Schlüssel der angebotenen Dialoge */
    private function offered(User $user, MailMessage $message): array {
        $offered = [];
        foreach (app(MailWorkspace::class)->sections($user, $message) as $section) {
            $offered[$section['key']] = array_column($section['create'], 'key');
        }

        return $offered;
    }

    public function test_message_offers_the_existing_dialogs_of_the_target_modules(): void {
        $admin = $this->orgAdmin();
        $message = $this->messageOf($admin);

        $this->assertSame([
            'event' => ['appointment', 'event'],
            'task' => ['mail_task'],
            'note' => ['mail_note', 'note'],
            'contact' => ['address_book_contact', 'external_contact', 'customer'],
        ], $this->offered($admin, $message));

        $this->actingAs($admin)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee(route('mailclient.workspace.show', $message), false)
            ->assertSee(__('mailclient_workspace.action.open'));

        $dialog = $this->actingAs($admin)->get(route('mailclient.workspace.show', $message))->assertOk();
        $html = (string) $dialog->getContent();
        $targets = [
            route('calendar.appointments.create'),
            route('events.create'),
            // Absender ins Adressbuch: nur die Nachricht im Pfad, vorbelegt wird erst im Dialog mit Leserecht.
            route('mailclient.messages.contact', $message),
            // Aufgabe und Wiedervorlage aus der Mail (MVP-2087) tragen nur die Nachricht im Pfad, keinen Inhalt.
            route('mailclient.messages.followup.create', ['message' => $message, 'kind' => 'task']),
            route('mailclient.messages.followup.create', ['message' => $message, 'kind' => 'note']),
            route('communication-notes.create'),
            route('external-contacts.create'),
            route('customers.create'),
        ];
        foreach ($targets as $url) {
            // Folgedialog auf der Mail: nach dem Speichern kehrt er zurück, statt die Seite zu wechseln.
            $this->assertMatchesRegularExpression('#<a href="' . preg_quote($url, '#') . '"[^>]*\bdata-entry-modal-trigger\b[^>]*\bdata-entry-modal-stack\b#', $html, $url);
        }
        foreach (['calendar.index', 'work-queue.index', 'communication-notes.index', 'address-book.index'] as $route) {
            $dialog->assertSee(route($route, [MailWorkspace::RETURN_PARAM => $message->sqid]), false);
        }
    }

    public function test_dialog_copies_nothing_from_the_mail(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);

        $dialog = $this->actingAs($anna)->get(route('mailclient.workspace.show', $message))->assertOk();
        foreach (['Rückfrage Wartungsvertrag', 'einkauf@example.test', 'Max Mustermann', 'Bitte rufen Sie mich zurück'] as $content) {
            $dialog->assertDontSee($content);
        }
        // Die Anlegen-Dialoge bekommen keine Vorbelegung aus der Mail.
        foreach (app(MailWorkspace::class)->sections($anna, $message) as $section) {
            foreach ($section['create'] as $create) {
                $this->assertStringNotContainsString('?', $create['href'], $create['key']);
            }
        }
    }

    public function test_saving_a_target_dialog_from_the_stack_stays_on_the_mail(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);
        $mailUrl = route('mailclient.messages.show', $message);
        $stacked = ['X-Entry-Dialog' => '1', 'X-Entry-Dialog-Stacked' => '1', 'X-Entry-Dialog-Url' => route('communication-notes.create')];

        $this->actingAs($anna)->from($mailUrl)->post(route('communication-notes.store'), [
            'storage' => 'internal',
            'type' => 'internal',
            'occurred_at' => '2026-12-18T11:00',
            'subject' => 'Rückruf vereinbart',
            'body' => 'Selbst formuliert, nicht aus der Mail.',
        ], $stacked)->assertOk()->assertJson(['stay' => true]);
        $this->assertSame(1, CommunicationNote::query()->count());

        $this->actingAs($anna)->from($mailUrl)->post(route('tasks.global.store'), [
            'title' => 'Wartungsvertrag prüfen',
            'status' => 'open',
            'priority' => 'medium',
        ], [...$stacked, 'X-Entry-Dialog-Url' => route('tasks.global.create')])->assertOk()->assertJson(['stay' => true]);
        $this->assertSame(1, Task::query()->where('is_global', true)->count());

        $followUp = route('mailclient.messages.followup.create', ['message' => $message, 'kind' => 'note']);
        $this->actingAs($anna)->from($mailUrl)->post(route('mailclient.messages.followup.store', ['message' => $message, 'kind' => 'note']), [
            'title' => 'Selbst nachhaken',
            'next_action_due_at' => '2026-12-19T09:00',
        ], [...$stacked, 'X-Entry-Dialog-Url' => $followUp])->assertOk()->assertJson(['stay' => true]);
        $this->assertSame(2, CommunicationNote::query()->count());
    }

    public function test_targets_without_right_are_not_offered(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);

        // Veranstaltungen legt nur die Schulungsleitung an, eigene Termine jede interne Person.
        $offered = $this->offered($anna, $message);
        $this->assertSame(['appointment'], $offered['event']);
        $this->assertSame(['address_book_contact', 'customer'], $offered['contact']);
        $this->actingAs($anna)->get(route('mailclient.workspace.show', $message))
            ->assertOk()
            ->assertDontSee(route('events.create'), false)
            ->assertDontSee(route('external-contacts.create'), false);

        $narrow = $this->userWith(Permission::MailClientUse);
        $narrowMessage = $this->messageOf($narrow);
        LicenseFlagOverride::query()->create(['organization_id' => $this->organization->id, 'flag' => 'module.vertrieb', 'disabled_at' => now()]);
        app(FeatureFlagResolver::class)->flush();

        // Ohne Vertrieb, Aufgaben-, Notiz- und Kontaktrecht: Termin (Kalender) und Aufgabe (Arbeitsvorrat) zum Öffnen,
        // dazu das Adressbuch, das als Kernfunktion jeder internen Person gehört.
        $this->assertSame(['event' => [], 'task' => [], 'contact' => ['address_book_contact']], $this->offered($narrow, $narrowMessage));
    }

    public function test_dialog_without_targets_says_so(): void {
        $anna = $this->orgUser();
        $this->actingAs($anna);

        $html = view('mailclient.workspace._dialog', ['message' => $this->messageOf($anna), 'sections' => []])->render();

        $this->assertStringContainsString('data-mail-workspace-empty', $html);
        $this->assertStringContainsString(e(__('mailclient_workspace.dialog.empty')), $html);
        $this->assertStringContainsString('data-entry-modal-close', $html);
        $this->assertStringNotContainsString('data-mail-workspace-section', $html);
    }

    public function test_foreign_messages_answer_not_found(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);
        $goneOwner = $this->orgUser();
        $gone = $this->messageOf($goneOwner);
        $gone->update(['remote_deleted_at' => now()]);

        $this->actingAs($this->orgUser())->get(route('mailclient.workspace.show', $message))->assertNotFound();
        $this->actingAs($this->orgAdmin())->get(route('mailclient.workspace.show', $message))->assertNotFound();
        $stranger = User::factory()->user()->create(['organization_id' => Organization::factory()->create()->id]);
        $this->actingAs($stranger)->get(route('mailclient.workspace.show', $message))->assertNotFound();
        $this->actingAs($goneOwner)->get(route('mailclient.workspace.show', $gone))->assertNotFound();
        $this->assertSame([], app(MailWorkspace::class)->sections($this->orgAdmin(), $message));

        $support = $this->userWithRole(UserRole::Support->value);
        $own = $this->messageOf($support);
        $this->actingAs($support)->get(route('mailclient.workspace.show', $own))->assertForbidden();
    }

    public function test_shared_imap_mailbox_works_like_a_personal_one(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create([
            'name' => 'Team Service',
            'provider' => 'imap',
            'imap_host' => 'imap.example.test',
            'smtp_host' => 'smtp.example.test',
        ]);
        MailAccountMember::factory()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id]);
        $message = $this->messageIn($shared);

        // Lesen genügt; der Arbeitsplatz fragt keinen Anbieter.
        $this->actingAs($ben)->get(route('mailclient.workspace.show', $message))
            ->assertOk()
            ->assertSee(route('communication-notes.create'), false);
        $this->assertSame(['event', 'task', 'note', 'contact'], array_keys($this->offered($ben, $message)));
    }
}
