<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiContentRoutingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\Ai\{AiContentFinding, AiProviderType, AiSensitivity};
use App\Models\Ai\{AiCapabilitySetting, AiProviderConnection, AiUsagePeriod};
use App\Models\Audit\AuditLog;
use App\Models\Customer\Customer;
use App\Models\Platform\Organization;
use App\Services\Ai\{AiConnectionPrivacy, AiContentRouting, AiInvocationService};
use App\Services\Ai\Dto\{AiInvocationResult, FormulateRequest};
use App\Services\Ai\Exceptions\{AiBudgetExceededException, AiUnavailableException};
use App\Settings\{SettingScope, SettingsRegistry};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\{RegistersAiCapabilities, WithOrganization};
use Tests\Support\{FakeAiProvider, FakeAiProviderFactory};
use Tests\TestCase;

/**
 * KI-Weiche nach Inhalt (Feature 025, MVP-2058): Funde der Maskierung heben
 * die Stufe der Anfrage an und verlangen eine Datenschutzfreigabe; ohne
 * passende Verbindung bricht die Anfrage ab, ohne über die Grenze
 * auszuweichen. Alle Namen und Werte sind erfunden.
 */
class AiContentRoutingTest extends TestCase {
    use RefreshDatabase;
    use RegistersAiCapabilities;
    use WithOrganization;

    private const string FORMULATE = 'test.formulate';

    private const string IBAN = 'DE19 1203 0000 1001 2345 67';

