<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PerDiemLocalDayTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Expense;

use App\Enums\Expense\{PerDiemDayKind, PerDiemTripStatus};
use App\Models\Platform\User;
use App\Models\Travel\{PerDiemDay, PerDiemTrip, TravelLog};
use App\Services\Expense\{PerDiemCalculator, PerDiemEligibilityChecker, PerDiemTripService};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Database\Seeders\PerDiemRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Verpflegungspauschale nach Ortstag und vergangenen Stunden (MVP-1960). Sätze Deutschland: Teiltag 14 Euro, voller Tag
 * 28 Euro. Alle Zeiten sind Ortszeit Berlin.
 */
final class PerDiemLocalDayTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-01 10:00:00');
        $this->seed(PerDiemRateSeeder::class);
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
    }

    /** @return array<string, array{0: string, 1: string, 2: list<string>, 3: float}> */
    public static function trips(): array {
        $single = PerDiemDayKind::SingleDay->value;
        $full = PerDiemDayKind::FullDay->value;
        $out = PerDiemDayKind::DepartureDay->value;
        $back = PerDiemDayKind::ReturnDay->value;

        return [
            'genau 8 Stunden' => ['2027-07-12 08:00', '2027-07-12 16:00', [], 0.0],
            '8 Stunden und eine Minute' => ['2027-07-12 08:00', '2027-07-12 16:01', [$single], 14.0],
            'ein Tag ab 00:30 Uhr, Sommer' => ['2027-07-12 00:30', '2027-07-12 09:30', [$single], 14.0],
            'ein Tag ab 00:30 Uhr, Winter' => ['2028-01-10 00:30', '2028-01-10 09:30', [$single], 14.0],
            'bis 23:59 Uhr' => ['2027-07-12 15:00', '2027-07-12 23:59', [$single], 14.0],
            'bis Mitternacht: der neue Tag zählt nicht' => ['2027-07-12 15:00', '2027-07-13 00:00', [$single], 14.0],
            'bis Mitternacht, genau 8 Stunden' => ['2027-07-12 16:00', '2027-07-13 00:00', [], 0.0],
            'eine Minute nach Mitternacht' => ['2027-07-12 15:00', '2027-07-13 00:01', [$out, $back], 28.0],
            '24 Stunden über zwei Tage' => ['2027-07-12 08:00', '2027-07-13 08:00', [$out, $back], 28.0],
            '0 bis 24 Uhr' => ['2027-07-12 00:00', '2027-07-13 00:00', [$full], 28.0],
            'drei Tage' => ['2027-07-12 08:00', '2027-07-14 18:00', [$out, $full, $back], 56.0],
            'drei Tage, Rückkehr um Mitternacht' => ['2027-07-12 08:00', '2027-07-15 00:00', [$out, $full, $full], 70.0],
            'drei Tage, Abreise um Mitternacht' => ['2027-07-12 00:00', '2027-07-14 18:00', [$full, $full, $back], 70.0],
            'über den Jahreswechsel' => ['2027-12-31 23:30', '2028-01-01 00:30', [$out, $back], 28.0],
            // 28.03.2027: 2 Uhr wird 3 Uhr. 00:00 bis 08:30 Uhr sind 7,5 Stunden.
            'Umstellung im Frühjahr, 7,5 Stunden' => ['2027-03-28 00:00', '2027-03-28 08:30', [], 0.0],
            'Umstellung im Frühjahr, 8,5 Stunden' => ['2027-03-28 00:00', '2027-03-28 09:30', [$single], 14.0],
            // 31.10.2027: 3 Uhr wird 2 Uhr. 00:00 bis 08:00 Uhr sind 9 Stunden.
            'Umstellung im Herbst, 9 Stunden' => ['2027-10-31 00:00', '2027-10-31 08:00', [$single], 14.0],
            'Umstellung im Herbst, voller Tag' => ['2027-10-30 08:00', '2027-11-01 18:00', [$out, $full, $back], 56.0],
        ];
    }

    /** MVP-1961: Wer eine Reise verlängert, behält die eingetragenen Mahlzeiten — sonst würde zu viel gezahlt. */
    public function test_editing_a_trip_keeps_the_meals(): void {
        $trip = $this->trip('2027-07-12 08:00', '2027-07-13 18:00');
        $trip->save();
        $service = app(\App\Services\Expense\PerDiemTripService::class);
        $service->rebuildDays($trip);
        $service->updateDay($trip->days()->orderBy('date')->firstOrFail(), ['meal_dinner' => true, 'notes' => 'Einladung']);

        $service->update($trip->refresh(), ['ended_at' => \Carbon\CarbonImmutable::parse('2027-07-14 18:00', 'Europe/Berlin')->utc()]);

        $days = $trip->days()->orderBy('date')->get();
        $this->assertSame([[true, 'Einladung'], [false, null], [false, null]], $days->map(static fn ($day): array => [(bool) $day->meal_dinner, $day->notes])->all());
        // Abreisetag 14 Euro, Abendessen gestellt: Kürzung 11,20 Euro.
        $this->assertSame('2.80', $days[0]->amount?->getAmount());
    }

    /** @param list<string> $kinds */
    #[DataProvider('trips')]
    public function test_days_and_amount(string $from, string $to, array $kinds, float $amount): void {
        $days = app(PerDiemCalculator::class)->buildDays($this->trip($from, $to));

        $this->assertSame($kinds, array_map(static fn (PerDiemDay $d): string => $d->kind->value, $days));
        $this->assertEqualsWithDelta($amount, array_sum(array_map(static fn (PerDiemDay $d): float => $d->amount?->toFloat() ?? 0.0, $days)), 0.001);
        if ($days !== []) {
            $this->assertSame(substr($from, 0, 10), CarbonImmutable::parse($days[0]->date)->toDateString());
        }
    }

    /** Es zählt die reisende Person; wer rechnet oder zusieht, ändert nichts. */
    public function test_the_zone_of_the_traveller_counts(): void {
        $trip = $this->trip('2027-07-12 00:30', '2027-07-12 09:30');
        $admin = $this->orgAdmin();
        $admin->setPreference('timezone', 'America/New_York');
        $this->actingAs($admin);
        Tz::within('Asia/Tokyo', fn () => $this->assertCount(1, app(PerDiemCalculator::class)->buildDays($trip->fresh())));

        // Die Person arbeitet in New York: 08:00 bis 23:30 Uhr dort ist ein Tag, in Berlin wären es zwei.
        $this->user->setPreference('timezone', 'America/New_York');
        $days = app(PerDiemCalculator::class)->buildDays($this->trip('2027-07-12 08:00', '2027-07-12 23:30', 'America/New_York'));
        $this->assertCount(1, $days);
    }

    /** Fahrtenbuch führt Ortszeit: 08:00 Uhr bleibt 08:00 Uhr, ein Tag bleibt ein Tag. */
    public function test_a_trip_from_the_logbook_keeps_its_times(): void {
        foreach (['2027-07-12' => '06:00:00', '2028-01-10' => '07:00:00'] as $day => $utc) {
            $trip = $this->fromLog($day, $day . ' 08:00:00', $day . ' 23:30:00');
            $this->assertSame("{$day} {$utc}", $trip->started_at->format('Y-m-d H:i:s'));
            $this->assertSame(['08:00', '23:30'], [$trip->started_at->copy()->setTimezone('Europe/Berlin')->format('H:i'), $trip->ended_at->copy()->setTimezone('Europe/Berlin')->format('H:i')]);
            $this->assertCount(1, $trip->days);
            $this->assertSame('14.00', $trip->totalAmount());
        }

        // Ohne Uhrzeiten gilt der Tag der Fahrt; bisher wurden daraus zwei Tage und 28 Euro.
        $trip = $this->fromLog('2027-07-12', null, null);
        $this->assertSame(['2027-07-12'], $trip->days->map(static fn (PerDiemDay $d): string => CarbonImmutable::parse($d->date)->toDateString())->all());
        $this->assertSame('14.00', $trip->totalAmount());
    }

    /** Die Auslage trägt den ersten Reisetag, auch nachts und von einem Betrachter in anderer Zeitzone. */
    public function test_the_expense_carries_the_first_day(): void {
        $service = app(PerDiemTripService::class);
        $trip = $this->trip('2028-01-10 00:30', '2028-01-10 09:30');
        $service->rebuildDays($trip);
        $expense = Tz::within('America/New_York', fn () => $service->convertToExpense($trip->fresh()));
        $this->assertSame('2028-01-10', $expense->date->toDateString());
        $this->assertSame('14.00', number_format((float) (string) $expense->amount_gross->toFloat(), 2, '.', ''));
    }

    /** Eingereichte Reisen bleiben, wie sie sind — auch für Administratoren. */
    public function test_a_submitted_trip_stays_unchanged(): void {
        $service = app(PerDiemTripService::class);
        $trip = $this->trip('2027-07-12 08:00', '2027-07-14 18:00');
        $service->rebuildDays($trip);
        $service->convertToExpense($trip->fresh());
        $trip = $trip->fresh();
        $this->assertSame(PerDiemTripStatus::Converted, $trip->status);

        foreach ([
            fn () => $service->update($trip, ['ended_at' => '2027-07-20 16:00:00']),
            fn () => $service->updateDay($trip->days()->firstOrFail(), ['meal_lunch' => true]),
        ] as $change) {
            try {
                $change();
                $this->fail('Die Änderung hätte abgewiesen werden müssen.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('status', $e->errors());
            }
        }
        $this->assertSame('56.00', $trip->fresh()->load('days')->totalAmount());
        $this->assertSame('2027-07-14 16:00:00', $trip->fresh()->ended_at->format('Y-m-d H:i:s'));
    }

    /** Dreimonatsfrist: Unterbrechung und Vorreisen nach Kalendertagen der Person. */
    public function test_the_interruption_counts_local_days(): void {
        $check = function (string $from, string $to): int {
            $trip = $this->trip($from, $to);
            $days = app(PerDiemEligibilityChecker::class)->check($trip)['used_days'];
            $trip->delete();

            return $days;
        };
        $first = $this->trip('2027-05-31 08:00', '2027-06-02 00:30');
        app(PerDiemTripService::class)->rebuildDays($first);
        $this->assertCount(3, $first->fresh()->days);

        // Ende am 02.06. um 00:30 Uhr (in UTC noch der 01.06.): bis zum 29.06. sind es 27 Tage, bis zum 30.06. sind es 28.
        $this->assertSame(3, $check('2027-06-29 00:30', '2027-06-29 10:00'));
        $this->assertSame(0, $check('2027-06-30 00:30', '2027-06-30 10:00'));
    }

    private function fromLog(string $day, ?string $from, ?string $to): PerDiemTrip {
        $log = TravelLog::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'date' => $day, 'started_at' => $from, 'ended_at' => $to, 'to_address' => 'Musterstadt']);

        return app(PerDiemTripService::class)->createFromTravelLog($log->fresh());
    }

    private function trip(string $from, string $to, string $zone = 'Europe/Berlin'): PerDiemTrip {
        return PerDiemTrip::create([
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'country' => 'DE', 'purpose' => 'Montage', 'location' => 'Musterstadt', 'workplace_key' => 'musterstadt',
            'status' => PerDiemTripStatus::Draft->value,
            'started_at' => CarbonImmutable::parse($from, $zone)->utc(), 'ended_at' => CarbonImmutable::parse($to, $zone)->utc(),
        ])->fresh();
    }
}
