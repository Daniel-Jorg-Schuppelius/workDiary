<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeRadarProposalTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Knowledge;

use App\Enums\Knowledge\{KnowledgePageStatus, KnowledgeSourceHitStatus, KnowledgeSourceProposalStatus};
use App\Enums\User\Permission;
use App\Models\Ai\{AiCapabilitySetting, AiProviderConnection};
use App\Models\Customer\Customer;
use App\Models\Knowledge\{KnowledgePage, KnowledgeSource, KnowledgeSourceHit, KnowledgeSourceProposal, KnowledgeSpace};
use App\Models\Platform\User;
use App\Services\Ai\AiConnectionPrivacy;
use App\Services\Ai\Dto\FormulateRequest;
use App\Services\Ai\Support\CustomerNameMasker;
use App\Services\Knowledge\Pages\KnowledgePageService;
use App\Services\Knowledge\Radar\Contracts\{NullRadarProposalDrafter, RadarProposalDrafter};
use App\Services\Knowledge\Radar\KnowledgeRadarProposalService;
use App\Settings\{SettingScope, SettingsRegistry};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\{BuildsPolicyActors, WithOrganization};
use Tests\Support\{FakeAiProvider, FakeAiProviderFactory};
use Tests\TestCase;

/**
 * Drei-Quellen-Regel des Wissens-Radars (Feature 191, MVP-2078): ein
 * Änderungsvorschlag erst ab offenen Treffern dreier Herausgeber, optional mit
 * KI-Entwurf über die Weiche nach Inhalt; die Seite ändert sich nur, wenn ein
 * Mensch übernimmt — und dann als Entwurf.
 */
final class KnowledgeRadarProposalTest extends TestCase {
    use BuildsPolicyActors;
    use RefreshDatabase;
    use WithOrganization;

    private const string DRAFT = "- Abschnitt Kasse: Aufbewahrungsfrist nach [1] und [2] anpassen.";

    private User $admin;

    private KnowledgeSpace $space;

