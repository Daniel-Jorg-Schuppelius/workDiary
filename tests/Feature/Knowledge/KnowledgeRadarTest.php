<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeRadarTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceHitStatus;
use App\Enums\User\Permission;
use App\Exceptions\FeedFetchException;
use App\Jobs\Knowledge\FetchKnowledgeSourcesJob;
use App\Models\Knowledge\{KnowledgePage, KnowledgeSource, KnowledgeSourceHit, KnowledgeSpace};
use App\Models\Platform\User;
use App\Services\Knowledge\Pages\KnowledgePageService;
use App\Services\Knowledge\Pages\WorkQueue\KnowledgeRadarWorkItemSource;
use App\Services\Knowledge\Radar\{KnowledgeRadarService, KnowledgeSourceInstallStep};
use CommonToolkit\Exceptions\Parsers\MalformedDocumentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\{BuildsPolicyActors, WithOrganization};
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Wissens-Radar (Feature 191, MVP-2078): Fachquellen abrufen (RSS/Atom, nur
 * öffentliche Ziele, Größengrenze), Treffer über die Schlagwörter der Seiten,
 * „Prüfung fällig“ im Arbeitsvorrat, Pflege der Quellen mit eigenem Recht.
 */
final class KnowledgeRadarTest extends TestCase {
    use BuildsPolicyActors;
    use RefreshDatabase;
    use WithOrganization;

    private const string FEED = 'https://fachquelle.example.test/feed';

    private User $admin;

    private KnowledgeSpace $space;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->actAsTeam($this->organization);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->space = KnowledgeSpace::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_rss_items_hit_pages_by_their_tags_as_word_start(): void {
        $page = $this->taggedPage('Kassenbuch', 'Kasse, Steuer');
        $other = $this->taggedPage('Fuhrpark', 'Fahrzeug');
        FakePluginHttp::fake([self::FEED => FakePluginHttp::response($this->rss([
            ['Neue Regeln zur Kassenführung', 'https://fachquelle.example.test/a/1', 'Was sich ändert.'],
            ['Abkassieren im Handel', 'https://fachquelle.example.test/a/2', 'Kein Wortanfang.'],
            ['Alte Meldung zur Kasse', 'https://fachquelle.example.test/a/3', 'Zu alt.', 90],
        ]), 200, ['Content-Type' => 'application/rss+xml'])]);
        $source = $this->source();

        $created = app(KnowledgeRadarService::class)->fetch($source);

        $this->assertSame(1, $created);
        $hit = KnowledgeSourceHit::query()->sole();
        $this->assertSame($page->id, $hit->knowledge_page_id);
        $this->assertSame('Neue Regeln zur Kassenführung', $hit->title);
        $this->assertSame(['Kasse'], $hit->matched_keywords);
        $this->assertSame('https://fachquelle.example.test/a/1', $hit->url);
        $this->assertSame(KnowledgeSourceHitStatus::Open, $hit->status);
        $this->assertSame(0, $other->radarHits()->count());
        $this->assertNotNull($source->refresh()->last_success_at);
        $this->assertNull($source->last_error);

        // Die Seite ändert sich nicht; ein zweiter Abruf legt nichts doppelt an.
        $this->assertSame(1, $page->refresh()->version);
        $this->assertSame(0, app(KnowledgeRadarService::class)->fetch($source));
    }

    /** Leerraum im Schlagwort passt auf jeden Leerraum, auch über die Zeile zwischen Titel und Zusammenfassung (MVP-2114). */
    public function test_tag_with_spaces_matches_across_a_line_break(): void {
        $page = $this->taggedPage('E-Rechnung', 'Elektronische Rechnung');
        FakePluginHttp::fake([self::FEED => FakePluginHttp::response($this->rss([
            ['Neu ab 2027: elektronische', 'https://fachquelle.example.test/c/1', 'Rechnung für alle Unternehmen.'],
            ['Elektronische Rechnungsprüfung', 'https://fachquelle.example.test/c/2', 'Wortanfang genügt.'],
            ['Nichtelektronische Rechnung', 'https://fachquelle.example.test/c/3', 'Kein Wortanfang.'],
        ]), 200, ['Content-Type' => 'application/rss+xml'])]);

        $this->assertSame(2, app(KnowledgeRadarService::class)->fetch($this->source()));
        $this->assertEqualsCanonicalizing(
            ['https://fachquelle.example.test/c/1', 'https://fachquelle.example.test/c/2'],
            $page->radarHits()->pluck('url')->all(),
        );
    }

