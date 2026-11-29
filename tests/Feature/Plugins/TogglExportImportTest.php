<?php
/*
 * Created on   : Mon Jun 01 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TogglExportImportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\Project\ProjectStatus;
use App\Enums\TimeApproval\MonthClosureStatus;
use App\Models\Customer\{Customer, ForeignCustomer};
use App\Models\Integration\{ExternalReference, ExternalReferenceAlias, IntegrationInboxItem};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\{MonthClosure, TimeEntry};
use App\Plugins\Toggl\Services\TogglExportImporter;
use App\Plugins\Toggl\TogglPlugin;
use App\Services\Stammdaten\{CustomerMergeService, ProjectMergeService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

class TogglExportImportTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private string $base;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $owner = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->organization->forceFill(['owner_id' => $owner->id])->save();

        $this->base = sys_get_temp_dir() . '/toggl_export_' . uniqid();
        $this->buildOwn($this->base . '/OwnWs');
        $this->buildCustomer($this->base . '/BigCorp');
    }

    protected function tearDown(): void {
        $this->rrmdir($this->base);
        parent::tearDown();
    }

    private function modes(): array {
        return [
            'OwnWs' => ['mode' => TogglExportImporter::MODE_OWN],
            'BigCorp' => ['mode' => TogglExportImporter::MODE_CUSTOMER, 'customer_name' => 'BigCorp'],
        ];
    }

    public function test_dry_run_reports_counts_without_persisting(): void {
        $result = (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            $this->modes(),
            TogglExportImporter::USER_PER_EMAIL_CREATE,
            dryRun: true,
        );

        $this->assertTrue($result['dry_run']);
        $this->assertSame(2, $result['totals']['customers_created']); // Acme + BigCorp
        $this->assertSame(1, $result['totals']['foreign_customers_created']); // Internal (unter BigCorp)
        $this->assertSame(2, $result['totals']['projects_created']);  // Website + Rollout
        $this->assertSame(1, $result['totals']['users_created']);     // dev@ (einmal)
        $this->assertSame(2, $result['totals']['entries_created']);

        // Nichts gespeichert.
        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, TimeEntry::query()->count());
    }

    public function test_import_creates_and_maps_correctly(): void {
        (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            $this->modes(),
            TogglExportImporter::USER_PER_EMAIL_CREATE,
            dryRun: false,
        );

        $acme = Customer::query()->where('name', 'Acme')->first();
        $bigcorp = Customer::query()->where('name', 'BigCorp')->first();
        $this->assertNotNull($acme);
        $this->assertNotNull($bigcorp);
        // Der interne Toggl-Client "Internal" wird NICHT als Kunde, sondern als
        // Fremdkunde unter der Firma "BigCorp" angelegt.
        $this->assertNull(Customer::query()->where('name', 'Internal')->first());
        $internal = ForeignCustomer::query()->where('name', 'Internal')->first();
        $this->assertNotNull($internal);
        $this->assertSame($bigcorp->id, $internal->customer_id);

        $website = Project::query()->where('name', 'Website')->first();
        // Kunden-Workspace: Projektname unverändert, Verknüpfung über foreign_customer_id.
        $rollout = Project::query()->where('name', 'Rollout')->first();
        $this->assertNotNull($rollout);
        $this->assertSame($acme->id, $website->customer_id);
        $this->assertSame($bigcorp->id, $rollout->customer_id);
        $this->assertSame($internal->id, $rollout->foreign_customer_id);

        // Toggl liefert billable für jedes Projekt (Free-Plan: immer false) —
        // false ist kein Signal und bleibt „erben" (null), nur true wird übernommen.
        $this->assertNull($website->billable);
        $this->assertTrue((bool) $rollout->billable);

        $dev = User::query()->where('email', 'dev@example.com')->first();
        $this->assertNotNull($dev);

        $this->assertSame(2, TimeEntry::query()->count());
        $this->assertSame(2, TimeEntry::query()->where('user_id', $dev->id)->count());
        $this->assertSame(60, TimeEntry::query()->where('project_id', $website->id)->first()->minutes);
    }

    public function test_existing_customer_is_reused_not_duplicated(): void {
        Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Acme']);

        $result = (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            ['OwnWs' => ['mode' => TogglExportImporter::MODE_OWN]],
            TogglExportImporter::USER_PER_EMAIL_CREATE,
            dryRun: false,
        );

        $this->assertSame(1, Customer::query()->where('name', 'Acme')->count());
        $this->assertSame(1, $result['workspaces'][0]['customers_reused']);
    }

    public function test_same_project_name_across_end_customers_stays_separate(): void {
        $dir = $this->base . '/MultiEnd';
        @mkdir($dir, 0777, true);
        file_put_contents($dir . '/clients.json', json_encode([
            ['id' => 1, 'name' => 'Kunde A', 'archived' => false],
            ['id' => 2, 'name' => 'Kunde B', 'archived' => false],
        ]));
        file_put_contents($dir . '/projects.json', json_encode([
            ['id' => 10, 'name' => 'DATEV', 'client_id' => 1, 'client_name' => 'Kunde A', 'active' => true],
            ['id' => 11, 'name' => 'DATEV', 'client_id' => 2, 'client_name' => 'Kunde B', 'active' => true],
        ]));
        file_put_contents($dir . '/workspace_users.json', json_encode([]));
        $this->writeCsv($dir . '/Toggl_time_entries_2025-01-01_to_2025-12-31.csv', [
            ['Dev', 'dev@example.com', 'Kunde A', 'DATEV', '', 'A', 'No', '2025-03-01', '09:00:00', '2025-03-01', '10:00:00', '01:00:00', ''],
            ['Dev', 'dev@example.com', 'Kunde B', 'DATEV', '', 'B', 'No', '2025-03-02', '09:00:00', '2025-03-02', '10:00:00', '01:00:00', ''],
        ]);

        (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            ['MultiEnd' => ['mode' => TogglExportImporter::MODE_CUSTOMER, 'customer_name' => 'Acme Holding']],
            TogglExportImporter::USER_SINGLE,
            dryRun: false,
        );

        $holding = Customer::query()->where('name', 'Acme Holding')->first();
        $this->assertNotNull($holding);
        // Zwei Fremdkunden, zwei eigenständige "DATEV"-Projekte (nicht gemerged).
        $this->assertSame(2, ForeignCustomer::query()->where('customer_id', $holding->id)->count());
        $this->assertSame(2, Project::query()->where('customer_id', $holding->id)->where('name', 'DATEV')->count());
        $this->assertSame(2, TimeEntry::query()->whereIn('project_id', Project::query()->where('customer_id', $holding->id)->pluck('id'))->count());
    }

    public function test_import_is_idempotent(): void {
        $importer = new TogglExportImporter;
        $importer->import($this->base, $this->organization, $this->modes(), TogglExportImporter::USER_PER_EMAIL_CREATE, dryRun: false);
        $second = $importer->import($this->base, $this->organization, $this->modes(), TogglExportImporter::USER_PER_EMAIL_CREATE, dryRun: false);

        $this->assertSame(2, TimeEntry::query()->count());
        $this->assertSame(2, $second['totals']['entries_skipped']);
        $this->assertSame(0, $second['totals']['entries_created']);
    }

    /** Monatssperre: der Eintrag im freigegebenen Monat wird nicht gebucht und steht einmal im Integrations-Eingang. */
    public function test_entry_in_a_locked_month_is_not_booked_and_reported_once(): void {
        $owner = User::query()->findOrFail($this->organization->owner_id);
        $closure = MonthClosure::query()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $owner->id,
            'period_year' => 2025,
            'period_month' => 1,
            'status' => MonthClosureStatus::Locked,
            'days_total' => 31,
            'days_with_attendance' => 0,
            'days_closed' => 0,
        ]);

        $first = (new TogglExportImporter)->import($this->base, $this->organization, $this->modes(), TogglExportImporter::USER_SINGLE, dryRun: false);
        (new TogglExportImporter)->import($this->base, $this->organization, $this->modes(), TogglExportImporter::USER_SINGLE, dryRun: false);

        // OwnWs liegt im Januar 2025 (gesperrt), BigCorp im Februar.
        $this->assertSame(1, $first['totals']['entries_locked']);
        $this->assertSame(1, $first['totals']['entries_created']);
        $this->assertSame(1, TimeEntry::query()->count());
        $case = IntegrationInboxItem::query()->where('plugin_id', TogglPlugin::ID)->where('case_type', IntegrationInboxItem::CASE_CONFLICT)->sole();
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_CREATED, $case->remote_snapshot['reason'] ?? null);

        $closure->update(['status' => MonthClosureStatus::Reopened]);
        $third = (new TogglExportImporter)->import($this->base, $this->organization, $this->modes(), TogglExportImporter::USER_SINGLE, dryRun: false);

        $this->assertSame(0, $third['totals']['entries_locked']);
        $this->assertSame(1, $third['totals']['entries_created']);
        $this->assertSame(2, TimeEntry::query()->count());
        $this->assertSame(IntegrationInboxStatus::ResolvedCreated, $case->fresh()?->status);
    }

    public function test_reimport_after_project_merge_reuses_merge_target(): void {
        $importer = new TogglExportImporter;
        $modes = ['OwnWs' => ['mode' => TogglExportImporter::MODE_OWN]];
        $importer->import($this->base, $this->organization, $modes, TogglExportImporter::USER_PER_EMAIL_CREATE, dryRun: false);

        // "Website" wird in ein anders benanntes Ziel gemerged (Quelle gelöscht,
        // Toggl-Schlüssel zeigt aufs Ziel) — der erneute Abruf darf "Website"
        // nicht neu anlegen.
        $website = Project::query()->where('name', 'Website')->firstOrFail();
        $relaunch = Project::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $website->customer_id,
            'name' => 'Relaunch',
        ]);
        app(ProjectMergeService::class)->merge($website, $relaunch);

        $second = $importer->import($this->base, $this->organization, $modes, TogglExportImporter::USER_PER_EMAIL_CREATE, dryRun: false);

        $this->assertNull(Project::query()->where('name', 'Website')->first());
        $this->assertSame(0, $second['totals']['projects_created']);
        $this->assertSame(1, $second['totals']['projects_reused']);
        $this->assertSame(1, TimeEntry::query()->count());
        $this->assertSame($relaunch->id, TimeEntry::query()->firstOrFail()->project_id);

        $ref = ExternalReference::query()
            ->where('external_type', 'project')
            ->where('external_id', 'acme|website')
            ->firstOrFail();
        $this->assertSame($relaunch->id, $ref->referenceable_id);
    }

    public function test_reimport_after_merge_of_two_imported_projects_books_via_alias(): void {
        $dir = $this->base . '/MergeWs';
        @mkdir($dir, 0777, true);
        file_put_contents($dir . '/clients.json', json_encode([
            ['id' => 1, 'name' => 'Acme', 'archived' => false],
        ]));
        file_put_contents($dir . '/projects.json', json_encode([
            ['id' => 10, 'name' => 'Wartung', 'client_id' => 1, 'client_name' => 'Acme', 'active' => true],
            ['id' => 11, 'name' => 'Wartung Alt', 'client_id' => 1, 'client_name' => 'Acme', 'active' => true],
        ]));
        file_put_contents($dir . '/workspace_users.json', json_encode([]));
        $rows = [
            ['Dev', 'dev@example.com', 'Acme', 'Wartung', '', 'A', 'No', '2025-04-01', '09:00:00', '2025-04-01', '10:00:00', '01:00:00', ''],
            ['Dev', 'dev@example.com', 'Acme', 'Wartung Alt', '', 'B', 'No', '2025-04-02', '09:00:00', '2025-04-02', '10:00:00', '01:00:00', ''],
        ];
        $this->writeCsv($dir . '/Toggl_time_entries_2025-01-01_to_2025-12-31.csv', $rows);

        $importer = new TogglExportImporter;
        $modes = ['MergeWs' => ['mode' => TogglExportImporter::MODE_OWN]];
        $importer->import($this->base, $this->organization, $modes, TogglExportImporter::USER_SINGLE, dryRun: false);

        // Beide Projekte tragen eigene Toggl-Schlüssel → beim Merge wird der
        // Quell-Schlüssel als Alias aufs Ziel gesichert.
        $target = Project::query()->where('name', 'Wartung')->firstOrFail();
        $source = Project::query()->where('name', 'Wartung Alt')->firstOrFail();
        app(ProjectMergeService::class)->merge($source, $target);

        // Erneuter Abruf inkl. neuem Eintrag auf dem gemergten Toggl-Projekt.
        $rows[] = ['Dev', 'dev@example.com', 'Acme', 'Wartung Alt', '', 'C', 'No', '2025-04-03', '09:00:00', '2025-04-03', '10:00:00', '01:00:00', ''];
        $this->writeCsv($dir . '/Toggl_time_entries_2025-01-01_to_2025-12-31.csv', $rows);
        $second = $importer->import($this->base, $this->organization, $modes, TogglExportImporter::USER_SINGLE, dryRun: false);

        $this->assertSame(0, $second['totals']['projects_created']);
        $this->assertNull(Project::query()->where('name', 'Wartung Alt')->first());
        // Der neue Eintrag bucht über den Alias aufs Merge-Ziel.
        $this->assertSame(1, $second['totals']['entries_created']);
        $this->assertSame(3, TimeEntry::query()->where('project_id', $target->id)->count());

        $alias = ExternalReferenceAlias::query()
            ->where('external_type', 'project')
            ->where('external_id', 'acme|wartung alt')
            ->firstOrFail();
        $this->assertSame($target->id, $alias->referenceable_id);
    }

    public function test_reimport_after_customer_merge_reuses_merge_target(): void {
        $importer = new TogglExportImporter;
        $modes = ['OwnWs' => ['mode' => TogglExportImporter::MODE_OWN]];
        $importer->import($this->base, $this->organization, $modes, TogglExportImporter::USER_PER_EMAIL_CREATE, dryRun: false);

        $acme = Customer::query()->where('name', 'Acme')->firstOrFail();
        $acmeGmbh = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Acme GmbH']);
        app(CustomerMergeService::class)->merge($acme, $acmeGmbh);

        $second = $importer->import($this->base, $this->organization, $modes, TogglExportImporter::USER_PER_EMAIL_CREATE, dryRun: false);

        // Kein neuer "Acme"-Kunde — der Toggl-Client-Schlüssel zeigt aufs Merge-Ziel.
        $this->assertNull(Customer::query()->where('name', 'Acme')->first());
        $this->assertSame(0, $second['totals']['customers_created']);
        $this->assertSame(0, $second['totals']['projects_created']);
        $this->assertSame($acmeGmbh->id, Project::query()->where('name', 'Website')->firstOrFail()->customer_id);
    }

    public function test_explicit_customer_id_uses_selected_customer(): void {
        $selected = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Selected Corp']);

        $result = (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            ['BigCorp' => ['mode' => TogglExportImporter::MODE_CUSTOMER, 'customer_id' => $selected->id]],
            TogglExportImporter::USER_SINGLE,
            dryRun: false,
        );

        // Kein neuer "BigCorp"-Kunde — alles hängt unter dem gewählten Kunden.
        $this->assertNull(Customer::query()->where('name', 'BigCorp')->first());
        $this->assertSame(1, Customer::query()->count());
        $this->assertSame(1, $result['workspaces'][0]['customers_reused']);
        $this->assertSame(0, $result['workspaces'][0]['customers_created']);

        $rollout = Project::query()->where('name', 'Rollout')->first();
        $internal = ForeignCustomer::query()->where('name', 'Internal')->first();
        $this->assertSame($selected->id, $rollout->customer_id);
        $this->assertSame($selected->id, $internal->customer_id);
    }

    public function test_explicit_user_map_assigns_entries_to_mapped_user(): void {
        $mapped = User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'mapped@example.com', 'name' => 'Mapped']);

        (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            ['OwnWs' => ['mode' => TogglExportImporter::MODE_OWN]],
            TogglExportImporter::USER_PER_EMAIL,
            dryRun: false,
            userMap: ['dev@example.com' => $mapped->id],
        );

        // dev@ wird NICHT neu angelegt; der Eintrag läuft auf den zugeordneten Benutzer.
        $this->assertNull(User::query()->where('email', 'dev@example.com')->first());
        $website = Project::query()->where('name', 'Website')->first();
        $entry = TimeEntry::query()->where('project_id', $website->id)->first();
        $this->assertSame($mapped->id, $entry->user_id);
    }

    public function test_long_description_is_stored_in_full(): void {
        // Historische Toggl-Notizen können > 500 Zeichen lang sein. Nach dem
        // Verbreitern der Spalte auf TEXT dürfen sie vollständig gespeichert
        // werden, statt den Import abzubrechen oder gekappt zu werden.
        $dir = sys_get_temp_dir() . '/toggl_long_' . uniqid();
        $long = trim(str_repeat('Lange Besprechungsnotiz mit vielen Details -> ', 30)); // ~1.4k Zeichen
        @mkdir($dir . '/LongWs', 0777, true);
        file_put_contents($dir . '/LongWs/clients.json', json_encode([
            ['id' => 1, 'name' => 'Acme', 'archived' => false],
        ]));
        file_put_contents($dir . '/LongWs/projects.json', json_encode([
            ['id' => 10, 'name' => 'Website', 'client_id' => 1, 'client_name' => 'Acme', 'active' => true],
        ]));
        file_put_contents($dir . '/LongWs/workspace_users.json', json_encode([
            ['id' => 1, 'email' => 'dev@example.com', 'name' => 'Dev'],
        ]));
        $this->writeCsv($dir . '/LongWs/Toggl_time_entries_2025-01-01_to_2025-12-31.csv', [
            ['Dev', 'dev@example.com', 'Acme', 'Website', '', $long, 'No', '2025-03-02', '09:00:00', '2025-03-02', '10:00:00', '01:00:00', ''],
        ]);

        (new TogglExportImporter)->import(
            $dir,
            $this->organization,
            ['LongWs' => ['mode' => TogglExportImporter::MODE_OWN]],
            TogglExportImporter::USER_PER_EMAIL_CREATE,
            dryRun: false,
        );

        $entry = TimeEntry::query()->latest('id')->first();
        $this->assertNotNull($entry);
        $this->assertGreaterThan(500, mb_strlen((string) $entry->description));
        $this->assertStringContainsString('Besprechungsnotiz', (string) $entry->description);

        $this->rrmdir($dir);
    }

    public function test_zip_upload_extracts_and_detects_workspaces(): void {
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);

        $zipPath = sys_get_temp_dir() . '/toggl_upload_' . uniqid() . '.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE);
        $zip->addFromString('AcmeWs/clients.json', (string) json_encode([['id' => 1, 'name' => 'Acme', 'archived' => false]]));
        $zip->addFromString('AcmeWs/projects.json', (string) json_encode([['id' => 10, 'name' => 'Website', 'client_id' => 1, 'client_name' => 'Acme', 'active' => true]]));
        $zip->addFromString('AcmeWs/workspace_users.json', (string) json_encode([['id' => 1, 'email' => 'dev@example.com', 'name' => 'Dev']]));
        $zip->close();

        $file = new \Illuminate\Http\UploadedFile($zipPath, 'export.zip', 'application/zip', null, true);

        $response = $this->actingAs($admin)->post(route('admin.toggl.import-export.upload'), ['archive' => $file]);
        $response->assertRedirect();

        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertArrayHasKey('path', $q);
        $this->assertDirectoryExists($q['path']);
        $this->assertContains('AcmeWs', \App\Plugins\Toggl\Sources\TogglWorkspaceReader::detectWorkspaces($q['path']));

        $this->actingAs($admin)->get(route('admin.toggl.import-export', ['path' => $q['path']]))
            ->assertOk()
            ->assertSee('AcmeWs');

        @unlink($zipPath);
        $this->rrmdir($q['path']);
    }

    public function test_reset_clears_preview_summary(): void {
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($admin)
            ->withSession(['toggl_export_summary' => ['dry_run' => true, 'workspaces' => [], 'totals' => []]])
            ->post(route('admin.toggl.import-export.reset'))
            ->assertRedirect();

        $this->actingAs($admin)->get(route('admin.toggl.import-export'))
            ->assertOk()
            ->assertDontSee(__('Vorschau (nicht gespeichert)'));
    }

    /**
     * Backfill 2026_11_06: Toggl-referenzierte Projekte mit hartem
     * billable=false gehen zurück auf null (= erben); explizites true und
     * Projekte ohne Toggl-Referenz bleiben unangetastet.
     */
    public function test_backfill_migration_resets_toggl_billable_false_to_inherit(): void {
        $makeProject = fn(string $name, ?bool $billable) => Project::create([
            'organization_id' => $this->organization->id,
            'name' => $name,
            'status' => ProjectStatus::Active->value,
            'billable' => $billable,
        ]);
        $togglFalse = $makeProject('Toggl false', false);
        $togglTrue = $makeProject('Toggl true', true);
        $aliasFalse = $makeProject('Toggl alias false', false);
        $manualFalse = $makeProject('Ohne Referenz', false);

        $refType = (new Project)->getMorphClass();
        ExternalReference::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => 'toggl',
            'external_type' => 'project',
            'external_id' => 'acme|toggl false',
            'referenceable_type' => $refType,
            'referenceable_id' => $togglFalse->id,
        ]);
        ExternalReference::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => 'toggl',
            'external_type' => 'project',
            'external_id' => 'acme|toggl true',
            'referenceable_type' => $refType,
            'referenceable_id' => $togglTrue->id,
        ]);
        ExternalReferenceAlias::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => 'toggl',
            'external_type' => 'project',
            'external_id' => 'acme|toggl alias false',
            'referenceable_type' => $refType,
            'referenceable_id' => $aliasFalse->id,
        ]);

        $migration = require database_path('migrations/2026_11_06_100000_backfill_toggl_project_billable_to_inherit.php');
        $migration->up();

        $this->assertNull($togglFalse->fresh()->billable);
        $this->assertNull($aliasFalse->fresh()->billable);
        $this->assertTrue((bool) $togglTrue->fresh()->billable);
        $this->assertFalse((bool) $manualFalse->fresh()->billable);
    }

    // --- MVP-509: Benutzer-Auflösung des Workspace-Imports ------------------

    public function test_per_email_leaves_unknown_users_visibly_unbooked(): void {
        // Standardmodus: dev@example.com existiert nicht — kein Auto-Anlegen,
        // KEINE stille Buchung auf den Org-Owner, sichtbarer Ungelöst-Ausweis.
        $result = (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            ['OwnWs' => ['mode' => TogglExportImporter::MODE_OWN]],
            TogglExportImporter::USER_PER_EMAIL,
            dryRun: false,
        );

        $this->assertSame(0, $result['totals']['users_created']);
        $this->assertSame(0, $result['totals']['entries_created']);
        $this->assertSame(1, $result['totals']['entries_unresolved_user']);
        $this->assertSame(['dev@example.com' => 1], $result['totals']['unresolved_emails']);
        $this->assertNull(User::query()->where('email', 'dev@example.com')->first());
        $this->assertSame(0, TimeEntry::query()->count(), 'Kein stiller Owner-Fallback.');
    }

    public function test_per_email_books_existing_user_and_stored_mapping(): void {
        $anna = User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'dev@example.com']);
        // Zweiter Workspace-Eintrag über eine gespeicherte Zuordnung (abweichende Toggl-Adresse).
        $mapped = User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'intern@example.com']);
        (new \App\Plugins\Toggl\Services\TogglImportService)->rememberUserEmail($this->organization, 'extern@example.com', $mapped);
        $this->writeCsv($this->base . '/OwnWs/Toggl_time_entries_2025-01-01_to_2025-12-31.csv', [
            ['Dev', 'dev@example.com', 'Acme', 'Website', '', 'Arbeit', 'No', '2025-01-02', '09:00:00', '2025-01-02', '10:00:00', '01:00:00', ''],
            ['Ext', 'extern@example.com', 'Acme', 'Website', '', 'Extern', 'No', '2025-01-03', '09:00:00', '2025-01-03', '10:00:00', '01:00:00', ''],
        ]);

        $result = (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            ['OwnWs' => ['mode' => TogglExportImporter::MODE_OWN]],
            TogglExportImporter::USER_PER_EMAIL,
            dryRun: false,
        );

        $this->assertSame(2, $result['totals']['entries_created']);
        $this->assertSame(0, $result['totals']['entries_unresolved_user']);
        $this->assertSame(1, TimeEntry::query()->where('user_id', $anna->id)->count());
        $this->assertSame(1, TimeEntry::query()->where('user_id', $mapped->id)->count(), 'Gespeicherte user_email-Zuordnung greift auch im Workspace-Import.');
    }

    public function test_single_mode_books_configured_default_user_not_owner(): void {
        $default = User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'standard@example.com']);
        \App\Models\Platform\PluginSetting::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => \App\Plugins\Toggl\TogglPlugin::ID,
            'enabled' => true,
            'settings' => ['default_user_id' => $default->id],
        ]);

        $result = (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            ['OwnWs' => ['mode' => TogglExportImporter::MODE_OWN]],
            TogglExportImporter::USER_SINGLE,
            dryRun: false,
        );

        $this->assertSame(TogglExportImporter::USER_SINGLE, $result['user_mode']);
        $this->assertSame($default->name, $result['single_user_name'], 'Der Einbenutzer-Modus ist im Ergebnis sichtbar benannt.');
        $this->assertSame(1, TimeEntry::query()->where('user_id', $default->id)->count(), 'Konfigurierter Standard-Benutzer statt Org-Owner.');
        $this->assertSame(0, TimeEntry::query()->where('user_id', $this->organization->owner_id)->count());
    }

    public function test_empty_email_is_not_booked_to_owner_in_per_email_mode(): void {
        User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'dev@example.com']);
        $this->writeCsv($this->base . '/OwnWs/Toggl_time_entries_2025-01-01_to_2025-12-31.csv', [
            ['Dev', 'dev@example.com', 'Acme', 'Website', '', 'Mit Mail', 'No', '2025-01-02', '09:00:00', '2025-01-02', '10:00:00', '01:00:00', ''],
            ['Wer', '', 'Acme', 'Website', '', 'Ohne Mail', 'No', '2025-01-03', '09:00:00', '2025-01-03', '10:00:00', '01:00:00', ''],
        ]);

        $result = (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            ['OwnWs' => ['mode' => TogglExportImporter::MODE_OWN]],
            TogglExportImporter::USER_PER_EMAIL,
            dryRun: false,
        );

        $this->assertSame(1, $result['totals']['entries_created']);
        $this->assertSame(1, $result['totals']['entries_unresolved_user']);
        $this->assertArrayHasKey('', $result['totals']['unresolved_emails'], 'Ohne E-Mail-Signal wird sichtbar ausgewiesen.');
        $this->assertSame(0, TimeEntry::query()->where('user_id', $this->organization->owner_id)->count(), 'Leere E-Mail bucht nie den Owner.');
    }

    public function test_per_email_create_ignores_portal_and_deactivated_for_equality(): void {
        // Konten mit passender E-Mail, die kein Buchungsziel sein dürfen —
        // im Create-Modus entsteht stattdessen KEIN Duplikat-User (E-Mail ist
        // belegt), der Eintrag bleibt ungelöst statt falsch gebucht.
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'dev@example.com', 'customer_id' => $customer->id]);

        $result = (new TogglExportImporter)->import(
            $this->base,
            $this->organization,
            ['OwnWs' => ['mode' => TogglExportImporter::MODE_OWN]],
            TogglExportImporter::USER_PER_EMAIL,
            dryRun: false,
        );

        $this->assertSame(0, $result['totals']['entries_created'], 'Portalkonto ist kein Buchungsziel.');
        $this->assertSame(1, $result['totals']['entries_unresolved_user']);
        $this->assertSame(1, User::query()->where('email', 'dev@example.com')->count());
    }

    // --- Fixtures -----------------------------------------------------------

    private function buildOwn(string $dir): void {
        @mkdir($dir, 0777, true);
        file_put_contents($dir . '/clients.json', json_encode([
            ['id' => 1, 'name' => 'Acme', 'archived' => false],
        ]));
        file_put_contents($dir . '/projects.json', json_encode([
            ['id' => 10, 'name' => 'Website', 'client_id' => 1, 'client_name' => 'Acme', 'color' => '#112233', 'billable' => false, 'active' => true, 'start_date' => '2020-01-01'],
        ]));
        file_put_contents($dir . '/workspace_users.json', json_encode([
            ['id' => 1, 'email' => 'dev@example.com', 'name' => 'Dev', 'timezone' => 'Europe/Berlin'],
        ]));
        $this->writeCsv($dir . '/Toggl_time_entries_2025-01-01_to_2025-12-31.csv', [
            ['Dev', 'dev@example.com', 'Acme', 'Website', '', 'Arbeit', 'No', '2025-01-02', '09:00:00', '2025-01-02', '10:00:00', '01:00:00', ''],
        ]);
    }

    private function buildCustomer(string $dir): void {
        @mkdir($dir, 0777, true);
        file_put_contents($dir . '/clients.json', json_encode([
            ['id' => 2, 'name' => 'Internal', 'archived' => false],
        ]));
        file_put_contents($dir . '/projects.json', json_encode([
            ['id' => 20, 'name' => 'Rollout', 'client_id' => 2, 'client_name' => 'Internal', 'billable' => true, 'active' => true],
        ]));
        file_put_contents($dir . '/workspace_users.json', json_encode([
            ['id' => 1, 'email' => 'dev@example.com', 'name' => 'Dev'],
        ]));
        $this->writeCsv($dir . '/Toggl_time_entries_2025-01-01_to_2025-12-31.csv', [
            ['Dev', 'dev@example.com', 'Internal', 'Rollout', '', 'Kram', 'Yes', '2025-02-02', '09:00:00', '2025-02-02', '11:00:00', '02:00:00', ''],
        ]);
    }

    /** @param array<int, array<int, string>> $rows */
    private function writeCsv(string $path, array $rows): void {
        $header = ['User', 'Email', 'Client', 'Project', 'Task', 'Description', 'Billable', 'Start date', 'Start time', 'End date', 'End time', 'Duration', 'Tags'];
        $lines = [$this->csvLine($header)];
        foreach ($rows as $row) {
            $lines[] = $this->csvLine($row);
        }
        file_put_contents($path, implode("\n", $lines) . "\n");
    }

    /** @param array<int, string> $fields */
    private function csvLine(array $fields): string {
        return implode(',', array_map(static fn(string $f): string => '"' . str_replace('"', '""', $f) . '"', $fields));
    }

    private function rrmdir(string $dir): void {
        if (! is_dir($dir)) {
            return;
        }
        foreach ((array) scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * Sicherheitsaudit 2026-09-17 (files-trav-1): Die Ordnernamen kommen aus
     * dem Formular. Ein Eintrag wie `../../storage` hing sich sonst ungeprüft
     * an den gehärteten Stammpfad.
     */
    public function test_folder_names_cannot_escape_the_base_path(): void {
        $aussen = dirname($this->base) . '/toggl_fremd_' . uniqid();
        $this->buildOwn($aussen . '/Geheim');

        try {
            $result = (new TogglExportImporter)->import(
                $this->base,
                $this->organization,
                ['../' . basename($aussen) . '/Geheim' => ['mode' => TogglExportImporter::MODE_OWN]],
                TogglExportImporter::USER_PER_EMAIL_CREATE,
                dryRun: true,
            );

            $this->assertSame([], $result['workspaces'], 'Ein Pfad außerhalb des Stammordners darf nichts liefern.');
        } finally {
            $this->rrmdir($aussen);
        }
    }
}
