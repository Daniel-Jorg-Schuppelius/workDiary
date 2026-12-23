<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ConnectMailAccountTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Accounts;

use App\Enums\MailClient\{MailAccountKind, MailAccountStatus};
use App\Models\MailClient\{MailAccount, MailAccountMember};
use App\Models\Platform\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\{FakeAuthorizingMailProvider, FakeMailProvider};
use Tests\TestCase;

/**
 * Abnahme MVP-2035, Anlegen: persönliche und gemeinsame Postfächer, Anbieter
 * nur aus dem Register der Organisation, Netzschutz für beide Server beim
 * Speichern und die Freigabe des eigenen Netzes nur für Org-Admins.
 */
final class ConnectMailAccountTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SECRET = 'Geheim-Passwort-7391';

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        FakeMailProvider::register();
        config(['plugins.allow_private_network_opt_in' => true]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array {
        return array_merge([
            'kind' => MailAccountKind::Personal->value,
            'provider' => FakeMailProvider::KEY,
            'name' => 'Mein Postfach',
            'email_address' => 'Anna@Example.test',
            'display_name' => 'Anna Beispiel',
            'username' => 'anna@example.test',
            'password' => self::SECRET,
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'initial_sync_days' => 90,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function store(User $user, array $overrides = []): TestResponse {
        return $this->actingAs($user)->from(route('mailclient.accounts.index'))->post(route('mailclient.accounts.store'), $this->payload($overrides));
    }

    public function test_personal_mailbox_is_created_pending_with_owner_membership(): void {
        $anna = $this->orgUser();

        $this->store($anna)->assertRedirect(route('mailclient.accounts.index'))->assertSessionHasNoErrors();

        $account = MailAccount::query()->sole();
        $this->assertSame(MailAccountKind::Personal, $account->kind);
        $this->assertSame(MailAccountStatus::Pending, $account->status);
        $this->assertSame((int) $anna->id, (int) $account->owner_user_id);
        $this->assertSame((int) $this->organization->id, (int) $account->organization_id);
        $this->assertSame('anna@example.test', $account->email_address);
        $this->assertSame('Anna Beispiel', $account->display_name);
        $this->assertSame(90, $account->initial_sync_days);
        $this->assertSame(self::SECRET, $account->password);
        $this->assertFalse($account->is_private_network_allowed);
        $member = MailAccountMember::query()->sole();
        $this->assertSame((int) $anna->id, (int) $member->user_id);
        $this->assertTrue($member->can_manage);

        $this->actingAs($anna)->get(route('mailclient.accounts.index'))
            ->assertOk()
            ->assertSee('Mein Postfach')
            ->assertSee('anna@example.test')
            ->assertSee(MailAccountStatus::Pending->label())
            ->assertSee(route('mailclient.accounts.test', $account), false);
    }

    public function test_shared_mailbox_needs_the_right_and_makes_the_creator_first_member(): void {
        $admin = $this->orgAdmin();

        $this->store($admin, ['kind' => MailAccountKind::Shared->value, 'name' => 'Vertrieb', 'email_address' => 'vertrieb@example.test'])
            ->assertSessionHasNoErrors();

        $account = MailAccount::query()->sole();
        $this->assertSame(MailAccountKind::Shared, $account->kind);
        $this->assertNull($account->owner_user_id);
        $this->assertSame((int) $admin->id, (int) $account->created_by);
        $this->assertTrue(MailAccountMember::query()->where('user_id', $admin->id)->sole()->can_manage);
    }

    public function test_creating_without_rights_is_forbidden(): void {
        $anna = $this->orgUser();
        $this->store($anna, ['kind' => MailAccountKind::Shared->value])->assertForbidden();
        $this->actingAs($anna)->get(route('mailclient.accounts.create', ['kind' => 'shared', 'provider' => FakeMailProvider::KEY]))->assertForbidden();

        $nobody = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->store($nobody)->assertForbidden();
        $this->assertSame(0, MailAccount::query()->count());
    }

    public function test_create_buttons_follow_the_rights(): void {
        $this->actingAs($this->orgUser())->get(route('mailclient.accounts.index'))
            ->assertOk()
            ->assertSee(__('mailclient_accounts.empty.title'))
            ->assertSee(route('mailclient.accounts.create', ['kind' => 'personal', 'provider' => FakeMailProvider::KEY]))
            ->assertDontSee(route('mailclient.accounts.create', ['kind' => 'shared', 'provider' => FakeMailProvider::KEY]))
            ->assertSee(route('mailclient.index'), false);

        $this->actingAs($this->orgAdmin())->get(route('mailclient.accounts.index'))
            ->assertSee(route('mailclient.accounts.create', ['kind' => 'shared', 'provider' => FakeMailProvider::KEY]));
    }

    public function test_dialog_offers_server_fields_without_none_and_without_private_network_for_non_admins(): void {
        $response = $this->actingAs($this->orgUser())->get(route('mailclient.accounts.create', ['kind' => 'personal', 'provider' => FakeMailProvider::KEY]))
            ->assertOk()
            ->assertSee('name="imap_host"', false)
            ->assertSee('name="smtp_encryption"', false)
            ->assertSee('name="password"', false)
            ->assertDontSee('name="is_private_network_allowed"', false)
            ->assertDontSee('value="none"', false)
            ->assertDontSee('name="from', false);

        $this->assertStringContainsString('value="30" selected', (string) preg_replace('/\s+/', ' ', (string) $response->getContent()));

        $this->actingAs($this->orgAdmin())->get(route('mailclient.accounts.create', ['kind' => 'personal', 'provider' => FakeMailProvider::KEY]))
            ->assertSee('name="is_private_network_allowed"', false);
    }

    public function test_unknown_or_switched_off_provider_is_rejected(): void {
        $anna = $this->orgUser();

        $this->store($anna, ['provider' => 'msgraph'])->assertSessionHasErrors(['provider']);
        $this->actingAs($anna)->get(route('mailclient.accounts.create', ['kind' => 'personal', 'provider' => 'msgraph']))->assertNotFound();
        $this->assertSame(0, MailAccount::query()->count());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function rejectedServers(): array {
        return [
            'Metadatendienst als IMAP' => [['imap_host' => '169.254.169.254'], 'imap_host'],
            'Metadatendienst als SMTP' => [['smtp_host' => '169.254.169.254'], 'smtp_host'],
            'localhost' => [['imap_host' => 'localhost'], 'imap_host'],
            'internes Netz ohne Freigabe' => [['smtp_host' => '10.0.0.5'], 'smtp_host'],
            'Port außerhalb' => [['imap_port' => 70000], 'imap_port'],
            'Port null' => [['smtp_port' => 0], 'smtp_port'],
            'Klartext' => [['imap_encryption' => 'none'], 'imap_encryption'],
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    #[DataProvider('rejectedServers')]
    public function test_protected_network_targets_are_rejected_at_the_field(array $overrides, string $field): void {
        $this->store($this->orgUser(), $overrides)->assertSessionHasErrors([$field]);
        $this->assertSame(0, MailAccount::query()->count());
    }

    public function test_private_network_opt_in_from_a_non_admin_is_ignored(): void {
        $anna = $this->orgUser();

        $this->store($anna, ['imap_host' => '10.0.0.5', 'is_private_network_allowed' => '1'])
            ->assertSessionHasErrors(['imap_host']);
        $this->assertSame(0, MailAccount::query()->count());

        $this->store($anna, ['is_private_network_allowed' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse(MailAccount::query()->sole()->is_private_network_allowed);
    }

    public function test_org_admin_may_allow_the_own_network_only_if_the_operator_permits_it(): void {
        $admin = $this->orgAdmin();

        $this->store($admin, ['imap_host' => '10.0.0.5', 'smtp_host' => '10.0.0.6', 'is_private_network_allowed' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(MailAccount::query()->sole()->is_private_network_allowed);

        config(['plugins.allow_private_network_opt_in' => false]);
        $this->store($admin, ['name' => 'Zweites', 'imap_host' => '10.0.0.7', 'is_private_network_allowed' => '1'])->assertSessionHasErrors(['imap_host']);
        $this->assertSame(1, MailAccount::query()->count());
    }

    public function test_authorizing_provider_needs_no_server_fields_and_offers_the_sign_in(): void {
        FakeAuthorizingMailProvider::register();
        $anna = $this->orgUser();

        $this->actingAs($anna)->get(route('mailclient.accounts.create', ['kind' => 'personal', 'provider' => FakeAuthorizingMailProvider::KEY]))
            ->assertOk()
            ->assertDontSee('name="imap_host"', false)
            ->assertDontSee('name="password"', false)
            ->assertDontSee('name="email_address"', false);

        $this->actingAs($anna)->from(route('mailclient.accounts.index'))->post(route('mailclient.accounts.store'), [
            'kind' => 'personal',
            'provider' => FakeAuthorizingMailProvider::KEY,
            'name' => 'Microsoft-Postfach',
            'initial_sync_days' => 30,
        ])->assertRedirect(route('mailclient.accounts.index'))->assertSessionHasNoErrors();

        $account = MailAccount::query()->sole();
        $this->assertSame(MailAccountStatus::Pending, $account->status);
        $this->assertNull($account->imap_host);
        $this->assertNull($account->password);

        // Erfolgsmeldung mit Knopf: POST mit CSRF an die Start-URL des Anbieters.
        $this->actingAs($anna)->get(route('mailclient.accounts.index'))
            ->assertOk()
            ->assertSee('data-mail-account-authorize-notice', false)
            ->assertSee('action="' . FakeAuthorizingMailProvider::startUrl($account) . '"', false)
            ->assertSee('name="_token"', false)
            ->assertSee(__('mailclient_accounts.address_pending'));

        // Auch ohne Flash zeigt die Liste den Knopf für ein Konto, das auf die Anmeldung wartet.
        $this->actingAs($anna)->get(route('mailclient.accounts.index'))
            ->assertDontSee('data-mail-account-authorize-notice', false)
            ->assertSee('action="' . FakeAuthorizingMailProvider::startUrl($account) . '"', false)
            ->assertDontSee(route('mailclient.accounts.test', $account), false);
    }

    public function test_shared_mailbox_at_an_authorizing_provider_names_its_address(): void {
        FakeAuthorizingMailProvider::register();
        $admin = $this->orgAdmin();
        $base = ['kind' => 'shared', 'provider' => FakeAuthorizingMailProvider::KEY, 'name' => 'Team', 'initial_sync_days' => 30];

        $this->actingAs($admin)->from(route('mailclient.accounts.index'))->post(route('mailclient.accounts.store'), $base)
            ->assertSessionHasErrors(['email_address']);
        $this->actingAs($admin)->from(route('mailclient.accounts.index'))->post(route('mailclient.accounts.store'), $base + ['email_address' => 'team@example.test'])
            ->assertSessionHasNoErrors();

        $this->assertSame('team@example.test', MailAccount::query()->sole()->email_address);
    }

    public function test_others_and_their_mailboxes_stay_out_of_the_list(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $own = MailAccount::factory()->personalOf($anna)->create(['name' => 'Annas Postfach']);
        $foreign = MailAccount::factory()->personalOf($ben)->create(['name' => 'Bens Postfach']);
        $shared = MailAccount::factory()->sharedBy($ben)->create(['name' => 'Gemeinsam ohne Anna']);
        $joined = MailAccount::factory()->sharedBy($ben)->create(['name' => 'Gemeinsam mit Anna']);
        MailAccountMember::create(['mail_account_id' => $joined->id, 'user_id' => $anna->id, 'can_read' => true]);

        $this->actingAs($anna)->get(route('mailclient.accounts.index'))
            ->assertOk()
            ->assertSee($own->name)
            ->assertSee($joined->name)
            ->assertDontSee($foreign->name)
            ->assertDontSee($shared->name)
            // Mitglied ohne „Verwalten“: keine Verwaltungsaktionen.
            ->assertDontSee(route('mailclient.accounts.edit', $joined), false)
            ->assertSee(route('mailclient.accounts.edit', $own), false);
    }
}
