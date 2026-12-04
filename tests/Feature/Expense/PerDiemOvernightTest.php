<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PerDiemOvernightTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Expense;

use App\Enums\Expense\{PerDiemDayKind, PerDiemTripStatus};
use App\Models\Platform\User;
use App\Models\Travel\{Expense, PerDiemDay, PerDiemTrip, TravelLog};
use App\Services\Expense\PerDiemTripService;
use Carbon\CarbonImmutable;
use Database\Seeders\PerDiemRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Reise mit oder ohne Übernachtung (MVP-1962, § 9 Abs. 4a Satz 3 EStG). Sätze Deutschland: Teiltag 14 Euro, voller Tag
 * 28 Euro. Alle Zeiten sind Ortszeit Berlin.
 */
final class PerDiemOvernightTest extends TestCase {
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

    /** @return array<string, array{0: string, 1: string, 2: list<float>, 3: list<float>}> Beginn, Ende, Beträge ohne und mit Übernachtung */
    public static function trips(): array {
        return [
            '20 bis 6 Uhr: 4 und 6 Stunden' => ['2027-07-12 20:00', '2027-07-13 06:00', [0.0, 14.0], [14.0, 14.0]],
            '22 bis 5 Uhr: 7 Stunden' => ['2027-07-12 22:00', '2027-07-13 05:00', [0.0, 0.0], [14.0, 14.0]],
            'genau 8 Stunden' => ['2027-07-12 20:00', '2027-07-13 04:00', [0.0, 0.0], [14.0, 14.0]],
            '8 Stunden und eine Minute' => ['2027-07-12 20:00', '2027-07-13 04:01', [0.0, 14.0], [14.0, 14.0]],
            '23 bis 9 Uhr: der zweite Tag' => ['2027-07-12 23:00', '2027-07-13 09:00', [0.0, 14.0], [14.0, 14.0]],
            '15 bis 1 Uhr: der erste Tag' => ['2027-07-12 15:00', '2027-07-13 01:00', [14.0, 0.0], [14.0, 14.0]],
            'gleich viel: der erste Tag' => ['2027-07-12 19:00', '2027-07-13 05:00', [14.0, 0.0], [14.0, 14.0]],
            // BMF vom 25.11.2020, Beispiele 30, 32 und 49.
            'Kurierfahrer 19:30 bis 6 Uhr' => ['2027-07-12 19:30', '2027-07-13 06:00', [0.0, 14.0], [14.0, 14.0]],
            'Geschäftstermin 17 bis 1:30 Uhr' => ['2027-07-12 17:00', '2027-07-13 01:30', [14.0, 0.0], [14.0, 14.0]],
            'Geschäftstermin 20 bis 4:30 Uhr' => ['2027-07-12 20:00', '2027-07-13 04:30', [0.0, 14.0], [14.0, 14.0]],
            // Jeder Tag für sich ist günstiger.
            'beide Tage über 8 Stunden, unter 24' => ['2027-07-12 14:00', '2027-07-13 10:30', [14.0, 14.0], [14.0, 14.0]],
            '30 Stunden' => ['2027-07-12 08:00', '2027-07-13 14:00', [14.0, 14.0], [14.0, 14.0]],
            // Beide Tage zusammen erreichen 24 Stunden.
            'genau 24 Stunden' => ['2027-07-12 08:00', '2027-07-13 08:00', [28.0, 0.0], [14.0, 14.0]],
            '25 Stunden, zweiter Tag länger' => ['2027-07-12 17:00', '2027-07-13 18:00', [0.0, 28.0], [14.0, 14.0]],
            'eine Minute unter 24 Stunden' => ['2027-07-12 08:00', '2027-07-13 07:59', [14.0, 0.0], [14.0, 14.0]],
            'Umstellung im Frühjahr, 23 Stunden' => ['2027-03-27 08:00', '2027-03-28 08:00', [14.0, 0.0], [14.0, 14.0]],
            '30 Stunden, erster Tag ganz' => ['2027-07-12 00:00', '2027-07-13 06:00', [28.0, 0.0], [28.0, 14.0]],
            '38 Stunden, erster Tag ganz' => ['2027-07-12 00:00', '2027-07-13 14:00', [28.0, 14.0], [28.0, 14.0]],
            '40 Stunden, zweiter Tag ganz' => ['2027-07-12 08:00', '2027-07-14 00:00', [14.0, 28.0], [14.0, 28.0]],
            'drei Tage, kurze Ränder' => ['2027-07-12 22:00', '2027-07-14 06:00', [0.0, 28.0, 0.0], [14.0, 28.0, 14.0]],
            'drei Tage, lange Ränder' => ['2027-07-12 08:00', '2027-07-14 18:00', [14.0, 28.0, 14.0], [14.0, 28.0, 14.0]],
            // 28.03.2027: 2 Uhr wird 3 Uhr. 22:00 bis 06:30 Uhr sind 7,5 Stunden.
            'Umstellung im Frühjahr, 7,5 Stunden' => ['2027-03-27 22:00', '2027-03-28 06:30', [0.0, 0.0], [14.0, 14.0]],
            'Umstellung im Frühjahr, 8,5 Stunden' => ['2027-03-27 22:00', '2027-03-28 07:30', [0.0, 14.0], [14.0, 14.0]],
            // 31.10.2027: 3 Uhr wird 2 Uhr. 22:00 bis 05:30 Uhr sind 8,5 Stunden.
            'Umstellung im Herbst, 8,5 Stunden' => ['2027-10-30 22:00', '2027-10-31 05:30', [0.0, 14.0], [14.0, 14.0]],
            // 19:30 bis 24 Uhr sind 4,5 Stunden, 0 bis 4 Uhr sind in dieser Nacht 5.
            'Umstellung im Herbst, längerer Tag' => ['2027-10-30 19:30', '2027-10-31 04:00', [0.0, 14.0], [14.0, 14.0]],
        ];
    }