    public function test_atom_feed_and_source_keywords_filter_ahead(): void {
        $page = $this->taggedPage('Reisekosten', 'Reisekosten');
        FakePluginHttp::fake([self::FEED => FakePluginHttp::response(<<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom">
              <title>Fachquelle</title>
              <id>urn:fachquelle</id>
              <updated>{$this->date(1, 'atom')}</updated>
              <entry>
                <title>Reisekosten: neue Pauschalen</title>
                <id>urn:fachquelle:1</id>
                <link href="https://fachquelle.example.test/b/1"/>
                <updated>{$this->date(1, 'atom')}</updated>
                <summary>Gilt ab Januar für alle Inlandsreisen.</summary>
              </entry>
              <entry>
                <title>Reisekosten im Ausland</title>
                <id>urn:fachquelle:2</id>
                <link href="https://fachquelle.example.test/b/2"/>
                <updated>{$this->date(1, 'atom')}</updated>
                <summary>Ohne das Stichwort der Quelle.</summary>
              </entry>
            </feed>
            XML)]);
        $source = $this->source(['keywords' => ['Inland']]);

        $this->assertSame(1, app(KnowledgeRadarService::class)->fetch($source));
        $this->assertSame('Reisekosten: neue Pauschalen', $page->radarHits()->sole()->title);
    }

    public function test_items_published_before_the_last_review_do_not_count(): void {
        $page = $this->taggedPage('Kassenbuch', 'Kasse');
        $page->forceFill(['reviewed_at' => now()])->save();
        FakePluginHttp::fake([self::FEED => FakePluginHttp::response($this->rss([['Kasse neu geregelt', 'https://fachquelle.example.test/a/9', 'x', 2]]))]);

        $this->assertSame(0, app(KnowledgeRadarService::class)->fetch($this->source()));
    }

    public function test_broken_xml_is_recorded_at_the_source(): void {
        FakePluginHttp::fake([self::FEED => FakePluginHttp::response('<rss><channel><item><title>kaputt')]);
        $source = $this->source();

        try {
            app(KnowledgeRadarService::class)->fetch($source);
            $this->fail('Kaputtes XML muss scheitern.');
        } catch (MalformedDocumentException) {
        }
        $this->assertSame('malformed', $source->refresh()->last_error);
        $this->assertSame(1, $source->failure_count);
        $this->assertNull($source->last_success_at);
    }

    public function test_too_large_feed_is_rejected(): void {
        FakePluginHttp::fake([self::FEED => FakePluginHttp::response(str_repeat('a', KnowledgeRadarService::MAX_BODY_BYTES + 1))]);
        $source = $this->source();

        $this->assertFetchFails($source, FeedFetchException::TOO_LARGE);
        $this->assertSame(FeedFetchException::TOO_LARGE, $source->refresh()->last_error);
    }

    public function test_internal_address_is_never_requested(): void {
        $fake = FakePluginHttp::fake();
        $source = $this->source(['feed_url' => 'http://127.0.0.1/feed']);

        $this->assertFetchFails($source, FeedFetchException::BLOCKED);
        $fake->assertNothingSent();
    }

    public function test_redirect_to_an_internal_address_is_blocked(): void {
        $fake = FakePluginHttp::fake([self::FEED => FakePluginHttp::response('', 302, ['Location' => 'http://10.0.0.8/feed'])]);

        $this->assertFetchFails($this->source(), FeedFetchException::BLOCKED);
        $fake->assertSentCount(1);
    }

    public function test_redirect_to_a_public_address_is_followed_and_capped(): void {
        $page = $this->taggedPage('Kassenbuch', 'Kasse');
        $fake = FakePluginHttp::fake([
            self::FEED => FakePluginHttp::response('', 301, ['Location' => '/neu/feed']),
            'https://fachquelle.example.test/neu/feed' => FakePluginHttp::response($this->rss([['Kasse aktuell', 'https://fachquelle.example.test/a/5', 'x']])),
        ]);

        $this->assertSame(1, app(KnowledgeRadarService::class)->fetch($this->source()));
        $this->assertSame(1, $page->radarHits()->count());
        $fake->assertSentCount(2);

        // Eine Schleife endet nach der Höchstzahl an Weiterleitungen.
        FakePluginHttp::fake(['https://schleife.example.test/*' => FakePluginHttp::response('', 302, ['Location' => 'https://schleife.example.test/feed'])]);
        $this->assertFetchFails($this->source(['feed_url' => 'https://schleife.example.test/feed']), FeedFetchException::REDIRECTS);
    }

