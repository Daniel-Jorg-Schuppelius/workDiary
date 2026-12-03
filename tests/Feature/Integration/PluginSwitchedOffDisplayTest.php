<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PluginSwitchedOffDisplayTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Enums\CloudIntake\{CloudIntakeConnectionStatus, CloudIntakeProvider};
use App\Models\CloudIntake\CloudDocumentConnection;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\{PluginSetting, User};
use App\Models\Shipping\CarrierConnection;
use App\Plugins\Msgraph\MsgraphPlugin;
use App\Plugins\Support\PluginTenantGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** MVP-1956: eine Anbindung, deren Plugin abgeschaltet ist, steht nicht mehr als „Aktiv“ in der Liste. */
class PluginSwitchedOffDisplayTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
    }

    private function switchPlugin(string $pluginId, bool $enabled): void {
        PluginSetting::query()->updateOrCreate(
            ['organization_id' => $this->organization->id, 'plugin_id' => $pluginId],
            ['enabled' => $enabled],
        );
    }

    public function test_cloud_intake_list(): void {
        CloudDocumentConnection::factory()->create([
            'organization_id' => $this->organization->id, 'created_by_user_id' => $this->admin->id,
            'provider' => CloudIntakeProvider::Nextcloud, 'status' => CloudIntakeConnectionStatus::Active,
        ]);
        $active = 'badge-success">';
        $page = fn (): string => preg_replace('/\s+/', ' ', (string) $this->actingAs($this->admin)->get(route('admin.cloud-intake.index'))->assertOk()->getContent());

        $this->assertStringNotContainsString(__('plugins.switched_off.badge'), $page());

        $this->switchPlugin('nextcloud', false);
        $html = $page();
        $this->assertStringContainsString(__('plugins.switched_off.badge'), $html);
        $this->assertStringContainsString(route('admin.plugins.edit', 'nextcloud'), $html);
        $this->assertStringNotContainsString($active . ' ' . CloudIntakeConnectionStatus::Active->label(), $html);

        $this->switchPlugin('nextcloud', true);
        $this->assertStringNotContainsString(__('plugins.switched_off.badge'), $page());
    }

    public function test_mailbox_list(): void {
        $base = ['organization_id' => $this->organization->id, 'folder' => 'INBOX', 'active' => true, 'created_by' => $this->admin->id];
        EmailConnection::query()->create($base + ['name' => 'Graph', 'transport' => MsgraphPlugin::MAIL_TRANSPORT, 'mailbox_address' => 'info@example.com']);
        $this->switchPlugin(MsgraphPlugin::ID, false);
        // „Aktiv“ steht auch anderswo auf der Seite: gezählt wird das grüne Etikett.
        $active = fn (): int => (int) preg_match_all('~badge-success"\s*>\s*' . preg_quote((string) __('mail.status.active'), '~') . '\s*</span>~', (string) $this->actingAs($this->admin)
            ->get(route('admin.mail.index'))->assertOk()->assertSee(__('plugins.switched_off.badge'))->getContent());

        $this->assertSame(0, $active());

        // Ein IMAP-Postfach hängt an keinem Plugin.
        EmailConnection::query()->create($base + ['name' => 'Imap', 'host' => 'imap.example.com', 'port' => 993, 'encryption' => 'ssl', 'username' => 'a@example.com', 'password' => 'x']);
        $this->assertSame(1, $active());
    }

    public function test_carrier_list(): void {
        CarrierConnection::query()->create([
            'organization_id' => $this->organization->id, 'carrier' => 'dhl', 'name' => 'DHL', 'active' => true, 'sandbox' => true,
            'credentials' => ['username' => 'u', 'password' => 'p', 'api_key' => 'k'],
        ]);
        $this->actingAs($this->admin)->get(route('admin.shipments.connections.index'))->assertOk()->assertDontSee(__('plugins.switched_off.badge'));

        $this->switchPlugin('dhl', false);
        $this->actingAs($this->admin)->get(route('admin.shipments.connections.index'))->assertOk()->assertSee(__('plugins.switched_off.badge'));
    }

    public function test_connection_pages_show_the_notice(): void {
        foreach (['caldav' => 'admin.caldav.index', 'todoist' => 'admin.todoist.index'] as $plugin => $route) {
            $hint = trim((string) strtok((string) __('plugins.switched_off.hint', ['plugin' => '|']), '|'));
            $this->actingAs($this->admin)->get(route($route))->assertOk()->assertDontSee($hint);
            $this->switchPlugin($plugin, false);
            $this->actingAs($this->admin)->get(route($route))->assertOk()->assertSee($hint);
        }
    }

    public function test_the_list_query_only_sees_the_own_organization(): void {
        $this->switchPlugin('dhl', false);
        $this->switchPlugin('ups', true);

        $this->assertSame(['dhl'], PluginTenantGate::switchedOffAmong(['dhl', 'ups', 'fedex'], (int) $this->organization->id));
        $this->assertSame([], PluginTenantGate::switchedOffAmong(['dhl', 'ups', 'fedex'], (int) $this->organization->id + 999));
    }
}
