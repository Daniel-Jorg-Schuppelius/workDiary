<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TravelLogLocalTimeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Travel;

use App\Enums\Location\LocationPendingTripStatus;
use App\Enums\Travel\TravelLogVehicle;
use App\Models\Diary\DiaryEntry;
use App\Models\Location\LocationPendingTrip;
use App\Models\Platform\User;
use App\Models\Time\TimeEntry;
use App\Models\Travel\TravelLog;
use App\Services\Location\TripMaterializer;
use App\Services\Routing\TourService;
use App\Services\Travel\TravelLogService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Das Fahrtenbuch führt die Ortszeit des Fahrers; Ortung, Tour und Zeiteintrag führen UTC (MVP-1960). */
final class TravelLogLocalTimeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $driver;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-01 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->driver = User::factory()->user()->create(['organization_id' => $this->organization->id, 'home_lat' => 52.5, 'home_lng' => 13.0, 'home_address' => 'Start']);
    }

    /** 22:30 Uhr UTC im Sommer und 23:30 Uhr im Winter sind in Berlin 00:30 Uhr am nächsten Tag. */
    public function test_a_tracked_trip_is_booked_in_local_time(): void {
        foreach (['2027-07-10 22:30:00' => '2027-07-11', '2027-12-31 23:30:00' => '2028-01-01'] as $utc => $day) {
            $start = CarbonImmutable::parse($utc, 'UTC');
            $pending = LocationPendingTrip::query()->create([
                'organization_id' => $this->organization->id, 'user_id' => $this->driver->id, 'from_label' => 'A', 'to_label' => 'B', 'from_lat' => 52.5, 'from_lng' => 13.0, 'to_lat' => 52.6, 'to_lng' => 13.1,
                'started_at' => $start, 'ended_at' => $start->addMinutes(45), 'distance_km' => 12, 'distance_source' => LocationPendingTrip::SOURCE_MATCH, 'point_count' => 3, 'status' => LocationPendingTripStatus::Open,
            ]);
            $log = app(TripMaterializer::class)->confirm($pending, $this->driver, ['vehicle' => TravelLogVehicle::Company->value, 'purpose' => 'Kundenbesuch']);

            $this->assertSame($day, $log->date?->toDateString());
            $this->assertSame(["{$day} 00:30:00", "{$day} 01:15:00"], [$log->getRawOriginal('started_at'), $log->getRawOriginal('ended_at')]);
            $this->assertSame(45, $log->duration_minutes);
            // Der Zeiteintrag liegt wieder genau auf dem georteten Zeitpunkt; bisher zwei Stunden davor.
            $entry = TimeEntry::query()->where('travel_log_id', $log->id)->firstOrFail();
            $this->assertSame($utc, $entry->started_at?->format('Y-m-d H:i:s'));
        }
    }

    public function test_tour_legs_are_booked_in_local_time(): void {
        $service = app(TourService::class);
        $tour = $service->createDraft($this->driver, CarbonImmutable::parse('2027-07-12'));
        $stop = DiaryEntry::factory()->service()->create(['organization_id' => $this->organization->id, 'scheduled_for' => '2027-07-12', 'address_lat' => 52.5, 'address_lng' => 13.1, 'start_at' => '2027-07-12 06:00:00', 'end_at' => '2027-07-12 07:00:00']);
        $service->assignOrders($tour, [$stop->id]);
        $tour->forceFill(['route_legs' => [['from' => 'start', 'to' => (string) $stop->id, 'distance_m' => 10000, 'duration_s' => 900]]])->save();

        $log = $service->materializeToTravelLogs($tour->fresh())[0];
        $this->assertSame(['2027-07-12 07:45:00', '2027-07-12 08:00:00'], [$log->getRawOriginal('started_at'), $log->getRawOriginal('ended_at')]);
        $this->assertSame('2027-07-12 05:45:00', TimeEntry::query()->where('travel_log_id', $log->id)->firstOrFail()->started_at?->format('Y-m-d H:i:s'));
    }

    /** Was der Fahrer eintippt, ist seine Uhrzeit; der Zeiteintrag zeigt sie ihm genauso. */
    public function test_a_typed_trip_uses_the_zone_of_the_driver(): void {
        $this->driver->setPreference('timezone', 'America/New_York');
        $log = $this->log('2027-07-12', '08:00:00', '09:00:00');

        $this->assertSame('2027-07-12 08:00:00', $log->getRawOriginal('started_at'));
        $this->assertSame('2027-07-12 12:00:00', TimeEntry::query()->where('travel_log_id', $log->id)->firstOrFail()->started_at?->format('Y-m-d H:i:s'));
    }

    /** In der Nacht der Umstellung dauert 01:00 bis 04:00 Uhr zwei bzw. vier Stunden; eine festgeschriebene Fahrt behält ihre Dauer. */
    public function test_the_duration_counts_real_minutes(): void {
        $this->assertSame(120, $this->log('2027-03-28', '01:00:00', '04:00:00')->duration_minutes);
        $this->assertSame(240, $this->log('2027-10-31', '01:00:00', '04:00:00')->duration_minutes);

        $log = $this->log('2027-07-12', '08:00:00', '09:00:00');
        TravelLog::query()->whereKey($log->id)->toBase()->update(['duration_minutes' => 77, 'locked_at' => '2027-07-13 00:00:00']);
        $locked = TravelLog::query()->findOrFail($log->id);
        $locked->save();
        $this->assertSame(77, $locked->fresh()?->duration_minutes);
    }

    private function log(string $day, string $from, string $to): TravelLog {
        return app(TravelLogService::class)->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->driver->id, 'date' => $day, 'started_at' => "{$day} {$from}", 'ended_at' => "{$day} {$to}",
            'from_address' => 'A', 'to_address' => 'B', 'distance_km' => 10, 'vehicle' => TravelLogVehicle::Company->value, 'purpose' => 'Kundenbesuch', 'round_trip' => false, 'reimbursable' => true,
        ]);
    }
}
