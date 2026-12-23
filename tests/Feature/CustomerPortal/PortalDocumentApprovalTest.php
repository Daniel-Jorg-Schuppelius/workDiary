<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalDocumentApprovalTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\CustomerPortal;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType};
use App\Enums\CustomerPortal\PortalCapability;
use App\Enums\Diary\{DocumentApprovalChannel, DocumentApprovalStatus, Status};
use App\Mail\CommunicationNoteReplyMail;
use App\Models\Classification\EntryType;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\{Customer, CustomerQuery};
use App\Models\Diary\{DiaryEntry, DocumentApprovalRequest};
use App\Models\Document\Document;
use App\Models\Platform\{Organization, User};
use App\Services\Diary\Documents\DocumentApprovals;
use App\Services\Mail\OrderMailTag;
use App\Services\Privacy\SubjectData\DocumentApprovalsSection;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Mail, Notification, Storage};
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\{WithOrganization, WithPortalVisibility};
use Tests\TestCase;

/**
 * Freigabe im Portal (Feature 218, MVP-2073): genau eine Fassung mit Prüfsumme,
 * neue Fassung ersetzt die offene Vorlage, Folgestatus über den Statusweg,
 * Mailweg nur als Vorschlag — und nie Vorlagen anderer Kunden oder Organisationen.
 */
