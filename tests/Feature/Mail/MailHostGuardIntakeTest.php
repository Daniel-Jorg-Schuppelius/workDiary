<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHostGuardIntakeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Models\Mail\EmailConnection;
use App\Models\Platform\User;
use App\Services\Mail\MailboxPoller;
use App\Services\Mail\Security\Contracts\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Netzschutz im IMAP-Eingang (Phase 207, W1-B): interne Server werden beim
 * Speichern abgewiesen, und weder die Ordnerliste im Dialog noch der Abruf
 * verbinden sich mit einem Server, dessen Name nach innen zeigt.
 */
final class MailHostGuardIntakeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        config(['plugins.allow_private_network_opt_in' => true]);
        $this->app->instance(HostResolver::class, new class implements HostResolver {
            public function resolve(string $host): array {
                return match ($host) {
                    'imap.intern.example.test' => ['10.0.0.5'],
                    default => [],
                };
            }
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array {
        return $overrides + [
            'name' => 'Rechnungen',
            'transport' => 'imap',
            'host' => 'imap.example.test',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'rechnung@example.test',
            'password' => 'geheim',
            'folder' => 'INBOX',
            'active' => '1',
        ];
    }

    /** Bestand von vor dem Netzschutz: direkt angelegt, ohne Prüfung beim Speichern. */
    private function legacyConnection(string $host): EmailConnection {
        return EmailConnection::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Alt',
            'host' => $host,
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'alt@example.test',
            'password' => 'geheim',
            'folder' => 'INBOX',
            'active' => true,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_internal_servers_are_rejected_when_saving(): void {
        foreach (['10.0.0.5', 'localhost', '[::1]', '169.254.169.254', '0x7f000001'] as $host) {
            $this->actingAs($this->admin)->post(route('admin.mail.connection.store'), $this->payload(['host' => $host]))
                ->assertSessionHasErrors('host');
        }

        $this->assertSame(0, EmailConnection::query()->count());
    }

    public function test_plaintext_to_a_public_server_is_rejected(): void {
        $this->actingAs($this->admin)->post(route('admin.mail.connection.store'), $this->payload(['port' => 143, 'encryption' => 'none']))
            ->assertSessionHasErrors('encryption');

        $this->assertSame(0, EmailConnection::query()->count());
    }

    public function test_server_in_own_network_is_saved_with_the_opt_in(): void {
        $this->actingAs($this->admin)->get(route('admin.mail.connection.create', ['transport' => 'imap']))
            ->assertOk()
            ->assertSee('name="is_private_network_allowed"', false);

        $this->actingAs($this->admin)->post(route('admin.mail.connection.store'), $this->payload([
            'host' => '192.168.1.10',
            'port' => 143,
            'encryption' => 'none',
            'is_private_network_allowed' => '1',
        ]))->assertSessionHas('success');

        $connection = EmailConnection::query()->sole();
        $this->assertTrue($connection->is_private_network_allowed);
        $this->assertTrue($connection->allowsPrivateNetwork());
    }

    public function test_opt_in_is_neither_offered_nor_accepted_when_the_operator_forbids_it(): void {
        config(['plugins.allow_private_network_opt_in' => false]);

        $this->actingAs($this->admin)->get(route('admin.mail.connection.create', ['transport' => 'imap']))
            ->assertOk()
            ->assertDontSee('name="is_private_network_allowed"', false);

        $this->actingAs($this->admin)->post(route('admin.mail.connection.store'), $this->payload([
            'host' => '192.168.1.10',
            'is_private_network_allowed' => '1',
        ]))->assertSessionHasErrors('host');

        $this->assertSame(0, EmailConnection::query()->count());
    }

    public function test_saving_without_the_field_keeps_the_stored_opt_in(): void {
        $connection = $this->legacyConnection('192.168.1.10');
        $connection->forceFill(['is_private_network_allowed' => true])->save();
        config(['plugins.allow_private_network_opt_in' => false]);

        $this->actingAs($this->admin)->put(route('admin.mail.connection.update', $connection), $this->payload([
            'host' => 'imap.example.test',
            'password' => '',
            'is_private_network_allowed' => '0',
        ]))->assertSessionHas('success');

        $this->assertTrue($connection->refresh()->is_private_network_allowed);
    }

    public function test_edit_dialog_does_not_list_folders_of_a_server_resolving_inside(): void {
        $connection = $this->legacyConnection('imap.intern.example.test');

        $this->actingAs($this->admin)->get(route('admin.mail.connection.edit', $connection))
            ->assertOk()
            ->assertSee(__('mail.host_guard.internal', ['host' => 'imap.intern.example.test']));
    }

    public function test_poll_records_the_rejection_instead_of_connecting(): void {
        $connection = $this->legacyConnection('imap.intern.example.test');

        $result = app(MailboxPoller::class)->poll($this->organization, $connection);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString(__('mail.host_guard.internal', ['host' => 'imap.intern.example.test']), (string) $result['error']);
        $this->assertSame(1, $connection->refresh()->consecutive_failures);
    }
}
