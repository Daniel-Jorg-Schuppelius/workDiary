<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FritzboxStampNumberTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Models\Integration\{ExternalReference, ExternalReferenceAlias};
use App\Models\Platform\User;
use App\Models\Time\Attendance;
use App\Plugins\Fritzbox\Services\FritzboxImportService;
use App\Plugins\Fritzbox\Sources\FritzboxCall;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Stempel-Rufnummern (MVP-534): ein Benutzer kann mehrere haben (MVP-1861).
 * Der eindeutige Index der Fremdreferenzen lässt je Benutzer nur eine
 * Primärreferenz zu; weitere Nummern laufen als Alias. Stempeln, Liste und
 * Entfernen kennen beide.
 */
final class FritzboxStampNumberTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string MOBILE = '+49301234567';

    private const string LANDLINE = '+49307654321';

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['timezone' => 'UTC']);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
    }

    public function test_a_user_can_have_several_numbers(): void {
        $user = $this->orgUser(['name' => 'Erika Beispiel']);

        $this->store($user, '030 1234567');
        $this->store($user, '030 7654321');

        $this->assertSame([self::MOBILE], $this->primaryNumbers());
        $this->assertSame([self::LANDLINE], $this->aliasNumbers());

        $service = app(FritzboxImportService::class);
        $this->assertSame((int) $user->id, (int) $service->stampNumberUser($this->organization, self::MOBILE)?->id);
        $this->assertSame((int) $user->id, (int) $service->stampNumberUser($this->organization, self::LANDLINE)?->id);
    }

    public function test_the_page_lists_every_number(): void {
        $user = $this->orgUser(['name' => 'Erika Beispiel']);
        $this->store($user, '030 7654321');
        $this->store($user, '030 1234567');

        $response = $this->actingAs($this->admin)->get(route('admin.fritzbox.index'))->assertOk();

        $listed = collect($response->viewData('stampNumbers'))->map(fn ($row): string => (string) $row->external_id)->all();
        $this->assertSame([self::MOBILE, self::LANDLINE], $listed, 'Primärreferenz und Alias, nach Rufnummer sortiert.');
        $response->assertSee(self::MOBILE)->assertSee(self::LANDLINE);
    }

    public function test_every_number_of_a_user_stamps(): void {
        $user = $this->orgUser();
        $this->store($user, '030 1234567');
        $this->store($user, '030 7654321');

        $result = app(FritzboxImportService::class)->importCalls($this->organization, $this->config(), [
            $this->callTo('2026-08-10 08:00:00', self::MOBILE),
            $this->callTo('2026-08-10 16:30:00', self::LANDLINE),
        ]);

        $this->assertSame(2, $result['stamped']);
        $attendance = Attendance::query()->where('user_id', $user->id)->sole();
        $this->assertSame('2026-08-10 08:00:00', $attendance->started_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-08-10 16:30:00', $attendance->ended_at->format('Y-m-d H:i:s'));
    }

    public function test_removing_one_number_keeps_the_others(): void {
        $user = $this->orgUser();
        $this->store($user, '030 1234567');
        $this->store($user, '030 7654321');
        $service = app(FritzboxImportService::class);

        // Zuerst die Primärreferenz: die Alias-Nummer weist weiter aus.
        $this->actingAs($this->admin)->delete(route('admin.fritzbox.stamp-numbers.destroy'), ['number' => self::MOBILE])
            ->assertSessionHasNoErrors();

        $this->assertNull($service->stampNumberUser($this->organization, self::MOBILE));
        $this->assertSame((int) $user->id, (int) $service->stampNumberUser($this->organization, self::LANDLINE)?->id);
        $this->assertSame([self::LANDLINE], $service->stampNumbers($this->organization)->pluck('external_id')->all());

        $result = $service->importCalls($this->organization, $this->config(), [
            $this->callTo('2026-08-10 08:00:00', self::MOBILE),
            $this->callTo('2026-08-10 08:05:00', self::LANDLINE),
        ]);
        $this->assertSame(1, $result['ignored']);
        $this->assertSame(1, $result['stamped']);

        $this->actingAs($this->admin)->delete(route('admin.fritzbox.stamp-numbers.destroy'), ['number' => self::LANDLINE])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->primaryNumbers());
        $this->assertSame([], $this->aliasNumbers());
    }

    public function test_the_same_number_can_be_saved_again_and_moved_to_another_user(): void {
        $first = $this->orgUser();
        $second = $this->orgUser();

        foreach ([$first, $first, $second] as $user) {
            $this->store($user, '030 1234567');
        }

        $reference = ExternalReference::query()->withoutGlobalScopes()->where('external_type', FritzboxImportService::EXT_TYPE_STAMP_NUMBER)->sole();
        $this->assertSame((int) $second->id, (int) $reference->referenceable_id);
        $this->assertSame([], $this->aliasNumbers());
    }

    /** Eine Rufnummer weist genau einen Benutzer aus, auch wenn sie als Alias lief. */
    public function test_a_second_number_moves_to_another_user(): void {
        $first = $this->orgUser();
        $second = $this->orgUser();
        $this->store($first, '030 1234567');
        $this->store($first, '030 7654321');

        $this->store($second, '030 7654321');

        $service = app(FritzboxImportService::class);
        $this->assertSame((int) $first->id, (int) $service->stampNumberUser($this->organization, self::MOBILE)?->id);
        $this->assertSame((int) $second->id, (int) $service->stampNumberUser($this->organization, self::LANDLINE)?->id);
        $this->assertSame([], $this->aliasNumbers());
        $this->assertSame([self::MOBILE, self::LANDLINE], $this->primaryNumbers());
    }

    private function store(User $user, string $number): void {
        $this->actingAs($this->admin)->post(route('admin.fritzbox.stamp-numbers.store'), ['user' => $user->sqid, 'number' => $number])
            ->assertSessionHasNoErrors();
    }

    /** @return list<string> */
    private function primaryNumbers(): array {
        return ExternalReference::query()->withoutGlobalScopes()
            ->where('external_type', FritzboxImportService::EXT_TYPE_STAMP_NUMBER)
            ->orderBy('external_id')
            ->pluck('external_id')
            ->all();
    }

    /** @return list<string> */
    private function aliasNumbers(): array {
        return ExternalReferenceAlias::query()->withoutGlobalScopes()
            ->where('external_type', FritzboxImportService::EXT_TYPE_STAMP_NUMBER)
            ->orderBy('external_id')
            ->pluck('external_id')
            ->all();
    }

    /** @return array<string, mixed> */
    private function config(): array {
        return [
            'default_user_id' => $this->admin->id,
            'min_call_minutes' => '2',
            'call_lead_minutes' => '15',
            'stamp_toggle_line' => '999888',
        ];
    }

    private function callTo(string $at, string $e164): FritzboxCall {
        $started = CarbonImmutable::parse($at);

        return new FritzboxCall(
            type: FritzboxCall::TYPE_MISSED,
            direction: FritzboxCall::DIR_IN,
            startedAt: $started,
            endedAt: $started,
            durationMinutes: 0,
            numberRaw: $e164,
            e164: $e164,
            name: null,
            ownLine: '999888',
        );
    }
}
