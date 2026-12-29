<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpReportImportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins;

use App\Enums\Task\{TaskPriority, TaskStatus};
use App\Models\Customer\Customer;
use App\Models\Platform\{PluginSetting, User};
use App\Models\Project\{Project, Task};
use App\Plugins\SendHelp\{SendHelpConfig, SendHelpPlugin};
use App\Plugins\SendHelp\Services\{SendHelpImportService, SendHelpReportImportService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * SendHelp: offene Meldungen als Aufgaben — nur der Verweis, der Stand zieht
 * mit, Erledigtes von früher bleibt drüben.
 */
class SendHelpReportImportTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string BASE = 'https://hilfe.test';

    private const string REPORTS = self::BASE . '/api/v1/anbindung/meldungen';

    private const string ID = '4a47f401-f3ed-4c18-9ab7-7eb4823a912a';

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $owner = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->organization->forceFill(['owner_id' => $owner->id, 'timezone' => 'Europe/Berlin'])->save();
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
    private function row(int $stand, string $status = 'angekommen', array $extra = []): array {
        return array_merge([
            'id' => self::ID, 'stand' => $stand, 'geloescht' => false, 'kundeId' => 7, 'kunde' => 'Muster GmbH', 'kundeFremdId' => null,
            'eingegangenUm' => '2027-01-11T09:42:00Z', 'dringlichkeit' => 'arbeitsunfaehig', 'status' => $status, 'statusUm' => '2027-01-11T09:42:00Z',
            'selbstNotiert' => false, 'adresse' => self::BASE . '/meldung/' . self::ID,
        ], $extra);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function serve(int $stand, array $rows): FakePluginHttp {
        return FakePluginHttp::fake([self::REPORTS . '*' => FakePluginHttp::response(['stand' => $stand, 'weitere' => false, 'meldungen' => $rows])]);
    }

    /** @return array{created: int, closed: int, reopened: int, error?: string} */
    private function fetch(): array {
        return app(SendHelpReportImportService::class)->run($this->organization);
    }

    public function test_an_open_report_becomes_a_task_in_the_customers_project_without_its_text(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH']);
        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'name' => 'Support', 'is_default' => false]);
        // So merkt sich der Zeitimport, wohin die Zeiten dieses Kunden laufen.
        \App\Models\Integration\ExternalReference::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => SendHelpPlugin::ID, 'external_type' => SendHelpImportService::EXT_TYPE_PROJECT_ID,
            'external_id' => '7', 'referenceable_type' => $project->getMorphClass(), 'referenceable_id' => $project->id,
        ]);
        $fake = $this->serve(5, [
            $this->row(4),
            // Erledigtes von früher und eine Frage ohne bekanntes Projekt.
            $this->row(3, 'erledigt', ['id' => 'b0000000-0000-0000-0000-000000000001']),
            $this->row(5, 'gesehen', ['id' => 'b0000000-0000-0000-0000-000000000002', 'kundeId' => 9, 'kunde' => 'Andere KG', 'dringlichkeit' => 'frage', 'adresse' => '/meldung/x']),
        ]);

        $this->assertSame(['created' => 2, 'closed' => 0, 'reopened' => 0], $this->fetch());

        $task = Task::query()->where('project_id', $project->id)->sole();
        // 09:42 UTC ist 10:42 in Berlin.
        $this->assertSame('Muster GmbH: Meldung vom 11.01.2027 10:42 (kann nicht arbeiten)', $task->title);
        $this->assertSame([TaskStatus::Open, TaskPriority::Urgent, false], [$task->status, $task->priority, (bool) $task->is_global]);
        $this->assertStringContainsString(self::BASE . '/meldung/' . self::ID, (string) $task->description);

        $other = Task::query()->whereNull('project_id')->sole();
        $this->assertSame(['Andere KG: Meldung vom 11.01.2027 10:42 (Frage)', true, null, TaskPriority::Medium], [$other->title, (bool) $other->is_global, $other->description, $other->priority]);

        $this->assertSame(5, SendHelpConfig::cursor($this->organization->id, SendHelpConfig::CURSOR_REPORTS));
        $fake->assertSent(fn (RequestInterface $r): bool => str_contains((string) $r->getUri(), '/meldungen?seit=0') && $r->getHeaderLine('Authorization') === 'Bearer geheim');
    }

    public function test_the_task_follows_the_state_of_the_report(): void {
        $this->serve(1, [$this->row(1)]);
        $this->fetch();
        $task = Task::query()->sole();

        // Gesehen, Rückruf zugesagt: weiter offen, nichts zu tun.
        $this->serve(2, [$this->row(2, 'rueckruf')]);
        $this->assertSame(['created' => 0, 'closed' => 0, 'reopened' => 0], $this->fetch());

        $this->serve(3, [$this->row(3, 'erledigt')]);
        $this->assertSame(1, $this->fetch()['closed']);
        $this->assertSame(TaskStatus::Done, $task->refresh()->status);

        // „Problem besteht noch“.
        $this->serve(4, [$this->row(4, 'angekommen')]);
        $this->assertSame(1, $this->fetch()['reopened']);
        $this->assertSame(TaskStatus::Open, $task->refresh()->status);

        // In SendHelp gelöscht: Die Arbeit daran ist vorbei, die Aufgabe bleibt als erledigt stehen.
        $this->serve(5, [['id' => self::ID, 'stand' => 5, 'geloescht' => true]]);
        $this->assertSame(1, $this->fetch()['closed']);
        $this->assertSame(TaskStatus::Done, $task->refresh()->status);
        $this->assertSame(1, Task::query()->count());
    }

    public function test_each_run_asks_only_for_what_changed_and_keeps_the_cursor_on_failure(): void {
        SendHelpConfig::rememberCursor($this->organization->id, SendHelpConfig::CURSOR_REPORTS, 20);
        $fake = FakePluginHttp::fake([
            self::REPORTS . '?seit=20' => FakePluginHttp::response(['stand' => 21, 'weitere' => true, 'meldungen' => [$this->row(21)]]),
            self::REPORTS . '?seit=21' => FakePluginHttp::response(['fehler' => 'kaputt'], 500),
        ]);

        $result = $this->fetch();

        $this->assertSame(1, $result['created']);
        $this->assertArrayHasKey('error', $result);
        $this->assertSame(21, SendHelpConfig::cursor($this->organization->id, SendHelpConfig::CURSOR_REPORTS));
        // Der Stand der Zeiten ist ein anderer und bleibt, wo er war.
        $this->assertSame(0, SendHelpConfig::timesCursor($this->organization->id));
        $fake->assertNotSent(fn (RequestInterface $r): bool => str_contains((string) $r->getUri(), 'seit=0'));
    }

    public function test_nothing_is_requested_when_switched_off(): void {
        PluginSetting::query()->where('plugin_id', SendHelpPlugin::ID)->sole()->update(['settings' => ['base_url' => self::BASE, 'api_key' => 'geheim', 'import_reports' => false]]);
        $fake = $this->serve(1, [$this->row(1)]);

        $this->assertSame(['created' => 0, 'closed' => 0, 'reopened' => 0], $this->fetch());
        $fake->assertNothingSent();
        $this->assertSame(0, Task::query()->count());
    }
}