    private FakeAiProvider $fake;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['locale' => 'de']);
        $this->actAsTeam($this->organization);
        $this->fake = FakeAiProviderFactory::install();
        $this->fake->textResponse = self::DRAFT;
        $this->admin = $this->orgAdmin();
        $this->admin->givePermissionTo(Permission::AiUse->value);
        $this->space = KnowledgeSpace::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_a_proposal_needs_open_hits_from_three_different_publishers(): void {
        $page = $this->page('Kassenführung', 'Belege zehn Jahre aufbewahren.');
        $this->hit($page, 'Fachverlag Beispiel');
        $this->hit($page, 'fachverlag  beispiel');
        $this->hit($page, 'Branchenverband Beispiel');
        $discarded = $this->hit($page, 'Aufsichtsamt Beispiel');
        $discarded->forceFill(['status' => KnowledgeSourceHitStatus::Discarded->value])->save();

        $service = app(KnowledgeRadarProposalService::class);
        $publishers = $service->publishers($service->openHits($page));
        $this->assertCount(2, $publishers, 'Gleich geschrieben zählt einmal, verworfene Treffer zählen nicht.');
        $this->assertNotContains('Aufsichtsamt Beispiel', $publishers);
        $this->actingAs($this->admin)->post(route('knowledge.pages.radar.propose', $page))->assertSessionHasErrors('proposal');
        $this->assertSame(0, KnowledgeSourceProposal::query()->count());

        $this->hit($page, 'Aufsichtsamt Beispiel');
        $this->assertTrue($service->canPropose($page));
        $this->actingAs($this->admin)->post(route('knowledge.pages.radar.propose', $page))->assertSessionHasNoErrors();

        $proposal = KnowledgeSourceProposal::query()->sole();
        $this->assertFalse($proposal->is_ai_generated);
        $this->assertSame(KnowledgeSourceProposalStatus::Open, $proposal->status);
        $this->assertCount(4, $proposal->hitIds());
        $this->assertStringContainsString('Aufsichtsamt Beispiel', $proposal->body);
        $this->assertSame([], $this->fake->calls, 'Ohne KI-Wunsch geht nichts an einen Anbieter.');
        // Die Seite selbst bleibt, wie sie ist.
        $this->assertSame(1, $page->refresh()->version);
        $this->assertSame('Belege zehn Jahre aufbewahren.', $page->body);

        $this->actingAs($this->admin)->get(route('knowledge.pages.show', $page))->assertOk()
            ->assertSee(__('knowledge_pages.radar.proposal_title', ['version' => 1]))
            ->assertSee(__('knowledge_pages.radar.sources_heading'));

        // Ein zweiter offener Vorschlag entsteht nicht.
        $this->actingAs($this->admin)->post(route('knowledge.pages.radar.propose', $page))->assertSessionHasErrors('proposal');
    }

    public function test_accepting_creates_a_draft_version_and_closes_the_hits(): void {
        $page = $this->page('Kassenführung', 'Belege zehn Jahre aufbewahren.');
        $hits = [$this->hit($page, 'Fachverlag Beispiel'), $this->hit($page, 'Branchenverband Beispiel'), $this->hit($page, 'Aufsichtsamt Beispiel')];
        $proposal = app(KnowledgeRadarProposalService::class)->propose($page, $this->admin, false);
        $later = $this->hit($page, 'Vierte Quelle');

        $this->actingAs($this->admin)->post(route('knowledge.radar.proposals.accept', $proposal))->assertSessionHasNoErrors();

        $page->refresh();
        $this->assertSame(2, $page->version);
        $this->assertSame(1, $page->approved_version, 'Freigegeben wird von Hand.');
        $this->assertSame(KnowledgePageStatus::Draft, $page->status);
        $this->assertStringContainsString('Belege zehn Jahre aufbewahren.', (string) $page->body);
        $this->assertStringContainsString('Fachverlag Beispiel', (string) $page->body);
        $this->assertSame(KnowledgeSourceProposalStatus::Accepted, $proposal->refresh()->status);
        $this->assertSame(2, $proposal->accepted_version);
        foreach ($hits as $hit) {
            $this->assertSame(KnowledgeSourceHitStatus::Done, $hit->refresh()->status);
        }
        $this->assertSame(KnowledgeSourceHitStatus::Open, $later->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'knowledge_page.radar_accepted']);

        $this->actingAs($this->admin)->post(route('knowledge.radar.proposals.discard', $proposal))->assertSessionHasErrors('proposal');
    }

    public function test_discarding_keeps_page_and_hits(): void {
        $page = $this->page('Kassenführung', 'Text');
        $this->hit($page, 'A Beispiel');
        $this->hit($page, 'B Beispiel');
        $this->hit($page, 'C Beispiel');
        $proposal = app(KnowledgeRadarProposalService::class)->propose($page, $this->admin, false);

        $this->actingAs($this->admin)->post(route('knowledge.radar.proposals.discard', $proposal))->assertSessionHasNoErrors();

        $this->assertSame(KnowledgeSourceProposalStatus::Discarded, $proposal->refresh()->status);
        $this->assertSame(1, $page->refresh()->version);
        $this->assertSame(3, KnowledgeSourceHit::query()->where('status', KnowledgeSourceHitStatus::Open->value)->count());
    }

    public function test_only_the_page_reviewer_may_propose_and_ai_needs_its_right(): void {
        $page = $this->page('Kassenführung', 'Text');
        $this->hit($page, 'A Beispiel');
        $this->hit($page, 'B Beispiel');
        $this->hit($page, 'C Beispiel');

        $reader = $this->orgUser();
        $reader->givePermissionTo(Permission::KnowledgePageViewAny->value);
        $this->actingAs($reader)->post(route('knowledge.pages.radar.propose', $page))->assertForbidden();

        $owner = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny, Permission::KnowledgePageEdit]);
        $page->forceFill(['owner_user_id' => $owner->id])->save();
        $this->actingAs($owner)->post(route('knowledge.pages.radar.propose', $page), ['use_ai' => '1'])->assertForbidden();

        // Mit KI-Recht, aber ohne freigeschaltete Funktion: Meldung statt Vorschlag.
        $this->grantPermissions($owner, [Permission::AiUse]);
        $this->actingAs($owner)->post(route('knowledge.pages.radar.propose', $page), ['use_ai' => '1'])->assertSessionHasErrors('proposal');
        $this->assertSame(0, KnowledgeSourceProposal::query()->count());
        $this->assertSame([], $this->fake->calls);
    }

    public function test_ai_draft_masks_customer_names_and_keeps_the_source_list(): void {
        $this->enable(AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]));
        $this->customer();
        $page = $this->page('Kassenführung', 'Für Beispielbau Nordlicht GmbH gilt die Kassenrichtlinie.');
        $this->hit($page, 'A Beispiel');
        $this->hit($page, 'B Beispiel');
        $this->hit($page, 'C Beispiel');

        $this->actingAs($this->admin)->post(route('knowledge.pages.radar.propose', $page), ['use_ai' => '1'])->assertSessionHasNoErrors();

        $proposal = KnowledgeSourceProposal::query()->sole();
        $this->assertTrue($proposal->is_ai_generated);
        $this->assertStringStartsWith(self::DRAFT, $proposal->body);
        $this->assertStringContainsString('C Beispiel', $proposal->body);
        $request = $this->fake->calls[0]['request'] ?? null;
        $this->assertInstanceOf(FormulateRequest::class, $request);
        $this->assertStringNotContainsString('Nordlicht', $request->text);
        $this->assertStringContainsString(CustomerNameMasker::PLACEHOLDER, $request->text);
        $this->assertStringContainsString('] C Beispiel: C Beispiel: Kasse neu geregelt', $request->text);
    }

    public function test_ai_draft_aborts_without_a_suitable_connection(): void {
        app(SettingsRegistry::class)->set(AiConnectionPrivacy::SETTING_REQUIRE_APPROVAL, false, SettingScope::Organization, $this->organization);
        $this->enable(AiProviderConnection::factory()->unapproved()->create(['organization_id' => $this->organization->id]));
        $this->customer();
        $page = $this->page('Kassenführung', 'Für Beispielbau Nordlicht GmbH gilt die Kassenrichtlinie.');
        $this->hit($page, 'A Beispiel');
        $this->hit($page, 'B Beispiel');
        $this->hit($page, 'C Beispiel');

        $response = $this->actingAs($this->admin)->post(route('knowledge.pages.radar.propose', $page), ['use_ai' => '1']);

        $response->assertSessionHasErrors('proposal');
        $this->assertStringContainsString('geht an keinen Anbieter', (string) session('errors')?->first('proposal'));
        $this->assertSame([], $this->fake->calls, 'Kein Aufruf an eine Verbindung ohne Freigabe.');
        $this->assertSame(0, KnowledgeSourceProposal::query()->count());
        $this->assertSame(1, $page->refresh()->version);
    }

    public function test_without_the_ai_module_the_proposal_needs_no_ai(): void {
        $this->app->instance(RadarProposalDrafter::class, new NullRadarProposalDrafter);
        $page = $this->page('Kassenführung', 'Kassenrichtlinie.');
        $this->hit($page, 'A Beispiel');
        $this->hit($page, 'B Beispiel');
        $this->hit($page, 'C Beispiel');

        $this->actingAs($this->admin)->post(route('knowledge.pages.radar.propose', $page), ['use_ai' => '1'])
            ->assertSessionHasErrors(['proposal' => __('knowledge_pages.radar.error.ai_unavailable')]);
        $this->assertSame(0, KnowledgeSourceProposal::query()->count());

        $this->actingAs($this->admin)->post(route('knowledge.pages.radar.propose', $page))->assertSessionHasNoErrors();
        $this->assertSame(1, KnowledgeSourceProposal::query()->where('is_ai_generated', false)->count());
    }

    private function enable(AiProviderConnection $connection): void {
        AiCapabilitySetting::factory()->create([
            'organization_id' => $this->organization->id,
            'capability' => RadarProposalDrafter::CAPABILITY,
            'enabled' => true,
            'allowed_connection_ids' => [(int) $connection->id],
            'default_connection_id' => (int) $connection->id,
        ]);
    }

    private function customer(): void {
        Customer::create([
            'organization_id' => $this->organization->id,
            'name' => 'Beispielbau Nordlicht GmbH',
            'currency' => 'EUR',
            'email' => 'kontakt@nordlicht.example.test',
            'created_by' => $this->admin->id,
        ]);
    }

    private function page(string $title, string $body): KnowledgePage {
        $service = app(KnowledgePageService::class);
        $page = $service->create($this->space, null, null, $this->admin, ['title' => $title, 'body' => $body, 'tags' => 'Kasse']);

        return $service->approve($page, $this->admin)->refresh();
    }

    private function hit(KnowledgePage $page, string $publisher): KnowledgeSourceHit {
        $source = KnowledgeSource::factory()->create(['organization_id' => $this->organization->id, 'publisher' => $publisher]);

        return KnowledgeSourceHit::factory()->create([
            'organization_id' => $this->organization->id,
            'knowledge_source_id' => $source->id,
            'knowledge_page_id' => $page->id,
            'publisher' => $publisher,
            'title' => $publisher . ': Kasse neu geregelt',
        ]);
    }
}
