<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailWorkspaceTabsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Workspace;

use App\Enums\User\{Permission, UserRole};
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\{LicenseFlagOverride, Organization, User};
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\MailClient\Workspace\MailWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Arbeitsplatz-Leiste (MVP-2083): Mail, Heute, Kalender, Kontakte,
 * Arbeitsvorrat und Notizen nur mit Modul und Recht; der Rückweg zur Mail
 * läuft über ihre Sqid und gilt nur mit Leserecht am Postfach.
 */
final class MailWorkspaceTabsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
    }

    /**
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>  $message
     */
    private function messageOf(User $owner, array $account = [], array $message = []): MailMessage {
        $mailAccount = MailAccount::factory()->personalOf($owner)->create($account + ['name' => 'Eigenes Postfach']);
        $folder = MailFolder::factory()->create(['mail_account_id' => $mailAccount->id]);

        return MailMessage::factory()->create($message + [
            'mail_folder_id' => $folder->id,
            'subject' => 'Angebot Dachsanierung',
            'from_address' => 'kontakt@example.test',
            'from_name' => 'Erika Beispiel',
            'snippet' => 'Vertraulicher Vorschautext',
        ]);
    }

    /** Person ohne Rolle mit genau diesen Rechten. */
    private function userWith(Permission ...$permissions): User {
        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $user->givePermissionTo(array_map(static fn (Permission $p): string => $p->value, $permissions));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh() ?? $user;
    }

    private function switchOff(string $module): void {
        LicenseFlagOverride::query()->create(['organization_id' => $this->organization->id, 'flag' => $module, 'disabled_at' => now()]);
        app(FeatureFlagResolver::class)->flush();
    }

    /** @return list<string> */
    private function areas(User $user, ?MailMessage $origin = null): array {
        return array_column(app(MailWorkspace::class)->tabs($user, $origin), 'key');
    }

    public function test_mailbox_page_shows_the_bar_with_all_reachable_areas(): void {
        $anna = $this->orgUser();
        $this->messageOf($anna);

        $this->assertSame(['mail', 'today', 'calendar', 'contacts', 'tasks', 'notes'], $this->areas($anna));
        $this->actingAs($anna)->get(route('mailclient.index'))
            ->assertOk()
            ->assertSee('data-mail-workspace', false)
            ->assertSee(route('calendar.index'), false)
            ->assertSee(route('today.show'), false)
            ->assertSee(route('customers.index'), false)
            ->assertSee(route('work-queue.index'), false)
            ->assertSee(route('communication-notes.index'), false)
            ->assertDontSee('data-mail-workspace-back', false);
    }

    public function test_bar_shows_even_before_an_account_is_connected(): void {
        $this->actingAs($this->orgUser())->get(route('mailclient.index'))
            ->assertOk()
            ->assertSee('data-mail-workspace', false)
            ->assertSee(route('calendar.index'), false);
    }

    public function test_target_pages_show_the_bar_only_to_people_with_a_mailbox(): void {
        $anna = $this->orgUser();
        $this->actingAs($anna)->get(route('calendar.index'))->assertOk()->assertDontSee('data-mail-workspace', false);

        $this->messageOf($anna);
        $this->actingAs($anna)->get(route('calendar.index'))->assertOk()->assertSee('data-mail-workspace', false);
        $this->actingAs($anna)->get(route('customers.index'))->assertOk()->assertSee('data-mail-workspace', false);
    }

    public function test_switching_areas_keeps_the_way_back_to_the_mail(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);

        $tabs = app(MailWorkspace::class)->tabs($anna, $message);
        foreach ($tabs as $tab) {
            $expected = $tab['key'] === 'mail' ? [] : [MailWorkspace::RETURN_PARAM => $message->sqid];
            $this->assertSame($expected, array_intersect_key($tab['params'], [MailWorkspace::RETURN_PARAM => true]), $tab['key']);
        }

        // Kalender, Kontakte, Arbeitsvorrat und Notizen tragen die Sqid weiter, der Link führt zurück zur Nachricht.
        $this->actingAs($anna)->get(route('mailclient.index', [MailWorkspace::RETURN_PARAM => $message->sqid]))
            ->assertOk()
            ->assertSee('data-mail-workspace-back', false)
            ->assertSee(route('mailclient.messages.show', $message), false)
            ->assertSee(route('calendar.index', [MailWorkspace::RETURN_PARAM => $message->sqid]), false)
            ->assertSee(route('address-book.index', [MailWorkspace::RETURN_PARAM => $message->sqid]), false)
            ->assertSee(route('work-queue.index', [MailWorkspace::RETURN_PARAM => $message->sqid]), false)
            ->assertSee(route('communication-notes.index', [MailWorkspace::RETURN_PARAM => $message->sqid]), false);
    }

    public function test_way_back_only_for_mail_the_person_may_still_read(): void {
        // Die Factory stellt den Rechte-Kontext auf ihre Organisation; danach zurück auf die eigene.
        $stranger = User::factory()->user()->create(['organization_id' => Organization::factory()->create()->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $foreign = $this->messageOf($anna);
        $gone = $this->messageOf($ben, [], ['remote_deleted_at' => now()]);
        $workspace = app(MailWorkspace::class);

        $this->assertNull($workspace->origin($ben, $foreign->sqid));
        $this->assertNull($workspace->origin($this->orgAdmin(), $foreign->sqid));
        $this->assertNull($workspace->origin($ben, $gone->sqid));
        $this->assertNull($workspace->origin($ben, 'kein-gueltiger-wert'));
        $this->assertNull($workspace->origin($ben, (string) $foreign->id));
        $this->assertNull($workspace->origin($ben, ['x']));
        $this->assertNull($workspace->origin($stranger, $foreign->sqid));
        $this->assertTrue($foreign->is($workspace->origin($anna, $foreign->sqid)));

        // Eine fremde Sqid verrät nichts: kein Rücklink, keine weitergereichte Kennung, kein Betreff.
        $this->actingAs($ben)->get(route('mailclient.index', [MailWorkspace::RETURN_PARAM => $foreign->sqid]))
            ->assertOk()
            ->assertDontSee('data-mail-workspace-back', false)
            ->assertDontSee('Angebot Dachsanierung');
        $this->app['request']->query->set(MailWorkspace::RETURN_PARAM, $foreign->sqid);
        $bar = (string) $this->blade('<x-mailclient.workspace-tabs />');
        $this->assertStringContainsString('data-mail-workspace', $bar);
        $this->assertStringNotContainsString($foreign->sqid, $bar);
    }

    public function test_back_link_names_no_mail_content(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);
        $this->actingAs($anna);

        $html = (string) $this->blade('<x-mailclient.workspace-tabs />');
        $this->assertStringNotContainsString('data-mail-workspace-back', $html);

        $this->get(route('mailclient.index', [MailWorkspace::RETURN_PARAM => $message->sqid]))
            ->assertSee(__('mailclient_workspace.back'));
        // Der Betreff steht nur in der Postfachliste, nie in der Leiste.
        $bar = app(MailWorkspace::class)->tabs($anna, $message);
        $this->assertStringNotContainsString('Angebot Dachsanierung', json_encode($bar, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('kontakt@example.test', json_encode($bar, JSON_THROW_ON_ERROR));
    }

    public function test_areas_without_right_are_hidden(): void {
        $narrow = $this->userWith(Permission::MailClientUse);
        $this->messageOf($narrow);

        // Ohne Notizrecht fehlen die Notizen; Kontakte gibt es mit dem Kundenstamm für alle.
        $this->assertSame(['mail', 'today', 'calendar', 'contacts', 'tasks'], $this->areas($narrow));
        $this->actingAs($narrow);
        $bar = (string) $this->blade('<x-mailclient.workspace-tabs />');
        $this->assertStringContainsString('href="' . route('calendar.index') . '"', $bar);
        $this->assertStringNotContainsString('href="' . route('communication-notes.index') . '"', $bar);
    }

    public function test_areas_without_module_are_hidden_or_fall_back(): void {
        $this->switchOff('module.vertrieb');
        $narrow = $this->userWith(Permission::MailClientUse, Permission::CommunicationViewAny);
        $manager = $this->userWith(Permission::MailClientUse, Permission::ExternalParticipantManage);

        // Kunden und Lieferanten gehören zum Vertrieb; das Adressbuch ist Kern und bleibt für alle.
        $this->assertSame(['mail', 'today', 'calendar', 'contacts', 'tasks', 'notes'], $this->areas($narrow));
        $contacts = collect(app(MailWorkspace::class)->tabs($manager))->firstWhere('key', 'contacts');
        $this->assertIsArray($contacts);
        $this->assertSame('address-book.index', $contacts['route']);
    }

    public function test_without_mailclient_there_is_no_bar(): void {
        $support = $this->userWithRole(UserRole::Support->value);
        $this->assertSame([], $this->areas($support));
        $this->actingAs($support);
        $this->assertStringNotContainsString('data-mail-workspace', (string) $this->blade('<x-mailclient.workspace-tabs />'));

        $anna = $this->orgUser();
        $this->switchOff('module.mailclient');
        $this->assertSame([], $this->areas($anna));
        $this->actingAs($anna);
        $this->assertStringNotContainsString('data-mail-workspace', (string) $this->blade('<x-mailclient.workspace-tabs />'));
    }
}