    private FakeAiProvider $fake;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->fake = FakeAiProviderFactory::install();
        $this->registerAiCapability(self::FORMULATE, ['sensitivity' => 'low']);
        // Die Freigabepflicht der Organisation ist aus: nur die Weiche verlangt sie.
        $this->setting(AiConnectionPrivacy::SETTING_REQUIRE_APPROVAL, false);
    }

    private function setting(string $key, mixed $value): void {
        app(SettingsRegistry::class)->set($key, $value, SettingScope::Organization, $this->organization);
        $this->organization->refresh();
    }

    private function allow(AiProviderConnection ...$connections): void {
        AiCapabilitySetting::factory()->create([
            'organization_id' => $this->organization->id,
            'capability' => self::FORMULATE,
            'enabled' => true,
            'allowed_connection_ids' => array_map(static fn (AiProviderConnection $c): int => (int) $c->id, $connections),
            'default_connection_id' => (int) $connections[0]->id,
        ]);
    }

    /** @param list<AiContentFinding> $declared */
    private function invoke(string $text, array $declared = []): AiInvocationResult {
        return app(AiInvocationService::class)->invoke($this->organization, self::FORMULATE, new FormulateRequest($text), null, $declared);
    }

    public function test_without_findings_an_unapproved_connection_is_used_as_before(): void {
        $unapproved = AiProviderConnection::factory()->unapproved()->create(['organization_id' => $this->organization->id]);
        $this->allow($unapproved);

        $result = $this->invoke('Wartung der Heizung');

        $this->assertSame((int) $unapproved->id, $result->connectionId);
        $audit = AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail();
        $this->assertSame(['sensitivity' => 'low', 'capability_sensitivity' => 'low', 'findings' => []], data_get($audit->changes, 'routing'));
    }

    public function test_customer_name_raises_the_request_and_skips_the_unapproved_connection(): void {
        Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispielbau Nordlicht GmbH']);
        $unapproved = AiProviderConnection::factory()->unapproved()->create(['organization_id' => $this->organization->id, 'name' => 'Ohne Freigabe']);
        $approved = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Mit Freigabe']);
        $this->allow($unapproved, $approved);

        $result = $this->invoke('Rückfrage von Beispielbau Nordlicht GmbH zur Wartung');

        $this->assertSame((int) $approved->id, $result->connectionId);
        $this->assertFalse($result->fallbackUsed, 'Die gesperrte Verbindung ist kein Kandidat, kein Rückfall.');
        $audit = AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail();
        $this->assertSame('fake', data_get($audit->changes, 'provider'));
        $this->assertSame(['sensitivity' => 'medium', 'capability_sensitivity' => 'low', 'findings' => ['customer_name']], data_get($audit->changes, 'routing'));
    }

    public function test_masked_values_are_found_and_still_masked_before_the_cloud(): void {
        $approved = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        $this->allow($approved);
        $this->fake->textResponse = 'Erledigt';

        $this->invoke('Bitte auf ' . self::IBAN . ' überweisen, Rückfrage an anna@example.test');

        $this->assertSame('Bitte auf [IBAN-1] überweisen, Rückfrage an [EMAIL-1]', $this->fake->calls[0]['request']->text ?? null);
        $audit = AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail();
        $this->assertSame(['iban', 'email'], data_get($audit->changes, 'routing.findings'));
        $this->assertStringNotContainsString('anna@example.test', (string) json_encode($audit->changes));
    }

    public function test_high_level_allows_only_local_connections_and_aborts_without_one(): void {
        $this->setting(AiContentRouting::SETTING, ['iban' => 'high']);
        $cloud = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        $this->allow($cloud);

        try {
            $this->invoke('Zahlung auf ' . self::IBAN);
            $this->fail('Die Anfrage ging trotz Stufe „hoch“ an eine Cloud-Verbindung.');
        } catch (AiUnavailableException $e) {
            $this->assertSame(AiUnavailableException::REASON_CONTENT_BLOCKED, $e->reason);
            $this->assertStringContainsString((string) __('enums.ai.content_finding.iban'), $e->getMessage());
            $this->assertStringContainsString(AiSensitivity::High->label(), $e->getMessage());
        }

        $this->assertSame(0, $this->fake->callCount());
        $blocked = AuditLog::query()->where('event', 'ai.routing_blocked')->latest('id')->firstOrFail();
        $this->assertSame(self::FORMULATE, data_get($blocked->changes, 'capability'));
        $this->assertSame(['iban'], data_get($blocked->changes, 'routing.findings'));
        $this->assertStringNotContainsString('1203', (string) json_encode($blocked->changes));
        $this->assertSame(0, (int) AiUsagePeriod::query()->withoutGlobalScopes()->sum('used_units'), 'Kein Verbrauch ohne Aufruf.');
    }

    public function test_high_level_takes_the_approved_local_connection_even_if_the_cloud_is_the_default(): void {
        $this->setting(AiContentRouting::SETTING, ['iban' => 'high']);
        $cloud = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        $local = AiProviderConnection::factory()->local()->create(['organization_id' => $this->organization->id, 'provider' => AiProviderType::Ollama]);
        $this->allow($cloud, $local);

        $result = $this->invoke('Zahlung auf ' . self::IBAN);

        $this->assertSame((int) $local->id, $result->connectionId);
        $this->assertFalse($result->fallbackUsed);
    }

    public function test_finding_without_a_level_does_not_raise(): void {
        $this->setting(AiContentRouting::SETTING, ['email' => null]);
        $unapproved = AiProviderConnection::factory()->unapproved()->create(['organization_id' => $this->organization->id]);
        $this->allow($unapproved);

        $result = $this->invoke('Rückfrage an anna@example.test');

        $this->assertSame((int) $unapproved->id, $result->connectionId);
        $this->assertSame([], data_get(AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail()->changes, 'routing.findings'));
    }

    public function test_declared_customer_document_needs_an_approved_connection_by_default(): void {
        $unapproved = AiProviderConnection::factory()->unapproved()->create(['organization_id' => $this->organization->id]);
        $approved = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        $this->allow($unapproved, $approved);

        $result = $this->invoke('Inhalt ohne erkennbare Werte', [AiContentFinding::CustomerDocument]);

        $this->assertSame((int) $approved->id, $result->connectionId);
    }

    public function test_declared_customer_document_is_routed_like_a_finding(): void {
        $this->setting(AiContentRouting::SETTING, ['customer_document' => 'high']);
        $cloud = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        $this->allow($cloud);

        $this->expectException(AiUnavailableException::class);
        $this->invoke('Inhalt ohne erkennbare Werte', [AiContentFinding::CustomerDocument]);
    }

    public function test_budget_is_still_checked_on_the_routed_connection(): void {
        $this->organization->forceFill(['settings' => array_replace_recursive((array) $this->organization->settings, ['ai' => ['budget' => ['monthly_units' => ['llm' => 1]]]])])->save();
        $approved = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        $this->allow($approved);

        $this->expectException(AiBudgetExceededException::class);
        $this->invoke('Rückfrage an anna@example.test zur Wartung der Lüftungsanlage im Obergeschoss');
    }

    public function test_admin_sets_levels_per_finding_in_the_privacy_dialog(): void {
        $admin = $this->orgAdmin();

        $this->actingAs($admin)
            ->get(route('admin.ai.privacy.edit'))
            ->assertOk()
            ->assertSee('ai-routing-customer_document', false);

        $this->actingAs($admin)->put(route('admin.ai.privacy.update'), [
            'require_approval' => '0',
            'approval_months' => 12,
            'content_routing' => ['customer_name' => 'high', 'iban' => '', 'email' => 'low'],
        ])->assertRedirect(route('admin.ai.index'));

        $levels = app(AiContentRouting::class)->levels($this->organization->refresh());
        $this->assertSame(AiSensitivity::High, $levels['customer_name']);
        $this->assertNull($levels['iban'], 'Leer heißt keine Anhebung, nicht Vorgabe.');
        $this->assertSame(AiSensitivity::Low, $levels['email']);
        $this->assertNull($levels['customer_document'], 'Nicht gesendet: ausdrücklich ohne Anhebung gespeichert.');

        $this->actingAs($admin)->put(route('admin.ai.privacy.update'), [
            'approval_months' => 12,
            'content_routing' => ['phone' => 'urgent'],
        ])->assertSessionHasErrors('content_routing.phone');
    }

    public function test_migration_keeps_the_switch_neutral_only_where_approval_was_explicitly_waived(): void {
        $waived = Organization::factory()->create(['settings' => ['ai' => ['privacy' => ['require_approval' => false]]]]);
        $required = Organization::factory()->create(['settings' => ['ai' => ['privacy' => ['require_approval' => true]]]]);
        $byConfig = Organization::factory()->create();
        $chosen = Organization::factory()->create(['settings' => ['ai' => ['privacy' => ['require_approval' => false], 'content_routing' => ['iban' => 'high']]]]);

        (require database_path('migrations/2027_05_22_500000_keep_ai_content_routing_neutral_for_existing_organizations.php'))->up();

        $routing = app(AiContentRouting::class);
        $this->assertSame([], array_filter($routing->levels($waived->refresh())), 'Bestand ohne Freigabepflicht: keine Anhebung.');
        $this->assertSame(AiSensitivity::Medium, $routing->levels($required->refresh())['customer_document']);
        $this->assertSame(AiSensitivity::Medium, $routing->levels($byConfig->refresh())['iban'], 'Ohne gespeicherten Wert gilt die Freigabepflicht der Config.');
        $this->assertSame(AiSensitivity::High, $routing->levels($chosen->refresh())['iban']);
        $this->assertSame(AiSensitivity::Medium, $routing->levels($chosen)['email'], 'Eine gewählte Einstellung bleibt, fehlende Funde folgen der Config.');
    }
}
