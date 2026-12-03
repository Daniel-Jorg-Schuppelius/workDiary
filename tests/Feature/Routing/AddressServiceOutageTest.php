<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressServiceOutageTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Routing;

use App\Enums\Diary\Mode;
use App\Jobs\Diary\ResolveEntryCoordinates;
use App\Jobs\Routing\ResolveTourCoordinates;
use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, Tour};
use App\Models\Facility\Site;
use App\Models\Platform\User;
use App\Services\Routing\{OsrmRouter, RoutingException, TourService};
use App\Services\Support\Geo\{GeocoderUnavailableException, NominatimGeocoder, ServiceOutage};
use App\Support\Sqid;
use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Queue};
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/** MVP-1954: kein Formular wartet auf einen ausgefallenen Karten-Dienst; fehlende Koordinaten kommen nach dem Speichern. */
class AddressServiceOutageTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->travelTo(CarbonImmutable::parse('2030-03-13 12:00:00'));
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        config()->set('routing.nominatim.base_url', 'http://nominatim.test');
        config()->set('routing.nominatim.rate_limit_per_sec', 1000);
        config()->set('routing.osrm.base_url', 'http://osrm.test');
    }

    private function unreachable(): FakePluginHttp {
        $refuse = static fn (RequestInterface $request) => throw new ConnectException('connection refused', $request);

        return FakePluginHttp::fake(['http://nominatim.test/*' => $refuse, 'http://osrm.test/*' => $refuse]);
    }

    private function found(): FakePluginHttp {
        return FakePluginHttp::fake(['http://nominatim.test/*' => FakePluginHttp::response([['lat' => '52.5', 'lon' => '13.4', 'display_name' => 'Musterstadt']])]);
    }

    public function test_a_form_asks_once_and_then_skips_the_dead_service(): void {
        $fake = $this->unreachable();

        $this->actingAs($this->admin)->postJson(route('api.internal.geocode'), ['query' => 'Musterweg 1, Musterstadt'])
            ->assertStatus(503)
            ->assertJsonPath('error', 'geocoder_unavailable')
            ->assertJsonPath('message', __('errors.geocoder_unavailable'))
            ->assertDontSee('nominatim.test');
        $fake->assertSentCount(1);

        $this->actingAs($this->admin)->postJson(route('api.internal.geocode'), ['query' => 'Anderer Weg 2, Musterstadt'])->assertStatus(503);
        $fake->assertSentCount(1);

        // Nach Ablauf des Merkers wird wieder gefragt.
        $this->travel(ServiceOutage::SECONDS + 1)->seconds();
        $this->actingAs($this->admin)->postJson(route('api.internal.geocode'), ['query' => 'Musterweg 1, Musterstadt'])->assertStatus(503);
        $fake->assertSentCount(2);
    }

    public function test_the_marker_is_a_scalar_and_bound_to_the_service_address(): void {
        ServiceOutage::mark('nominatim', 'http://nominatim.test/');

        $this->assertTrue(ServiceOutage::active('nominatim', 'http://Nominatim.test'));
        $this->assertFalse(ServiceOutage::active('nominatim', 'http://andere.test'));
        $this->assertFalse(ServiceOutage::active('osrm', 'http://nominatim.test'));
    }

    public function test_forms_use_a_short_time_limit_and_jobs_the_configured_one(): void {
        config()->set('routing.nominatim.timeout', 8);
        $fake = $this->found();
        $geocoder = app(NominatimGeocoder::class);
        $geocoder->geocode('Eins');
        $geocoder->geocode('Zwei', background: true);

        $options = array_column($fake->recorded(), 'options');
        $this->assertSame(NominatimGeocoder::INTERACTIVE_SECONDS, (float) $options[0]['timeout']);
        $this->assertSame(NominatimGeocoder::CONNECT_SECONDS, (float) $options[0]['connect_timeout']);
        $this->assertSame(8.0, (float) $options[1]['timeout']);
    }

    public function test_a_gateway_error_marks_the_service_but_an_empty_result_does_not(): void {
        FakePluginHttp::fake(['http://nominatim.test/*' => FakePluginHttp::response([])]);
        $this->assertNull(app(NominatimGeocoder::class)->geocode('Nirgendwo'));
        $this->assertFalse(ServiceOutage::active('nominatim', 'http://nominatim.test'));

        FakePluginHttp::fake(['http://nominatim.test/*' => FakePluginHttp::response('', 503)]);
        $this->app->forgetScopedInstances();
        try {
            app(NominatimGeocoder::class)->geocode('Musterstadt');
            $this->fail('Der Ausfall muss gemeldet werden.');
        } catch (GeocoderUnavailableException) {
            $this->assertTrue(ServiceOutage::active('nominatim', 'http://nominatim.test'));
        }
    }

    public function test_tour_planning_asks_a_dead_router_only_once(): void {
        $fake = $this->unreachable();
        $router = app(OsrmRouter::class);
        foreach (range(1, 3) as $ignored) {
            try {
                $router->table([[13.0, 52.0], [13.1, 52.1]]);
                $this->fail('Ohne Router muss die Planung die Luftlinie nehmen.');
            } catch (RoutingException) {
            }
        }
        $fake->assertSentCount(1);
    }

    public function test_saving_an_order_never_asks_the_service_and_queues_the_lookup(): void {
        config()->set('queue.default', 'database');
        Queue::fake([ResolveEntryCoordinates::class]);
        $fake = $this->unreachable();

        $this->actingAs($this->admin)->post(route('diary.store'), $this->orderPayload())->assertSessionHasNoErrors();

        $entry = DiaryEntry::query()->firstOrFail();
        Queue::assertPushed(ResolveEntryCoordinates::class, static fn (ResolveEntryCoordinates $job): bool => $job->entryId === (int) $entry->id);
        $fake->assertNothingSent();

        $this->actingAs($this->admin)->put(route('diary.update', $entry), $this->orderPayload(['address_lat' => '52.1', 'address_lng' => '13.1']))->assertSessionHasNoErrors();
        Queue::assertPushed(ResolveEntryCoordinates::class, 1);
    }

    public function test_without_a_queue_saving_neither_asks_nor_queues(): void {
        config()->set('queue.default', 'sync');
        $fake = $this->unreachable();

        $this->actingAs($this->admin)->post(route('diary.store'), $this->orderPayload())->assertSessionHasNoErrors();

        $this->assertDatabaseCount('diary_entries', 1);
        $fake->assertNothingSent();
    }

    public function test_the_job_fills_in_the_coordinates_of_the_saved_address(): void {
        $entry = $this->entry();
        $updatedAt = (string) $entry->updated_at;
        $this->travel(5)->minutes();
        $this->found();

        (new ResolveEntryCoordinates((int) $entry->id))->handle();

        $entry->refresh();
        $this->assertSame(['52.5000000', '13.4000000'], [(string) $entry->address_lat, (string) $entry->address_lng]);
        $this->assertSame($updatedAt, (string) $entry->updated_at);
    }

    public function test_the_job_leaves_a_changed_address_alone(): void {
        $entry = $this->entry();
        FakePluginHttp::fake(['http://nominatim.test/*' => function () use ($entry) {
            DiaryEntry::query()->whereKey($entry->id)->update(['address_line' => 'Neuer Weg 9']);

            return FakePluginHttp::response([['lat' => '52.5', 'lon' => '13.4']]);
        }]);

        (new ResolveEntryCoordinates((int) $entry->id))->handle();

        $this->assertNull($entry->refresh()->address_lat);
    }

    public function test_the_job_tries_again_and_ends_quietly_after_the_last_attempt(): void {
        $entry = $this->entry();
        $this->unreachable();

        $job = (new ResolveEntryCoordinates((int) $entry->id))->withFakeQueueInteractions();
        $job->handle();
        $job->assertReleased(90);
        $this->assertGreaterThan(ServiceOutage::SECONDS, 90);

        $last = (new ResolveEntryCoordinates((int) $entry->id))->withFakeQueueInteractions();
        $last->job->attempts = $last->tries;
        $last->handle();
        $last->assertNotReleased();
        $last->assertNotFailed();
    }

    public function test_tour_anchors_are_filled_in_after_saving(): void {
        config()->set('queue.default', 'database');
        Queue::fake([ResolveTourCoordinates::class]);
        $tour = app(TourService::class)->createDraft($this->admin, CarbonImmutable::parse('2030-03-14'));

        $this->actingAs($this->admin)->put(route('tours.update', $tour), [
            'user_id' => Sqid::encode(User::class, (int) $this->admin->id),
            'tour_date' => '2030-03-14',
            'start_address' => 'Musterweg 1, Musterstadt',
            'start_lat' => '', 'start_lng' => '',
        ])->assertSessionHasNoErrors();
        Queue::assertPushed(ResolveTourCoordinates::class, 1);

        $this->found();
        (new ResolveTourCoordinates((int) $tour->id))->handle();

        $tour->refresh();
        $this->assertSame(['52.5000000', '13.4000000', null], [(string) $tour->start_lat, (string) $tour->start_lng, $tour->end_lat]);
        $this->assertSame((int) $this->organization->id, (new ResolveTourCoordinates((int) $tour->id))->organizationId());
    }

    /** Das Formular sendet die Adressfelder immer mit; sie dürfen die gewählte Betriebsstätte nicht verdrängen. */
    public function test_the_chosen_site_wins_over_the_empty_address_fields_of_the_form(): void {
        $site = Site::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Werkhof', 'geo_lat' => 52.6, 'geo_lng' => 13.05]);
        $tour = app(TourService::class)->createDraft($this->admin, CarbonImmutable::parse('2030-03-14'));

        $this->actingAs($this->admin)->put(route('tours.update', $tour), [
            'user_id' => Sqid::encode(User::class, (int) $this->admin->id),
            'tour_date' => '2030-03-14',
            'start_site_id' => $site->sqid,
            'start_address' => '', 'start_lat' => '', 'start_lng' => '',
        ])->assertSessionHasNoErrors();

        $this->assertSame('52.6000000', (string) Tour::query()->findOrFail($tour->id)->start_lat);
    }

    public function test_the_backfill_command_stops_at_a_dead_service(): void {
        $fake = $this->unreachable();
        Customer::factory()->count(3)->create(['organization_id' => $this->organization->id, 'address_street' => 'Musterweg 1', 'address_lat' => null, 'address_lng' => null]);

        $this->artisan('geocode:customers')->expectsOutputToContain('Processed: 1')->assertSuccessful();

        // Ein Kunde, drei Versuche des Clients (Hintergrund), dann Schluss.
        $fake->assertSentCount(3);
        $this->assertSame(1, Cache::get('geo-outage:1:nominatim:' . hash('sha256', 'http://nominatim.test')));
    }

    private function entry(): DiaryEntry {
        return DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'address_line' => 'Musterweg 1', 'address_zip' => '12345', 'address_city' => 'Musterstadt', 'address_country' => 'DE',
            'address_lat' => null, 'address_lng' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function orderPayload(array $overrides = []): array {
        $type = EntryType::query()->where('organization_id', $this->organization->id)->where('slug', 'einsatz')->first()
            ?? EntryType::factory()->service()->create(['organization_id' => $this->organization->id, 'slug' => 'einsatz']);
        $customer = Customer::query()->where('organization_id', $this->organization->id)->first()
            ?? Customer::factory()->create(['organization_id' => $this->organization->id]);

        return $overrides + [
            'content' => 'Einsatz beim Kunden',
            'status' => 2,
            'mode' => Mode::Deadline->value,
            'due_date' => '2030-03-20',
            'entry_type_id' => $type->sqid,
            'customer_id' => $customer->sqid,
            'scheduled_for' => '2030-03-18',
            'address_line' => 'Testweg 1',
            'address_zip' => '12345',
            'address_city' => 'Musterstadt',
            'address_country' => 'DE',
            'address_lat' => '',
            'address_lng' => '',
        ];
    }
}
