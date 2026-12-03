<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : McpLocalDayTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Calendar\Event;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Services\Diary\Mcp\{OrdersTool, ScheduleTool};
use App\Services\Invoicing\Mcp\OpenItemsTool;
use App\Services\Mcp\WorkDiaryMcpServer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** MVP-1963: Die KI-Schnittstelle filtert nach Ortstagen der Organisation, die API weiter nach UTC-Tagen. */
final class McpLocalDayTest extends TestCase {
    use RefreshDatabase;

    private Organization $organization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-01 10:00:00');
        $this->organization = Organization::factory()->enterprise()->create(['timezone' => 'Europe/Berlin', 'settings' => ['mcp' => ['enabled' => '1']]]);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> Tag, Vortag, Beginn in UTC */
    public static function nights(): array {
        return [
            'Sommer' => ['2027-07-12', '2027-07-11', '2027-07-11 22:30:00'],
            'Winter' => ['2028-01-10', '2028-01-09', '2028-01-09 23:30:00'],
        ];
    }

    #[DataProvider('nights')]
    public function test_orders_and_schedule_use_the_local_day(string $day, string $before, string $utc): void {
        $this->order('Nachteinsatz', $utc);
        $this->order('Spätabend davor', CarbonImmutable::parse($before . ' 23:30', 'Europe/Berlin')->utc()->format('Y-m-d H:i:s'));
        $this->event('Nachttermin', $utc);
        $this->mcpAs();

        WorkDiaryMcpServer::tool(OrdersTool::class, ['from' => $day, 'to' => $day])->assertOk()->assertSee('Nachteinsatz')->assertDontSee('Spätabend davor');
        WorkDiaryMcpServer::tool(OrdersTool::class, ['from' => $day])->assertOk()->assertSee('Nachteinsatz')->assertDontSee('Spätabend davor');
        WorkDiaryMcpServer::tool(OrdersTool::class, ['to' => $before])->assertOk()->assertSee('Spätabend davor')->assertDontSee('Nachteinsatz');
        WorkDiaryMcpServer::tool(ScheduleTool::class, ['from' => $day, 'to' => $day])->assertOk()->assertSee('Nachteinsatz')->assertSee('Nachttermin')->assertDontSee('Spätabend davor');
        WorkDiaryMcpServer::tool(ScheduleTool::class, ['from' => $before, 'to' => $before])->assertOk()->assertSee('Spätabend davor')->assertDontSee('Nachteinsatz')->assertDontSee('Nachttermin');
    }

    /** „Heute“ beginnt um 00:30 Uhr am neuen Tag, in UTC ist noch gestern. */
    #[DataProvider('nights')]
    public function test_the_default_period_starts_on_the_local_day(string $day, string $before, string $utc): void {
        $this->travelTo($utc);
        $this->order('Letzter Tag der Woche', CarbonImmutable::parse($day . ' 23:30', 'Europe/Berlin')->addDays(6)->utc()->format('Y-m-d H:i:s'));
        $this->order('Gestern Abend', CarbonImmutable::parse($before . ' 23:30', 'Europe/Berlin')->utc()->format('Y-m-d H:i:s'));
        $this->mcpAs();

        WorkDiaryMcpServer::tool(ScheduleTool::class, [])->assertOk()
            ->assertSee('"from":"' . $day . '"')->assertSee('"to":"' . CarbonImmutable::parse($day)->addDays(6)->toDateString() . '"')
            ->assertSee('Letzter Tag der Woche')->assertDontSee('Gestern Abend');
    }

    /** Die eigene Zeitzone der Person ändert die Tage nicht. */
    public function test_the_zone_of_the_person_does_not_count(): void {
        $this->order('Nachteinsatz', '2027-07-11 22:30:00');
        $this->admin->setPreference('timezone', 'America/New_York');
        $this->mcpAs();

        foreach ([OrdersTool::class, ScheduleTool::class] as $tool) {
            WorkDiaryMcpServer::tool($tool, ['from' => '2027-07-12', 'to' => '2027-07-12'])->assertOk()->assertSee('Nachteinsatz');
            WorkDiaryMcpServer::tool($tool, ['from' => '2027-07-11', 'to' => '2027-07-11'])->assertOk()->assertDontSee('Nachteinsatz');
        }
    }

    public function test_open_items_are_overdue_from_the_local_day_on(): void {
        $this->travelTo('2027-07-11 22:30:00'); // 12. Juli, 00:30 Uhr
        Invoice::factory()->create([
            'organization_id' => $this->organization->id, 'customer_id' => Customer::factory()->create(['organization_id' => $this->organization->id])->id,
            'status' => InvoiceStatus::Issued, 'number' => 'RE-2027-0011', 'issued_on' => '2027-06-11', 'due_on' => '2027-07-11',
        ]);
        $this->admin->setPreference('timezone', 'America/New_York'); // dort ist noch der 11. Juli
        $this->mcpAs();

        WorkDiaryMcpServer::tool(OpenItemsTool::class, ['overdue_only' => true])->assertOk()->assertSee('RE-2027-0011')->assertSee('"days_overdue":1');
    }

    public function test_descriptions_name_the_local_day(): void {
        $token = $this->admin->createToken('assistent', ['mcp:read'])->plainTextToken;
        $tools = array_column($this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools'), null, 'name');

        foreach (['orders', 'schedule'] as $name) {
            $this->assertStringContainsString('Ortstage der Organisation', $tools[$name]['description']);
            foreach (['from', 'to'] as $filter) {
                $this->assertStringContainsString('Ortstag der Organisation', $tools[$name]['inputSchema']['properties'][$filter]['description']);
            }
        }
        $this->assertStringContainsString('Ortstag der Organisation', $tools['open_items']['description']);
    }

    /** Der Vertrag der API bleibt: Tage nach Weltzeit. */
    #[DataProvider('nights')]
    public function test_the_api_keeps_utc_days(string $day, string $before, string $utc): void {
        $this->order('Nachteinsatz', $utc);
        Sanctum::actingAs($this->admin, ['diary:read']);

        $this->getJson("/api/v1/diary?from={$before}&to={$before}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/diary?from={$day}&to={$day}")->assertOk()->assertJsonCount(0, 'data');
    }

    private function order(string $title, string $utc): void {
        DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'title' => $title, 'start_at' => $utc, 'end_at' => CarbonImmutable::parse($utc, 'UTC')->addMinutes(20)]);
    }

    private function event(string $title, string $utc): void {
        Event::factory()->create(['organization_id' => $this->organization->id, 'responsible_user_id' => $this->admin->id, 'title' => $title, 'started_at' => $utc, 'ended_at' => CarbonImmutable::parse($utc, 'UTC')->addMinutes(20)]);
    }

    private function mcpAs(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin->unsetRelation('roles')->unsetRelation('permissions');
        Sanctum::actingAs($this->admin, ['mcp:read']);
    }
}
