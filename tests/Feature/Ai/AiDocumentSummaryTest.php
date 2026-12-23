<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiDocumentSummaryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\Ai\AiInstructionStatus;
use App\Enums\User\Permission;
use App\Models\Ai\{AiCapabilitySetting, AiInstruction, AiInstructionVersion, AiProviderConnection, DocumentSummary};
use App\Models\Audit\AuditLog;
use App\Models\Customer\Customer;
use App\Models\Document\{Document, DocumentVersion};
use App\Models\Platform\User;
use App\Services\Ai\{AiConnectionPrivacy, AiContentRouting};
use App\Services\Ai\Dto\SummarizeRequest;
use App\Services\Ai\Instructions\AiInstructionLibrary;
use App\Services\Ai\Suggestions\DocumentSummaryService;
use App\Services\Ai\Support\CustomerNameMasker;
use App\Settings\{SettingScope, SettingsRegistry};
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\Support\{FakeAiProvider, FakeAiProviderFactory};
use Tests\TestCase;

/**
 * Kurzfassung je DMS-Dokument (MVP-2076): an Version und Anweisungsfassung
 * gebunden, veraltet mit Hinweis, Leserecht des Dokuments, Weiche, Budget,
 * Maskierung. Alle Namen erfunden.
 */
class AiDocumentSummaryTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SUMMARY = 'Wartungsvertrag über ein Jahr; Kündigung drei Monate vor Laufzeitende.';

    private FakeAiProvider $fake;

    private User $admin;

    private AiProviderConnection $cloud;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['locale' => 'de']);
        Storage::fake('local');
        $this->fake = FakeAiProviderFactory::install();
        $this->fake->textResponse = self::SUMMARY;
        $this->admin = $this->orgAdmin();
        $this->admin->givePermissionTo([Permission::AiUse->value]);
        $this->cloud = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
    }

    private function enable(AiProviderConnection ...$connections): void {
        AiCapabilitySetting::factory()->create([
            'organization_id' => $this->organization->id,
            'capability' => DocumentSummaryService::CAPABILITY,
            'enabled' => true,
            'allowed_connection_ids' => array_map(static fn (AiProviderConnection $c): int => (int) $c->id, $connections),
            'default_connection_id' => (int) $connections[0]->id,
        ]);
    }

    private function setting(string $key, mixed $value): void {
        app(SettingsRegistry::class)->set($key, $value, SettingScope::Organization, $this->organization);
        $this->organization->refresh();
    }

    private function addVersion(Document $document, string $text, int $no): DocumentVersion {
        $path = 'documents/test/' . $document->id . '-' . $no . '.txt';
        Storage::disk('local')->put($path, $text);
        $version = DocumentVersion::factory()->create([
            'document_id' => $document->id,
            'version_no' => $no,
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'vertrag.txt',
            'mime' => 'text/plain',
            'uploaded_by_user_id' => $this->admin->id,
        ]);
        $document->forceFill(['current_version_id' => $version->id])->save();

        return $version;
    }

    /** @param array<string, mixed> $attributes */
    private function document(string $text = "Wartungsvertrag\nLaufzeit bis 31.12.2027", array $attributes = []): Document {
        $document = Document::factory()->create($attributes + [
            'organization_id' => $this->organization->id,
            'title' => 'Vertrag Lüftung',
            'created_by_user_id' => $this->admin->id,
        ]);
        $this->addVersion($document, $text, 1);

        return $document->fresh() ?? $document;
    }

    private function customer(): Customer {
        return Customer::create([
            'organization_id' => $this->organization->id,
            'name' => 'Beispielbau Nordlicht GmbH',
            'currency' => 'EUR',
            'created_by' => $this->admin->id,
        ]);
    }

    private function approvedSummaryInstruction(string $body = 'Stichpunkte, Fristen zuerst.'): AiInstructionVersion {
        $author = $this->orgUser();
        $instruction = AiInstruction::factory()->create(['organization_id' => $this->organization->id, 'purpose' => 'Fristen zuerst', 'is_default' => true, 'created_by' => $author->id]);

        return AiInstructionVersion::factory()->approved($this->admin->id)->create(['organization_id' => $this->organization->id, 'ai_instruction_id' => $instruction->id, 'body' => $body, 'created_by' => $author->id]);
    }

    public function test_summary_is_stored_with_version_and_instruction_and_shown_on_the_document(): void {
        $this->enable($this->cloud);
        $customer = $this->customer();
        $document = $this->document("Wartungsvertrag mit Beispielbau Nordlicht GmbH\nIBAN DE19 1203 0000 1001 2345 67", [
            'documentable_type' => MorphMap::alias(Customer::class),
            'documentable_id' => $customer->id,
        ]);
        $instruction = $this->approvedSummaryInstruction();

        $this->actingAs($this->admin)->from(route('documents.show', $document))
            ->post(route('ai.assist.summary.document', $document))
            ->assertRedirect(route('documents.show', $document))
            ->assertSessionHas('success', __('ai_instructions.summary.flash.created'));

        $request = $this->fake->calls[0]['request'] ?? null;
        $this->assertInstanceOf(SummarizeRequest::class, $request);
        $this->assertStringNotContainsString('Nordlicht', $request->items[0]);
        $this->assertStringContainsString(CustomerNameMasker::PLACEHOLDER, $request->items[0]);
        $this->assertStringContainsString('[IBAN-1]', $request->items[0]);
        $this->assertNotContains('Höchstens fünf kurze, sachliche Sätze.', $request->styleRules, 'Die Anweisung ersetzt den eingebauten Stil.');

        $summary = DocumentSummary::query()->where('document_id', $document->id)->firstOrFail();
        $this->assertSame(self::SUMMARY, $summary->summary);
        $this->assertSame((int) $document->current_version_id, (int) $summary->document_version_id);
        $this->assertSame((int) $instruction->id, (int) $summary->ai_instruction_version_id);
        $audit = AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail();
        $this->assertSame(DocumentSummaryService::CAPABILITY, data_get($audit->changes, 'capability'));
        $this->assertContains('customer_document', (array) data_get($audit->changes, 'routing.findings'));
        $this->assertStringNotContainsString(self::SUMMARY, (string) json_encode($audit->changes), 'Kein Klartext im Audit.');

        $this->actingAs($this->admin)->get(route('documents.show', $document))
            ->assertOk()
            ->assertSee('data-document-summary', false)
            ->assertSee(self::SUMMARY)
            ->assertSee(__('ai_instructions.used', ['label' => 'Fristen zuerst · Fassung 1']))
            ->assertDontSee('data-document-summary-stale', false);
    }

    public function test_new_document_version_or_new_instruction_version_makes_the_summary_stale(): void {
        $this->enable($this->cloud);
        $document = $this->document();
        $this->actingAs($this->admin)->post(route('ai.assist.summary.document', $document))->assertSessionHas('success');
        $service = app(DocumentSummaryService::class);
        $summary = DocumentSummary::query()->where('document_id', $document->id)->firstOrFail();
        $this->assertSame([], $service->staleReasons($summary, $document));

        // Eine Standardanweisung wird freigegeben: die mit der eingebauten erzeugte Kurzfassung ist veraltet.
        $first = $this->approvedSummaryInstruction();
        $this->assertSame([DocumentSummaryService::STALE_INSTRUCTION], $service->staleReasons($summary, $document));

        $this->actingAs($this->admin)->post(route('ai.assist.summary.document', $document))->assertSessionHas('success');
        $summary->refresh();
        $this->assertSame((int) $first->id, (int) $summary->ai_instruction_version_id);
        $this->assertSame([], $service->staleReasons($summary, $document));

        // Neue Fassung derselben Anweisung freigegeben: die alte ist abgelöst.
        $author = $this->orgUser();
        $this->actingAs($author);
        $instruction = AiInstruction::query()->findOrFail($first->ai_instruction_id);
        app(AiInstructionLibrary::class)->saveDraft($instruction, $author, 'Fristen zuerst', 'Nur Fristen.');
        $draft = AiInstructionVersion::query()->where('status', AiInstructionStatus::Draft->value)->firstOrFail();
        app(AiInstructionLibrary::class)->approve($draft, $this->admin);
        $this->assertSame([DocumentSummaryService::STALE_INSTRUCTION], $service->staleReasons($summary->fresh() ?? $summary, $document));

        // Neue Dokumentversion: die Kurzfassung bleibt sichtbar, mit Hinweis.
        $this->addVersion($document, 'Nachtrag: Laufzeit bis 2028.', 2);
        $document->refresh();
        $this->assertSame([DocumentSummaryService::STALE_VERSION, DocumentSummaryService::STALE_INSTRUCTION], $service->staleReasons($summary->fresh() ?? $summary, $document));
        $this->actingAs($this->admin)->get(route('documents.show', $document))
            ->assertOk()
            ->assertSee(self::SUMMARY)
            ->assertSee('data-document-summary-stale="version instruction"', false)
            ->assertSee(__('ai_instructions.summary.stale.version'))
            ->assertSee(__('ai_instructions.summary.regenerate'));

        $this->actingAs($this->admin)->post(route('ai.assist.summary.document', $document))->assertSessionHas('success');
        $this->assertSame(1, DocumentSummary::query()->where('document_id', $document->id)->count(), 'Neu erzeugen ersetzt.');
        $this->assertSame([], $service->staleReasons(DocumentSummary::query()->where('document_id', $document->id)->firstOrFail(), $document));
    }

    public function test_the_read_right_of_the_document_governs_the_summary(): void {
        $this->enable($this->cloud);
        $document = $this->document();
        DocumentSummary::factory()->create(['document_id' => $document->id, 'organization_id' => $this->organization->id, 'document_version_id' => $document->current_version_id, 'summary' => self::SUMMARY]);

        // Ohne Rolle: alle Mitarbeiterrollen tragen ai.use.
        $reader = User::factory()->create(['organization_id' => $this->organization->id]);
        $reader->givePermissionTo(Permission::DocumentView->value);
        $this->actingAs($reader)->get(route('documents.show', $document))
            ->assertOk()
            ->assertSee(self::SUMMARY)
            ->assertDontSee(route('ai.assist.summary.document', $document), false);
        $this->actingAs($reader)->post(route('ai.assist.summary.document', $document))->assertForbidden();

        $stranger = User::factory()->create(['organization_id' => $this->organization->id]);
        $stranger->givePermissionTo(Permission::AiUse->value);
        $this->actingAs($stranger)->post(route('ai.assist.summary.document', $document))->assertForbidden();
        $this->assertSame(0, $this->fake->callCount());
    }

    public function test_confidential_documents_and_personnel_files_never_go_to_the_ai(): void {
        $this->enable($this->cloud);
        $confidential = $this->document('Gehaltsliste', ['confidential' => true]);

        $this->actingAs($this->admin)->post(route('ai.assist.summary.document', $confidential))
            ->assertSessionHas('error', __('ai.error.document_confidential'));

        $member = $this->orgUser();
        $personnel = Document::factory()->personnelFile($member)->create(['created_by_user_id' => $this->admin->id]);
        $this->addVersion($personnel, 'Arbeitsvertrag', 1);
        $this->expectExceptionMessage(__('ai.error.document_confidential'));
        try {
            app(DocumentSummaryService::class)->summarize($personnel->fresh() ?? $personnel, $this->admin);
        } finally {
            $this->assertSame(0, $this->fake->callCount());
            $this->assertSame(0, DocumentSummary::query()->count());
        }
    }

    public function test_customer_document_raises_the_level_and_aborts_without_suitable_connection(): void {
        $this->setting(AiConnectionPrivacy::SETTING_REQUIRE_APPROVAL, false);
        $unapproved = AiProviderConnection::factory()->unapproved()->create(['organization_id' => $this->organization->id]);
        $this->enable($unapproved, $this->cloud);
        $customer = $this->customer();
        $document = $this->document('Angebot ohne erkennbare Werte', ['documentable_type' => MorphMap::alias(Customer::class), 'documentable_id' => $customer->id]);

        $this->actingAs($this->admin)->post(route('ai.assist.summary.document', $document))->assertSessionHas('success');
        $this->assertSame((int) $this->cloud->id, (int) AuditLog::query()->where('event', 'ai.invoked')->latest('id')->firstOrFail()->auditable_id, 'Der Fund hebt an: die Verbindung ohne Freigabe fällt weg.');

        $this->setting(AiContentRouting::SETTING, ['customer_document' => 'high']);
        $calls = $this->fake->callCount();
        $this->actingAs($this->admin)->post(route('ai.assist.summary.document', $document))->assertSessionHas('error');
        $this->assertSame($calls, $this->fake->callCount(), 'Kein Wechsel auf eine Cloud-Verbindung.');
        $this->assertTrue(AuditLog::query()->where('event', 'ai.routing_blocked')->exists());
    }

    public function test_budget_stops_the_summary(): void {
        $this->organization->forceFill(['settings' => array_replace_recursive((array) $this->organization->settings, ['ai' => ['budget' => ['monthly_units' => ['llm' => 1]]]])])->save();
        $this->enable($this->cloud);
        $document = $this->document(str_repeat('Wartung der Lüftungsanlage im Obergeschoss. ', 20));

        $this->actingAs($this->admin)->post(route('ai.assist.summary.document', $document))
            ->assertSessionHas('error', __('ai.error.budget_exceeded', ['family' => 'llm', 'limit' => 1]));

        $this->assertSame(0, $this->fake->callCount());
        $this->assertSame(0, DocumentSummary::query()->count());
    }
}