final class PortalDocumentApprovalTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPortalVisibility;

    private User $staff;

    private Customer $customer;

    private User $portalUser;

    private EntryType $type;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->staff = $this->orgAdmin(['name' => 'Erika Beispiel']);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster Handel GmbH', 'email' => 'buero@muster-handel.example.test']);
        $this->allowPortal($this->customer, [PortalCapability::Approvals->value]);
        $this->portalUser = User::factory()->kunde((int) $this->customer->id, (int) $this->organization->id)->create(['organization_id' => $this->organization->id, 'name' => 'Max Muster']);
        $this->type = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'steuererklaerung', 'label' => 'Steuererklärung', 'approval_next_status' => Status::Done->value]);
    }

    private function order(?Customer $customer = null, ?Organization $organization = null): DiaryEntry {
        $organization ??= $this->organization;

        return DiaryEntry::factory()->for($this->staff)->create([
            'organization_id' => $organization->id,
            'customer_id' => ($customer ?? $this->customer)->id,
            'entry_type_id' => $this->type->id,
            'title' => 'Einkommensteuer 2026',
            'status' => Status::InProgress,
        ]);
    }

    private function document(DiaryEntry $order, string $content = '%PDF-1.4 Erklärung'): Document {
        $document = Document::factory()->create([
            'organization_id' => $order->organization_id,
            'created_by_user_id' => $this->staff->id,
            'title' => 'Einkommensteuererklärung',
            'documentable_type' => MorphMap::alias(DiaryEntry::class),
            'documentable_id' => $order->id,
            'confidential' => false,
        ]);
        $this->addVersion($document, 1, $content);

        return $document->refresh();
    }

    private function addVersion(Document $document, int $number, string $content): void {
        $path = 'documents/' . Str::uuid()->toString() . '.pdf';
        Storage::disk('local')->put($path, $content);
        $version = $document->versions()->create([
            'version_no' => $number,
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'erklaerung-v' . $number . '.pdf',
            'mime' => 'application/pdf',
            'size' => strlen($content),
            'uploaded_by_user_id' => $this->staff->id,
        ]);
        $document->forceFill(['current_version_id' => $version->id])->save();
    }

    private function present(DiaryEntry $order, Document $document, string $channel = 'portal', array $extra = []): DocumentApprovalRequest {
        $this->actingAs($this->staff)
            ->post(route('diary.approvals.store', $order), ['document' => $document->sqid, 'channel' => $channel, 'note' => 'Bitte prüfen'] + $extra)
            ->assertSessionHasNoErrors();

        return DocumentApprovalRequest::query()->withoutGlobalScopes()->where('document_id', $document->id)->latest('id')->firstOrFail();
    }

    public function test_the_customer_approves_exactly_the_presented_version_and_the_order_moves_on(): void {
        $order = $this->order();
        $document = $this->document($order);
        $this->actingAs($this->staff)->get(route('diary.approvals.create', $order) . '?dialog=1')->assertOk()
            ->assertSee('Einkommensteuererklärung')->assertSee('buero@muster-handel.example.test');
        $approval = $this->present($order, $document);

        $this->assertSame(DocumentApprovalStatus::Open, $approval->status);
        $this->assertSame(hash('sha256', '%PDF-1.4 Erklärung'), $approval->sha256);
        $this->assertSame(1, $approval->version_no);

        $this->actingAs($this->portalUser, 'customer')->get(route('customer.approvals.index'))
            ->assertOk()->assertSee('erklaerung-v1.pdf')->assertSee($approval->sha256);
        $this->actingAs($this->portalUser, 'customer')->get(route('customer.approvals.file', $approval))->assertOk();

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $approval), [])
            ->assertSessionHasErrors('confirm');
        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])
            ->assertRedirect(route('customer.approvals.index'));

        $approval->refresh();
        $this->assertSame(DocumentApprovalStatus::Approved, $approval->status);
        $this->assertSame($this->portalUser->id, $approval->decider_user_id);
        $this->assertNotNull($approval->decided_at);
        $this->assertSame(Status::Done, $order->fresh()->status);
        $this->assertTrue($order->journal()->where('event', DocumentApprovals::EVENT_APPROVED)->exists());
        $this->actingAs($this->staff)->get(route('diary.show', $order))->assertOk()->assertSee(__('portal_flow.approvals.panel.title'));
    }

    public function test_a_new_version_replaces_the_open_submission_and_needs_a_new_approval(): void {
        $order = $this->order();
        $document = $this->document($order);
        $first = $this->present($order, $document);

        $this->addVersion($document, 2, '%PDF-1.4 Erklärung korrigiert');
        $second = $this->present($order, $document->refresh());

        $this->assertSame(DocumentApprovalStatus::Superseded, $first->fresh()->status);
        $this->assertSame($second->id, $first->fresh()->superseded_by_id);
        $this->assertSame(2, $second->version_no);

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $first), ['confirm' => '1'])
            ->assertSessionHasErrors('approval');
        $this->assertSame(DocumentApprovalStatus::Superseded, $first->fresh()->status);
        $this->assertSame(Status::InProgress, $order->fresh()->status);

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $second), ['confirm' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(DocumentApprovalStatus::Approved, $second->fresh()->status);
    }

    public function test_a_changed_file_is_refused_before_the_approval(): void {
        $order = $this->order();
        $document = $this->document($order);
        $approval = $this->present($order, $document);
        $path = $document->currentVersion()->firstOrFail()->path;
        Storage::disk('local')->put($path, '%PDF-1.4 heimlich geändert');

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])
            ->assertSessionHasErrors('approval');

        $this->assertSame(DocumentApprovalStatus::Open, $approval->fresh()->status);
        $this->assertSame(Status::InProgress, $order->fresh()->status);
        $this->assertTrue($order->journal()->where('event', DocumentApprovals::EVENT_CHECKSUM_FAILED)->exists());
    }

    public function test_a_question_reaches_the_team_as_a_query(): void {
        $order = $this->order();
        $approval = $this->present($order, $this->document($order));

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.ask', $approval), ['question' => 'Ist die Spende berücksichtigt?'])
            ->assertSessionHasNoErrors();

        $approval->refresh();
        $this->assertSame(DocumentApprovalStatus::Questioned, $approval->status);
        $query = CustomerQuery::query()->withoutGlobalScopes()->findOrFail($approval->customer_query_id);
        $this->assertSame((int) $this->customer->id, (int) $query->customer_id);
        $this->assertStringContainsString('Ist die Spende berücksichtigt?', (string) $query->question);
        // Nach der Frage bleibt die Freigabe möglich.
        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(DocumentApprovalStatus::Approved, $approval->fresh()->status);
    }

    public function test_the_target_status_is_only_reached_on_the_permitted_path(): void {
        $order = $this->order();
        $order->forceFill(['status' => Status::Cancelled])->save();
        $approval = $this->present($order, $this->document($order));

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])->assertSessionHasNoErrors();

        $this->assertSame(DocumentApprovalStatus::Approved, $approval->fresh()->status);
        $this->assertSame(Status::Cancelled, $order->fresh()->status);
        $this->assertTrue($order->journal()->where('event', DocumentApprovals::EVENT_NOT_ADVANCED)->exists());
    }

    public function test_other_customers_organizations_and_missing_releases_see_nothing(): void {
        $order = $this->order();
        $approval = $this->present($order, $this->document($order));

        $neighbour = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Nachbar KG']);
        $this->allowPortal($neighbour, [PortalCapability::Approvals->value]);
        $neighbourUser = User::factory()->kunde((int) $neighbour->id, (int) $this->organization->id)->create(['organization_id' => $this->organization->id]);
        $this->actingAs($neighbourUser, 'customer')->get(route('customer.approvals.index'))->assertOk()->assertDontSee('erklaerung-v1.pdf');
        $this->actingAs($neighbourUser, 'customer')->get(route('customer.approvals.file', $approval))->assertNotFound();
        $this->actingAs($neighbourUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])->assertNotFound();
        $this->actingAs($neighbourUser, 'customer')->post(route('customer.approvals.ask', $approval), ['question' => 'Fremd?'])->assertNotFound();

        $other = Organization::factory()->create();
        $foreignCustomer = Customer::factory()->create(['organization_id' => $other->id]);
        $this->allowPortal($foreignCustomer, [PortalCapability::Approvals->value]);
        $foreignUser = User::factory()->kunde((int) $foreignCustomer->id, (int) $other->id)->create(['organization_id' => $other->id]);
        $this->actingAs($foreignUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])->assertNotFound();

        // Ohne Bereichsfreigabe weder Liste noch Freigabe; ein Auftrag, der den Kunden wechselt, nimmt die Vorlage nicht mit.
        $this->allowPortal($this->customer, [PortalCapability::Queries->value]);
        $this->actingAs($this->portalUser, 'customer')->get(route('customer.approvals.index'))->assertNotFound();
        $this->allowPortal($this->customer, [PortalCapability::Approvals->value]);
        $order->forceFill(['customer_id' => $neighbour->id])->save();
        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])->assertNotFound();
        $this->actingAs($neighbourUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])->assertNotFound();
        $this->assertSame(DocumentApprovalStatus::Open, $approval->fresh()->status);
    }

    public function test_presenting_needs_the_portal_release_and_a_presentable_document(): void {
        $order = $this->order();
        $document = $this->document($order);

        $this->allowPortal($this->customer, [PortalCapability::Queries->value]);
        $this->actingAs($this->staff)->post(route('diary.approvals.store', $order), ['document' => $document->sqid, 'channel' => 'portal'])
            ->assertSessionHasErrors('approval');

        $confidential = $this->document($order);
        $confidential->forceFill(['confidential' => true])->save();
        $this->allowPortal($this->customer, [PortalCapability::Approvals->value]);
        $this->actingAs($this->staff)->post(route('diary.approvals.store', $order), ['document' => $confidential->sqid, 'channel' => 'portal'])
            ->assertSessionHasErrors('approval');

        $foreignOrder = $this->order(Customer::factory()->create(['organization_id' => $this->organization->id]));
        $foreignDocument = $this->document($foreignOrder);
        $this->actingAs($this->staff)->post(route('diary.approvals.store', $order), ['document' => $foreignDocument->sqid, 'channel' => 'portal'])
            ->assertSessionHasErrors('approval');

        $this->assertSame(0, DocumentApprovalRequest::query()->withoutGlobalScopes()->count());

        $clerk = $this->orgUser();
        $this->actingAs($clerk)->post(route('diary.approvals.store', $order), ['document' => $document->sqid, 'channel' => 'portal'])->assertForbidden();
    }

    public function test_a_mail_reply_is_only_a_suggestion_until_the_team_records_it(): void {
        Mail::fake();
        $order = $this->order();
        $approval = $this->present($order, $this->document($order), 'mail', [
            'to' => 'buero@muster-handel.example.test',
            'subject' => 'Bitte um Freigabe: Einkommensteuer 2026',
            'body' => 'Bitte antworten Sie mit „Freigabe“.',
        ]);
        $this->assertSame(DocumentApprovalChannel::Mail, $approval->channel);
        Mail::assertSent(CommunicationNoteReplyMail::class, static fn (CommunicationNoteReplyMail $mail): bool => str_contains($mail->mailSubject, OrderMailTag::for($order))
            && count($mail->diskAttachments) === 1 && $mail->diskAttachments[0]['name'] === 'erklaerung-v1.pdf');
        $this->assertNotNull($approval->communication_note_id);
        $this->assertStringContainsString('Bitte um Freigabe', (string) CommunicationNote::query()->withoutGlobalScopes()->findOrFail($approval->communication_note_id)->subject);

        $reply = CommunicationNote::factory()->create([
            'organization_id' => $this->organization->id,
            'notable_type' => MorphMap::alias(DiaryEntry::class),
            'notable_id' => $order->id,
            'type' => CommunicationNoteType::Email->value,
            'direction' => CommunicationDirection::Inbound->value,
            'subject' => 'AW: Bitte um Freigabe',
            'body' => 'Freigabe erteilt, danke.',
            'created_by_user_id' => $this->staff->id,
        ]);
        $approvals = app(DocumentApprovals::class);
        $this->assertTrue($approvals->replyCandidates($approval)->contains('id', $reply->id));
        $this->assertTrue($approvals->looksLikeApproval($reply));
        $this->assertSame(DocumentApprovalStatus::Open, $approval->fresh()->status);

        // Die Mailvorlage erscheint nicht im Portal.
        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])->assertNotFound();

        $unrelated = CommunicationNote::factory()->create([
            'organization_id' => $this->organization->id,
            'notable_type' => MorphMap::alias(Customer::class),
            'notable_id' => $this->customer->id,
            'direction' => CommunicationDirection::Inbound->value,
            'created_by_user_id' => $this->staff->id,
        ]);
        $this->actingAs($this->staff)->post(route('diary.approvals.record-mail', [$order, $approval]), ['reply' => $unrelated->sqid])
            ->assertSessionHasErrors('approval');

        $this->actingAs($this->staff)->post(route('diary.approvals.record-mail', [$order, $approval]), ['reply' => $reply->sqid])
            ->assertSessionHasNoErrors();
        $approval->refresh();
        $this->assertSame(DocumentApprovalStatus::Approved, $approval->status);
        $this->assertSame($reply->id, $approval->reply_note_id);
        $this->assertSame($this->staff->id, $approval->decider_user_id);
    }

    public function test_withdrawn_submissions_cannot_be_approved(): void {
        $order = $this->order();
        $approval = $this->present($order, $this->document($order));

        $this->actingAs($this->staff)->post(route('diary.approvals.withdraw', [$order, $approval]))->assertSessionHasNoErrors();
        $this->assertSame(DocumentApprovalStatus::Withdrawn, $approval->fresh()->status);

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])
            ->assertSessionHasErrors('approval');
        $this->assertSame(DocumentApprovalStatus::Withdrawn, $approval->fresh()->status);
    }

    public function test_the_subject_data_lists_submissions_per_person_and_deleting_the_customer_removes_them(): void {
        $order = $this->order();
        $approval = $this->present($order, $this->document($order));
        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.ask', $approval), ['question' => 'Fehlt die Spende?'])->assertSessionHasNoErrors();
        $this->actingAs($this->portalUser, 'customer')->post(route('customer.approvals.approve', $approval), ['confirm' => '1'])->assertSessionHasNoErrors();
        $neighbour = Customer::factory()->create(['organization_id' => $this->organization->id]);

        $rows = static fn (Model $subject): array => (new DocumentApprovalsSection)->build($subject)['families'][0]['rows'];
        $customerRows = $rows($this->customer);
        $this->assertCount(1, $customerRows);
        $this->assertContains('Fehlt die Spende?', $customerRows[0]);
        $this->assertContains('erklaerung-v1.pdf', $customerRows[0]);
        $this->assertCount(1, $rows($this->portalUser));
        $staffRows = $rows($this->staff);
        $this->assertCount(1, $staffRows);
        $this->assertNotContains('Fehlt die Spende?', $staffRows[0]);
        $this->assertSame([], $rows($neighbour));
        $this->assertSame([], $rows($this->orgUser()));

        $this->customer->delete();
        $this->assertNull(DocumentApprovalRequest::query()->withoutGlobalScopes()->find($approval->id));
    }
}
