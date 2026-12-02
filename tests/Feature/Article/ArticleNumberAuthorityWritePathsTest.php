<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ArticleNumberAuthorityWritePathsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Article;

use App\Enums\Integration\{ConflictFieldPolicy, ImportMatchPolicy, IntegrationInboxStatus};
use App\Enums\Numbering\NumberScope;
use App\Models\Article\Article;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Numbering\NumberFormat;
use App\Models\Platform\{PluginSetting, User};
use App\Services\Integration\{IntegrationResolver, ResolveOutcome};
use App\Services\Integration\Profiles\ArticleMatchProfile;
use App\Services\Numbering\NumberAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1860: Führt eine Warenwirtschaft die Artikelnummern, suchen
 * Zuordnungs-Inbox und automatische Auflösung weiter über Nummer und GTIN,
 * schreiben sie für ein anderes Programm aber nicht und legen keinen Artikel
 * mit dessen Nummer an. Das führende Programm arbeitet über dieselben Wege
 * unverändert.
 */
final class ArticleNumberAuthorityWritePathsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string LEADING = 'jtl_wawi';

    private const string FOREIGN = 'orgamax';

    private const string GTIN = '4006381333931';

    private const string OTHER_GTIN = '4012345678901';

    private string $program;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
    }

    // ── Automatische Auflösung ───────────────────────────────────────────────

    public function test_resolver_stages_an_unknown_number_of_another_program_instead_of_creating(): void {
        $this->leadByMerchandiseSystem();

        $outcome = $this->resolve(self::FOREIGN, 'om-1', ['name' => 'Neuer Artikel', 'number' => 'OM-7'], ImportMatchPolicy::AutoLinkAndCreate);

        $this->assertFalse($outcome->isResolved());
        $this->assertSame(0, $this->articleCount());
        $item = IntegrationInboxItem::query()->where('organization_id', $this->organization->id)->sole();
        $this->assertSame(IntegrationInboxItem::CASE_UNMATCHED, $item->case_type);
        $this->assertSame(self::FOREIGN, $item->plugin_id);
    }

    public function test_resolver_creates_an_article_without_number_for_another_program(): void {
        $this->leadByMerchandiseSystem();

        $outcome = $this->resolve(self::FOREIGN, 'om-2', ['name' => 'Montagepauschale'], ImportMatchPolicy::AutoLinkAndCreate);

        $this->assertTrue($outcome->isResolved());
        $created = Article::query()->where('organization_id', $this->organization->id)->where('name', 'Montagepauschale')->sole();
        $this->assertNull($created->number);
        $this->assertNull($created->gtin);
    }

    public function test_resolver_lets_the_leading_program_create_with_its_number(): void {
        $this->leadByMerchandiseSystem();

        $outcome = $this->resolve(self::LEADING, 'jtl-9', ['name' => 'Bohrer 8 mm', 'number' => 'JTL-9', 'gtin' => self::OTHER_GTIN], ImportMatchPolicy::AutoLinkAndCreate);

        $this->assertTrue($outcome->isResolved());
        $created = Article::query()->where('organization_id', $this->organization->id)->where('number', 'JTL-9')->sole();
        $this->assertSame(self::OTHER_GTIN, $created->gtin);
        $this->assertSame(0, IntegrationInboxItem::query()->where('organization_id', $this->organization->id)->count());
    }

    /** Gesucht wird weiter über die Nummer: der Treffer wird verknüpft. */
    public function test_resolver_still_links_another_program_by_number(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();

        $outcome = $this->resolve(self::FOREIGN, 'om-3', ['name' => 'Bohrer 5mm', 'number' => 'JTL-1'], ImportMatchPolicy::AutoLinkExactOnly);

        $this->assertTrue($outcome->isResolved());
        $reference = ExternalReference::query()->forPlugin($this->organization, self::FOREIGN, 'article')->sole();
        $this->assertSame((int) $article->id, (int) $reference->referenceable_id);
    }

    public function test_resolver_keeps_number_and_gtin_when_the_remote_of_another_program_wins(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $this->link($article, self::FOREIGN, 'om-4');

        $this->resolve(self::FOREIGN, 'om-4', ['name' => 'Bohrer 5 mm HSS', 'number' => 'OM-7', 'gtin' => self::OTHER_GTIN], ImportMatchPolicy::AutoLinkExactOnly, ConflictFieldPolicy::RemoteWins);

        $article->refresh();
        $this->assertSame('Bohrer 5 mm HSS', $article->name, 'Die übrigen Felder werden übernommen.');
        $this->assertSame('JTL-1', $article->number);
        $this->assertSame(self::GTIN, $article->gtin);
    }

    public function test_resolver_lets_the_leading_program_overwrite_number_and_gtin(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $this->link($article, self::LEADING, 'jtl-1');

        $this->resolve(self::LEADING, 'jtl-1', ['name' => 'Bohrer 5mm', 'number' => 'JTL-1A', 'gtin' => self::OTHER_GTIN], ImportMatchPolicy::AutoLinkExactOnly, ConflictFieldPolicy::RemoteWins);

        $article->refresh();
        $this->assertSame('JTL-1A', $article->number);
        $this->assertSame(self::OTHER_GTIN, $article->gtin);
    }

    /** Eine abweichende Nummer eines anderen Programms ist kein Konflikt: übernehmen ließe er sich nie. */
    public function test_resolver_raises_no_conflict_for_number_and_gtin_of_another_program(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $this->link($article, self::FOREIGN, 'om-5');
        $second = Article::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Dübel 6 mm', 'number' => 'JTL-2']);
        $this->link($second, self::FOREIGN, 'om-6');

        $onlyNumbers = $this->resolve(self::FOREIGN, 'om-5', ['name' => 'Bohrer 5mm', 'number' => 'OM-7', 'gtin' => self::OTHER_GTIN], ImportMatchPolicy::AutoLinkExactOnly);
        $this->assertTrue($onlyNumbers->isResolved());
        $this->assertSame(0, IntegrationInboxItem::query()->where('organization_id', $this->organization->id)->count());

        $this->resolve(self::FOREIGN, 'om-6', ['name' => 'Dübel 6 mm Nylon', 'number' => 'OM-8'], ImportMatchPolicy::AutoLinkExactOnly);
        $conflict = IntegrationInboxItem::query()->where('organization_id', $this->organization->id)->sole();
        $this->assertSame(IntegrationInboxItem::CASE_CONFLICT, $conflict->case_type);
        $this->assertSame(['name'], $conflict->diff_fields);
    }

    /** Gegenprobe: Führt workDiary die Nummern, legt die Auflösung wie bisher mit Nummer an. */
    public function test_without_a_leading_system_the_resolver_creates_with_the_number(): void {
        $outcome = $this->resolve(self::FOREIGN, 'om-1', ['name' => 'Neuer Artikel', 'number' => 'OM-7'], ImportMatchPolicy::AutoLinkAndCreate);

        $this->assertTrue($outcome->isResolved());
        $this->assertSame(1, Article::query()->where('organization_id', $this->organization->id)->where('number', 'OM-7')->count());
    }

    // ── Zuordnungs-Inbox ─────────────────────────────────────────────────────

    public function test_inbox_refuses_to_create_an_article_with_the_number_of_another_program(): void {
        $this->leadByMerchandiseSystem();
        $item = $this->inboxItem(self::FOREIGN, 'om-1', ['name' => 'Neuer Artikel', 'number' => 'OM-7', 'gtin' => self::OTHER_GTIN]);

        $this->actingAs($this->admin)->post(route('admin.integration.inbox.create', $item))
            ->assertRedirect()
            ->assertSessionHas('error', (string) __('integration.led_fields.create_refused', ['program' => $this->program, 'fields' => 'Nummer, GTIN']));

        $this->assertSame(0, $this->articleCount());
        $this->assertSame(IntegrationInboxStatus::Open, $item->refresh()->status);
    }

    public function test_inbox_creates_an_article_without_number_for_another_program(): void {
        $this->leadByMerchandiseSystem();
        $item = $this->inboxItem(self::FOREIGN, 'om-2', ['name' => 'Montagepauschale']);

        $this->actingAs($this->admin)->post(route('admin.integration.inbox.create', $item))
            ->assertRedirect()
            ->assertSessionHas('success');

        $created = Article::query()->where('organization_id', $this->organization->id)->where('name', 'Montagepauschale')->sole();
        $this->assertNull($created->number);
        $this->assertSame(IntegrationInboxStatus::ResolvedCreated, $item->refresh()->status);
    }

    public function test_inbox_lets_the_leading_program_create_with_its_number(): void {
        $this->leadByMerchandiseSystem();
        $item = $this->inboxItem(self::LEADING, 'jtl-9', ['name' => 'Bohrer 8 mm', 'number' => 'JTL-9', 'gtin' => self::OTHER_GTIN]);

        $this->actingAs($this->admin)->post(route('admin.integration.inbox.create', $item))
            ->assertRedirect()
            ->assertSessionHas('success');

        $created = Article::query()->where('organization_id', $this->organization->id)->where('number', 'JTL-9')->sole();
        $this->assertSame(self::OTHER_GTIN, $created->gtin);
    }

    public function test_accepting_the_remote_of_another_program_keeps_number_and_gtin_and_says_so(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $item = $this->conflictItem($article, self::FOREIGN, 'om-4', ['name' => 'Bohrer 5 mm HSS', 'number' => 'OM-7', 'gtin' => self::OTHER_GTIN]);

        $this->actingAs($this->admin)->post(route('admin.integration.inbox.accept-remote', $item))
            ->assertRedirect()
            ->assertSessionHas('warning', (string) __('integration.led_fields.accept_kept', ['program' => $this->program, 'fields' => 'Nummer, GTIN']));

        $article->refresh();
        $this->assertSame('Bohrer 5 mm HSS', $article->name);
        $this->assertSame('JTL-1', $article->number);
        $this->assertSame(self::GTIN, $article->gtin);
        $this->assertSame(IntegrationInboxStatus::ResolvedRemote, $item->refresh()->status);
    }

    public function test_accepting_only_number_and_gtin_of_another_program_is_refused(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $item = $this->conflictItem($article, self::FOREIGN, 'om-4', ['gtin' => self::OTHER_GTIN]);

        $this->actingAs($this->admin)->post(route('admin.integration.inbox.accept-remote', $item))
            ->assertRedirect()
            ->assertSessionHas('error', (string) __('integration.led_fields.accept_refused', ['program' => $this->program, 'fields' => 'GTIN']));

        $this->assertSame(self::GTIN, $article->refresh()->gtin);
        $this->assertSame(IntegrationInboxStatus::Open, $item->refresh()->status);
    }

    public function test_accepting_the_remote_of_the_leading_program_writes_number_and_gtin(): void {
        $this->leadByMerchandiseSystem();
        $article = $this->article();
        $item = $this->conflictItem($article, self::LEADING, 'jtl-1', ['number' => 'JTL-1A', 'gtin' => self::OTHER_GTIN]);

        $this->actingAs($this->admin)->post(route('admin.integration.inbox.accept-remote', $item))
            ->assertRedirect()
            ->assertSessionHas('success');

        $article->refresh();
        $this->assertSame('JTL-1A', $article->number);
        $this->assertSame(self::OTHER_GTIN, $article->gtin);
    }

    /** Gegenprobe: Führt workDiary die Nummern, legt die Inbox wie bisher mit Nummer an. */
    public function test_without_a_leading_system_the_inbox_creates_with_the_number(): void {
        $item = $this->inboxItem(self::FOREIGN, 'om-1', ['name' => 'Neuer Artikel', 'number' => 'OM-7']);

        $this->actingAs($this->admin)->post(route('admin.integration.inbox.create', $item))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, Article::query()->where('organization_id', $this->organization->id)->where('number', 'OM-7')->count());
    }

    // ── Massenauflösung ──────────────────────────────────────────────────────

    /** MVP-1881: Der Probelauf zählte abgelehnte Einträge als „angelegt“. */
    public function test_dry_run_of_the_bulk_resolver_gives_the_same_verdict_as_the_real_run(): void {
        $this->leadByMerchandiseSystem();
        $refused = $this->inboxItem(self::FOREIGN, 'om-1', ['name' => 'Neuer Artikel', 'number' => 'OM-7']);
        $accepted = $this->inboxItem(self::FOREIGN, 'om-2', ['name' => 'Montagepauschale']);
        $options = ['--organization' => (string) $this->organization->id, '--plugin' => self::FOREIGN, '--create' => true];
        $reason = (string) __('integration.led_fields.create_refused', ['program' => $this->program, 'fields' => 'Nummer']);

        $this->artisan('integration:resolve-inbox', $options + ['--dry-run' => true])
            ->expectsOutputToContain($reason)
            ->expectsOutputToContain('angelegt: 1, offen: 0, übersprungen: 0, Fehler: 1')
            ->assertExitCode(0);
        $this->assertSame(0, $this->articleCount());
        $this->assertSame([IntegrationInboxStatus::Open, IntegrationInboxStatus::Open], [$refused->refresh()->status, $accepted->refresh()->status]);

        $this->artisan('integration:resolve-inbox', $options)
            ->expectsOutputToContain($reason)
            ->expectsOutputToContain('angelegt: 1, offen: 0, übersprungen: 0, Fehler: 1')
            ->assertExitCode(0);
        $this->assertSame(1, $this->articleCount());
        $this->assertSame([IntegrationInboxStatus::Open, IntegrationInboxStatus::ResolvedCreated], [$refused->refresh()->status, $accepted->refresh()->status]);
    }

    // ── Helfer ───────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $attributes */
    private function resolve(string $pluginId, string $externalId, array $attributes, ImportMatchPolicy $policy, ConflictFieldPolicy $onConflict = ConflictFieldPolicy::ManualReview): ResolveOutcome {
        return app(IntegrationResolver::class)->resolve(
            $this->organization, $pluginId, app(ArticleMatchProfile::class),
            'article', $externalId, $attributes, $attributes, $policy, $onConflict, 'api',
        );
    }

    private function link(Article $article, string $pluginId, string $externalId): void {
        ExternalReference::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => $pluginId,
            'external_type' => 'article',
            'referenceable_type' => $article->getMorphClass(),
            'referenceable_id' => $article->id,
            'external_id' => $externalId,
        ]);
    }

    /** @param  array<string, mixed>  $mapped */
    private function inboxItem(string $pluginId, string $externalId, array $mapped): IntegrationInboxItem {
        return IntegrationInboxItem::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => $pluginId,
            'source' => 'api',
            'target_type' => (new Article)->getMorphClass(),
            'external_type' => 'article',
            'external_id' => $externalId,
            'dedupe_key' => 'article:' . $externalId,
            'case_type' => IntegrationInboxItem::CASE_UNMATCHED,
            'status' => IntegrationInboxStatus::Open,
            'remote_snapshot' => $mapped,
            'mapped_snapshot' => $mapped,
            'display_title' => (string) $mapped['name'],
        ]);
    }

    /** @param  array<string, mixed>  $remote  abweichende Felder des Fremdstands */
    private function conflictItem(Article $article, string $pluginId, string $externalId, array $remote): IntegrationInboxItem {
        return IntegrationInboxItem::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => $pluginId,
            'source' => 'api',
            'target_type' => $article->getMorphClass(),
            'external_type' => 'article',
            'external_id' => $externalId,
            'dedupe_key' => 'article:' . $externalId,
            'case_type' => IntegrationInboxItem::CASE_CONFLICT,
            'status' => IntegrationInboxStatus::Open,
            'referenceable_type' => $article->getMorphClass(),
            'referenceable_id' => $article->id,
            'remote_snapshot' => $remote,
            'mapped_snapshot' => $remote,
            'local_snapshot' => array_intersect_key($article->attributesToArray(), $remote),
            'diff_fields' => array_keys($remote),
            'display_title' => (string) $article->name,
        ]);
    }

    private function leadByMerchandiseSystem(): void {
        PluginSetting::create(['organization_id' => $this->organization->id, 'plugin_id' => self::LEADING, 'enabled' => true, 'settings' => []]);
        NumberFormat::query()->updateOrCreate(
            ['organization_id' => $this->organization->id, 'scope' => NumberScope::Article->value],
            ['source' => self::LEADING],
        );
        $this->program = (string) app(NumberAuthority::class)->articleNumbersLockedBy($this->organization);
        $this->assertNotSame('', $this->program);
        $this->assertNull(app(NumberAuthority::class)->articleNumbersLockedFor($this->organization, self::LEADING));
        $this->assertSame($this->program, app(NumberAuthority::class)->articleNumbersLockedFor($this->organization, self::FOREIGN));
    }

    private function article(): Article {
        return Article::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Bohrer 5mm',
            'number' => 'JTL-1',
            'gtin' => self::GTIN,
        ]);
    }

    private function articleCount(): int {
        return Article::query()->where('organization_id', $this->organization->id)->count();
    }
}
