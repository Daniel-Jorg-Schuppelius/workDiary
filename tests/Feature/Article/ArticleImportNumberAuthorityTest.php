<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ArticleImportNumberAuthorityTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Article;

use App\Enums\Import\{ImportEntity, ImportErrorCode, ImportRunState};
use App\Enums\Numbering\NumberScope;
use App\Models\Article\Article;
use App\Models\Integration\{ImportRun, IntegrationInboxItem};
use App\Models\Numbering\NumberFormat;
use App\Models\Platform\{PluginSetting, User};
use App\Services\Article\Import\ArticleSpec;
use App\Services\Import\{DirectCsvImportService, ImportOutcome};
use App\Services\Numbering\NumberAuthority;
use CommonToolkit\Helper\FileSystem\File as ToolkitFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1855: Führt eine Warenwirtschaft die Artikelnummern, sucht der
 * CSV-Import weiter über Nummer und GTIN, schreibt sie aber nicht und legt
 * keine Artikel mit frei gewählter Nummer an. Jede betroffene Zeile trägt
 * einen Hinweis im Importergebnis.
 */
final class ArticleImportNumberAuthorityTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string GTIN = '4006381333931';

    private const string OTHER_GTIN = '4012345678901';

    private string $program;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
    }

    public function test_match_by_number_keeps_the_gtin_and_reports_the_row(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $spec = new ArticleSpec;

        [$outcome, $issue] = $spec->upsert($spec->normalize(['name' => 'Bohrer 5 mm HSS', 'number' => 'JTL-1', 'gtin' => self::OTHER_GTIN]), $this->organization);

        $this->assertSame(ImportOutcome::Updated, $outcome);
        $article->refresh();
        $this->assertSame('Bohrer 5 mm HSS', $article->name, 'Die übrigen Spalten werden importiert.');
        $this->assertSame(self::GTIN, $article->gtin);
        $this->assertSame('JTL-1', $article->number);
        $this->assertSame(ImportErrorCode::Blocked, $issue?->code);
        $this->assertSame('gtin', $issue->field);
        $this->assertSame((string) __('import.error.article_numbers.kept', ['program' => $this->program, 'columns' => 'gtin']), $issue->message);
    }

    public function test_match_by_gtin_keeps_the_number_and_reports_the_row(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $spec = new ArticleSpec;

        [$outcome, $issue] = $spec->upsert($spec->normalize(['name' => 'Bohrer 5 mm HSS', 'number' => 'EIGENE-7', 'gtin' => self::GTIN]), $this->organization);

        $this->assertSame(ImportOutcome::Updated, $outcome);
        $article->refresh();
        $this->assertSame('JTL-1', $article->number);
        $this->assertSame('Bohrer 5 mm HSS', $article->name);
        $this->assertSame('number', $issue?->field);
        $this->assertSame(1, Article::query()->where('organization_id', $this->organization->id)->count());
    }

    public function test_row_with_the_same_numbers_updates_without_a_hint(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $spec = new ArticleSpec;

        [$outcome, $issue] = $spec->upsert($spec->normalize(['name' => 'Bohrer 5 mm HSS', 'number' => 'JTL-1', 'gtin' => self::GTIN]), $this->organization);

        $this->assertSame(ImportOutcome::Updated, $outcome);
        $this->assertNull($issue);
        $this->assertSame('Bohrer 5 mm HSS', $article->refresh()->name);
    }

    public function test_unknown_number_creates_no_article_and_no_inbox_item(): void {
        $this->leadByMerchandiseSystem();
        $spec = new ArticleSpec;
        $row = $spec->normalize(['name' => 'Neuer Artikel', 'number' => 'EIGENE-7']);
        $message = (string) __('import.error.article_numbers.create', ['program' => $this->program]);

        foreach ([$spec->upsert($row, $this->organization), $spec->upsertOrStage($row, $this->organization)] as [$outcome, $issue]) {
            $this->assertSame(ImportOutcome::Failed, $outcome);
            $this->assertSame(ImportErrorCode::Blocked, $issue?->code);
            $this->assertSame($message, $issue->message);
        }
        $this->assertSame(0, Article::query()->where('organization_id', $this->organization->id)->count());
        $this->assertSame(0, IntegrationInboxItem::query()->where('organization_id', $this->organization->id)->count());
    }

    /** Wie im Artikelformular: Ohne Nummer lässt sich ein Artikel anlegen, die Nummer kommt mit dem Abgleich. */
    public function test_row_without_number_and_gtin_is_still_created(): void {
        $this->leadByMerchandiseSystem();
        $spec = new ArticleSpec;

        [$outcome, $issue] = $spec->upsert($spec->normalize(['name' => 'Montagepauschale']), $this->organization);

        $this->assertSame(ImportOutcome::Created, $outcome);
        $this->assertNull($issue);
        $created = Article::query()->where('organization_id', $this->organization->id)->where('name', 'Montagepauschale')->firstOrFail();
        $this->assertNull($created->number);
        $this->assertNull($created->gtin);
    }

    /** Gegenprobe: Führt workDiary die Nummern, schreibt der Import die GTIN wie bisher. */
    public function test_without_a_leading_system_the_import_writes_the_gtin(): void {
        $article = $this->article();
        $spec = new ArticleSpec;

        [$outcome, $issue] = $spec->upsert($spec->normalize(['name' => 'Bohrer 5 mm HSS', 'number' => 'JTL-1', 'gtin' => self::OTHER_GTIN]), $this->organization);

        $this->assertSame(ImportOutcome::Updated, $outcome);
        $this->assertNull($issue);
        $this->assertSame(self::OTHER_GTIN, $article->refresh()->gtin);

        [$created] = $spec->upsert($spec->normalize(['name' => 'Neuer Artikel', 'number' => 'EIGENE-7']), $this->organization);
        $this->assertSame(ImportOutcome::Created, $created);
    }

    public function test_direct_import_lists_the_hint_and_counts_the_row_as_updated(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $path = (string) tempnam(sys_get_temp_dir(), 'csv');
        ToolkitFile::write($path, "Nummer;GTIN;Name\nJTL-1;" . self::OTHER_GTIN . ";Bohrer 5 mm HSS\nEIGENE-7;;Neuer Artikel\n");

        $result = app(DirectCsvImportService::class)->import(new UploadedFile($path, 'artikel.csv', 'text/csv', null, true), ImportEntity::Articles, $this->organization);

        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['created']);
        $this->assertSame(1, $result['skipped']);
        $this->assertCount(2, $result['errors']);
        $this->assertStringContainsString((string) __('import.error.article_numbers.kept', ['program' => $this->program, 'columns' => 'gtin']), $result['errors'][0]);
        $this->assertStringContainsString((string) __('import.error.article_numbers.create', ['program' => $this->program]), $result['errors'][1]);
        $this->assertSame(self::GTIN, $article->refresh()->gtin);
    }

    /** Der Importlauf protokolliert den Hinweis je Zeile, ohne die Zeile als Fehler zu zählen. */
    public function test_import_run_records_the_hint_for_an_updated_row(): void {
        Storage::fake('local');
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $file = UploadedFile::fake()->createWithContent('artikel.csv', "number;gtin;name\nJTL-1;" . self::OTHER_GTIN . ";Bohrer 5 mm HSS\n");

        $this->actingAs($admin)->post(route('admin.imports.preflight'), ['entity' => ImportEntity::Articles->value, 'file' => $file])->assertRedirect();
        $run = ImportRun::query()->latest('id')->firstOrFail();
        $this->assertSame(ImportRunState::AwaitingApproval, $run->state);
        $this->actingAs($admin)->post(route('admin.imports.confirm', $run))->assertRedirect();

        $run->refresh();
        $this->assertSame(ImportRunState::Succeeded, $run->state);
        $this->assertSame(self::GTIN, $article->refresh()->gtin);
        $this->assertSame('Bohrer 5 mm HSS', $article->name);
        $this->assertSame(
            [(string) __('import.error.article_numbers.kept', ['program' => $this->program, 'columns' => 'gtin'])],
            $run->errors()->pluck('message')->all(),
        );
    }

    private function leadByMerchandiseSystem(): void {
        PluginSetting::create(['organization_id' => $this->organization->id, 'plugin_id' => 'jtl_wawi', 'enabled' => true, 'settings' => []]);
        NumberFormat::query()->updateOrCreate(
            ['organization_id' => $this->organization->id, 'scope' => NumberScope::Article->value],
            ['source' => 'jtl_wawi'],
        );
        $this->program = (string) app(NumberAuthority::class)->articleNumbersLockedBy($this->organization);
        $this->assertNotSame('', $this->program);
    }

    private function article(): Article {
        return Article::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Bohrer 5mm',
            'number' => 'JTL-1',
            'gtin' => self::GTIN,
        ]);
    }
}
