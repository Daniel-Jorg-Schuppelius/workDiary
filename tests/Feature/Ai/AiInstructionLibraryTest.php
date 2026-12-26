<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionLibraryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\Ai\{AiInstructionCapability, AiInstructionStatus};
use App\Enums\User\Permission;
use App\Models\Ai\{AiInstruction, AiInstructionVersion};
use App\Models\Audit\AuditLog;
use App\Models\Platform\{Organization, User};
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Instructions\AiInstructionLibrary;
use App\Services\Ai\WorkQueue\AiInstructionApprovalWorkItemSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Anweisungsbibliothek (Feature 025, MVP-2076): Fassungen als Entwurf,
 * Freigabe nach dem Vier-Augen-Prinzip, ein Standard je Fähigkeit, nur
 * freigegebene Fassungen im Aufruf, Verwaltung in der KI-Verwaltung.
 */
class AiInstructionLibraryTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private AiInstructionLibrary $library;

    private User $author;

    private User $approver;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['locale' => 'de']);
        $this->library = app(AiInstructionLibrary::class);
        $this->author = $this->orgUser(['name' => 'Alma Autorin']);
        $this->author->givePermissionTo([Permission::AiManage->value]);
        $this->approver = $this->orgUser(['name' => 'Bruno Prüfer']);
        $this->approver->givePermissionTo([Permission::AiInstructionsApprove->value]);
    }

    private function instruction(string $purpose = 'Kurz, Fristen zuerst', string $body = 'Fristen zuerst, höchstens drei Sätze.', AiInstructionCapability $capability = AiInstructionCapability::Summary): AiInstruction {
        $this->actingAs($this->author);

        return $this->library->create($this->organization, $this->author, $capability, $purpose, $body);
    }

    private function draftOf(AiInstruction $instruction): AiInstructionVersion {
        return AiInstructionVersion::query()->where('ai_instruction_id', $instruction->id)->where('status', AiInstructionStatus::Draft->value)->firstOrFail();
    }

    private function approve(AiInstruction $instruction): AiInstructionVersion {
        $this->actingAs($this->approver);

        return $this->library->approve($this->draftOf($instruction), $this->approver);
    }

    public function test_a_new_instruction_starts_as_draft_and_is_not_used_until_approved(): void {
        $instruction = $this->instruction();

        $this->assertSame(AiInstructionStatus::Draft, $this->draftOf($instruction)->status);
        $this->assertNull($this->library->resolve($this->organization, AiInstructionCapability::Summary), 'Ein Entwurf gilt nie.');

        $approved = $this->approve($instruction);

        $this->assertSame(AiInstructionStatus::Approved, $approved->status);
        $this->assertSame((int) $this->approver->id, (int) $approved->approved_by);
        $this->assertTrue((bool) $instruction->fresh()?->is_default, 'Die erste freigegebene Anweisung wird Standard.');
        $resolved = $this->library->resolve($this->organization, AiInstructionCapability::Summary);
        $this->assertSame((int) $approved->id, $resolved?->versionId);
        $this->assertSame('Kurz, Fristen zuerst · Fassung 1', $resolved->label);
        $this->assertTrue(AuditLog::query()->where('event', 'ai.instruction_approved')->where('auditable_id', $approved->id)->exists());
    }

    public function test_nobody_approves_a_version_they_wrote_or_changed(): void {
        $instruction = $this->instruction();
        $this->author->givePermissionTo(Permission::AiInstructionsApprove->value);

        try {
            $this->library->approve($this->draftOf($instruction), $this->author);
            $this->fail('Die eigene Fassung wurde freigegeben.');
        } catch (AiException $e) {
            $this->assertSame(__('ai_instructions.error.own_version'), $e->getMessage());
        }

        // Wer zwischendurch geändert hat, bleibt Mitautor, auch wenn danach wieder die Autorin ändert.
        $this->actingAs($this->approver);
        $this->library->saveDraft($instruction, $this->approver, 'Kurz, Fristen zuerst', 'Fristen zuerst, höchstens zwei Sätze.');
        $this->actingAs($this->author);
        $this->library->saveDraft($instruction, $this->author, 'Kurz, Fristen zuerst', 'Fristen zuerst, höchstens vier Sätze.');
        $this->assertSame((int) $this->author->id, (int) $this->draftOf($instruction)->updated_by);

        $this->expectException(AiException::class);
        $this->expectExceptionMessage(__('ai_instructions.error.own_version'));
        $this->library->approve($this->draftOf($instruction), $this->approver);
    }

    public function test_admins_are_bound_by_four_eyes_too(): void {
        $admin = $this->orgAdmin();
        $this->actingAs($admin);
        $instruction = $this->library->create($this->organization, $admin, AiInstructionCapability::ReplyDraft, 'Freundlich', 'Freundlich und knapp.');

        $this->actingAs($admin)->post(route('admin.ai.instructions.approve', $this->draftOf($instruction)))
            ->assertRedirect()
            ->assertSessionHas('error', __('ai_instructions.error.own_version'));
        $this->assertSame(AiInstructionStatus::Draft, $this->draftOf($instruction)->status);
    }

    public function test_a_new_version_stays_a_draft_while_the_approved_one_is_in_use(): void {
        $instruction = $this->instruction();
        $first = $this->approve($instruction);

        $this->actingAs($this->author);
        $draft = $this->library->saveDraft($instruction, $this->author, 'Kurz, Fristen zuerst', 'Fristen und Beträge zuerst.');
        $this->assertSame(2, $draft->version_no);
        $this->assertSame(AiInstructionStatus::Draft, $draft->status);
        $this->assertSame((int) $first->id, $this->library->resolve($this->organization, AiInstructionCapability::Summary)?->versionId, 'Bis zur Freigabe gilt die alte Fassung.');

        $second = $this->approve($instruction);

        $this->assertSame(AiInstructionStatus::Superseded, $first->fresh()?->status);
        $this->assertSame((int) $second->id, $this->library->resolve($this->organization, AiInstructionCapability::Summary)?->versionId);
        $this->assertSame('Fristen und Beträge zuerst.', $this->library->resolve($this->organization, AiInstructionCapability::Summary)->text);
    }

    public function test_only_approved_instructions_of_the_own_organization_can_be_chosen(): void {
        $approved = $this->instruction('Kurz', 'Kurz.');
        $this->approve($approved);
        $draftOnly = $this->instruction('Ausführlich', 'Ausführlich.');
        $withdrawn = $this->instruction('Alt', 'Alt.');
        $this->approve($withdrawn);
        $this->library->withdraw($withdrawn, $this->approver);

        $other = Organization::factory()->create();
        $foreign = AiInstruction::factory()->create(['organization_id' => $other->id]);
        AiInstructionVersion::factory()->approved()->create(['ai_instruction_id' => $foreign->id, 'organization_id' => $other->id]);

        $this->assertSame('Kurz.', $this->library->resolve($this->organization, AiInstructionCapability::Summary, $approved->sqid)?->text);
        foreach ([$draftOnly->sqid, $withdrawn->sqid, $foreign->sqid, 'unbekannt'] as $choice) {
            try {
                $this->library->resolve($this->organization, AiInstructionCapability::Summary, $choice);
                $this->fail('Nicht freigegebene Anweisung wurde gewählt: ' . $choice);
            } catch (AiException $e) {
                $this->assertSame(__('ai_instructions.error.not_approved'), $e->getMessage());
            }
        }
        $this->assertNull($this->library->resolve($this->organization, AiInstructionCapability::ReplyDraft), 'Andere Fähigkeit: eingebaute Anweisung.');
    }

    public function test_withdrawing_the_default_promotes_the_latest_other_approved_instruction(): void {
        $first = $this->instruction('Erste', 'Erste.');
        $this->approve($first);
        $second = $this->instruction('Zweite', 'Zweite.');
        $this->approve($second);
        $this->assertTrue((bool) $first->fresh()?->is_default);
        $this->assertFalse((bool) $second->fresh()?->is_default, 'Der Standard wechselt nicht von selbst.');

        $this->library->makeDefault($second);
        $this->assertSame([false, true], [(bool) $first->refresh()->is_default, (bool) $second->refresh()->is_default]);

        $this->library->withdraw($second, $this->approver);

        $this->assertTrue((bool) $first->refresh()->is_default);
        $this->assertSame('Erste.', $this->library->resolve($this->organization, AiInstructionCapability::Summary)?->text);
        $this->assertTrue(AuditLog::query()->where('event', 'ai.instruction_withdrawn')->exists());

        $this->library->withdraw($first, $this->approver);
        $this->assertNull($this->library->resolve($this->organization, AiInstructionCapability::Summary), 'Ohne freigegebene Anweisung gilt die eingebaute.');
    }

    public function test_admin_page_separates_writing_from_approving(): void {
        $this->actingAs($this->author)->get(route('admin.ai.instructions'))->assertOk()->assertSee(__('ai_instructions.action.new'));
        $this->actingAs($this->author)->post(route('admin.ai.instructions.store'), [
            'capability' => AiInstructionCapability::ReplyDraft->value,
            'purpose' => 'Freundlich und knapp',
            'body' => 'Freundlich, höchstens vier Sätze.',
        ])->assertRedirect(route('admin.ai.instructions'))->assertSessionHas('success');
        $instruction = AiInstruction::query()->where('purpose', 'Freundlich und knapp')->firstOrFail();
        $draft = $this->draftOf($instruction);

        $this->actingAs($this->author)->post(route('admin.ai.instructions.approve', $draft))->assertForbidden();

        $this->actingAs($this->approver)->get(route('admin.ai.instructions'))->assertOk()
            ->assertSee('Freundlich und knapp')
            ->assertDontSee(__('ai_instructions.action.new'));
        $this->actingAs($this->approver)->post(route('admin.ai.instructions.store'), [
            'capability' => AiInstructionCapability::ReplyDraft->value,
            'purpose' => 'Eigene',
            'body' => 'Eigene.',
        ])->assertForbidden();
        $this->actingAs($this->approver)->get(route('admin.ai.instructions.versions', $instruction))->assertOk()->assertSee('Freundlich, höchstens vier Sätze.');
        $this->actingAs($this->approver)->post(route('admin.ai.instructions.approve', $draft))->assertSessionHas('success');
        $this->assertSame(AiInstructionStatus::Approved, $draft->fresh()?->status);

        // Bearbeiten beginnt eine neue Fassung; die Liste zeigt beide Stände.
        $this->actingAs($this->author)->get(route('admin.ai.instructions.edit', $instruction))->assertOk()->assertSee('Freundlich, höchstens vier Sätze.');
        $this->actingAs($this->author)->put(route('admin.ai.instructions.update', $instruction), ['purpose' => 'Freundlich und knapp', 'body' => 'Freundlich, höchstens drei Sätze.'])
            ->assertSessionHas('success');
        $this->assertSame(2, $this->draftOf($instruction)->version_no);
        $this->actingAs($this->author)->get(route('admin.ai.instructions'))->assertOk()
            ->assertSee(__('ai_instructions.version_no', ['version' => 1]))
            ->assertSee(__('ai_instructions.version_no', ['version' => 2]));

        $outsider = $this->orgUser();
        $this->actingAs($outsider)->get(route('admin.ai.instructions'))->assertForbidden();
    }

    public function test_work_queue_offers_foreign_drafts_to_approvers_only(): void {
        $instruction = $this->instruction();
        $source = app(AiInstructionApprovalWorkItemSource::class);

        $this->assertFalse($source->available($this->author), 'Ohne Freigaberecht keine Aufgabe.');
        $this->assertTrue($source->available($this->approver));
        $items = iterator_to_array($source->items($this->approver, $this->organization), false);
        $this->assertCount(1, $items);
        $this->assertStringContainsString('Kurz, Fristen zuerst · Fassung 1', $items[0]->title);

        $this->author->givePermissionTo(Permission::AiInstructionsApprove->value);
        $this->assertSame([], iterator_to_array($source->items($this->author->fresh() ?? $this->author, $this->organization), false), 'Die eigene Fassung steht nicht im Vorrat.');

        $this->approve($instruction);
        $this->assertSame([], iterator_to_array($source->items($this->approver, $this->organization), false));
    }
}
