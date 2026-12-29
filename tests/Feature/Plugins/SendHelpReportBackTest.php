<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpReportBackTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins;

use App\Models\Customer\Customer;
use App\Models\Platform\{PluginSetting, User};
use App\Models\Project\Project;
use App\Models\Time\TimeEntry;
use App\Plugins\SendHelp\{SendHelpConfig, SendHelpPlugin};
use App\Plugins\SendHelp\Services\{SendHelpCustomerPushService, SendHelpGroupBooker, SendHelpImportService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Was SendHelp von hier zurückbekommt: Stammdaten, ohne dort etwas zu löschen,
 * und die Meldung, welche Zeiten gebucht sind — auch die von Hand zugeordneten.
 */
class SendHelpReportBackTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string API = 'https://hilfe.test/api/v1/anbindung';

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $owner = User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'daniel@firma.test']);
        $this->organization->forceFill(['owner_id' => $owner->id, 'timezone' => 'Europe/Berlin'])->save();
        PluginSetting::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => SendHelpPlugin::ID, 'enabled' => true,
            'settings' => ['base_url' => 'https://hilfe.test', 'api_key' => 'geheim'],
        ]);
    }

    public function test_empty_fields_here_do_not_clear_the_data_in_sendhelp(): void {
        $customer = $this->bareCustomer(['phone' => '0331 1234']);
        $remote = [
            'id' => 7, 'name' => 'Muster GmbH', 'fremdId' => null, 'ansprechpartner' => 'Frau Muster', 'telefon' => '0331 9999',
            'mail' => 'buero@muster.test', 'anschrift' => "Weg 1\r\n14467 Potsdam", 'projekt' => null,
        ];
        $fake = FakePluginHttp::fake([
            self::API . '/kunden/7' => FakePluginHttp::response(['id' => 7]),
            self::API . '/kunden' => FakePluginHttp::response([$remote]),
        ]);

        $this->assertSame(1, $this->push()['pushed']);

        // Gepflegt ist hier nur die Telefonnummer, also ändert sich dort nur sie.
        $expected = ['telefon' => '0331 1234', 'fremdId' => (string) $customer->id] + $remote;
        $fake->assertSent(fn (RequestInterface $r): bool => $r->getMethod() === 'PUT'
            && array_diff_assoc(array_diff_key($expected, ['id' => 0]), json_decode((string) $r->getBody(), true)) === []);

        // Steht drüben mehr als hier, ist das kein Unterschied, der jeden Lauf neu gesendet würde.
        FakePluginHttp::fake([self::API . '/kunden' => FakePluginHttp::response([$expected])]);
        $this->assertSame([0, 1, 0], [($r = $this->push())['pushed'], $r['unchanged'], $r['failed']]);
    }

    public function test_time_booked_from_the_inbox_is_reported_as_taken_by_the_next_run(): void {
        $customer = $this->bareCustomer();
        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'name' => 'Wartung', 'is_default' => false]);
        $row = [
            'kennung' => 'aaaa', 'stand' => 1, 'geloescht' => false, 'kundeId' => 7, 'kunde' => 'Muster GmbH', 'projekt' => null,
            'betreuerMail' => 'daniel@firma.test', 'tag' => '2027-01-07', 'beginn' => '09:15', 'minuten' => 30, 'wofuer' => 'Drucker',
        ];
        $first = FakePluginHttp::fake([
            self::API . '/zeiten?seit=0' => FakePluginHttp::response(['stand' => 2, 'weitere' => false, 'zeiten' => [$row, ['kennung' => 'bbbb', 'kunde' => 'Unbekannt AG', 'kundeId' => 9] + $row]]),
        ]);
        $this->assertSame(2, $this->import()['unmatched']);
        $first->assertNotSent(fn (RequestInterface $r): bool => $r->getMethod() === 'POST');

        $booker = app(SendHelpGroupBooker::class);
        $group = $booker->groups($this->organization)->firstWhere('client_name', 'Muster GmbH');
        $booked = $booker->book($this->organization, (string) $group['group_key'], [
            'customer_mode' => 'existing', 'customer' => $customer->sqid, 'project_mode' => 'existing', 'project' => $project->sqid,
        ]);
        $this->assertSame(1, $booked['created']);

        // SendHelp hat nichts Neues; gemeldet wird trotzdem — aber nur, was gebucht ist.
        $second = $this->runWithoutNews();
        $second->assertSent(fn (RequestInterface $r): bool => $r->getMethod() === 'POST' && str_ends_with($r->getUri()->getPath(), '/zeiten/uebernommen')
            && json_decode((string) $r->getBody(), true) === ['kennungen' => ['aaaa']]);

        // Nach zwei Tagen ist es gut.
        $this->travel(3)->days();
        $this->runWithoutNews()->assertNotSent(fn (RequestInterface $r): bool => $r->getMethod() === 'POST');
        $this->assertSame(1, TimeEntry::query()->where('project_id', $project->id)->count());
    }

    /** @param  array<string, mixed>  $extra */
    private function bareCustomer(array $extra = []): Customer {
        return Customer::factory()->create(array_merge([
            'organization_id' => $this->organization->id, 'name' => 'Muster GmbH', 'company' => null, 'contact_name' => null, 'phone' => null, 'mobile' => null,
            'email' => null, 'address' => null, 'address_street' => null, 'address_zip' => null, 'address_city' => null,
        ], $extra));
    }

    /** @return array<string, int|string> */
    private function push(): array {
        return app(SendHelpCustomerPushService::class)->push($this->organization);
    }

    /** @return array<string, int|string> */
    private function import(): array {
        return (new SendHelpImportService)->importFromApi($this->organization, SendHelpConfig::resolve($this->organization->id));
    }

    private function runWithoutNews(): FakePluginHttp {
        $fake = FakePluginHttp::fake([
            self::API . '/zeiten/uebernommen' => FakePluginHttp::response(['uebernommen' => 1]),
            self::API . '/zeiten?seit=2' => FakePluginHttp::response(['stand' => 2, 'weitere' => false, 'zeiten' => []]),
        ]);
        $this->assertArrayNotHasKey('error', $this->import());

        return $fake;
    }
}
