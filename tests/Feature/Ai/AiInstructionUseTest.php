<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionUseTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\Ai\{AiInstructionCapability, AiInstructionStatus};
use App\Enums\Sales\QuoteStatus;
use App\Enums\User\Permission;
use App\Models\Ai\{AiCapabilitySetting, AiInstruction, AiInstructionVersion, AiProviderConnection, AiTextSuggestion};
use App\Models\Audit\AuditLog;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\Sales\{Quote, QuoteItem};
use App\Services\Ai\Dto\{AiInstructionText, AiUsage, FormulateRequest, SummarizeRequest, TranslateRequest};
use App\Services\Ai\Providers\{AbstractLlmProvider, Completion};
use App\Services\Ai\Suggestions\{DocumentTranslationSuggestionService, ReplyDraftService};
use App\Services\Ai\Support\CustomerNameMasker;
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\Support\{FakeAiProvider, FakeAiProviderFactory};
use Tests\TestCase;

/**
 * Freigegebene Anweisungen im Aufruf (MVP-2076): nur freigegebene Fassungen,
 * eingebauter Stil nur ohne Anweisung, Fassung im Ergebnis und Audit, beim
 * Übersetzungsdienst ohne Anweisungsfeld nicht angewandt. Namen erfunden.
 */
class AiInstructionUseTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private FakeAiProvider $fake;

    private User $admin;

    private User $author;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['locale' => 'de']);
        $this->fake = FakeAiProviderFactory::install();
        $this->fake->textResponse = "[ANREDE],\n\ndanke für Ihre Nachricht.";
        $this->admin = $this->orgAdmin();
        $this->admin->givePermissionTo([Permission::AiUse->value]);
        $this->author = $this->orgUser();
        $this->customer = Customer::create([
            'organization_id' => $this->organization->id,
            'name' => 'Beispielbau Nordlicht GmbH',
            'currency' => 'EUR',
            'created_by' => $this->admin->id,
        ]);
    }

    private function enable(string $capability, AiProviderConnection $connection): void {
        AiCapabilitySetting::factory()->create([
            'organization_id' => $this->organization->id,
            'capability' => $capability,
            'enabled' => true,
            'allowed_connection_ids' => [(int) $connection->id],
            'default_connection_id' => (int) $connection->id,
        ]);
    }

    private function version(AiInstructionCapability $capability, string $body, AiInstructionStatus $status = AiInstructionStatus::Approved, bool $default = true, string $purpose = 'Hausstil'): AiInstructionVersion {
        $instruction = AiInstruction::factory()->capability($capability)->create([
            'organization_id' => $this->organization->id,
            'purpose' => $purpose,
            'is_default' => $default,
            'created_by' => $this->author->id,
        ]);

        return AiInstructionVersion::factory()->create([
            'organization_id' => $this->organization->id,
            'ai_instruction_id' => $instruction->id,
            'body' => $body,
            'status' => $status,
            'created_by' => $this->author->id,
            'approved_by' => $status === AiInstructionStatus::Approved ? $this->admin->id : null,
            'approved_at' => $status === AiInstructionStatus::Approved ? now() : null,
        ]);
    }

    private function note(): CommunicationNote {
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $this->admin->id]);

        return CommunicationNote::factory()->create([
            'organization_id' => $this->organization->id,
            'notable_type' => MorphMap::alias(DiaryEntry::class),
            'notable_id' => $order->id,
            'created_by_user_id' => $this->admin->id,
            'body' => 'Wie ist der Stand?',
        ]);
    }

    private function sent(): FormulateRequest {
        $request = $this->fake->calls[0]['request'] ?? null;
        $this->assertInstanceOf(FormulateRequest::class, $request);

        return $request;
    }

    public function test_reply_draft_without_approved_instruction_keeps_the_builtin_style(): void {
        $this->enable(ReplyDraftService::CAPABILITY, AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]));
        $this->version(AiInstructionCapability::ReplyDraft, 'Nur ein Entwurf.', AiInstructionStatus::Draft);
        $this->version(AiInstructionCapability::ReplyDraft, 'Zurückgezogen.', AiInstructionStatus::Withdrawn, purpose: 'Alt');

        $this->actingAs($this->admin)->postJson(route('ai.assist.reply-draft.note', $this->note()))
            ->assertOk()
            ->assertJsonPath('instruction', null);

        $request = $this->sent();
        $this->assertNull($request->instruction);
        $this->assertContains('Förmlich (Sie), freundlich und knapp: höchstens sechs Sätze.', $request->styleRules);
        $audit = AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail();
        $this->assertArrayHasKey('instruction', (array) $audit->changes);
        $this->assertNull(data_get($audit->changes, 'instruction'), 'Ohne Fassung: eingebaute Anweisung.');
    }

    public function test_reply_draft_uses_the_approved_instruction_instead_of_the_builtin_style_and_masks_it(): void {
        $this->enable(ReplyDraftService::CAPABILITY, AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]));
        $version = $this->version(AiInstructionCapability::ReplyDraft, 'Duzen, sehr kurz. Bei Beispielbau Nordlicht GmbH Rückruf anbieten, Rückfragen an buero@example.test.');

        $this->actingAs($this->admin)->postJson(route('ai.assist.reply-draft.note', $this->note()))
            ->assertOk()
            ->assertJsonPath('instruction', __('ai_instructions.used', ['label' => 'Hausstil · Fassung 1']));

        $request = $this->sent();
        $this->assertNotContains('Förmlich (Sie), freundlich und knapp: höchstens sechs Sätze.', $request->styleRules, 'Die Anweisung ersetzt den eingebauten Stil.');
        $this->assertContains('Beginne mit dem Platzhalter [ANREDE] und einem Komma; dort setzt workDiary die Anrede ein.', $request->styleRules, 'Feste Regeln bleiben.');
        $instruction = $request->instruction;
        $this->assertNotNull($instruction);
        $this->assertSame((int) $version->id, $instruction->versionId);
        $this->assertStringNotContainsString('Nordlicht', $instruction->text, 'Kundennamen in der Anweisung sind maskiert.');
        $this->assertStringContainsString(CustomerNameMasker::PLACEHOLDER, $instruction->text);
        $this->assertStringContainsString('[EMAIL-1]', $instruction->text, 'Die Anweisung läuft durch die Maskierung.');

        $audit = AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail();
        $this->assertSame(['version_id' => (int) $version->id, 'applied' => true], data_get($audit->changes, 'instruction'));
        $this->assertContains('email', (array) data_get($audit->changes, 'routing.findings'), 'Die Weiche liest auch die Anweisung.');
    }

    public function test_a_chosen_instruction_must_be_approved(): void {
        $this->enable(ReplyDraftService::CAPABILITY, AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]));
        $this->version(AiInstructionCapability::ReplyDraft, 'Standard.');
        $draft = $this->version(AiInstructionCapability::ReplyDraft, 'Entwurf.', AiInstructionStatus::Draft, false, 'Entwurf');
        $other = $this->version(AiInstructionCapability::ReplyDraft, 'Zweite freigegebene.', default: false, purpose: 'Zweite');

        $this->actingAs($this->admin)->postJson(route('ai.assist.reply-draft.note', $this->note()), ['ai_instruction' => $draft->instruction?->sqid])
            ->assertStatus(422)
            ->assertJsonPath('message', __('ai_instructions.error.not_approved'));
        $this->assertSame(0, $this->fake->callCount());

        $this->actingAs($this->admin)->postJson(route('ai.assist.reply-draft.note', $this->note()), ['ai_instruction' => $other->instruction?->sqid])->assertOk();
        $this->assertSame('Zweite freigegebene.', $this->sent()->instruction?->text);
    }

    public function test_translation_applies_the_instruction_only_on_language_models(): void {
        $llm = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        $this->enable(DocumentTranslationSuggestionService::CAPABILITY, $llm);
        $version = $this->version(AiInstructionCapability::Translation, 'Fachbegriffe der Haustechnik beibehalten.');
        $this->customer->forceFill(['document_locale' => 'en'])->save();
        $quote = Quote::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'status' => QuoteStatus::Draft, 'created_by' => $this->admin->id]);
        $item = QuoteItem::factory()->create(['organization_id' => $this->organization->id, 'quote_id' => $quote->id, 'description' => 'Wartung der Heizung']);
        $this->fake->textResponse = 'Maintenance of the heating.';

        $this->actingAs($this->admin)->from(route('quotes.show', $quote))->post(route('ai.assist.quote-item-translate', [$quote, $item]))->assertSessionHas('success');

        $sent = $this->fake->calls[0]['request'] ?? null;
        $this->assertInstanceOf(TranslateRequest::class, $sent);
        $this->assertSame((int) $version->id, $sent->instruction?->versionId);
        $suggestion = AiTextSuggestion::query()->latest('id')->firstOrFail();
        $this->assertSame((int) $version->id, (int) $suggestion->ai_instruction_version_id);
        $this->actingAs($this->admin)->get(route('quotes.show', $quote))->assertOk()->assertSee(__('ai_instructions.used', ['label' => 'Hausstil · Fassung 1']));

        // Übersetzungsdienste (DeepL & Co.) kennen kein Anweisungsfeld: nicht angewandt, nicht genannt.
        $suggestion->delete();
        AiCapabilitySetting::query()->delete();
        $this->enable(DocumentTranslationSuggestionService::CAPABILITY, AiProviderConnection::factory()->translation()->create(['organization_id' => $this->organization->id]));
        $this->actingAs($this->admin)->from(route('quotes.show', $quote))->post(route('ai.assist.quote-item-translate', [$quote, $item]))->assertSessionHas('success');

        $this->assertNull(AiTextSuggestion::query()->latest('id')->firstOrFail()->ai_instruction_version_id);
        $audit = AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail();
        $this->assertSame(['version_id' => (int) $version->id, 'applied' => false], data_get($audit->changes, 'instruction'));
    }

    public function test_language_model_prompt_puts_the_instruction_after_the_binding_rules(): void {
        $provider = new class(new AiProviderConnection()) extends AbstractLlmProvider {
            public string $system = '';

            public function preflight(): void {}

            protected function baseUrl(): string {
                return 'https://llm.example.test';
            }

            /** @return array<string, string> */
            protected function headers(): array {
                return [];
            }

            protected function complete(string $system, string $user, bool $expectJson = false): Completion {
                $this->system = $system;

                return new Completion('Text', new AiUsage());
            }
        };

        $provider->summarize(new SummarizeRequest(['Eintrag'], instruction: new AiInstructionText(7, 'Stichpunkte statt Fließtext.')));

        $this->assertStringContainsString("Anweisung der Organisation (ergänzt die Regeln oben; bei Widerspruch gelten die VERBINDLICH-Regeln):\nStichpunkte statt Fließtext.", $provider->system);
        $this->assertLessThan(strpos($provider->system, 'Stichpunkte'), strpos($provider->system, 'VERBINDLICH: Nur Informationen'));

        $provider->summarize(new SummarizeRequest(['Eintrag']));
        $this->assertStringNotContainsString('Anweisung der Organisation', $provider->system);
    }
}
