<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpImportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins;

use App\Enums\Event\EventVisibility;
use App\Enums\Integration\IntegrationInboxStatus;
use App\Models\Calendar\Event;
use App\Models\Customer\Customer;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Platform\{PluginSetting, User};
use App\Models\Project\Project;
use App\Models\Time\TimeEntry;
use App\Plugins\SendHelp\{SendHelpConfig, SendHelpPlugin};
use App\Plugins\SendHelp\Services\{SendHelpCalendarPublishService, SendHelpCustomerPushService, SendHelpImportService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * SendHelp: Abruf „alles seit dem letzten Stand“ über die Schnittstelle
 * /api/v1/anbindung — Zeiten anlegen, ändern und löschen, Stand merken und
 * zurückmelden, was angekommen ist ({@see FakePluginHttp}).
 */
class SendHelpImportTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string BASE = 'https://hilfe.test';

    private const string TIMES = self::BASE . '/api/v1/anbindung/zeiten';

    private User $owner;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $this->owner = User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'daniel@firma.test']);
        $this->organization->forceFill(['owner_id' => $this->owner->id, 'timezone' => 'Europe/Berlin'])->save();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function enable(array $extra = []): array {
        PluginSetting::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => SendHelpPlugin::ID,
            'enabled' => true,
            'settings' => array_merge(['base_url' => self::BASE, 'api_key' => 'geheim'], $extra),
        ]);

        return SendHelpConfig::resolve($this->organization->id);
    }

    private function project(string $customerName = 'Muster GmbH', string $projectName = 'Support'): Project {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => $customerName]);

        return Project::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'name' => $projectName,
            'is_default' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function row(string $id, int $stand, array $extra = []): array {
        return array_merge([
            'kennung' => $id, 'stand' => $stand, 'geloescht' => false, 'kundeId' => 7, 'kunde' => 'Muster GmbH', 'kundeFremdId' => null,
            'projekt' => 'Support', 'betreuerId' => 1, 'betreuer' => 'Daniel', 'betreuerMail' => 'daniel@firma.test', 'tag' => '2027-01-07',
            'beginn' => '09:15', 'minuten' => 30, 'wofuer' => 'Drucker', 'meldungId' => null, 'abgerechnetUm' => null, 'uebernommenUm' => null,
        ], $extra);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function page(int $stand, array $rows, bool $more = false): \GuzzleHttp\Psr7\Response {
        return FakePluginHttp::response(['stand' => $stand, 'weitere' => $more, 'zeiten' => $rows]);
    }

    private function import(): array {
        return (new SendHelpImportService)->importFromApi($this->organization, SendHelpConfig::resolve($this->organization->id));
    }

    public function test_import_books_times_remembers_the_cursor_and_reports_them_as_taken(): void {
        $this->enable();
        $project = $this->project();
        $fake = FakePluginHttp::fake([
            self::TIMES . '/uebernommen' => FakePluginHttp::response(['uebernommen' => 2]),
            self::TIMES . '*' => $this->page(12, [
                $this->row('aaaa', 11),
                $this->row('bbbb', 12, ['beginn' => null, 'minuten' => 45, 'wofuer' => null]),
            ]),
        ]);

        $result = $this->import();

        $this->assertSame(2, $result['created']);
        $this->assertArrayNotHasKey('error', $result);

        $entries = TimeEntry::query()->where('project_id', $project->id)->orderBy('started_at')->get();
        $this->assertCount(2, $entries);
        // Ohne Uhrzeit beginnt die Zeit zur eingestellten Stunde, in der Zeitzone der Organisation (08:00 Berlin = 07:00 UTC).
        $this->assertSame(['2027-01-07 07:00:00', 45], [$entries[0]->started_at->utc()->toDateTimeString(), $entries[0]->minutes]);
        $this->assertSame(['2027-01-07 08:15:00', '2027-01-07 08:45:00', 30, $this->owner->id],
            [$entries[1]->started_at->utc()->toDateTimeString(), $entries[1]->ended_at->utc()->toDateTimeString(), $entries[1]->minutes, $entries[1]->user_id]);

        // Die Kundennummer aus SendHelp ist dort zugleich das Projekt: gemerkt für alle weiteren Zeiten.
        $this->assertDatabaseHas('external_references', [
            'plugin_id' => SendHelpPlugin::ID, 'external_type' => SendHelpImportService::EXT_TYPE_PROJECT_ID, 'external_id' => '7', 'referenceable_id' => $project->id,
        ]);
        $this->assertSame(12, SendHelpConfig::timesCursor($this->organization->id));

        $fake->assertSent(fn (RequestInterface $r): bool => $r->getMethod() === 'GET' && str_contains((string) $r->getUri(), '/zeiten?seit=0')
            && $r->getHeaderLine('Authorization') === 'Bearer geheim');
        $fake->assertSent(fn (RequestInterface $r): bool => $r->getMethod() === 'POST' && str_ends_with($r->getUri()->getPath(), '/zeiten/uebernommen')
            && json_decode((string) $r->getBody(), true) === ['kennungen' => ['aaaa', 'bbbb']]);
    }

    public function test_next_run_asks_from_the_cursor_and_follows_pages(): void {
        $this->enable();
        $this->project();
        SendHelpConfig::rememberTimesCursor($this->organization->id, 20);
        $fake = FakePluginHttp::fake([
            self::TIMES . '/uebernommen' => FakePluginHttp::response(['uebernommen' => 1]),
            self::TIMES . '?seit=20' => $this->page(21, [$this->row('aaaa', 21)], more: true),
            self::TIMES . '?seit=21' => $this->page(22, [$this->row('bbbb', 22, ['tag' => '2027-01-08'])]),
        ]);

        $this->assertSame(2, $this->import()['created']);
        $this->assertSame(22, SendHelpConfig::timesCursor($this->organization->id));
        $fake->assertNotSent(fn (RequestInterface $r): bool => str_contains((string) $r->getUri(), 'seit=0'));
    }

    public function test_cursor_survives_saving_settings_but_not_a_new_address(): void {
        $this->enable();
        SendHelpConfig::rememberTimesCursor($this->organization->id, 20);
        $row = PluginSetting::query()->where('plugin_id', SendHelpPlugin::ID)->sole();
        $this->assertTrue($row->enabled);
        $this->assertSame('geheim', SendHelpConfig::resolve($this->organization->id)['api_key']);

        $row->settings = array_merge($row->settings, ['default_start' => '09:00']);
        $row->save();
        $this->assertSame(20, SendHelpConfig::timesCursor($this->organization->id));

        // Eine andere Adresse ist ein anderer Dienst mit eigener Zählung.
        $row->settings = array_merge($row->settings, ['base_url' => 'https://anderswo.test']);
        $row->save();
        $this->assertSame(0, SendHelpConfig::timesCursor($this->organization->id));
    }

    public function test_changed_time_is_updated_and_deleted_time_is_removed(): void {
        $this->enable();
        $project = $this->project();
        FakePluginHttp::fake([
            self::TIMES . '/uebernommen' => FakePluginHttp::response(['uebernommen' => 1]),
            self::TIMES . '?seit=0' => $this->page(2, [$this->row('aaaa', 1), $this->row('bbbb', 2, ['beginn' => '11:00'])]),
            self::TIMES . '?seit=2' => $this->page(4, [
                $this->row('aaaa', 3, ['minuten' => 50, 'wofuer' => 'Drucker und Scanner']),
                ['kennung' => 'bbbb', 'stand' => 4, 'geloescht' => true],
            ]),
        ]);

        $this->import();
        $result = $this->import();

        $this->assertSame([1, 1, 0], [$result['updated'], $result['removed'], $result['created']]);
        $entry = TimeEntry::query()->where('project_id', $project->id)->sole();
        $this->assertSame(50, $entry->minutes);
        $this->assertStringContainsString('Drucker und Scanner', (string) $entry->description);
        $this->assertDatabaseMissing('external_references', ['plugin_id' => SendHelpPlugin::ID, 'external_id' => 'api:bbbb']);
    }

    public function test_deleting_a_billed_time_keeps_it_and_reports_a_conflict(): void {
        $this->enable();
        $project = $this->project();
        FakePluginHttp::fake([
            self::TIMES . '/uebernommen' => FakePluginHttp::response(['uebernommen' => 1]),
            self::TIMES . '?seit=0' => $this->page(1, [$this->row('aaaa', 1)]),
            self::TIMES . '?seit=1' => $this->page(2, [['kennung' => 'aaaa', 'stand' => 2, 'geloescht' => true]]),
        ]);

        $this->import();
        TimeEntry::query()->where('project_id', $project->id)->sole()->forceFill(['exported' => true])->save();
        $result = $this->import();

        $this->assertSame([0, 1], [$result['removed'], $result['conflicts']]);
        $this->assertSame(1, TimeEntry::query()->where('project_id', $project->id)->count());
        $this->assertDatabaseHas('integration_inbox_items', [
            'plugin_id' => SendHelpPlugin::ID, 'dedupe_key' => 'sendhelp-remote-deleted:api:aaaa', 'status' => IntegrationInboxStatus::Open->value,
        ]);
    }

    public function test_unknown_customer_waits_in_the_inbox_and_is_not_reported_as_taken(): void {
        $this->enable();
        $fake = FakePluginHttp::fake([
            self::TIMES . '?seit=0' => $this->page(1, [$this->row('aaaa', 1, ['kunde' => 'Unbekannt AG', 'kundeId' => 9, 'projekt' => null])]),
            self::TIMES . '?seit=1' => $this->page(2, [['kennung' => 'aaaa', 'stand' => 2, 'geloescht' => true]]),
        ]);

        $result = $this->import();

        $this->assertSame([0, 1], [$result['created'], $result['unmatched']]);
        $this->assertSame(0, TimeEntry::query()->count());
        $this->assertSame(1, IntegrationInboxItem::query()->where('plugin_id', SendHelpPlugin::ID)->where('status', IntegrationInboxStatus::Open)->count());
        $fake->assertNotSent(fn (RequestInterface $r): bool => $r->getMethod() === 'POST');
        // Der Stand rückt trotzdem weiter: Die Zeit steht im Eingang und kommt von dort aus zur Buchung.
        $this->assertSame(1, SendHelpConfig::timesCursor($this->organization->id));

        // Wird sie drüben gelöscht, bevor jemand sie zugeordnet hat, erledigt sich der Fall.
        $this->import();
        $this->assertSame(0, IntegrationInboxItem::query()->where('plugin_id', SendHelpPlugin::ID)->where('status', IntegrationInboxStatus::Open)->count());
    }

    public function test_time_of_an_unknown_supporter_is_not_booked_silently_on_the_owner(): void {
        $this->enable();
        $this->project();
        FakePluginHttp::fake([
            self::TIMES . '*' => $this->page(1, [$this->row('aaaa', 1, ['betreuerMail' => 'anna@woanders.test'])]),
        ]);

        $result = $this->import();

        $this->assertSame([0, 1], [$result['created'], $result['unresolved_users']]);
        $this->assertSame(0, TimeEntry::query()->count());
    }

    public function test_failed_request_keeps_the_cursor_and_reports_the_error(): void {
        $this->enable();
        $this->project();
        FakePluginHttp::fake([
            self::TIMES . '?seit=0' => $this->page(5, [$this->row('aaaa', 5)], more: true),
            self::TIMES . '?seit=5' => FakePluginHttp::response(['fehler' => 'Der Schlüssel ist ungültig oder gesperrt.'], 401),
        ]);

        $result = $this->import();

        $this->assertSame(1, $result['created']);
        $this->assertArrayHasKey('error', $result);
        $this->assertSame(5, SendHelpConfig::timesCursor($this->organization->id));
    }

    public function test_without_credentials_nothing_is_requested(): void {
        $this->enable(['api_key' => '']);
        $fake = FakePluginHttp::fake();

        $this->assertArrayHasKey('error', $this->import());
        $this->artisan('sendhelp:import')->assertSuccessful();
        $fake->assertNothingSent();
        $this->assertSame(0, ExternalReference::query()->where('plugin_id', SendHelpPlugin::ID)->count());
    }

    private const string CUSTOMERS = self::BASE . '/api/v1/anbindung/kunden';

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function remoteCustomer(int $id, string $name, array $extra = []): array {
        return array_merge(['id' => $id, 'name' => $name, 'fremdId' => null, 'ansprechpartner' => null, 'telefon' => null, 'mail' => null, 'anschrift' => null, 'projekt' => null], $extra);
    }

    private function pushCustomers(): array {
        return (new SendHelpCustomerPushService(new SendHelpImportService))->push($this->organization);
    }

    public function test_customer_data_is_pushed_to_linked_customers_only(): void {
        $this->enable();
        $muster = Customer::factory()->create([
            'organization_id' => $this->organization->id, 'name' => 'Muster GmbH', 'contact_name' => 'Frau Neu', 'phone' => '0331 1234',
            'email' => 'info@muster.test', 'address_street' => 'Weg 1', 'address_zip' => '14467', 'address_city' => 'Potsdam',
        ]);
        // Zwei gleichnamige hier: dem Namen allein ist nicht zu trauen.
        Customer::factory()->count(2)->create(['organization_id' => $this->organization->id, 'name' => 'Doppelt KG']);
        $fake = FakePluginHttp::fake([
            self::CUSTOMERS . '/7' => FakePluginHttp::response(['id' => 7]),
            self::CUSTOMERS => FakePluginHttp::response([
                $this->remoteCustomer(7, 'muster gmbh', ['ansprechpartner' => 'Frau Alt', 'projekt' => 'P-0042']),
                $this->remoteCustomer(8, 'Doppelt KG'),
                $this->remoteCustomer(9, 'Nur in SendHelp'),
            ]),
        ]);

        $result = $this->pushCustomers();

        $this->assertSame(['pushed' => 1, 'unchanged' => 0, 'unlinked' => 2, 'failed' => 0], $result);
        $fake->assertSent(fn (RequestInterface $r): bool => $r->getMethod() === 'PUT' && str_ends_with($r->getUri()->getPath(), '/kunden/7')
            && json_decode((string) $r->getBody(), true) === [
                'name' => 'Muster GmbH', 'fremdId' => (string) $muster->id, 'ansprechpartner' => 'Frau Neu', 'telefon' => '0331 1234',
                'mail' => 'info@muster.test', 'anschrift' => "Weg 1\n14467 Potsdam", 'projekt' => 'P-0042',
            ]);
        $fake->assertSentCount(2);
        // Die Zuordnung ist dieselbe, über die auch die Zeiten ihren Kunden finden.
        $this->assertDatabaseHas('external_references', [
            'plugin_id' => SendHelpPlugin::ID, 'external_type' => SendHelpImportService::EXT_TYPE_CLIENT_ID, 'external_id' => '7', 'referenceable_id' => $muster->id,
        ]);
    }

    public function test_unchanged_customer_is_not_sent_again_and_a_renamed_one_stays_linked(): void {
        $this->enable();
        $muster = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH', 'email' => 'info@muster.test']);
        $fake = FakePluginHttp::fake([
            self::CUSTOMERS . '/7' => FakePluginHttp::response(['id' => 7]),
            self::CUSTOMERS => FakePluginHttp::response([$this->remoteCustomer(7, 'Muster GmbH')]),
        ]);
        $this->assertSame(1, $this->pushCustomers()['pushed']);
        /** @var array<string, mixed> $sent */
        $sent = json_decode((string) $fake->recorded()[1]['request']->getBody(), true);

        // SendHelp führt jetzt genau das: Der nächste Lauf hat nichts zu sagen.
        $fake = FakePluginHttp::fake([
            self::CUSTOMERS . '/7' => FakePluginHttp::response(['id' => 7]),
            self::CUSTOMERS => FakePluginHttp::response([['id' => 7] + $sent]),
        ]);
        $this->assertSame(['pushed' => 0, 'unchanged' => 1, 'unlinked' => 0, 'failed' => 0], $this->pushCustomers());
        $fake->assertNotSent(fn (RequestInterface $r): bool => $r->getMethod() === 'PUT');

        // Umbenannt: Der Name passt nicht mehr, die Zuordnung trägt.
        $muster->update(['name' => 'Muster & Söhne GmbH']);
        $this->assertSame(1, $this->pushCustomers()['pushed']);
        $fake->assertSent(fn (RequestInterface $r): bool => $r->getMethod() === 'PUT' && json_decode((string) $r->getBody(), true)['name'] === 'Muster & Söhne GmbH');
    }

    public function test_further_contact_persons_are_pushed_once_sendhelp_knows_them(): void {
        $this->enable();
        $customer = Customer::factory()->create([
            'organization_id' => $this->organization->id, 'name' => 'Muster GmbH', 'contact_name' => 'Frau Erste',
            'contact_persons' => [
                ['name' => 'Frau Erste', 'email' => 'erste@muster.test', 'primary' => true],
                ['first_name' => 'Bernd', 'last_name' => 'Zweiter', 'email' => 'bernd@muster.test', 'phone' => '0331 2'],
                ['name' => 'Anna Dritte', 'phone' => '0331 3'],
            ],
        ]);

        // Eine ältere Fassung von SendHelp nennt keine Ansprechpartner: Dann gehen auch keine hinüber.
        $fake = FakePluginHttp::fake([
            self::CUSTOMERS . '/7' => FakePluginHttp::response(['id' => 7]),
            self::CUSTOMERS => FakePluginHttp::response([$this->remoteCustomer(7, 'Muster GmbH')]),
        ]);
        $this->pushCustomers();
        $this->assertArrayNotHasKey('personen', json_decode((string) $fake->recorded()[1]['request']->getBody(), true));

        $fake = FakePluginHttp::fake([
            self::CUSTOMERS . '/7' => FakePluginHttp::response(['id' => 7]),
            self::CUSTOMERS => FakePluginHttp::response([$this->remoteCustomer(7, 'Muster GmbH', ['personen' => [['name' => 'Herr Alt', 'aufgabe' => 'Einkauf', 'telefon' => null, 'mail' => null]]])]),
        ]);
        $this->assertSame(1, $this->pushCustomers()['pushed']);
        /** @var array<string, mixed> $sent */
        $sent = json_decode((string) $fake->recorded()[1]['request']->getBody(), true);
        // Ohne die erste Ansprechpartnerin, die schon in den Stammdaten steht; nach Namen geordnet.
        $this->assertSame([
            ['name' => 'Anna Dritte', 'telefon' => '0331 3', 'mail' => null],
            ['name' => 'Bernd Zweiter', 'telefon' => '0331 2', 'mail' => 'bernd@muster.test'],
        ], $sent['personen']);

        // SendHelp führt sie jetzt, mit eigener Aufgabe und in eigener Reihenfolge: nichts zu tun.
        $remote = ['id' => 7] + $sent;
        $remote['personen'] = [
            ['name' => 'Bernd Zweiter', 'aufgabe' => 'Technik', 'telefon' => '0331 2', 'mail' => 'bernd@muster.test'],
            ['name' => 'Anna Dritte', 'aufgabe' => null, 'telefon' => '0331 3', 'mail' => null],
        ];
        $fake = FakePluginHttp::fake([self::CUSTOMERS . '/7' => FakePluginHttp::response(['id' => 7]), self::CUSTOMERS => FakePluginHttp::response([$remote])]);
        $this->assertSame(['pushed' => 0, 'unchanged' => 1, 'unlinked' => 0, 'failed' => 0], $this->pushCustomers());

        $customer->update(['contact_persons' => [['name' => 'Frau Erste', 'primary' => true], ['name' => 'Anna Dritte', 'phone' => '0331 3']]]);
        $this->assertSame(1, $this->pushCustomers()['pushed']);

        // Hier keine weiteren mehr: Wie bei leeren Feldern bleibt in SendHelp stehen, was dort steht.
        $customer->update(['contact_persons' => [['name' => 'Frau Erste', 'primary' => true]]]);
        $this->assertSame(['pushed' => 0, 'unchanged' => 1, 'unlinked' => 0, 'failed' => 0], $this->pushCustomers());
    }

    public function test_a_rejected_customer_does_not_stop_the_others(): void {
        $this->enable();
        Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Erster', 'phone' => '1']);
        Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Zweiter', 'phone' => '2']);
        FakePluginHttp::fake([
            self::CUSTOMERS . '/1' => FakePluginHttp::response(['fehler' => 'Den Kunden „Erster“ gibt es schon.'], 409),
            self::CUSTOMERS . '/2' => FakePluginHttp::response(['id' => 2]),
            self::CUSTOMERS => FakePluginHttp::response([$this->remoteCustomer(1, 'Erster'), $this->remoteCustomer(2, 'Zweiter')]),
        ]);

        $result = $this->pushCustomers();

        $this->assertSame([1, 1], [$result['pushed'], $result['failed']]);
        $this->assertStringStartsWith('Erster: ', $result['error']);
    }

    public function test_command_pushes_customers_first_unless_switched_off(): void {
        $this->enable(['push_customers' => false]);
        Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH']);
        $fake = FakePluginHttp::fake([self::TIMES . '*' => $this->page(0, [])]);

        $this->artisan('sendhelp:import')->assertSuccessful();
        $fake->assertNotSent(fn (RequestInterface $r): bool => str_contains((string) $r->getUri(), '/kunden'));

        PluginSetting::query()->where('plugin_id', SendHelpPlugin::ID)->sole()->update(['settings' => ['base_url' => self::BASE, 'api_key' => 'geheim']]);
        $fake = FakePluginHttp::fake([
            self::CUSTOMERS . '/7' => FakePluginHttp::response(['id' => 7]),
            self::CUSTOMERS => FakePluginHttp::response([$this->remoteCustomer(7, 'Muster GmbH')]),
            self::TIMES . '*' => $this->page(0, []),
        ]);

        $this->artisan('sendhelp:import')->assertSuccessful();
        $paths = array_map(fn (array $r): string => $r['request']->getMethod() . ' ' . $r['request']->getUri()->getPath(), $fake->recorded());
        // Ohne Termine im Fenster fragt der Kalender nicht einmal nach den Betreuern.
        $this->assertSame(['GET /api/v1/anbindung/kunden', 'PUT /api/v1/anbindung/kunden/7', 'GET /api/v1/anbindung/zeiten', 'GET /api/v1/anbindung/meldungen', 'GET /api/v1/anbindung/termine'], $paths);
    }

    private const string APPOINTMENTS = self::BASE . '/api/v1/anbindung/fremdtermine';

    /**
     * @param  array<string, mixed>  $extra
     */
    private function event(array $extra = []): Event {
        return Event::factory()->create(array_merge([
            'organization_id' => $this->organization->id, 'title' => 'Umzug Büro', 'responsible_user_id' => $this->owner->id,
            'started_at' => now()->addDays(2)->setTime(9, 0), 'ended_at' => now()->addDays(2)->setTime(11, 30),
        ], $extra));
    }

    /** @return array<string, mixed> */
    private function calendarStubs(): array {
        return [
            self::BASE . '/api/v1/anbindung/betreuer' => FakePluginHttp::response([['id' => 3, 'name' => 'Daniel', 'mail' => 'Daniel@Firma.test'], ['id' => 4, 'name' => 'Ohne', 'mail' => null]]),
            self::APPOINTMENTS . '/*' => FakePluginHttp::response(['fremdId' => 'x']),
        ];
    }

    private function publishCalendar(): array {
        return app(SendHelpCalendarPublishService::class)->publish($this->organization);
    }

    public function test_appointments_of_supporters_are_published_with_customer_and_link(): void {
        $this->enable();
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH']);
        (new SendHelpImportService)->linkCustomer($this->organization, 7, $customer);
        $mine = $this->event(['customer_id' => $customer->id]);
        // Jemand, den SendHelp nicht kennt, und ein privater Termin: beides bleibt hier.
        $this->event(['title' => 'Schulung', 'responsible_user_id' => User::factory()->create(['organization_id' => $this->organization->id])->id]);
        $this->event(['title' => 'Zahnarzt', 'visibility' => EventVisibility::Private]);
        $fake = FakePluginHttp::fake($this->calendarStubs());

        $result = $this->publishCalendar();

        $this->assertSame(['published' => 1, 'deleted' => 0, 'unchanged' => 0, 'failed' => 0], $result);
        $puts = array_values(array_filter($fake->recorded(), fn (array $r): bool => $r['request']->getMethod() === 'PUT'));
        $this->assertCount(1, $puts);
        $this->assertSame('/api/v1/anbindung/fremdtermine/' . rawurlencode($mine->icsUid()), $puts[0]['request']->getUri()->getPath());
        $body = json_decode((string) $puts[0]['request']->getBody(), true);
        $this->assertSame([3, 7, 150, 'Umzug Büro'], [$body['betreuerId'], $body['kundeId'], $body['minuten'], $body['titel']]);
        $this->assertSame($mine->started_at->utc()->format('Y-m-d\TH:i:s\Z'), $body['beginn']);
        $this->assertStringStartsWith('http', (string) $body['adresse']);
        $this->assertStringNotContainsString('Zahnarzt', json_encode(array_map(fn (array $r): string => (string) $r['request']->getBody(), $fake->recorded())));
    }

    public function test_unchanged_appointment_is_skipped_changed_is_updated_and_cancelled_is_removed(): void {
        $this->enable();
        $event = $this->event();
        $fake = FakePluginHttp::fake($this->calendarStubs());

        $this->publishCalendar();
        $this->assertSame(['published' => 0, 'deleted' => 0, 'unchanged' => 1, 'failed' => 0], $this->publishCalendar());

        $event->update(['title' => 'Umzug Büro, zweiter Teil']);
        $this->assertSame(1, $this->publishCalendar()['published']);

        // Der Verantwortliche wechselt zu jemandem, den SendHelp nicht kennt: Dort verschwindet der Termin.
        $event->update(['responsible_user_id' => User::factory()->create(['organization_id' => $this->organization->id])->id]);
        $this->assertSame(1, $this->publishCalendar()['deleted']);
        $fake->assertSent(fn (RequestInterface $r): bool => $r->getMethod() === 'DELETE' && str_ends_with($r->getUri()->getPath(), rawurlencode($event->icsUid())));
        $this->assertSame(0, ExternalReference::query()->where('plugin_id', SendHelpPlugin::ID)->where('external_type', 'calendar_event')->count());
    }

    public function test_deleted_appointment_is_removed_and_a_failure_is_retried(): void {
        $this->enable();
        $event = $this->event();
        FakePluginHttp::fake($this->calendarStubs());
        $this->publishCalendar();

        $event->delete();
        FakePluginHttp::fake([self::APPOINTMENTS . '/*' => FakePluginHttp::response(['fehler' => 'kaputt'], 500)] + $this->calendarStubs());
        $this->event(['title' => 'Damit die Betreuer gefragt werden']);
        $failed = $this->publishCalendar();
        $this->assertGreaterThan(0, $failed['failed']);
        $this->assertSame(0, $failed['deleted']);

        FakePluginHttp::fake($this->calendarStubs());
        $this->assertSame(1, $this->publishCalendar()['deleted']);
    }

    public function test_calendar_stays_here_when_switched_off(): void {
        $this->enable(['publish_calendar' => false]);
        $this->event();
        $fake = FakePluginHttp::fake($this->calendarStubs());

        $this->assertSame(['published' => 0, 'deleted' => 0, 'unchanged' => 0, 'failed' => 0], $this->publishCalendar());
        $fake->assertNothingSent();
    }

    public function test_sync_on_demand_runs_the_enabled_parts_and_keeps_the_result_for_the_page(): void {
        $this->enable(['import_reports' => false]);
        $project = $this->project();
        $fake = FakePluginHttp::fake([
            self::CUSTOMERS => FakePluginHttp::response([$this->remoteCustomer(7, 'Muster GmbH')]),
            self::CUSTOMERS . '/7' => FakePluginHttp::response(['id' => 7]),
            self::TIMES . '/uebernommen' => FakePluginHttp::response(['uebernommen' => 1]),
            self::TIMES . '*' => $this->page(1, [$this->row('aaaa', 1)]),
            self::BASE . '/api/v1/anbindung/termine*' => FakePluginHttp::response(['stand' => 0, 'weitere' => false, 'termine' => []]),
        ]);

        $response = $this->actingAs($this->orgAdmin())->from(route('admin.sendhelp.index'))->post(route('admin.sendhelp.sync'));

        $response->assertRedirect(route('admin.sendhelp.index'))->assertSessionHasNoErrors()->assertSessionHas('status');
        $result = session('sendhelp_result');
        $this->assertSame(['customers', 'times', 'published', 'appointments'], array_keys($result));
        $this->assertSame([1, 1], [$result['customers']['pushed'], $result['times']['created']]);
        $this->assertSame(1, TimeEntry::query()->where('project_id', $project->id)->count());
        // Der abgeschaltete Teil wird nicht gefragt.
        $fake->assertNotSent(fn (RequestInterface $r): bool => str_contains((string) $r->getUri(), '/meldungen'));
    }

    public function test_sync_on_demand_reports_an_error_and_is_for_admins_only(): void {
        $this->enable();
        FakePluginHttp::fake([self::BASE . '/*' => FakePluginHttp::response(['fehler' => 'Der Schlüssel ist ungültig oder gesperrt.'], 401)]);

        $this->actingAs($this->orgAdmin())->from(route('admin.sendhelp.index'))->post(route('admin.sendhelp.sync'))
            ->assertRedirect(route('admin.sendhelp.index'))
            ->assertSessionHasErrors('api');

        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($user)->post(route('admin.sendhelp.sync'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.sendhelp.index'))->assertForbidden();
    }

    public function test_admin_page_shows_the_parts_and_the_last_run(): void {
        $this->enable(['import_reports' => false]);
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH']);
        (new SendHelpImportService)->linkCustomer($this->organization, 7, $customer);
        $admin = $this->orgAdmin();

        $this->actingAs($admin)->get(route('admin.sendhelp.index'))
            ->assertOk()
            ->assertSee('Jetzt abgleichen')
            ->assertSee('Meldungen als Aufgaben')
            ->assertSee('Verknüpfte Kunden: 1')
            ->assertDontSee('Letzter Lauf:');

        $this->actingAs($admin)->withSession(['sendhelp_result' => ['times' => ['created' => 1, 'skipped' => 0], 'customers' => ['pushed' => 2, 'unlinked' => 0]]])
            ->get(route('admin.sendhelp.index'))
            ->assertOk()
            ->assertSee('1 angelegt')
            ->assertSee('2 übertragen');
    }

    public function test_command_runs_the_import_for_the_organization(): void {
        $this->enable();
        $project = $this->project();
        FakePluginHttp::fake([
            self::TIMES . '/uebernommen' => FakePluginHttp::response(['uebernommen' => 1]),
            self::TIMES . '*' => $this->page(1, [$this->row('aaaa', 1)]),
        ]);

        $this->artisan('sendhelp:import')->assertSuccessful();

        $this->assertSame(1, TimeEntry::query()->where('project_id', $project->id)->count());
    }
}
