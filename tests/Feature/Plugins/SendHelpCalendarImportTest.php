<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpCalendarImportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Models\Calendar\Event;
use App\Models\Customer\Customer;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Platform\{PluginSetting, User};
use App\Plugins\SendHelp\SendHelpPlugin;
use App\Plugins\SendHelp\Services\{SendHelpCalendarImportService, SendHelpCalendarPublishService, SendHelpImportService};
use App\Services\Integration\InboxActionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * SendHelp: Termine von dort als Vorschläge im Integrations-Eingang —
 * annehmen, Änderungen und Absagen nachziehen, nichts zurückschicken.
 */
class SendHelpCalendarImportTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string BASE = 'https://hilfe.test';

    private const string APPOINTMENTS = self::BASE . '/api/v1/anbindung/termine';

    private User $owner;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $this->owner = User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'daniel@firma.test']);
        $this->organization->forceFill(['owner_id' => $this->owner->id])->save();
        $this->actingAs($this->owner);
        PluginSetting::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => SendHelpPlugin::ID,
            'enabled' => true,
            'settings' => ['base_url' => self::BASE, 'api_key' => 'geheim'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function row(string $id, int $stand, CarbonImmutable $start, array $extra = []): array {
        return array_merge([
            'kennung' => $id, 'stand' => $stand, 'geloescht' => false, 'kundeId' => 7, 'kunde' => 'Muster GmbH', 'kundeFremdId' => null,
            'betreuerId' => 1, 'betreuer' => 'Daniel', 'betreuerMail' => 'daniel@firma.test', 'beginn' => $start->utc()->format('Y-m-d\TH:i:s\Z'),
            'minuten' => 90, 'art' => 'vorOrt', 'titel' => 'Server tauschen', 'notiz' => 'Schlüssel mitnehmen', 'erledigt' => false,
            'wiederkehrend' => false, 'meldungId' => null, 'adresse' => self::BASE . '/termin/5',
        ], $extra);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function serve(array $rows, int $stand = 9): FakePluginHttp {
        return FakePluginHttp::fake([self::APPOINTMENTS . '*' => FakePluginHttp::response(['stand' => $stand, 'weitere' => false, 'termine' => $rows])]);
    }

    /** @return array{proposals: int, conflicts: int, deleted: int, error?: string} */
    private function fetch(): array {
        return app(SendHelpCalendarImportService::class)->run($this->organization);
    }

    private function open(): \Illuminate\Database\Eloquent\Collection {
        return IntegrationInboxItem::query()->where('plugin_id', SendHelpPlugin::ID)->where('status', IntegrationInboxStatus::Open)->get();
    }

    public function test_appointments_in_the_window_become_proposals_and_accepting_creates_the_event(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH']);
        (new SendHelpImportService)->linkCustomer($this->organization, 7, $customer);
        $start = CarbonImmutable::now()->addDays(3)->setTime(9, 0);
        $this->serve([
            $this->row('aaaa', 1, $start),
            // Wiederkehrende stehen ein Jahr im Voraus da: erst kurz vorher ein Vorschlag.
            $this->row('bbbb', 2, $start->addDays(60)),
            $this->row('cccc', 3, $start->subDays(30)),
        ]);

        $this->assertSame(['proposals' => 1, 'conflicts' => 0, 'deleted' => 0], $this->fetch());
        $this->assertSame(['proposals' => 0, 'conflicts' => 0, 'deleted' => 0], $this->fetch());

        $item = $this->open()->sole();
        $this->assertSame(['Muster GmbH: Server tauschen', 'aaaa', 'SendHelp'], [$item->display_title, $item->external_id, $item->display_subtitle]);

        $event = app(InboxActionService::class)->createFromItem($item);

        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame(['Muster GmbH: Server tauschen', 'Schlüssel mitnehmen', $this->owner->id, $customer->id],
            [$event->title, $event->description, $event->responsible_user_id, $event->customer_id]);
        $this->assertSame([$start->utc()->toDateTimeString(), 90], [$event->started_at->utc()->toDateTimeString(), (int) $event->started_at->diffInMinutes($event->ended_at)]);
        $this->assertSame(0, $this->open()->count());
        // Der angenommene Termin ist kein neuer Vorschlag und, unverändert, kein Konflikt.
        $this->assertSame(['proposals' => 0, 'conflicts' => 0, 'deleted' => 0], $this->fetch());
    }

    public function test_an_open_proposal_follows_changes_and_disappears_when_cancelled(): void {
        $start = CarbonImmutable::now()->addDays(3)->setTime(9, 0);
        $this->serve([$this->row('aaaa', 1, $start)]);
        $this->fetch();

        $this->serve([$this->row('aaaa', 2, $start->addHours(2), ['titel' => 'Server und USV'])]);
        $this->assertSame(0, $this->fetch()['proposals']);
        $item = $this->open()->sole();
        $this->assertSame('Muster GmbH: Server und USV', $item->display_title);
        $this->assertSame($start->addHours(2)->utc()->toIso8601String(), $item->remote_snapshot['start']);

        $this->serve([['kennung' => 'aaaa', 'stand' => 3, 'geloescht' => true]]);
        $this->assertSame(['proposals' => 0, 'conflicts' => 0, 'deleted' => 0], $this->fetch());
        $this->assertSame(0, $this->open()->count());
    }

    public function test_an_accepted_appointment_reports_a_change_once_and_a_cancellation(): void {
        $start = CarbonImmutable::now()->addDays(3)->setTime(9, 0);
        $this->serve([$this->row('aaaa', 1, $start)]);
        $this->fetch();
        $event = app(InboxActionService::class)->createFromItem($this->open()->sole());

        // Wer den Termin hier ändert, hat keinen Konflikt ausgelöst.
        $event->update(['title' => 'Hier umbenannt']);
        $this->assertSame(0, $this->fetch()['conflicts']);

        $this->serve([$this->row('aaaa', 2, $start->addDay())]);
        $this->assertSame(1, $this->fetch()['conflicts']);
        $this->assertSame(0, $this->fetch()['conflicts']);
        $conflict = $this->open()->sole();
        $this->assertSame([IntegrationInboxItem::CASE_CONFLICT, $event->id], [$conflict->case_type, $conflict->referenceable_id]);

        $this->serve([['kennung' => 'aaaa', 'stand' => 3, 'geloescht' => true]]);
        $this->assertSame(1, $this->fetch()['deleted']);
        $this->assertSame(0, $this->fetch()['deleted']);
        // Der Konflikt über den alten Stand hat sich mit der Absage erledigt, es bleibt der Hinweis.
        $this->assertSame(['calendar-deleted:aaaa'], $this->open()->pluck('dedupe_key')->all());
        $this->assertNotNull($event->fresh());
    }

    public function test_an_accepted_appointment_is_not_sent_back_to_sendhelp(): void {
        $start = CarbonImmutable::now()->addDays(3)->setTime(9, 0);
        $this->serve([$this->row('aaaa', 1, $start)]);
        $this->fetch();
        app(InboxActionService::class)->createFromItem($this->open()->sole());
        // Ein eigener Termin desselben Betreuers geht dagegen hinüber.
        $own = Event::factory()->create([
            'organization_id' => $this->organization->id, 'title' => 'Eigener', 'responsible_user_id' => $this->owner->id,
            'started_at' => $start->addDay(), 'ended_at' => $start->addDay()->addHour(),
        ]);
        $fake = FakePluginHttp::fake([
            self::BASE . '/api/v1/anbindung/betreuer' => FakePluginHttp::response([['id' => 3, 'name' => 'Daniel', 'mail' => 'daniel@firma.test']]),
            self::BASE . '/api/v1/anbindung/fremdtermine/*' => FakePluginHttp::response(['fremdId' => 'x']),
        ]);

        $result = app(SendHelpCalendarPublishService::class)->publish($this->organization);

        $this->assertSame(['published' => 1, 'deleted' => 0, 'unchanged' => 0, 'failed' => 0], $result);
        $writes = array_values(array_filter($fake->recorded(), fn (array $r): bool => $r['request']->getMethod() !== 'GET'));
        $this->assertCount(1, $writes);
        $this->assertStringEndsWith(rawurlencode($own->icsUid()), $writes[0]['request']->getUri()->getPath());
    }

    public function test_all_pages_are_read_and_a_failed_request_decides_nothing(): void {
        $start = CarbonImmutable::now()->addDays(3)->setTime(9, 0);
        $fake = FakePluginHttp::fake([
            self::APPOINTMENTS . '?seit=0' => FakePluginHttp::response(['stand' => 1, 'weitere' => true, 'termine' => [$this->row('aaaa', 1, $start)]]),
            self::APPOINTMENTS . '?seit=1' => FakePluginHttp::response(['stand' => 2, 'weitere' => false, 'termine' => [$this->row('bbbb', 2, $start->addDay())]]),
        ]);
        $this->assertSame(2, $this->fetch()['proposals']);
        $fake->assertSent(fn (RequestInterface $r): bool => str_contains((string) $r->getUri(), 'seit=1'));

        FakePluginHttp::fake([
            self::APPOINTMENTS . '?seit=0' => FakePluginHttp::response(['stand' => 1, 'weitere' => true, 'termine' => [['kennung' => 'aaaa', 'stand' => 3, 'geloescht' => true]]]),
            self::APPOINTMENTS . '?seit=1' => FakePluginHttp::response(['fehler' => 'kaputt'], 500),
        ]);
        $this->assertArrayHasKey('error', $this->fetch());
        $this->assertSame(2, $this->open()->count());
    }

    public function test_nothing_is_requested_when_switched_off(): void {
        PluginSetting::query()->where('plugin_id', SendHelpPlugin::ID)->sole()->update(['settings' => ['base_url' => self::BASE, 'api_key' => 'geheim', 'import_calendar' => false]]);
        $fake = $this->serve([$this->row('aaaa', 1, CarbonImmutable::now()->addDays(3))]);

        $this->assertSame(['proposals' => 0, 'conflicts' => 0, 'deleted' => 0], $this->fetch());
        $fake->assertNothingSent();
    }
}