    /**
     * @param  list<float>  $without
     * @param  list<float>  $with
     */
    #[DataProvider('trips')]
    public function test_amounts_with_and_without_an_overnight_stay(string $from, string $to, array $without, array $with): void {
        $this->assertSame($without, $this->amounts($this->trip($from, $to, false)), 'ohne Übernachtung');
        $this->assertSame($with, $this->amounts($this->trip($from, $to, true)), 'mit Übernachtung');
        $this->assertSame($with, $this->amounts($this->trip($from, $to, null)), 'ohne Angabe wie bisher');
    }

    /** An einem Kalendertag zählt die Angabe nicht, auch bei Rückkehr genau um Mitternacht. */
    public function test_the_answer_does_not_count_on_a_single_day(): void {
        foreach (['2027-07-12 18:00' => [14.0], '2027-07-13 00:00' => [14.0], '2027-07-12 16:00' => []] as $to => $amounts) {
            $trip = $this->trip('2027-07-12 08:00', $to, false);
            $this->assertSame($amounts, $this->amounts($trip));
            $this->assertNull($trip->is_overnight, 'Sonst gälte „Nein“ still weiter, wenn die Reise verlängert wird.');
        }

        // Aus einer Nacht wird ein Tag und wieder eine Nacht: Die Frage ist wieder offen.
        $trip = $this->trip('2027-07-12 20:00', '2027-07-13 06:00', false);
        $service = app(PerDiemTripService::class);
        $service->update($trip, ['ended_at' => $this->utc('2027-07-12 23:00')]);
        $this->assertNull($trip->fresh()->is_overnight);
        $service->update($trip->fresh(), ['ended_at' => $this->utc('2027-07-14 18:00')]);
        $this->assertTrue($trip->fresh()->lacksOvernightAnswer());
        $this->assertSame([14.0, 28.0, 14.0], $this->amounts($trip->fresh()));
    }

