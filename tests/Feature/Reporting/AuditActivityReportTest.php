<?php
/*
 * Created on   : Wed Jul 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AuditActivityReportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Reporting;

use App\Models\Audit\AuditLog;
use App\Models\Platform\User;
use App\Support\Tz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\{WithGlobalDateRange, WithOrganization};
use Tests\TestCase;

class AuditActivityReportTest extends TestCase {
    use RefreshDatabase;
    use WithGlobalDateRange;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $this->admin = User::factory()->admin()->create([
            'organization_id' => $this->organization->id,
        ]);
    }

    /**
     * @param  array<string, string>  $params
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function getWithRange(array $params = []): TestResponse {
        return $this->actingAs($this->admin)
            ->withSession($this->dateRangeSession(Tz::today()->subDays(30)->toDateString(), Tz::today()->toDateString()))
            ->get(route('reports.audit-activity', $params));
    }

    public function test_route_renders_for_admin(): void {
        $this->getWithRange()->assertOk();
    }

    public function test_forbidden_for_non_admin(): void {
        $plain = User::factory()->user()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($plain)
            ->withSession($this->dateRangeSession(Tz::today()->subDays(30)->toDateString(), Tz::today()->toDateString()))
            ->get(route('reports.audit-activity'))
            ->assertForbidden();
    }

    public function test_tiles_count_beyond_the_top_twenty_lists(): void {
        for ($i = 1; $i <= 22; $i++) {
            $actor = User::factory()->user()->create(['organization_id' => $this->organization->id]);
            AuditLog::create([
                'organization_id' => $this->organization->id,
                'user_id' => $actor->id,
                'event' => 'test.touched',
                'auditable_type' => 'TestModel' . $i,
                'auditable_id' => $i,
                'changes' => [],
                'ip' => '127.0.0.1',
                'user_agent' => 'phpunit',
            ]);
        }

        $totals = $this->getWithRange()->assertOk()->viewData('totals');

        $this->assertGreaterThanOrEqual(22, $totals['users']);
        $this->assertGreaterThanOrEqual(22, $totals['types']);
    }

    /** MVP-1925: 00:30 Uhr Ortszeit zählt zum neuen Tag, 23:30 Uhr am letzten Tag noch zum Zeitraum. */
    public function test_entries_count_on_their_local_day(): void {
        foreach (['2026-07-01 21:30:00', '2026-07-01 22:30:00', '2026-07-02 21:30:00', '2026-07-02 22:30:00'] as $utc) {
            $this->travelTo(\Carbon\CarbonImmutable::parse($utc, 'UTC'));
            AuditLog::create(['organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'event' => 'test.localday', 'auditable_type' => 'TestModel', 'auditable_id' => 1, 'changes' => [], 'ip' => '127.0.0.1', 'user_agent' => 'phpunit']);
        }
        $this->travelBack();

        $view = $this->actingAs($this->admin)->get(route('reports.audit-activity', ['from' => '2026-07-02', 'to' => '2026-07-02']))->assertOk();

        $this->assertSame(2, $view->viewData('byEvent')['test.localday']);
        $this->assertCount(1, $view->viewData('timelineSeries'));
        $this->assertSame($view->viewData('totals')['total'], array_sum(array_column($view->viewData('timelineSeries'), 'y')));
    }

    public function test_csv_export_returns_csv_with_metadata(): void {
        $response = $this->getWithRange(['export' => 'csv']);
        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $content = (string) $response->getContent();
        $this->assertStringContainsString('#report:audit-activity', $content);
        $this->assertStringContainsString('Bereich;Schlüssel;Anzahl', $content);
    }
}
