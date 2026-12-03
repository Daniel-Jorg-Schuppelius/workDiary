<?php
/*
 * Created on   : Thu Aug 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AssetComponentTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Asset;

use App\Enums\Asset\AssetComponentStatus;
use App\Models\Article\Article;
use App\Models\Asset\{Asset, AssetComponent};
use App\Models\Material\{Material, MaterialUsage};
use App\Models\Platform\{Organization, User};
use App\Models\Time\Timesheet;
use App\Services\Asset\AssetComponentService;
use App\Support\Tz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Anlagen-Stückliste (Feature 118, MVP-607).
 *
 * Der Zweck ist die Historie: „Was war vorher drin" ist bei wiederkehrenden
 * Defekten die entscheidende Frage — ein Ersetzen darf sie deshalb nie
 * überschreiben.
 */
class AssetComponentTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private Asset $asset;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);
        $this->asset = Asset::factory()->create(['organization_id' => $this->org->id, 'name' => 'Lüftungsanlage 1']);
    }

    /** @param array<string, mixed> $attributes */
    private function part(array $attributes = []): AssetComponent {
        return AssetComponent::query()->create(array_merge([
            'organization_id' => $this->org->id,
            'asset_id' => $this->asset->id,
            'label' => 'Filter G4',
            'quantity' => '2.000',
            'unit' => 'Stk',
            'position' => 'Zuluft',
            'installed_on' => now()->subMonths(10)->toDateString(),
            'replace_interval_months' => 12,
        ], $attributes));
    }

    public function test_installed_components_are_listed(): void {
        $this->part();
        $this->part(['label' => 'Keilriemen', 'position' => 'Antrieb']);

        $this->assertCount(2, app(AssetComponentService::class)->installed($this->asset));
    }

    public function test_article_name_wins_over_free_text(): void {
        $article = Article::factory()->create(['organization_id' => $this->org->id, 'name' => 'Taschenfilter F7']);
        $component = $this->part(['article_id' => $article->id, 'label' => 'Irgendwas']);

        $this->assertSame('Taschenfilter F7', $component->refresh()->displayName());
    }

    public function test_due_date_follows_the_interval(): void {
        $component = $this->part([
            'installed_on' => '2026-01-15',
            'replace_interval_months' => 6,
        ]);

        $this->assertSame('2026-07-15', $component->dueOn()?->toDateString());
    }

    /** Ohne Intervall gibt es keine Fälligkeit — geraten wird nicht. */
    public function test_without_an_interval_there_is_no_due_date(): void {
        $component = $this->part(['replace_interval_months' => null]);

        $this->assertNull($component->dueOn());
        $this->assertFalse($component->isDue());
    }

    public function test_due_components_are_proposed(): void {
        $due = $this->part(['installed_on' => now()->subMonths(13)->toDateString(), 'replace_interval_months' => 12]);
        $this->part(['label' => 'Neu', 'installed_on' => now()->subMonth()->toDateString(), 'replace_interval_months' => 12]);

        $proposed = app(AssetComponentService::class)->dueComponents($this->asset);

        $this->assertSame([$due->id], $proposed->pluck('id')->all());
    }

    // ── Die Historie ────────────────────────────────────────────────────

    public function test_replacing_keeps_the_old_part_in_the_history(): void {
        $old = $this->part();

        $new = app(AssetComponentService::class)->replace($old, [
            'label' => 'Filter G4 (neu)',
            'quantity' => '2.000',
        ], $this->admin);

        $old->refresh();
        $this->assertSame(AssetComponentStatus::Replaced, $old->status);
        $this->assertSame(Tz::today()->toDateString(), $old->removed_on?->toDateString());
        $this->assertSame($new->id, $old->replaced_by_id);
        // Die Liste zeigt nur das neue Teil, die Historie beide.
        $this->assertCount(1, app(AssetComponentService::class)->installed($this->asset));
        $this->assertCount(2, app(AssetComponentService::class)->history($this->asset));
    }

    public function test_a_replaced_part_cannot_be_replaced_again(): void {
        $old = $this->part();
        app(AssetComponentService::class)->replace($old, ['label' => 'Neu'], $this->admin);

        $this->expectException(\RuntimeException::class);
        app(AssetComponentService::class)->replace($old->refresh(), ['label' => 'Noch neuer'], $this->admin);
    }

    public function test_removing_takes_the_part_out_of_the_list(): void {
        $component = $this->part();

        $this->actingAs($this->admin)
            ->post(route('assets.components.remove', [$this->asset, $component]))
            ->assertRedirect();

        $this->assertSame(AssetComponentStatus::Removed, $component->refresh()->status);
        $this->assertCount(0, app(AssetComponentService::class)->installed($this->asset));
    }

    public function test_a_replaced_part_keeps_its_history_when_removed_from_a_stale_page(): void {
        $old = $this->part();
        $this->travelTo(now()->subWeek());
        app(AssetComponentService::class)->replace($old, ['label' => 'Neu'], $this->admin);
        $this->travelBack();
        $replacedOn = $old->refresh()->removed_on?->toDateString();

        $this->actingAs($this->admin)
            ->post(route('assets.components.remove', [$this->asset, $old]))
            ->assertRedirect()
            ->assertSessionHas('error', __('asset.components.not_installed'));

        $this->assertSame(AssetComponentStatus::Replaced, $old->refresh()->status);
        $this->assertSame($replacedOn, $old->removed_on?->toDateString());
    }

    public function test_history_lists_only_parts_that_are_no_longer_installed(): void {
        $old = $this->part(['label' => 'Filter alt']);
        app(AssetComponentService::class)->replace($old, ['label' => 'Filter neu'], $this->admin);
        $gone = $this->part(['label' => 'Keilriemen']);
        $this->actingAs($this->admin)->post(route('assets.components.remove', [$this->asset, $gone]))->assertRedirect();

        $response = $this->actingAs($this->admin)->get(route('assets.components.index', $this->asset));

        $response->assertOk()
            ->assertSee(AssetComponentStatus::Replaced->label())
            ->assertSee(AssetComponentStatus::Removed->label());
        // Das verbaute Teil steht nur in der Liste, nicht in der Historie.
        $this->assertSame(1, substr_count((string) $response->getContent(), 'Filter neu'));
    }

    public function test_index_shows_installed_and_due_parts(): void {
        $this->part(['installed_on' => now()->subMonths(13)->toDateString()]);

        $response = $this->actingAs($this->admin)->get(route('assets.components.index', $this->asset));

        $response->assertOk();
        $this->assertCount(1, $response->viewData('installed'));
        $this->assertCount(1, $response->viewData('due'));
    }

    public function test_endpoint_stores_a_component_with_an_article_sqid(): void {
        $article = Article::factory()->create(['organization_id' => $this->org->id, 'name' => 'Keilriemen XPZ']);

        $this->actingAs($this->admin)->post(route('assets.components.store', $this->asset), [
            'article_id' => $article->sqid,
            'quantity' => '1',
            'position' => 'Antrieb',
            'replace_interval_months' => 24,
        ])->assertRedirect();

        $component = AssetComponent::query()->sole();
        $this->assertSame((int) $article->id, (int) $component->article_id);
        $this->assertSame('Keilriemen XPZ', $component->displayName());
    }

    /** Ohne Artikel MUSS ein Freitext da sein — sonst hieße die Zeile „—". */
    public function test_a_component_needs_an_article_or_a_label(): void {
        $this->actingAs($this->admin)->post(route('assets.components.store', $this->asset), [
            'quantity' => '1',
        ])->assertSessionHasErrors('label');
    }

    public function test_cross_organization_component_is_not_reachable(): void {
        $foreignOrg = Organization::factory()->create();
        $foreignAsset = Asset::factory()->create(['organization_id' => $foreignOrg->id]);
        $component = $this->part();

        $this->actingAs($this->admin)
            ->post(route('assets.components.remove', [$foreignAsset, $component]))
            ->assertNotFound();
    }

    /** Seriennummer der Bestandsführung; die Variante ist dort Pflicht. */
    private function stockSerial(string $serialNo): \App\Models\Inventory\StockSerial {
        $article = Article::factory()->create(['organization_id' => $this->org->id, 'name' => 'Filter F7']);
        $variant = \App\Models\Article\ArticleVariant::factory()->create([
            'organization_id' => $this->org->id,
            'article_id' => $article->id,
        ]);

        return \App\Models\Inventory\StockSerial::query()->create([
            'organization_id' => $this->org->id,
            'article_id' => $article->id,
            'article_variant_id' => $variant->id,
            'serial_no' => $serialNo,
            'status' => \App\Enums\Inventory\SerialStatus::InStock->value,
        ]);
    }

    public function test_a_linked_stock_serial_wins_over_the_free_text(): void {
        $serial = $this->stockSerial('SN-4711');

        $this->actingAs($this->admin)->post(route('assets.components.store', $this->asset), [
            'label' => 'Filter',
            'quantity' => '1',
            'serial_no' => 'abgetippt-falsch',
            'stock_serial_id' => $serial->sqid,
        ])->assertRedirect();

        $component = AssetComponent::query()->firstOrFail();
        // Zwei verschiedene Nummern an einem Teil wären schlimmer als eine
        // fehlende — die verknüpfte gewinnt.
        $this->assertSame('SN-4711', $component->serial_no);
        $this->assertSame($serial->id, $component->stock_serial_id);
    }

    public function test_free_text_survives_without_a_link(): void {
        $this->actingAs($this->admin)->post(route('assets.components.store', $this->asset), [
            'label' => 'Fremdteil',
            'quantity' => '1',
            'serial_no' => 'FREMD-9',
        ])->assertRedirect();

        $component = AssetComponent::query()->firstOrFail();
        $this->assertSame('FREMD-9', $component->serial_no);
        $this->assertNull($component->stock_serial_id);
    }

    public function test_form_offers_the_stock_serials(): void {
        $this->stockSerial('SN-0815');

        $this->actingAs($this->admin)
            ->get(route('assets.components.create', $this->asset))
            ->assertOk()
            ->assertSee('SN-0815');
    }

    public function test_ticket_and_order_of_the_asset_show_the_material_suggestion(): void {
        $this->part(['label' => 'Keilriemen', 'installed_on' => now()->subMonths(13)->toDateString(), 'replace_interval_months' => 12]);
        $this->part(['label' => 'Neu verbaut', 'installed_on' => now()->subMonth()->toDateString(), 'replace_interval_months' => 12]);
        $ticket = \App\Models\ServiceTicket\ServiceTicket::factory()->create(['organization_id' => $this->org->id, 'asset_id' => $this->asset->id]);
        $order = \App\Models\Diary\DiaryEntry::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->admin->id, 'asset_id' => $this->asset->id]);

        foreach ([route('service-tickets.show', $ticket), route('diary.show', $order)] as $url) {
            $this->actingAs($this->admin)->get($url)
                ->assertOk()
                ->assertSee(__('asset.components.due.heading'))
                ->assertSee('Keilriemen')
                ->assertDontSee('Neu verbaut');
        }
    }

    /** Materialverbrauch am Stundenzettel, dem Gerät zugeordnet. */
    private function usage(?Asset $asset = null, ?Material $material = null, string $workDate = '2026-09-14'): MaterialUsage {
        $timesheet = Timesheet::query()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->admin->id,
            'work_date' => $workDate,
        ]);

        return MaterialUsage::query()->create([
            'organization_id' => $this->org->id,
            'timesheet_id' => $timesheet->id,
            'asset_id' => ($asset ?? $this->asset)->id,
            'material_id' => $material?->id,
            'description' => 'Taschenfilter F7',
            'quantity' => '2.000',
            'unit' => 'Stk.',
            'line_total_net' => '0.00',
        ]);
    }

    public function test_material_of_a_job_is_offered_and_adopted_once(): void {
        $article = Article::factory()->create(['organization_id' => $this->org->id, 'name' => 'Filter F7 Artikel']);
        $material = Material::query()->create(['organization_id' => $this->org->id, 'article_id' => $article->id, 'name' => 'Filter F7', 'unit' => 'Stk.']);
        $usage = $this->usage(material: $material);

        $this->actingAs($this->admin)->get(route('assets.components.index', $this->asset))
            ->assertOk()
            ->assertSee(__('asset.components.adopt.heading'))
            ->assertSee(route('assets.components.adopt', [$this->asset, $usage]), false);

        $this->actingAs($this->admin)->post(route('assets.components.adopt', [$this->asset, $usage]))
            ->assertRedirect()->assertSessionHas('status', __('asset.components.adopted'));

        $component = AssetComponent::query()->where('material_usage_id', $usage->id)->sole();
        $this->assertSame($article->id, $component->article_id);
        $this->assertSame('2026-09-14', $component->installed_on?->toDateString(), 'Einbaudatum ist der Einsatztag.');
        $this->assertSame('2.000', (string) $component->quantity);
        $this->assertTrue(app(AssetComponentService::class)->adoptableUsages($this->asset)->isEmpty());

        $this->actingAs($this->admin)->post(route('assets.components.adopt', [$this->asset, $usage]))
            ->assertRedirect()->assertSessionHas('error', __('asset.components.already_adopted'));
        $this->assertSame(1, AssetComponent::query()->where('material_usage_id', $usage->id)->count());
    }

    public function test_material_of_another_device_is_not_adopted(): void {
        $other = Asset::factory()->create(['organization_id' => $this->org->id, 'name' => 'Lüftungsanlage 2']);
        $usage = $this->usage($other);

        $this->assertTrue(app(AssetComponentService::class)->adoptableUsages($this->asset)->isEmpty());
        $this->actingAs($this->admin)->post(route('assets.components.adopt', [$this->asset, $usage]))
            ->assertRedirect()->assertSessionHas('error', __('asset.components.usage_of_other_asset'));
        $this->assertSame(0, AssetComponent::query()->count());
    }

    public function test_adopting_needs_the_right_to_edit_the_device(): void {
        $usage = $this->usage();
        // Ohne Rolle fehlt das Recht, Geräte zu bearbeiten.
        $reader = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($reader)->post(route('assets.components.adopt', [$this->asset, $usage]))->assertForbidden();
        $this->assertSame(0, AssetComponent::query()->count());
    }
}