    /** Mahlzeiten beider Tage kürzen den einen Satz; beim Umstellen bleibt jede an ihrem Tag. */
    public function test_meals_reduce_the_one_rate_and_survive_switching(): void {
        $service = app(PerDiemTripService::class);
        $trip = $this->trip('2027-07-12 20:00', '2027-07-13 06:00', true);
        [$first, $second] = $trip->days()->get()->all();
        $service->updateDay($first, ['meal_dinner' => true, 'notes' => 'Kantine']);
        $service->updateDay($second, ['meal_breakfast' => true]);
        // Mit Übernachtung: 14 − 11,20 und 14 − 5,60.
        $this->assertSame([2.8, 8.4], $this->amounts($trip->fresh()));

        // Ohne: 14 − 11,20 − 5,60 ergibt 0, nie weniger.
        $service->update($trip->fresh(), ['is_overnight' => '0']);
        $this->assertSame([0.0, 0.0], $this->amounts($trip->fresh()));
        $this->assertSame([[false, true, 'Kantine'], [true, false, null]], $this->meals($trip));
        $this->assertSame('16.80', $trip->days()->get()[1]->deductions_total?->getAmount());

        // Frühstück am bezahlten Tag zurückgenommen: 14 − 11,20.
        $service->updateDay($trip->days()->get()[1], ['meal_breakfast' => false]);
        $this->assertSame([0.0, 2.8], $this->amounts($trip->fresh()));
        // Abendessen am Tag ohne Satz zurückgenommen: der andere Tag rechnet mit.
        $service->updateDay($trip->days()->get()[0], ['meal_dinner' => false]);
        $this->assertSame([0.0, 14.0], $this->amounts($trip->fresh()));
        $service->updateDay($trip->days()->get()[0], ['meal_dinner' => true]);

        $service->update($trip->fresh(), ['is_overnight' => '1']);
        $this->assertSame([2.8, 14.0], $this->amounts($trip->fresh()));

        // Auch ohne jeden Satz (7 Stunden) bleiben die Mahlzeiten stehen.
        $service->update($trip->fresh(), ['started_at' => $this->utc('2027-07-12 22:00'), 'ended_at' => $this->utc('2027-07-13 05:00'), 'is_overnight' => '0']);
        $this->assertSame([0.0, 0.0], $this->amounts($trip->fresh()));
        $service->update($trip->fresh(), ['is_overnight' => '1']);
        $this->assertSame([2.8, 14.0], $this->amounts($trip->fresh()));
    }

    /** Auch der volle Satz für 24 Stunden gilt der ganzen Reise; zwei eigene Sätze kürzt jede Mahlzeit für sich. */
    public function test_meals_follow_the_rate_they_belong_to(): void {
        $service = app(PerDiemTripService::class);
        $merged = $this->trip('2027-07-12 08:00', '2027-07-13 08:00', false);
        $service->updateDay($merged->days()->get()[1], ['meal_breakfast' => true]);
        $this->assertSame([22.4, 0.0], $this->amounts($merged->fresh()));

        $each = $this->trip('2027-07-12 08:00', '2027-07-13 14:00', false);
        $service->updateDay($each->days()->get()[1], ['meal_breakfast' => true]);
        $this->assertSame([14.0, 8.4], $this->amounts($each->fresh()));
    }

    /** Ein voller Tag hat seinen eigenen Satz; die Mahlzeit am Rand ohne Satz kürzt ihn nicht. */
    public function test_a_full_day_keeps_its_own_meals(): void {
        $trip = $this->trip('2027-07-12 22:00', '2027-07-14 06:00', false);
        $service = app(PerDiemTripService::class);
        $service->updateDay($trip->days()->get()[0], ['meal_dinner' => true]);
        $this->assertSame([0.0, 28.0, 0.0], $this->amounts($trip->fresh()));
        $service->updateDay($trip->days()->get()[1], ['meal_lunch' => true]);
        $this->assertSame([0.0, 16.8, 0.0], $this->amounts($trip->fresh()));
    }

