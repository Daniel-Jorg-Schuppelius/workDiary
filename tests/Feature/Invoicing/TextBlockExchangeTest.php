<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockExchangeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Invoicing;

use App\Enums\Export\{ExportEntity, ExportFormat};
use App\Enums\Import\ImportRunState;
use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Models\Integration\{ExportRun, ImportRun};
use App\Models\Invoicing\TextBlock;
use App\Models\Platform\{Organization, User};
use App\Services\Classification\BranchProfileInstaller;
use App\Services\Invoicing\TextBlocks\TextBlockRow;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Feature 186 (MVP-2012–2014): Branchenprofile, Export und Import, Übernahme der alten Übergabetexte. */
final class TextBlockExchangeTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->org = Organization::factory()->create(['locale' => 'de']);
        app()->instance('currentOrganization', $this->org);
        $this->user = User::factory()->buchhaltung()->create(['organization_id' => $this->org->id]);
        $this->actingAs($this->user);
    }

    /** @return array<string, array{string}> */
    public static function profiles(): array {
        $profiles = [];
        foreach (glob(dirname(__DIR__, 3) . '/database/data/branchprofiles/*.php') ?: [] as $file) {
            $profiles[basename($file, '.php')] = [$file];
        }

        return $profiles;
    }

    /** Ein ungültiger Baustein fiele beim Installieren still weg. */
    #[DataProvider('profiles')]
    public function test_profile_blocks_are_valid_in_all_languages(string $file): void {
        $rows = (require $file)['text_blocks'] ?? [];
        $this->assertNotSame([], $rows);
        $this->assertSame(count($rows), count(array_unique(array_column($rows, 'code'))), 'Schlüssel doppelt vergeben.');
        foreach ($rows as $row) {
            $block = new TextBlockRow($row['code'], $row['slot'], $row['documents'], $row['texts']);
            $this->assertSame([], $block->problems(), $row['code']);
            $this->assertSame(Locales::codes(), array_keys($block->texts), $row['code']);
        }
    }

    public function test_profile_adds_suggestions_and_never_overwrites_own_blocks(): void {
        $rows = (require database_path('data/branchprofiles/handwerk.php'))['text_blocks'];
        $own = TextBlock::factory()->create(['organization_id' => $this->org->id, 'key' => $rows[0]['code'], 'name' => 'Eigener', 'texts' => ['de' => 'Eigener Text'], 'is_default' => true]);
        $installer = new BranchProfileInstaller;

        $installer->install($this->org, 'handwerk', $this->user);
        $this->assertSame(count($rows), TextBlock::query()->count());
        $this->assertSame(['Eigener', ['de' => 'Eigener Text'], true], [$own->refresh()->name, $own->texts, $own->is_default]);
        $this->assertSame(0, TextBlock::query()->whereKeyNot($own->id)->where('is_default', true)->count(), 'Vorschläge belegen nichts vor, bis sie jemand zum Standard macht.');

        $changed = TextBlock::query()->whereKeyNot($own->id)->orderBy('id')->firstOrFail();
        $changed->update(['texts' => ['de' => 'Angepasst']]);
        $installer->install($this->org, 'handwerk', $this->user, true);
        $this->assertSame(['de' => 'Angepasst'], $changed->refresh()->texts);
        $this->assertSame(count($rows), TextBlock::query()->count());
    }

    public function test_export_and_import_round_trip(): void {
        TextBlock::factory()->forSlot(TextBlockSlot::Terms, TextBlockDocument::Quote, ['de' => "- Punkt \"eins\", zwei; drei\n\n- Punkt vier {{payment_terms_days}}", 'fr' => 'Délai'])
            ->create(['organization_id' => $this->org->id, 'key' => 'bedingungen', 'name' => 'Bedingungen', 'document_kinds' => ['quote', 'order_confirmation'], 'is_default' => true, 'sort_order' => 20]);
        TextBlock::factory()->forSlot(TextBlockSlot::Intro, TextBlockDocument::Dunning, ['de' => 'Letzte Mahnung'])
            ->create(['organization_id' => $this->org->id, 'key' => 'mahnung_3', 'name' => 'Stufe 3', 'dunning_level' => 3, 'is_default' => false, 'is_active' => false]);
        $before = $this->snapshot();

        $this->post(route('admin.data.export'), ['entity' => ExportEntity::TextBlocks->value, 'format' => ExportFormat::Csv->value])->assertSessionHasNoErrors()->assertRedirect();
        $csv = (string) Storage::disk('local')->get(ExportRun::query()->sole()->storage_path);
        $this->assertStringContainsString('mahnung_3', $csv);

        TextBlock::query()->where('key', 'mahnung_3')->forceDelete();
        TextBlock::query()->where('key', 'bedingungen')->update(['texts' => json_encode(['de' => 'Verstellt', 'it' => 'Resta'])]);
        TextBlock::query()->where('key', 'bedingungen')->update(['is_default' => false, 'sort_order' => 1]);
        $this->import($csv);

        $after = $this->snapshot();
        $this->assertSame('Resta', $after['bedingungen']['texts']['it'] ?? null, 'Eine leere Sprachspalte löscht nichts.');
        unset($after['bedingungen']['texts']['it']);
        $this->assertEquals($before, $after);
    }

    public function test_import_reports_invalid_rows(): void {
        $this->post(route('admin.imports.preflight'), ['entity' => 'text_blocks', 'file' => UploadedFile::fake()->createWithContent('bausteine.csv',
            "key;name;slot;document_kinds;text_de\ngut;Gut;intro;quote;Hallo\nschlecht;Schlecht;intro;quote;{{due_date}}\nfalsch;Falsch;line;dunning;Text\n")])->assertRedirect();
        $this->assertSame(['document_kinds', 'text_de'], ImportRun::query()->sole()->errors()->pluck('field')->unique()->sort()->values()->all());
    }

    /** Die Übergabetexte lagen als Organisationseinstellung; die Migration macht Bausteine daraus. */
    public function test_migration_turns_the_transfer_texts_into_blocks_and_back(): void {
        $settings = ['finance' => ['rate' => 12.5], 'invoicing' => ['quote_validity_days' => 30, 'transfer_intro_text' => 'Leistungen für :customer (:from – :to, :channel)', 'transfer_closing_text' => ' ']];
        DB::table('organizations')->where('id', $this->org->id)->update(['settings' => json_encode($settings)]);
        $migration = require database_path('migrations/2027_05_12_100200_move_transfer_texts_to_text_blocks.php');

        $migration->up();
        $block = TextBlock::query()->sole();
        $this->assertSame(['uebergabe_einleitung', ['billing_transfer'], ['de' => 'Leistungen für {{customer_name}} ({{service_from}} – {{service_to}}, {{channel}})'], true], [$block->key, $block->document_kinds, $block->texts, $block->is_default]);
        $this->assertSame([], (new TextBlockRow($block->key, $block->slot->value, $block->document_kinds, $block->texts))->problems());
        $this->assertEquals(['finance' => ['rate' => 12.5], 'invoicing' => ['quote_validity_days' => 30]], $this->org->refresh()->settings);

        $migration->down();
        $this->assertSame(0, TextBlock::query()->count());
        $this->assertSame('Leistungen für :customer (:from – :to, :channel)', data_get($this->org->refresh()->settings, 'invoicing.transfer_intro_text'));
    }

    private function import(string $csv): void {
        $this->post(route('admin.imports.preflight'), ['entity' => ExportEntity::TextBlocks->value, 'file' => UploadedFile::fake()->createWithContent('bausteine.csv', $csv)])->assertRedirect();
        $run = ImportRun::query()->sole();
        $this->assertSame(ImportRunState::AwaitingApproval, $run->state, (string) $run->errors()->get()->toJson());
        $this->post(route('admin.imports.confirm', $run))->assertRedirect();
        $this->assertSame(ImportRunState::Succeeded, $run->refresh()->state, (string) $run->errors()->get()->toJson());
    }

    /** @return array<string, array<string, mixed>> */
    private function snapshot(): array {
        return TextBlock::query()->orderBy('key')->get()->mapWithKeys(static fn (TextBlock $block): array => [
            $block->key => $block->only(['name', 'slot', 'document_kinds', 'texts', 'dunning_level', 'is_default', 'is_active', 'sort_order']),
        ])->all();
    }
}
