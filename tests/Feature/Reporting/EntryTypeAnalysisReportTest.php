<?php
/*
 * Created on   : Sat May 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EntryTypeAnalysisReportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Reporting;

use App\Enums\OpenIssue\{OpenIssueSeverity, OpenIssueSource, OpenIssueStatus, OpenIssueVisibility};
use App\Enums\Project\ProjectStatus;
use App\Enums\Protocol\ProtocolType;
use App\Enums\TimeEntry\TimeEntryKind;
use App\Http\Controllers\Reporting\{EntryTypeAnalysisReportController, EntryTypeDrilldownReportController};
use App\Models\Audit\AuditLog;
use App\Models\Classification\EntryType;
use App\Models\Diary\{DiaryEntry, OpenIssue};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Protocol\Protocol;
use App\Models\Time\TimeEntry;
use App\Support\{MorphMap, Sqid};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\{WithGlobalDateRange, WithOrganization};
use Tests\TestCase;

class EntryTypeAnalysisReportTest extends TestCase {
    use RefreshDatabase;
    use WithGlobalDateRange;
    use WithOrganization;

    private User $user;

    private Project $project;

    private EntryType $entryType;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $this->user = User::factory()->admin()->create([
            'organization_id' => $this->organization->id,
        ]);

        $this->project = Project::create([
            'organization_id' => $this->organization->id,
            'name' => 'MVP-040 Projekt',
            'status' => ProjectStatus::Active->value,
            'created_by' => $this->user->id,
        ]);

        $this->entryType = EntryType::factory()->service()->create([
            'organization_id' => $this->organization->id,
            'slug' => 'service_custom',
            'label' => 'Service',
        ]);
    }

    public function test_route_renders_for_authenticated_user(): void {
        $response = $this->actingAs($this->user)->get(route('reports.entry-types'));
        $response->assertOk();
        $response->assertSee('Auftragstypanalyse');
    }

    public function test_report_calculates_plan_ist_and_rework_metrics(): void {
        $entryA = DiaryEntry::factory()->for($this->user)->create([
            'organization_id' => $this->organization->id,
            'project_id' => $this->project->id,
            'entry_type_id' => $this->entryType->id,
            'planned_minutes' => 100,
            'created_at' => now()->subDays(5),
        ]);

        $entryB = DiaryEntry::factory()->for($this->user)->create([
            'organization_id' => $this->organization->id,
            'project_id' => $this->project->id,
            'entry_type_id' => $this->entryType->id,
            'planned_minutes' => 50,
            'created_at' => now()->subDays(4),
        ]);

        TimeEntry::create([
            'organization_id' => $this->organization->id,
            'project_id' => $this->project->id,
            'diary_entry_id' => $entryA->id,
            'user_id' => $this->user->id,
            'date' => now()->subDays(5)->toDateString(),
            'started_at' => now()->subDays(5)->setTime(9, 0)->toDateTimeString(),
            'ended_at' => now()->subDays(5)->setTime(11, 30)->toDateTimeString(),
            'kind' => TimeEntryKind::Work->value,
            'billable' => true,
        ]);

        TimeEntry::create([
            'organization_id' => $this->organization->id,
            'project_id' => $this->project->id,
            'diary_entry_id' => $entryB->id,
            'user_id' => $this->user->id,
            'date' => now()->subDays(4)->toDateString(),
            'started_at' => now()->subDays(4)->setTime(13, 0)->toDateTimeString(),
            'ended_at' => now()->subDays(4)->setTime(14, 0)->toDateTimeString(),
            'kind' => TimeEntryKind::Work->value,
            'billable' => true,
        ]);

        Protocol::factory()->for($entryA, 'subject')->state([
            'organization_id' => $this->organization->id,
            'created_by_user_id' => $this->user->id,
            'type' => ProtocolType::Defect->value,
            'title' => 'Nacharbeit',
        ])->create();

        OpenIssue::create([
            'organization_id' => $this->organization->id,
            'subject_type' => MorphMap::alias(DiaryEntry::class),
            'subject_id' => $entryB->id,
            'source_type' => OpenIssueSource::Manual->value,
            'source_ref_id' => null,
            'title' => 'Escalated',
            'description' => null,
            'category' => 'entry',
            'severity' => OpenIssueSeverity::High->value,
            'status' => OpenIssueStatus::Blocked->value,
            'assignee_user_id' => $this->user->id,
            'due_at' => now()->addDays(2),
            'visibility' => OpenIssueVisibility::Internal->value,
            'closed_at' => null,
            'closed_by_user_id' => null,
            'closed_reason' => null,
            'created_by_user_id' => $this->user->id,
        ]);

        $response = $this->getWithDateRange('reports.entry-types');

        $response->assertOk();
        $response->assertSee('Service');
        $response->assertSee('2', false);
        $response->assertSee('75,00', false);
        $response->assertSee('105,00', false);
        $response->assertSee('1,400', false);
        $response->assertSee('1', false);
        $response->assertSee('50,00', false);
        $response->assertSee(route('diary.index', [
            'from' => now()->subDays(30)->toDateString(),
            'to' => now()->toDateString(),
            'entry_type' => Sqid::encode(\App\Models\Classification\EntryType::class, $this->entryType->id),
        ]));
        $response->assertSee(route('reports.entry-types.drilldown.protocols', [
            'entry_type_id' => Sqid::encode(EntryType::class, $this->entryType->id),
        ]), false);
        $response->assertSee(route('reports.entry-types.drilldown.open-issues', [
            'entry_type_id' => Sqid::encode(EntryType::class, $this->entryType->id),
            // Die Detailseite bekommt den Zeitraum der Analyse mit (MVP-1922).
            'from' => now()->subDays(30)->toDateString(),
            'to' => now()->toDateString(),
            'escalated' => 1,
        ]));
    }

    public function test_requires_authentication(): void {
        $this->get(route('reports.entry-types'))->assertRedirect(route('login'));
    }

    public function test_report_can_be_exported_as_csv(): void {
        $entry = $this->createEntryTypeDiaryEntry();
        $this->createEntryTypeWorkTimeEntry($entry);

        $response = $this->getWithDateRange('reports.entry-types', ['export' => 'csv']);

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $response->assertHeader('content-disposition');

        $content = (string) $response->getContent();
        $this->assertStringContainsString(__('reporting.csv.entry_type') . ';' . __('reporting.csv.orders') . ';' . __('reporting.csv.avg_plan_minutes'), $content);
        $this->assertStringContainsString('Service', $content);
    }

    public function test_report_can_be_exported_as_pdf(): void {
        $entry = $this->createEntryTypeDiaryEntry();
        $this->createEntryTypeWorkTimeEntry($entry);

        $response = $this->getWithDateRange('reports.entry-types', ['export' => 'pdf']);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $response->assertHeader('content-disposition');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_report_export_writes_audit_log_entry(): void {
        $entry = $this->createEntryTypeDiaryEntry();
        $this->createEntryTypeWorkTimeEntry($entry);

        $this->getWithDateRange('reports.entry-types', [
            'entry_type_id' => Sqid::encode(\App\Models\Classification\EntryType::class, $this->entryType->id),
            'export' => 'pdf',
        ])->assertOk();

        $log = $this->latestReportExportAuditLog();

        $this->assertExportAuditLog(
            $log,
            EntryTypeAnalysisReportController::class,
            'entry-types-analysis',
            'pdf',
            'entry_type_id',
            $this->entryType->id
        );
    }

    public function test_report_csv_export_writes_audit_log_entry(): void {
        $entry = $this->createEntryTypeDiaryEntry();
        $this->createEntryTypeWorkTimeEntry($entry);

        $this->getWithDateRange('reports.entry-types', [
            'entry_type_id' => Sqid::encode(\App\Models\Classification\EntryType::class, $this->entryType->id),
            'export' => 'csv',
        ])->assertOk();

        $log = $this->latestReportExportAuditLog();

        $this->assertExportAuditLog(
            $log,
            EntryTypeAnalysisReportController::class,
            'entry-types-analysis',
            'csv',
            'entry_type_id',
            $this->entryType->id
        );
    }

    public function test_open_issues_drilldown_route_renders_for_entry_type(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeOpenIssue($entry, 'EntryType Drilldown Issue');

        $response = $this->getWithDateRange('reports.entry-types.drilldown.open-issues', [
            'entry_type_id' => $this->entryType->id,
            'escalated' => 1,
        ]);

        $response->assertOk();
        $response->assertSeeText('EntryType Drilldown Issue');
    }

    public function test_drilldown_accepts_the_sqid_and_its_links_carry_it(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeOpenIssue($entry, 'EntryType Drilldown Issue');
        $sqid = Sqid::encode(EntryType::class, $this->entryType->id);

        $response = $this->getWithDateRange('reports.entry-types.drilldown.open-issues', ['entry_type_id' => $sqid]);

        $response->assertOk();
        $response->assertSeeText('EntryType Drilldown Issue');
        // Export und Rücksprung tragen die Sqid, nicht die Datenbank-ID.
        $response->assertSee('entry_type_id=' . $sqid, false);
        $response->assertDontSee('entry_type_id=' . $this->entryType->id . '&amp;', false);
    }

    public function test_protocols_drilldown_route_renders_for_entry_type(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeProtocol($entry, 'EntryType Drilldown Protocol');

        $response = $this->getWithDateRange('reports.entry-types.drilldown.protocols', [
            'entry_type_id' => $this->entryType->id,
        ]);

        $response->assertOk();
        $response->assertSeeText('EntryType Drilldown Protocol');
    }

    public function test_open_issues_drilldown_can_be_exported_as_csv(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeOpenIssue($entry, 'EntryType CSV Issue');

        $response = $this->getWithDateRange('reports.entry-types.drilldown.open-issues', [
            'entry_type_id' => $this->entryType->id,
            'export' => 'csv',
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $response->assertHeader('content-disposition');

        $content = (string) $response->getContent();
        $this->assertStringContainsString('ID;' . __('reporting.csv.title') . ';' . __('reporting.csv.status') . ';' . __('reporting.csv.severity'), $content);
        $this->assertStringContainsString('EntryType CSV Issue', $content);
    }

    public function test_protocols_drilldown_can_be_exported_as_csv(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeProtocol($entry, 'EntryType CSV Protocol');

        $response = $this->getWithDateRange('reports.entry-types.drilldown.protocols', [
            'entry_type_id' => $this->entryType->id,
            'export' => 'csv',
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $response->assertHeader('content-disposition');

        $content = (string) $response->getContent();
        $this->assertStringContainsString('ID;Titel;Status;Typ', $content);
        $this->assertStringContainsString('EntryType CSV Protocol', $content);
    }

    public function test_open_issues_drilldown_can_be_exported_as_pdf(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeOpenIssue($entry, 'EntryType PDF Issue');

        $response = $this->getWithDateRange('reports.entry-types.drilldown.open-issues', [
            'entry_type_id' => $this->entryType->id,
            'export' => 'pdf',
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $response->assertHeader('content-disposition');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_protocols_drilldown_can_be_exported_as_pdf(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeProtocol($entry, 'EntryType PDF Protocol');

        $response = $this->getWithDateRange('reports.entry-types.drilldown.protocols', [
            'entry_type_id' => $this->entryType->id,
            'export' => 'pdf',
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $response->assertHeader('content-disposition');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_drilldown_export_writes_audit_log_entry(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeProtocol($entry, 'Audit Drilldown Protokoll');

        $this->getWithDateRange('reports.entry-types.drilldown.protocols', [
            'entry_type_id' => $this->entryType->id,
            'export' => 'pdf',
        ])->assertOk();

        $log = $this->latestReportExportAuditLog();

        $this->assertExportAuditLog(
            $log,
            EntryTypeDrilldownReportController::class,
            'entry-type-drilldown-protocols',
            'pdf',
            'entry_type_id',
            $this->entryType->id
        );
    }

    public function test_open_issues_drilldown_export_writes_audit_log_entry(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeOpenIssue($entry, 'Audit Drilldown Punkt');

        $this->getWithDateRange('reports.entry-types.drilldown.open-issues', [
            'entry_type_id' => $this->entryType->id,
            'escalated' => 1,
            'export' => 'csv',
        ])->assertOk();

        $log = $this->latestReportExportAuditLog();

        $this->assertExportAuditLog(
            $log,
            EntryTypeDrilldownReportController::class,
            'entry-type-drilldown-open-issues',
            'csv',
            'entry_type_id',
            $this->entryType->id
        );
    }

    public function test_protocols_drilldown_csv_export_writes_audit_log_entry(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeProtocol($entry, 'Audit Drilldown Protokoll CSV');

        $this->getWithDateRange('reports.entry-types.drilldown.protocols', [
            'entry_type_id' => $this->entryType->id,
            'export' => 'csv',
        ])->assertOk();

        $log = $this->latestReportExportAuditLog();

        $this->assertExportAuditLog(
            $log,
            EntryTypeDrilldownReportController::class,
            'entry-type-drilldown-protocols',
            'csv',
            'entry_type_id',
            $this->entryType->id
        );
    }

    public function test_open_issues_drilldown_pdf_export_writes_audit_log_entry(): void {
        $entry = $this->createEntryTypeDiaryEntry(null);
        $this->createEntryTypeOpenIssue($entry, 'Audit Drilldown Punkt PDF');

        $this->getWithDateRange('reports.entry-types.drilldown.open-issues', [
            'entry_type_id' => $this->entryType->id,
            'escalated' => 1,
            'export' => 'pdf',
        ])->assertOk();

        $log = $this->latestReportExportAuditLog();

        $this->assertExportAuditLog(
            $log,
            EntryTypeDrilldownReportController::class,
            'entry-type-drilldown-open-issues',
            'pdf',
            'entry_type_id',
            $this->entryType->id
        );
    }

    private function assertExportAuditLog(
        ?AuditLog $log,
        string $auditableType,
        string $reportCode,
        string $format,
        string $filterKey,
        int $filterValue
    ): void {
        $this->assertNotNull($log);
        $this->assertSame($auditableType, $log->auditable_type);
        $this->assertSame($this->organization->id, $log->organization_id);
        $this->assertSame($this->user->id, $log->user_id);
        $this->assertIsArray($log->changes ?? null);
        $this->assertSame($reportCode, $log->changes['report_code'] ?? null);
        $this->assertSame($format, $log->changes['format'] ?? null);
        $this->assertIsArray($log->changes['filters'] ?? null);
        $this->assertArrayHasKey($filterKey, $log->changes['filters'] ?? []);
        $this->assertSame($filterValue, $log->changes['filters'][$filterKey] ?? null);
        $this->assertTrue(is_string($log->changes['filter_hash'] ?? null));
        $this->assertSame('127.0.0.1', $log->ip?->getValue());
        $this->assertTrue(is_string($log->user_agent));
    }

    private function latestReportExportAuditLog(): ?AuditLog {
        return AuditLog::query()
            ->where('event', 'report.exported')
            ->latest('id')
            ->first();
    }

    /** MVP-1619 (H3-05): häufigste Nacharbeitsgründe je Auftragstyp, je Auftrag einmal gezählt, mit Drilldown. */
    public function test_top_causes_count_orders_per_rework_reason(): void {
        $wrongPart = \App\Models\Classification\Classification::factory()->forOrganization($this->organization->id)
            ->domain(\App\Enums\Classification\ClassificationDomain::ReworkReason)->create(['label' => 'Falsches Teil']);
        $missing = \App\Models\Classification\Classification::factory()->forOrganization($this->organization->id)
            ->domain(\App\Enums\Classification\ClassificationDomain::ReworkReason)->create(['label' => 'Material fehlte']);
        $entryA = $this->createEntryTypeDiaryEntry();
        $entryB = $this->createEntryTypeDiaryEntry();
        foreach ([[$entryA, $wrongPart, 8], [$entryA, $wrongPart, 10], [$entryB, $wrongPart, 12], [$entryB, $missing, 14]] as [$entry, $reason, $hour]) {
            TimeEntry::create([
                'organization_id' => $this->organization->id,
                'project_id' => $this->project->id,
                'diary_entry_id' => $entry->id,
                'user_id' => $this->user->id,
                'date' => now()->subDays(2)->toDateString(),
                'started_at' => now()->subDays(2)->setTime($hour, 0)->toDateTimeString(),
                'ended_at' => now()->subDays(2)->setTime($hour + 1, 0)->toDateTimeString(),
                'kind' => TimeEntryKind::Work->value,
                'billable' => false,
                'rework_reason_classification_id' => $reason->id,
            ]);
        }

        $rows = app(\App\Services\Reporting\EntryTypeAnalysisReportBuilder::class)->build(\Carbon\CarbonImmutable::now()->subDays(30)->startOfDay(), \Carbon\CarbonImmutable::now()->endOfDay(), null, null, $this->entryType->id, null);

        $this->assertSame([['Falsches Teil', 2], ['Material fehlte', 1]], array_map(static fn (array $c): array => [$c['label'], $c['count']], $rows[0]['topCauses']));

        $this->getWithDateRange('reports.entry-types')->assertOk()->assertSee('Falsches Teil (2)');
        $this->getWithDateRange('reports.entry-types.drilldown.causes', ['entry_type_id' => $this->entryType->sqid, 'cause' => $wrongPart->sqid])
            ->assertOk()
            ->assertViewHas('timeEntries', fn ($entries): bool => $entries->count() === 3);
    }

    /**
     * MVP-1922: Zahl und Link zeigen dieselbe Menge — mit Projektfilter, ausgeblendeten
     * Kunden und in der Zeile „Ohne Auftragstyp“, für alle drei Detailseiten.
     */
    public function test_drilldown_links_show_the_same_orders_as_the_number(): void {
        $cause = \App\Models\Classification\Classification::factory()->forOrganization($this->organization->id)
            ->domain(\App\Enums\Classification\ClassificationDomain::ReworkReason)->create(['label' => 'Falsches Teil']);
        $hidden = \App\Models\Customer\Customer::factory()->create(['organization_id' => $this->organization->id, 'exclude_from_reports' => true]);
        $otherProject = Project::create(['organization_id' => $this->organization->id, 'name' => 'Anderes Projekt', 'status' => ProjectStatus::Active->value, 'created_by' => $this->user->id]);
        $orders = [
            'mine' => $this->createEntryTypeDiaryEntry(),
            'other project' => tap($this->createEntryTypeDiaryEntry(), fn (DiaryEntry $e) => $e->forceFill(['project_id' => $otherProject->id])->saveQuietly()),
            'hidden customer' => tap($this->createEntryTypeDiaryEntry(), fn (DiaryEntry $e) => $e->forceFill(['project_id' => null, 'customer_id' => $hidden->id])->saveQuietly()),
            'untyped' => tap($this->createEntryTypeDiaryEntry(), fn (DiaryEntry $e) => $e->forceFill(['entry_type_id' => null])->saveQuietly()),
        ];
        foreach ($orders as $label => $order) {
            $this->createEntryTypeWorkTimeEntry($order);
            TimeEntry::query()->where('diary_entry_id', $order->id)->update(['rework_reason_classification_id' => $cause->id]);
            $this->createEntryTypeProtocol($order, 'Protokoll ' . $label);
            $this->createEntryTypeOpenIssue($order, 'Punkt ' . $label);
        }

        // Was die Links der Zeile zeigen, gegen das, was die Zeile zählt.
        $assertRow = function (array $query, int $typeId, array $expected) use ($orders, $cause): void {
            $page = $this->getWithDateRange('reports.entry-types', $query)->assertOk();
            $row = collect($page->viewData('rows'))->firstWhere('entryTypeId', $typeId);
            $count = count($expected);
            $this->assertSame([$count, $count, $count, [$count]], [$row['entryCount'], $row['reworkCount'], $row['escalationCount'], array_column($row['topCauses'], 'count')]);

            $params = ($page->viewData('drilldownParams'))($typeId);
            $page->assertSee(route('reports.entry-types.drilldown.protocols', $params));
            $titles = static fn (string $prefix): array => array_map(static fn (string $label): string => $prefix . $label, $expected);

            $protocols = $this->getWithDateRange('reports.entry-types.drilldown.protocols', $params)->assertOk()->viewData('protocols');
            $this->assertEqualsCanonicalizing($titles('Protokoll '), $protocols->pluck('title')->all());
            $issues = $this->getWithDateRange('reports.entry-types.drilldown.open-issues', $params + ['escalated' => 1])->assertOk()->viewData('issues');
            $this->assertEqualsCanonicalizing($titles('Punkt '), $issues->pluck('title')->all());
            $times = $this->getWithDateRange('reports.entry-types.drilldown.causes', $params + ['cause' => $cause->sqid])->assertOk()->viewData('timeEntries');
            $this->assertEqualsCanonicalizing(array_map(static fn (string $label): int => $orders[$label]->id, $expected), $times->pluck('diary_entry_id')->all());
        };

        $assertRow([], $this->entryType->id, ['mine', 'other project']);
        $assertRow(['include_excluded' => 1], $this->entryType->id, ['mine', 'other project', 'hidden customer']);
        $assertRow(['project' => $this->project->sqid], $this->entryType->id, ['mine']);
        $assertRow([], 0, ['untyped']);

        // Das Auftragsbuch behält den Projektfilter.
        $url = $this->getWithDateRange('reports.entry-types', ['project' => $this->project->sqid])->viewData('orderListUrl');
        $this->assertStringContainsString('project=' . $this->project->sqid, $url($this->entryType->id));
    }

    /** Öffnet jemand die Analyse mit eigenem Zeitraum, gilt er auch auf der Detailseite. */
    /** MVP-1934: Das Auftragsbuch übernimmt Person und ausgeblendete Kunden der Analyse. */
    public function test_the_order_list_keeps_person_and_hidden_customers(): void {
        $hidden = \App\Models\Customer\Customer::factory()->create(['organization_id' => $this->organization->id, 'exclude_from_reports' => true]);
        $colleague = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        // Das Auftragsbuch zählt nach Ausführungszeitraum; die Factory würfelt ihn.
        $when = ['start_at' => now()->subDays(2), 'end_at' => now()->subDays(2)->addHour(), 'is_archived' => false];
        $mine = $this->createEntryTypeDiaryEntry();
        $mine->forceFill($when + ['content' => 'Eigener Auftrag'])->saveQuietly();
        $other = $this->createEntryTypeDiaryEntry();
        $other->forceFill($when + ['content' => 'Auftrag der Kollegin', 'user_id' => $colleague->id])->saveQuietly();
        $concealed = $this->createEntryTypeDiaryEntry();
        $concealed->forceFill($when + ['content' => 'Interner Kunde', 'customer_id' => $hidden->id, 'project_id' => null])->saveQuietly();

        $shown = function (array $query): array {
            $url = $this->getWithDateRange('reports.entry-types', $query)->viewData('orderListUrl');

            return $this->actingAs($this->user)->followingRedirects()->get($url($this->entryType->id))->assertOk()
                ->viewData('entries')->pluck('content')->sort()->values()->all();
        };

        $this->assertSame(['Auftrag der Kollegin', 'Eigener Auftrag'], $shown([]));
        $this->assertSame(['Eigener Auftrag'], $shown(['user' => $this->user->sqid]));
        $this->assertSame(['Auftrag der Kollegin', 'Eigener Auftrag', 'Interner Kunde'], $shown(['include_excluded' => 1]));
    }

    public function test_drilldown_keeps_the_period_of_the_report(): void {
        $old = $this->createEntryTypeDiaryEntry();
        $old->forceFill(['created_at' => now()->subDays(60)])->saveQuietly();
        $this->createEntryTypeOpenIssue($old, 'Punkt von früher');
        $this->createEntryTypeOpenIssue($this->createEntryTypeDiaryEntry(), 'Punkt von jetzt');

        $page = $this->getWithDateRange('reports.entry-types', ['from' => now()->subDays(70)->toDateString(), 'to' => now()->subDays(50)->toDateString()]);
        $params = ($page->viewData('drilldownParams'))($this->entryType->id);

        $this->getWithDateRange('reports.entry-types.drilldown.open-issues', $params)
            ->assertOk()->assertSeeText('Punkt von früher')->assertDontSeeText('Punkt von jetzt');
    }

    private function getWithDateRange(string $routeName, array $parameters = []): TestResponse {
        return $this->actingAs($this->user)
            ->withSession($this->dateRangeSession(now()->subDays(30)->toDateString(), now()->toDateString()))
            ->get(route($routeName, $parameters));
    }

    private function createEntryTypeDiaryEntry(?int $plannedMinutes = 60): DiaryEntry {
        $attributes = [
            'organization_id' => $this->organization->id,
            'project_id' => $this->project->id,
            'entry_type_id' => $this->entryType->id,
            'created_at' => now()->subDays(2),
        ];

        if ($plannedMinutes !== null) {
            $attributes['planned_minutes'] = $plannedMinutes;
        }

        return DiaryEntry::factory()->for($this->user)->create($attributes);
    }

    private function createEntryTypeWorkTimeEntry(DiaryEntry $entry): void {
        TimeEntry::create([
            'organization_id' => $this->organization->id,
            'project_id' => $this->project->id,
            'diary_entry_id' => $entry->id,
            'user_id' => $this->user->id,
            'date' => now()->subDays(2)->toDateString(),
            'started_at' => now()->subDays(2)->setTime(10, 0)->toDateTimeString(),
            'ended_at' => now()->subDays(2)->setTime(11, 0)->toDateTimeString(),
            'kind' => TimeEntryKind::Work->value,
            'billable' => true,
        ]);
    }

    private function createEntryTypeOpenIssue(DiaryEntry $entry, string $title): OpenIssue {
        return OpenIssue::create([
            'organization_id' => $this->organization->id,
            'subject_type' => MorphMap::alias(DiaryEntry::class),
            'subject_id' => $entry->id,
            'source_type' => OpenIssueSource::Manual->value,
            'source_ref_id' => null,
            'title' => $title,
            'description' => null,
            'category' => 'entry',
            'severity' => OpenIssueSeverity::High->value,
            'status' => OpenIssueStatus::Blocked->value,
            'assignee_user_id' => $this->user->id,
            'due_at' => now()->addDays(2),
            'visibility' => OpenIssueVisibility::Internal->value,
            'closed_at' => null,
            'closed_by_user_id' => null,
            'closed_reason' => null,
            'created_by_user_id' => $this->user->id,
        ]);
    }

    private function createEntryTypeProtocol(DiaryEntry $entry, string $title): Protocol {
        return Protocol::factory()->for($entry, 'subject')->state([
            'organization_id' => $this->organization->id,
            'created_by_user_id' => $this->user->id,
            'type' => ProtocolType::Defect->value,
            'title' => $title,
            'occurred_at' => now()->subDays(2),
        ])->create();
    }
}