    public function test_the_form_stores_the_answer_and_asks_for_it(): void {
        $this->actingAs($this->user)->post(route('per-diem-trips.store'), $this->payload(['is_overnight' => '0']))->assertSessionHasNoErrors();
        $trip = PerDiemTrip::query()->latest('id')->firstOrFail();
        $this->assertFalse($trip->is_overnight);
        $this->assertSame([0.0, 14.0], $this->amounts($trip));

        // Leer abgeschickt ist keine Antwort, an einem Kalendertag aber in Ordnung.
        $this->post(route('per-diem-trips.store'), $this->payload(['is_overnight' => '']))->assertSessionHasErrors('is_overnight');
        $this->post(route('per-diem-trips.store'), $this->payload(['is_overnight' => '', 'ended_at' => '2027-07-12T23:30']))->assertSessionHasNoErrors();
        $this->post(route('per-diem-trips.store'), $this->payload(['is_overnight' => 'vielleicht']))->assertSessionHasErrors('is_overnight');
        $this->post(route('per-diem-trips.store'), $this->payload(['is_overnight' => '0', 'accommodation_provided' => '1']))->assertSessionHasErrors('is_overnight');
        $this->post(route('per-diem-trips.store'), $this->payload(['is_overnight' => '1', 'accommodation_provided' => '1']))->assertSessionHasNoErrors();

        // Fehlt das Feld, bleibt die Angabe offen und es wird gerechnet wie bisher.
        $this->post(route('per-diem-trips.store'), $this->payload([]))->assertSessionHasNoErrors();
        $open = PerDiemTrip::query()->latest('id')->firstOrFail();
        $this->assertNull($open->is_overnight);
        $this->assertSame([14.0, 14.0], $this->amounts($open));

        $this->put(route('per-diem-trips.update', $open), $this->payload(['is_overnight' => '']))->assertSessionHasErrors('is_overnight');
        $this->put(route('per-diem-trips.update', $open), $this->payload(['is_overnight' => '0']))->assertSessionHasNoErrors();
        $this->assertSame([0.0, 14.0], $this->amounts($open->fresh()));
        // Ohne das Feld bleibt die gegebene Antwort.
        $this->put(route('per-diem-trips.update', $open), $this->payload([]))->assertSessionHasNoErrors();
        $this->assertFalse($open->fresh()->is_overnight);
    }

    /** Neue Reise: Vorgabe nach Dauer. Offener Entwurf: fragen. Beantwortet: nichts umstellen. */
    public function test_the_form_presets_only_new_answers(): void {
        $select = fn (string $html): string => preg_match('/<select[^>]*name="is_overnight".*?<\/select>/s', $html, $m) === 1 ? $m[0] : '';
        $this->actingAs($this->user);

        $new = $select((string) $this->get(route('per-diem-trips.create'))->assertOk()->getContent());
        $this->assertStringContainsString('data-overnight-default', $new);
        $this->assertStringContainsString('data-overnight-from="started_at"', $new);

        $open = $this->trip('2027-07-12 20:00', '2027-07-13 06:00', null);
        $html = $select((string) $this->get(route('per-diem-trips.edit', $open))->assertOk()->getContent());
        $this->assertStringNotContainsString('data-overnight-default', $html);
        $this->assertMatchesRegularExpression('/<option value=""\s+selected/', $html);
        $this->get(route('per-diem-trips.show', $open))->assertOk()->assertSee(__('expenses.per_diem.overnight_open'));

        $answered = $this->trip('2027-07-12 20:00', '2027-07-13 06:00', false);
        $html = $select((string) $this->get(route('per-diem-trips.edit', $answered))->assertOk()->getContent());
        $this->assertStringNotContainsString('data-overnight-default', $html);
        $this->assertMatchesRegularExpression('/<option value="0"\s+selected/', $html);
        $this->get(route('per-diem-trips.show', $answered))->assertOk()
            ->assertSee(__('expenses.per_diem.without_overnight'))->assertSee(__('expenses.per_diem.without_overnight_note'))
            ->assertSee(PerDiemDayKind::NoAllowance->label())->assertDontSee(__('expenses.per_diem.overnight_open'));
        $this->get(route('per-diem-trips.pdf', $answered))->assertOk();
    }

