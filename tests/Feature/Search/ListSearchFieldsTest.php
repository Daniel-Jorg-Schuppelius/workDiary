<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ListSearchFieldsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Search;

use App\Models\Access\KeyHandover;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Asset\Asset;
use App\Models\Classification\{EntryType, Tag};
use App\Models\Communication\Comment;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Inventory\StockSerial;
use App\Models\Platform\{Organization, User};
use App\Models\Project\Project;
use App\Models\Supplier\Supplier;
use App\Services\UI\DateRangeContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Die Suchfelder der Listen finden ihr naheliegendes Hauptfeld (MVP-1953). */
final class ListSearchFieldsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->admin = $this->orgAdmin(['name' => 'Anna Admin']);
        app(DateRangeContext::class)->set(DateRangeContext::PRESET_THIS_YEAR);
    }

    /** @param array<string, mixed> $attributes */
    private function order(array $attributes): DiaryEntry {
        return DiaryEntry::factory()->create($attributes + [
            'organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'assigned_user_id' => null,
            'title' => 'Auftrag', 'content' => 'Inhalt', 'response' => null, 'customer_id' => null, 'project_id' => null, 'asset_id' => null,
            'start_at' => '2027-07-10 08:00:00', 'end_at' => '2027-07-10 10:00:00', 'is_archived' => false,
        ]);
    }

    /** @return list<int> Treffer der Auftragssuche */
    private function found(string $term): array {
        return DiaryEntry::query()->search($term)->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    public function test_the_order_list_finds_what_the_global_search_finds(): void {
        $org = ['organization_id' => $this->organization->id];
        $customer = Customer::factory()->create($org + ['name' => 'Beispiel Gemeinde', 'number' => 'K-4711', 'company' => 'Rathaus Nord']);
        $project = Project::factory()->create($org + ['name' => 'Umbau Süd', 'number' => 'P-2027-9']);
        $asset = Asset::factory()->create($org + ['name' => 'Heizkessel', 'asset_no' => 'A-0815']);
        $worker = $this->orgUser(['name' => 'Walter Werker']);

        $title = $this->order(['title' => 'Pumpe tauschen']);
        $address = $this->order(['address_line' => 'Lindenallee 5', 'address_zip' => '04999', 'address_city' => 'Musterhausen']);
        $relations = $this->order(['customer_id' => $customer->id, 'project_id' => $project->id, 'asset_id' => $asset->id, 'assigned_user_id' => $worker->id,
            'entry_type_id' => EntryType::factory()->create($org + ['label' => 'Wartungseinsatz'])->id]);
        $relations->tags()->attach(Tag::factory()->create($org + ['name' => 'Dringlichkeitsfall'])->id);
        Comment::factory()->create($org + ['commentable_type' => $relations->getMorphClass(), 'commentable_id' => $relations->id, 'user_id' => $this->admin->id, 'body' => 'Dichtung fehlt noch']);

        $this->assertSame([$title->id], $this->found('pumpe'));
        foreach (['Lindenallee', '04999', 'Musterhausen'] as $term) {
            $this->assertSame([$address->id], $this->found($term), $term);
        }
        foreach (['Beispiel Gemeinde', 'K-4711', 'Rathaus', 'Umbau', 'P-2027-9', 'Heizkessel', 'A-0815', 'Werker', 'Wartungseinsatz', 'Dringlichkeitsfall', 'Dichtung'] as $term) {
            $this->assertSame([$relations->id], $this->found($term), $term);
        }
        // Die Nummer der Seite („Eintrag #12“), mit und ohne Raute; Platzhalterzeichen sind Text.
        $this->assertContains($title->id, $this->found('#' . $title->id));
        $this->assertSame([], $this->found('#' . $title->id . '%'));
        $this->assertSame([], $this->found('P_mpe'));
        $this->assertSame([], $this->found('#99999999999999999999'));

        $this->actingAs($this->admin)->get(route('diary.index', ['q' => 'Pumpe tauschen']))->assertOk()
            ->assertViewHas('entries', fn ($entries): bool => collect($entries->items())->pluck('id')->all() === [$title->id])
            ->assertSee(__('diary.filter.search_placeholder'));
        $this->assertStringContainsString('Inhalt', $this->get(route('diary.export.csv', ['q' => 'K-4711']))->assertOk()->streamedContent());
    }

    /** Die Suche zeigt nie mehr, als die Liste ohne Suche zeigte: weder fremde Aufträge noch fremde Organisationen. */
    public function test_the_order_search_keeps_the_visibility(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispiel Gemeinde']);
        $worker = $this->orgUser();
        $foreign = $this->order(['title' => 'Vertraulich Alpha', 'content' => 'Vertraulich', 'customer_id' => $customer->id]);
        $own = $this->order(['title' => 'Eigener Alpha', 'user_id' => $worker->id, 'customer_id' => $customer->id]);

        $other = Organization::factory()->create();
        $outsider = User::factory()->create(['organization_id' => $other->id]);
        DiaryEntry::factory()->create(['organization_id' => $other->id, 'user_id' => $outsider->id, 'title' => 'Fremd Alpha', 'content' => 'Fremd Alpha', 'start_at' => '2027-07-10 08:00:00', 'end_at' => '2027-07-10 09:00:00']);

        $this->actingAs($worker);
        $list = fn (array $query): array => collect($this->get(route('diary.index', $query))->assertOk()->viewData('entries')->items())->pluck('id')->sort()->values()->all();
        $all = $list([]);
        foreach (['Alpha', 'Beispiel Gemeinde', '#' . $foreign->id] as $term) {
            $this->assertSame([], array_diff($list(['q' => $term]), $all), $term);
            // Der Export gibt ohne diary.export nur Eigenes her, gleich wonach gesucht wird.
            $csv = $this->get(route('diary.export.csv', ['q' => $term]))->assertOk()->streamedContent();
            $this->assertStringNotContainsString('Vertraulich', $csv, $term);
            $this->assertStringNotContainsString('Fremd Alpha', $csv, $term);
        }
        app()->instance('currentOrganization', $this->organization);
        $this->assertSame([$foreign->id, $own->id], $this->found('Alpha'));
    }

    /** Beziehungen werden über ihren Schlüssel nachgeschlagen; der Zeitraum der Liste bleibt die einzige Grundmenge. */
    public function test_the_order_search_stays_one_query(): void {
        $this->order(['title' => 'Pumpe']);
        DB::enableQueryLog();
        $this->found('Pumpe');
        $queries = array_values(array_filter(DB::getQueryLog(), static fn (array $q): bool => str_contains((string) $q['query'], 'diary_entries')));
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
        $this->assertStringContainsString("escape '!'", (string) $queries[0]['query']);
    }

    public function test_other_lists_find_their_main_fields(): void {
        $org = ['organization_id' => $this->organization->id];
        $count = fn (Builder $query): int => $query->count();

        Customer::factory()->create($org + ['name' => 'Erste', 'matchcode' => 'ERSTE1', 'contact_first_name' => 'Petra', 'contact_last_name' => 'Partner', 'contact_name' => 'Petra Partner']);
        Supplier::factory()->create($org + ['name' => 'Zweite', 'vendor_number' => 'VN-778', 'contact_first_name' => 'Lars', 'contact_last_name' => 'Lieferer', 'contact_name' => 'Lars Lieferer']);
        $asset = Asset::factory()->create($org + ['name' => 'Schlüsselkasten', 'asset_no' => 'A-1', 'inventory_no' => 'INV-333']);
        KeyHandover::factory()->create($org + ['asset_id' => $asset->id, 'person_name' => 'Jemand']);
        $article = Article::factory()->create($org + ['name' => 'Dübel', 'number' => 'ART-5', 'gtin' => '4006381333931']);
        ArticleVariant::factory()->create($org + ['article_id' => $article->id, 'sku' => 'SKU-ROT-8', 'gtin' => '4006381333948', 'is_default' => true, 'option_signature' => 'default']);

        $this->assertSame([1, 1], [$count(Customer::query()->search('ERSTE1')), $count(Customer::query()->search('Petra Partner'))]);
        $this->assertSame([1, 1], [$count(Supplier::query()->search('VN-778')), $count(Supplier::query()->search('Lars Lieferer'))]);
        $this->assertSame(1, $count(Asset::query()->search('INV-333')));
        $this->assertSame([1, 1, 0], [$count(KeyHandover::query()->search('Schlüsselkasten')), $count(KeyHandover::query()->search('A-1')), $count(KeyHandover::query()->search('Dübel'))]);
        $this->assertSame([1, 1, 1], [$count(Article::query()->search('4006381333931')), $count(Article::query()->search('SKU-ROT')), $count(Article::query()->search('4006381333948'))]);

        Project::factory()->create($org + ['name' => 'Halle', 'number' => 'P-2027-77']);
        Project::factory()->create($org + ['name' => 'Garten', 'number' => 'P-2027-78']);
        $this->actingAs($this->admin)->get(route('projects.index', ['q' => 'P-2027-77']))->assertOk()->assertSee('Halle')->assertDontSee('Garten');

        $serial = StockSerial::factory()->create($org + ['article_id' => $article->id, 'serial_no' => 'SN-1']);
        $serials = fn (string $term): array => collect($this->get(route('serials.index', ['q' => $term]))->assertOk()->viewData('serials')->items())->pluck('id')->all();
        $this->assertSame([$serial->id], $serials('Dübel'));
        $this->assertSame([$serial->id], $serials('ART-5'));
        $this->assertSame([], $serials('Schraube'));
    }
}