    public function test_open_hits_make_the_review_due_until_the_page_is_confirmed(): void {
        $owner = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny, Permission::KnowledgePageEdit]);
        $page = $this->taggedPage('Kassenbuch', 'Kasse', $owner);
        $hit = KnowledgeSourceHit::factory()->create(['organization_id' => $this->organization->id, 'knowledge_page_id' => $page->id, 'knowledge_source_id' => $this->source()->id]);

        $source = app(KnowledgeRadarWorkItemSource::class);
        $items = iterator_to_array($source->items($owner, $this->organization), false);
        $this->assertCount(1, $items);
        $this->assertStringEndsWith('#radar', (string) $items[0]->url);
        $this->actingAs($owner)->get(route('knowledge.pages.index', ['filter' => 'review']))->assertOk()->assertSee('Kassenbuch');
        $this->actingAs($owner)->get(route('knowledge.pages.show', $page))->assertOk()->assertSee($hit->title);

        // Andere sehen fremde Seiten nicht; Verwaltende sehen nur Seiten ohne verantwortliche Person.
        $colleague = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        $this->assertSame([], iterator_to_array($source->items($colleague, $this->organization), false));
        $manager = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny, Permission::KnowledgePageManage]);
        $this->assertSame([], iterator_to_array($source->items($manager, $this->organization), false));
        $page->forceFill(['owner_user_id' => null])->save();
        $this->assertCount(1, iterator_to_array($source->items($manager, $this->organization), false));
        $this->assertFalse($source->available($this->actorIn($this->organization)));

        app(KnowledgePageService::class)->confirmCurrent($page->refresh(), $this->admin);
        $this->assertSame(KnowledgeSourceHitStatus::Done, $hit->refresh()->status);
        $this->assertSame([], iterator_to_array($source->items($manager, $this->organization), false));
    }

    public function test_hits_are_decided_only_along_the_enum_transitions(): void {
        $page = $this->taggedPage('Kassenbuch', 'Kasse');
        $hit = KnowledgeSourceHit::factory()->create(['organization_id' => $this->organization->id, 'knowledge_page_id' => $page->id, 'knowledge_source_id' => $this->source()->id]);

        $this->actingAs($this->admin)->post(route('knowledge.radar.hits.decide', $hit), ['status' => 'discarded'])->assertSessionHasNoErrors();
        $this->assertSame(KnowledgeSourceHitStatus::Discarded, $hit->refresh()->status);
        $this->actingAs($this->admin)->post(route('knowledge.radar.hits.decide', $hit), ['status' => 'open'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('knowledge.radar.hits.decide', $hit), ['status' => 'done'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('knowledge.radar.hits.decide', $hit), ['status' => 'open'])->assertSessionHasErrors('status');
        $this->assertSame(KnowledgeSourceHitStatus::Done, $hit->refresh()->status);

        $reader = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        $this->actingAs($reader)->post(route('knowledge.radar.hits.decide', $hit), ['status' => 'discarded'])->assertForbidden();
    }

    public function test_sources_need_their_own_right_and_a_public_address(): void {
        $reader = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny, Permission::KnowledgePageManage]);
        $this->actingAs($reader)->get(route('knowledge.sources.index'))->assertForbidden();

        $curator = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny, Permission::KnowledgeSourcesManage]);
        $this->actingAs($curator)->get(route('knowledge.sources.index'))->assertOk();
        foreach (['http://127.0.0.1/feed', 'http://192.168.10.4/rss', 'https://localhost/feed', 'ftp://fachquelle.example.test/feed', 'file:///etc/passwd'] as $url) {
            $this->actingAs($curator)->post(route('knowledge.sources.store'), ['publisher' => 'Intern', 'feed_url' => $url])->assertSessionHasErrors('feed_url');
        }
        $this->assertSame(0, KnowledgeSource::query()->count());

        $this->actingAs($curator)->post(route('knowledge.sources.store'), [
            'publisher' => '  Fachverlag   Beispiel ',
            'feed_url' => self::FEED,
            'keywords' => "Kasse\nSteuer, Lohn",
            'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $source = KnowledgeSource::query()->sole();
        $this->assertSame('Fachverlag Beispiel', $source->publisher);
        $this->assertSame(['Kasse', 'Steuer', 'Lohn'], $source->keywordList());
        $this->assertTrue($source->is_active);
        $this->actingAs($curator)->post(route('knowledge.sources.store'), ['publisher' => 'Doppelt', 'feed_url' => self::FEED])->assertSessionHasErrors('feed_url');
        $this->actingAs($curator)->get(route('knowledge.sources.index'))->assertOk()->assertSee('Fachverlag Beispiel')->assertSee('Kasse, Steuer, Lohn');
        $this->actingAs($curator)->get(route('knowledge.sources.create'))->assertOk()->assertSee('name="feed_url"', false);
        $this->actingAs($curator)->get(route('knowledge.sources.edit', $source))->assertOk()->assertSee(self::FEED);

        FakePluginHttp::fake([self::FEED => FakePluginHttp::response('<rss><channel><item>')]);
        $this->actingAs($curator)->post(route('knowledge.sources.fetch', $source))->assertSessionHas('error');
        $this->assertSame('malformed', $source->refresh()->last_error);

        $this->actingAs($curator)->delete(route('knowledge.sources.destroy', $source))->assertSessionHasNoErrors();
        $this->assertSame(0, KnowledgeSource::query()->count());
    }

    public function test_fetch_runs_as_one_job_per_organization_with_active_sources(): void {
        Queue::fake();
        $this->source(['is_active' => false]);
        $this->artisan('knowledge-sources:fetch')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->source(['feed_url' => 'https://zweite.example.test/feed']);
        $this->artisan('knowledge-sources:fetch')->assertSuccessful();
        Queue::assertPushed(FetchKnowledgeSourcesJob::class, 1);
    }

    public function test_sync_fetch_records_hits(): void {
        $page = $this->taggedPage('Kassenbuch', 'Kasse');
        FakePluginHttp::fake([self::FEED => FakePluginHttp::response($this->rss([['Kasse und Belege', 'https://fachquelle.example.test/a/7', 'x']]))]);
        $this->source();

        $this->artisan('knowledge-sources:fetch', ['--sync' => true])->assertSuccessful();
        $this->assertSame(1, $page->radarHits()->count());
    }

    public function test_profile_suggestions_arrive_inactive_and_only_add_what_is_missing(): void {
        $step = app(KnowledgeSourceInstallStep::class);
        $rows = [
            ['key' => 'fach_a', 'publisher' => 'Fachquelle A', 'feed_url' => 'https://a.example.test/feed', 'keywords' => ['Kasse']],
            ['key' => 'fach_b', 'publisher' => 'Fachquelle B', 'feed_url' => 'https://b.example.test/feed'],
            ['key' => 'kaputt', 'publisher' => 'Ohne Adresse', 'feed_url' => 'kein-link'],
        ];
        KnowledgeSource::factory()->create(['organization_id' => $this->organization->id, 'feed_url' => 'https://b.example.test/feed', 'publisher' => 'Eigene Quelle']);

        $this->assertSame(['created' => 1, 'skipped' => 2], $step->install($this->organization, $rows, $this->admin));
        $created = KnowledgeSource::query()->where('profile_key', 'fach_a')->sole();
        $this->assertFalse($created->is_active);
        $this->assertSame(['Kasse'], $created->keywordList());
        $this->assertSame(['created' => 0, 'skipped' => 3], $step->install($this->organization, $rows, $this->admin));
        $this->assertSame('Eigene Quelle', KnowledgeSource::query()->where('feed_url', 'https://b.example.test/feed')->value('publisher'));

        // Abwahl entfernt nur den unberührten Vorschlag.
        $this->assertSame(['removed' => 1, 'kept' => 0], $step->uninstall($this->organization, $rows, []));
        $this->assertSame(1, KnowledgeSource::query()->count());
    }

    private function assertFetchFails(KnowledgeSource $source, string $reason): void {
        try {
            app(KnowledgeRadarService::class)->fetch($source);
            $this->fail('Abruf hätte scheitern müssen: ' . $reason);
        } catch (FeedFetchException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    /** @param  array<string, mixed>  $attributes */
    private function source(array $attributes = []): KnowledgeSource {
        return KnowledgeSource::factory()->create(array_merge([
            'organization_id' => $this->organization->id,
            'publisher' => 'Fachverlag Beispiel',
            'feed_url' => self::FEED,
            'keywords' => null,
            'is_active' => true,
        ], $attributes));
    }

    private function taggedPage(string $title, string $tags, ?User $owner = null): KnowledgePage {
        $service = app(KnowledgePageService::class);
        $page = $service->create($this->space, null, null, $this->admin, ['title' => $title, 'body' => 'Text', 'tags' => $tags, 'owner_user_id' => ($owner ?? $this->admin)->id]);
        $page = $service->approve($page, $this->admin);
        // Beiträge der letzten Tage sollen zählen: die letzte Prüfung liegt davor.
        $page->forceFill(['reviewed_at' => now()->subDays(30)])->save();

        return $page->refresh();
    }

    /** @param  list<array{0: string, 1: string, 2: string, 3?: int}>  $items */
    private function rss(array $items): string {
        $xml = '';
        foreach ($items as $item) {
            $xml .= '<item><title>' . $item[0] . '</title><link>' . $item[1] . '</link><guid>' . $item[1] . '</guid>'
                . '<description>' . $item[2] . '</description><pubDate>' . $this->date($item[3] ?? 2, 'rss') . '</pubDate></item>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Fachquelle</title><link>https://fachquelle.example.test/</link><description>Beispiel</description>' . $xml . '</channel></rss>';
    }

    private function date(int $daysAgo, string $format): string {
        $date = now()->subDays($daysAgo);

        return $format === 'rss' ? $date->toRfc2822String() : $date->toAtomString();
    }
}