    /** Eine Fahrt beantwortet die Frage nicht; der Dialog danach stellt sie. */
    public function test_a_trip_from_the_logbook_leaves_the_answer_open(): void {
        $log = TravelLog::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'date' => '2027-07-12', 'started_at' => '2027-07-12 20:00:00', 'ended_at' => '2027-07-13 06:00:00', 'to_address' => 'Musterstadt']);
        $this->actingAs($this->user)->post(route('travel-logs.per-diem.generate', $log))->assertSessionHas('open_dialog');

        $trip = PerDiemTrip::query()->where('travel_log_id', $log->id)->firstOrFail();
        $this->assertTrue($trip->lacksOvernightAnswer());
        $this->assertSame([14.0, 14.0], $this->amounts($trip));
    }

    /** Die Auslage übernimmt den einen Satz; ohne Satz gibt es nichts einzureichen. */
    public function test_the_expense_carries_the_one_rate(): void {
        $service = app(PerDiemTripService::class);
        $expense = $service->convertToExpense($this->trip('2027-07-12 20:00', '2027-07-13 06:00', false));
        $this->assertSame('14.00', $expense->amount_gross->getAmount());
        $this->assertSame('2027-07-13', $expense->date->toDateString(), 'der Tag mit dem Satz');
        $this->assertSame('2028-01-01', $service->convertToExpense($this->trip('2027-12-31 23:00', '2028-01-01 09:00', false))->date->toDateString());
        $this->assertSame('2027-07-12', $service->convertToExpense($this->trip('2027-07-12 20:00', '2027-07-13 06:00', true))->date->toDateString());

        $short = $this->trip('2027-07-12 22:00', '2027-07-13 05:00', false);
        $this->actingAs($this->user)->post(route('per-diem-trips.convert', $short))->assertSessionHasErrors('status');
        $this->assertSame(PerDiemTripStatus::Draft, $short->fresh()->status);
    }

    /** Ein zweiter Klick mit altem Stand legt keine zweite Auslage an; eine stornierte Reise lässt sich nicht einreichen. */
    public function test_a_stale_window_creates_no_second_expense(): void {
        $service = app(PerDiemTripService::class);
        $trip = $this->trip('2027-07-12 20:00', '2027-07-13 06:00', false);
        $stale = $trip->fresh();
        $first = $service->convertToExpense($trip);

        $this->assertSame($first->id, $service->convertToExpense($stale)->id);
        $this->assertSame(1, Expense::query()->count());

        $cancelled = $this->trip('2027-07-14 08:00', '2027-07-14 18:00', null);
        $stale = $cancelled->fresh();
        $service->cancel($cancelled);
        try {
            $service->convertToExpense($stale);
            $this->fail('Die stornierte Reise hätte abgewiesen werden müssen.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $this->assertSame(1, Expense::query()->count());
    }

    /** Eingereichte Reisen ohne Angabe bleiben, wie sie sind. */
    public function test_a_submitted_trip_stays_unchanged(): void {
        $service = app(PerDiemTripService::class);
        $trip = $this->trip('2027-07-12 20:00', '2027-07-13 06:00', null);
        $service->convertToExpense($trip);

        try {
            $service->update($trip->fresh(), ['is_overnight' => '0']);
            $this->fail('Die Änderung hätte abgewiesen werden müssen.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $this->assertNull($trip->fresh()->is_overnight);
        $this->assertSame([14.0, 14.0], $this->amounts($trip->fresh()));
        $this->actingAs($this->user)->get(route('per-diem-trips.show', $trip->fresh()))->assertOk()->assertDontSee(__('expenses.per_diem.overnight_open'));
    }

    /** @return list<float> */
    private function amounts(PerDiemTrip $trip): array {
        return $trip->days()->get()->map(static fn (PerDiemDay $day): float => $day->amount?->toFloat() ?? 0.0)->values()->all();
    }

    /** @return list<array{0: bool, 1: bool, 2: string|null}> */
    private function meals(PerDiemTrip $trip): array {
        return $trip->days()->get()->map(static fn (PerDiemDay $day): array => [$day->meal_breakfast, $day->meal_dinner, $day->notes])->values()->all();
    }

    private function utc(string $local): CarbonImmutable {
        return CarbonImmutable::parse($local, 'Europe/Berlin')->utc();
    }

    private function trip(string $from, string $to, ?bool $overnight): PerDiemTrip {
        return app(PerDiemTripService::class)->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'country' => 'DE', 'purpose' => 'Montage', 'location' => 'Musterstadt',
            'started_at' => $this->utc($from), 'ended_at' => $this->utc($to), 'is_overnight' => $overnight,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides): array {
        return $overrides + ['country' => 'DE', 'location' => 'Musterstadt', 'purpose' => 'Nachtmontage', 'started_at' => '2027-07-12T20:00', 'ended_at' => '2027-07-13T06:00'];
    }
}
