<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiSinceVisitSummaryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\Ai\AiInstructionCapability;
use App\Enums\Communication\CommunicationNoteType;
use App\Enums\User\{Permission, UserRole};
use App\Models\Ai\{AiCapabilitySetting, AiInstruction, AiInstructionVersion, AiProviderConnection, AiTextSuggestion, DocumentSummary};
use App\Models\Audit\AuditLog;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Services\Ai\{AiConnectionPrivacy, AiContentRouting};
use App\Services\Ai\Dto\SummarizeRequest;
use App\Services\Ai\Suggestions\SinceVisitSummaryService;
use App\Services\Ai\Support\CustomerNameMasker;
use App\Services\Timeline\SinceVisit\SubjectVisits;
use App\Settings\{SettingScope, SettingsRegistry};
use App\Support\MorphMap;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\Support\{FakeAiProvider, FakeAiProviderFactory};
use Tests\TestCase;

/**
 * Kurzfassung von „Neu seit letztem Öffnen“ (MVP-2076): nur Sichtbares,
 * maskiert, über die Weiche, nichts gespeichert außer dem Audit. Alle Namen erfunden.
 */
class AiSinceVisitSummaryTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SUMMARY = 'Eine Rückfrage zur Abrechnung ist offen.';

    private FakeAiProvider $fake;

    private User $manager;

    private User $colleague;

    private Customer $customer;

    private AiProviderConnection $cloud;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2025-10-01 09:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin', 'locale' => 'de']);
        $this->fake = FakeAiProviderFactory::install();
        $this->fake->textResponse = self::SUMMARY;
        $this->manager = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Anna Beispiel']);
        $this->colleague = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Ben Muster']);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Musterbau Probe GmbH']);
        $this->cloud = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        Carbon::setTestNow('2026-03-02 09:00:00');
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function enable(AiProviderConnection ...$connections): void {
        AiCapabilitySetting::factory()->create([
            'organization_id' => $this->organization->id,
            'capability' => SinceVisitSummaryService::CAPABILITY,
            'enabled' => true,
            'allowed_connection_ids' => array_map(static fn (AiProviderConnection $c): int => (int) $c->id, $connections),
            'default_connection_id' => (int) $connections[0]->id,
        ]);
    }

    private function setting(string $key, mixed $value): void {
        app(SettingsRegistry::class)->set($key, $value, SettingScope::Organization, $this->organization);
        $this->organization->refresh();
    }

    private function note(Customer|DiaryEntry $on, User $author, string $subject): CommunicationNote {
        return CommunicationNote::factory()->create([
            'organization_id' => $this->organization->id,
            'notable_type' => MorphMap::alias($on::class),
            'notable_id' => $on->id,
            'type' => CommunicationNoteType::Email->value,
            'subject' => $subject,
            'created_by_user_id' => $author->id,
        ]);
    }

    /** Besuch gestern, danach Neues von anderen. */
    private function newsSinceYesterday(User $viewer): void {
        app(SubjectVisits::class)->record($this->customer, $viewer);
        Carbon::setTestNow('2026-03-03 10:00:00');
        $this->note($this->customer, $this->colleague, 'Rückfrage Musterbau Probe GmbH zur Abrechnung');
    }

    public function test_summary_covers_only_what_the_person_may_see_and_stores_nothing(): void {
        $this->enable($this->cloud);
        $worker = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Carla Probe']);
        $this->newsSinceYesterday($worker);
        DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $this->colleague->id, 'assigned_user_id' => $worker->id, 'title' => 'Zugewiesener Auftrag']);
        DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $this->colleague->id, 'title' => 'Fremder Auftrag']);

        $this->actingAs($worker)->postJson(route('ai.assist.summary.since-visit.customer', $this->customer))
            ->assertOk()
            ->assertJsonPath('text', self::SUMMARY)
            ->assertJsonPath('instruction', null);

        $request = $this->fake->calls[0]['request'] ?? null;
        $this->assertInstanceOf(SummarizeRequest::class, $request);
        $prompt = implode("\n", $request->items);
        $this->assertStringContainsString('Zugewiesener Auftrag', $prompt);
        $this->assertStringNotContainsString('Fremder Auftrag', $prompt, 'Nur, was die Person sehen darf.');
        $this->assertStringNotContainsString('Musterbau', $prompt, 'Kundenname maskiert.');
        $this->assertStringContainsString(CustomerNameMasker::PLACEHOLDER, $prompt);
        $this->assertContains('Bezugspunkt: 02.03.2026.', $request->styleRules);

        $this->assertSame(0, AiTextSuggestion::query()->count());
        $this->assertSame(0, DocumentSummary::query()->count());
        $audit = AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail();
        $this->assertSame(SinceVisitSummaryService::CAPABILITY, data_get($audit->changes, 'capability'));
        $this->assertContains('customer_name', (array) data_get($audit->changes, 'routing.findings'));
        $this->assertStringNotContainsString(self::SUMMARY, (string) json_encode($audit->changes), 'Kein Klartext im Audit.');
    }

    public function test_approved_instruction_replaces_the_builtin_style_and_is_named(): void {
        $this->enable($this->cloud);
        $this->newsSinceYesterday($this->manager);
        $author = $this->orgUser();
        $instruction = AiInstruction::factory()->capability(AiInstructionCapability::Summary)->asDefault()->create(['organization_id' => $this->organization->id, 'purpose' => 'Stichpunkte', 'created_by' => $author->id]);
        AiInstructionVersion::factory()->create(['organization_id' => $this->organization->id, 'ai_instruction_id' => $instruction->id, 'body' => 'Entwurf, nie benutzt.', 'created_by' => $author->id]);

        $this->actingAs($this->manager)->postJson(route('ai.assist.summary.since-visit.customer', $this->customer))
            ->assertOk()
            ->assertJsonPath('instruction', null);
        $this->assertNull($this->fake->calls[0]['request']->instruction ?? null, 'Ein Entwurf wird nie benutzt.');

        AiInstructionVersion::factory()->approved($this->colleague->id)->create(['organization_id' => $this->organization->id, 'ai_instruction_id' => $instruction->id, 'version_no' => 2, 'body' => 'Als Stichpunkte, Offenes zuerst.', 'created_by' => $author->id]);
        $this->actingAs($this->manager)->postJson(route('ai.assist.summary.since-visit.customer', $this->customer), ['news_since' => '7'])
            ->assertOk()
            ->assertJsonPath('instruction', __('ai_instructions.used', ['label' => 'Stichpunkte · Fassung 2']));

        $request = $this->fake->calls[1]['request'] ?? null;
        $this->assertInstanceOf(SummarizeRequest::class, $request);
        $this->assertSame('Als Stichpunkte, Offenes zuerst.', $request->instruction?->text);
        $this->assertNotContains('Höchstens fünf kurze Sätze, Wichtiges zuerst.', $request->styleRules);
        $this->assertContains('Bezugspunkt: 24.02.2026.', $request->styleRules, '7 Tage zurück.');
    }

    public function test_customer_reference_raises_the_level_and_aborts_without_suitable_connection(): void {
        $this->setting(AiConnectionPrivacy::SETTING_REQUIRE_APPROVAL, false);
        $unapproved = AiProviderConnection::factory()->unapproved()->create(['organization_id' => $this->organization->id]);
        $this->enable($unapproved);
        $this->newsSinceYesterday($this->manager);

        $this->actingAs($this->manager)->postJson(route('ai.assist.summary.since-visit.customer', $this->customer))
            ->assertStatus(422);
        $this->assertSame(0, $this->fake->callCount(), 'Kein Ausweichen auf eine andere Verbindung.');
        $this->assertTrue(AuditLog::query()->where('event', 'ai.routing_blocked')->exists());

        $this->setting(AiContentRouting::SETTING, ['customer_name' => null]);
        $this->actingAs($this->manager)->postJson(route('ai.assist.summary.since-visit.customer', $this->customer))
            ->assertOk();
        $this->assertSame(1, $this->fake->callCount());
    }

    public function test_budget_and_empty_news_stop_the_summary(): void {
        $this->enable($this->cloud);
        app(SubjectVisits::class)->record($this->customer, $this->manager);
        Carbon::setTestNow('2026-03-03 10:00:00');
        $this->actingAs($this->manager)->postJson(route('ai.assist.summary.since-visit.customer', $this->customer))
            ->assertStatus(422)
            ->assertJsonPath('message', __('ai_instructions.since_visit.error.empty'));

        $this->note($this->customer, $this->colleague, 'Rückfrage zur Abrechnung');
        $this->organization->forceFill(['settings' => array_replace_recursive((array) $this->organization->settings, ['ai' => ['budget' => ['monthly_units' => ['llm' => 1]]]])])->save();
        $this->actingAs($this->manager)->postJson(route('ai.assist.summary.since-visit.customer', $this->customer))
            ->assertStatus(422)
            ->assertJsonPath('message', __('ai.error.budget_exceeded', ['family' => 'llm', 'limit' => 1]));
        $this->assertSame(0, $this->fake->callCount());
    }

    public function test_rights_and_panel(): void {
        $this->enable($this->cloud);
        $this->newsSinceYesterday($this->manager);
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $this->colleague->id, 'title' => 'Wartung Halle']);
        $this->note($order, $this->colleague, 'Termin verschoben');

        $this->actingAs($this->manager)->get(route('customers.show', $this->customer))
            ->assertOk()
            ->assertSee('data-ai-summary', false)
            ->assertSee(route('ai.assist.summary.since-visit.customer', $this->customer), false);
        $this->actingAs($this->manager)->get(route('diary.show', $order))
            ->assertOk()
            ->assertSee(route('ai.assist.summary.since-visit.order', $order), false);
        $this->actingAs($this->manager)->postJson(route('ai.assist.summary.since-visit.order', $order))->assertOk();

        // Ohne ai.use: weder Knopf noch Aufruf (alle Mitarbeiterrollen tragen ai.use, daher ohne Rolle).
        $reader = User::factory()->create(['organization_id' => $this->organization->id]);
        $reader->givePermissionTo([Permission::CustomerView->value, Permission::CustomerViewAny->value]);
        $this->actingAs($reader)->postJson(route('ai.assist.summary.since-visit.customer', $this->customer))->assertForbidden();

        $portal = User::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        $portal->givePermissionTo(Permission::AiUse->value);
        $this->actingAs($portal)->postJson(route('ai.assist.summary.since-visit.customer', $this->customer))->assertForbidden();

        AiCapabilitySetting::query()->where('capability', SinceVisitSummaryService::CAPABILITY)->update(['enabled' => false]);
        $this->actingAs($this->manager)->get(route('customers.show', $this->customer))
            ->assertOk()
            ->assertSee('data-since-visit-panel', false)
            ->assertDontSee('data-ai-summary', false);
        $this->assertSame(1, $this->fake->callCount());
    }
}
