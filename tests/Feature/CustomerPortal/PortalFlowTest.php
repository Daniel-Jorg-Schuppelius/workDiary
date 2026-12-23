<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalFlowTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\CustomerPortal;

use App\Enums\CustomerPortal\PortalCapability;
use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus, ParkReason, Status};
use App\Enums\User\UserRole;
use App\Models\Classification\EntryType;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerDeadlineProfile};
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Document\Document;
use App\Models\Platform\{Organization, User};
use App\Services\Communication\WorkQueue\CommunicationFollowupWorkItemSource;
use App\Services\Customer\Deadlines\CustomerDeadlineRuleSets;
use App\Services\Diary\Parking\OrderParking;
use App\Support\{MorphMap, Tz};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Cache, Notification, Storage};
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\{WithOrganization, WithPortalVisibility};
use Tests\TestCase;

/**
 * Kundenportal (Feature 218, MVP-2072/2073): Rückrufbitte, „Was steht an“,
 * Stufenbalken und Unterlagen-Checkliste — nur eigene Daten, jede Fläche
 * hinter ihrer Bereichsfreigabe.
 */
final class PortalFlowTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPortalVisibility;

    private User $admin;

    private User $clerk;

    private Customer $customer;

    private User $portalUser;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-03-02 09:00:00');
        Storage::fake('local');
        Notification::fake();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = $this->orgAdmin(['name' => 'Erika Beispiel']);
        $this->organization->forceFill(['owner_id' => $this->admin->id])->save();
        $this->clerk = $this->orgUser(['name' => 'Paul Probe']);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster Handel GmbH', 'phone' => '030 1234567', 'created_by' => $this->clerk->id]);
        $this->portalUser = User::factory()->kunde((int) $this->customer->id, (int) $this->organization->id)->create(['organization_id' => $this->organization->id, 'name' => 'Max Muster', 'phone' => null]);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function allow(PortalCapability ...$capabilities): void {
        $this->allowPortal($this->customer, array_map(static fn (PortalCapability $c): string => $c->value, $capabilities));
    }

    /** Die Bereichsfreigaben ändern sich im Test; das Konto liest seinen Kunden je Anfrage neu. */
    private function portal(): static {
        return $this->actingAs($this->portalUser->unsetRelation('customer'), 'customer');
    }

    // ── Rückruf ────────────────────────────────────────────────────────────

    public function test_a_callback_request_becomes_a_follow_up_of_the_responsible_person(): void {
        $this->allow(PortalCapability::Callbacks);
        $anna = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Anna Beispiel']);
        CustomerDeadlineProfile::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'responsible_user_id' => $anna->id, 'valid_from' => '2026-01-01']);

        $this->portal()->get(route('customer.callback.create'))->assertOk()->assertSee('030 1234567');
        $this->portal()->post(route('customer.callback.store'), [
            'topic' => 'Frage zum Bescheid',
            'phone' => '030 7654321',
            'wish_at' => '2026-03-03T14:30',
            'message' => 'Am besten nachmittags.',
        ])->assertSessionHasNoErrors()->assertRedirect(route('customer.callback.create'));

        $note = CommunicationNote::query()->withoutGlobalScopes()->where('organization_id', $this->organization->id)->sole();
        $this->assertTrue(MorphMap::is($note->notable_type, Customer::class));
        $this->assertSame($this->customer->id, (int) $note->notable_id);
        $this->assertSame($anna->id, (int) $note->next_action_user_id);
        $this->assertStringContainsString('Frage zum Bescheid', (string) $note->subject);
        $this->assertStringContainsString('030 7654321', (string) $note->next_action);
        // 14:30 Ortszeit Berlin = 13:30 UTC.
        $this->assertSame('2026-03-03 13:30', $note->next_action_due_at?->copy()->setTimezone('UTC')->format('Y-m-d H:i'));

        // Die Portalanfrage hat Guard und Rechte-Team umgestellt; der Arbeitsvorrat liest wie eine interne Anfrage.
        auth()->shouldUse('web');
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $items = iterator_to_array(app(CommunicationFollowupWorkItemSource::class)->items($anna, $this->organization), false);
        $this->assertCount(1, $items);
    }

    public function test_the_callback_falls_back_to_the_creator_and_the_owner(): void {
        $this->allow(PortalCapability::Callbacks);
        $this->portal()->post(route('customer.callback.store'), ['topic' => 'Rückfrage', 'phone' => '0301234567'])->assertSessionHasNoErrors();
        $this->assertSame($this->clerk->id, (int) CommunicationNote::query()->withoutGlobalScopes()->latest('id')->value('next_action_user_id'));

        $this->clerk->forceFill(['deactivated_at' => now()])->save();
        $this->portal()->post(route('customer.callback.store'), ['topic' => 'Noch eine Frage', 'phone' => '0301234567'])->assertSessionHasNoErrors();
        $this->assertSame($this->admin->id, (int) CommunicationNote::query()->withoutGlobalScopes()->latest('id')->value('next_action_user_id'));
    }

    public function test_the_callback_rejects_past_wishes_missing_releases_and_floods(): void {
        $this->portal()->get(route('customer.callback.create'))->assertNotFound();
        $this->portal()->post(route('customer.callback.store'), ['topic' => 'X', 'phone' => '0301234567'])->assertNotFound();

        $this->allow(PortalCapability::Callbacks);
        $this->portal()->post(route('customer.callback.store'), ['topic' => 'Gestern', 'phone' => '0301234567', 'wish_at' => '2026-03-01T10:00'])
            ->assertSessionHasErrors('wish_at');
        $this->portal()->post(route('customer.callback.store'), ['topic' => 'Telefon', 'phone' => '<script>'])
            ->assertSessionHasErrors('phone');

        // Fünf Versuche je Stunde, auch abgewiesene zählen.
        for ($i = 0; $i < 2; $i++) {
            $this->portal()->post(route('customer.callback.store'), ['topic' => 'Thema ' . $i, 'phone' => '0301234567'])->assertSessionHasNoErrors();
        }
        $this->portal()->post(route('customer.callback.store'), ['topic' => 'Zu viel', 'phone' => '0301234567'])->assertStatus(429);
        $this->assertSame(2, CommunicationNote::query()->withoutGlobalScopes()->count());
    }

    // ── Was steht an ───────────────────────────────────────────────────────

    public function test_the_agenda_shows_only_released_deadline_kinds_of_the_own_customer(): void {
        $ruleSets = app(CustomerDeadlineRuleSets::class);
        $ruleSets->enable($this->organization, ['tax_advisory']);
        $ruleSets->savePortalKinds($this->organization, ['tax_advisory:vat_advance', 'customer_notice:objection', 'erfunden:art']);
        $this->assertSame(['tax_advisory:vat_advance'], $ruleSets->portalKinds($this->organization));

        $other = Customer::factory()->create(['organization_id' => $this->organization->id]);
        CustomerDeadline::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'kind' => 'vat_advance', 'period_key' => '2026-02', 'due_on' => '2026-03-10', 'original_due_on' => '2026-03-10']);
        CustomerDeadline::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'kind' => 'wage_tax', 'period_key' => '2026-02', 'due_on' => '2026-03-11', 'original_due_on' => '2026-03-11']);
        CustomerDeadline::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $other->id, 'kind' => 'vat_advance', 'period_key' => '2026-01', 'due_on' => '2026-03-12', 'original_due_on' => '2026-03-12']);
        // Grenztag: heute fällig zählt noch, gestern nicht mehr.
        CustomerDeadline::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'kind' => 'vat_advance', 'period_key' => '2025-12', 'due_on' => '2026-03-02', 'original_due_on' => '2026-03-02']);
        CustomerDeadline::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'kind' => 'vat_advance', 'period_key' => '2025-11', 'due_on' => '2026-03-01', 'original_due_on' => '2026-03-01']);

        $this->portal()->get(route('customer.agenda.index'))->assertNotFound();
        $this->allow(PortalCapability::Agenda);
        $response = $this->portal()->get(route('customer.agenda.index'))->assertOk();
        $response->assertSee('10.03.2026')->assertSee('02.03.2026')
            ->assertDontSee('11.03.2026')->assertDontSee('12.03.2026')->assertDontSee('01.03.2026');
        // Unterlagen und Freigaben nur mit ihrer eigenen Bereichsfreigabe.
        $response->assertDontSee(__('portal_flow.agenda.documents'))->assertDontSee(__('portal_flow.agenda.approvals'));
    }

    public function test_the_agenda_and_checklist_list_requested_documents_of_own_open_orders(): void {
        $type = EntryType::factory()->create(['organization_id' => $this->organization->id]);
        $order = DiaryEntry::factory()->for($this->admin)->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'entry_type_id' => $type->id, 'title' => 'Jahresabschluss 2025', 'status' => Status::Open]);
        OrderDocumentRequest::factory()->requested()->create(['diary_entry_id' => $order->id, 'title' => 'Inventurliste']);
        OrderDocumentRequest::factory()->create(['diary_entry_id' => $order->id, 'title' => 'Noch nicht angefordert']);
        $foreignOrder = DiaryEntry::factory()->for($this->admin)->create(['organization_id' => $this->organization->id, 'customer_id' => Customer::factory()->create(['organization_id' => $this->organization->id])->id, 'title' => 'Fremder Auftrag']);
        OrderDocumentRequest::factory()->requested()->create(['diary_entry_id' => $foreignOrder->id, 'title' => 'Fremde Unterlage']);

        $this->allow(PortalCapability::Agenda, PortalCapability::DocumentRequests);
        $this->portal()->get(route('customer.agenda.index'))->assertOk()
            ->assertSee('Inventurliste')->assertDontSee('Noch nicht angefordert')->assertDontSee('Fremde Unterlage');
        $this->portal()->get(route('customer.checklist.index'))->assertOk()
            ->assertSee('Jahresabschluss 2025')->assertSee('Inventurliste')->assertSee(__('portal_flow.checklist.missing'))
            ->assertDontSee('Fremde Unterlage');
    }

    // ── Unterlagen hochladen ───────────────────────────────────────────────

    public function test_an_upload_marks_the_position_received_and_ends_the_parking(): void {
        $type = EntryType::factory()->create(['organization_id' => $this->organization->id]);
        $order = DiaryEntry::factory()->for($this->admin)->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'entry_type_id' => $type->id, 'title' => 'Einkommensteuer 2025', 'status' => Status::Open]);
        $position = OrderDocumentRequest::factory()->requested()->create(['diary_entry_id' => $order->id, 'title' => 'Lohnsteuerbescheinigung']);
        app(OrderParking::class)->park($order, $this->admin, ParkReason::WaitingDocuments, null, null, $position);
        $this->assertTrue($order->fresh()->isParkedAway(Tz::today($this->organization)));

        $this->allow(PortalCapability::DocumentRequests);
        $this->portal()->post(route('customer.checklist.upload', $position), ['files' => [UploadedFile::fake()->create('lohnsteuer.pdf', 20, 'application/pdf')]])
            ->assertSessionHasNoErrors()->assertRedirect(route('customer.checklist.index'));

        $position->refresh();
        $this->assertSame(DocumentRequestStatus::Received, $position->status);
        $this->assertSame(DocumentReceiptSource::Portal, $position->received_via);
        $document = Document::query()->withoutGlobalScopes()->findOrFail($position->document_id);
        $this->assertTrue(MorphMap::is($document->documentable_type, DiaryEntry::class));
        $this->assertSame($order->id, (int) $document->documentable_id);
        $this->assertFalse((bool) $document->customer_visible);
        $this->assertFalse($order->fresh()->isParkedAway(Tz::today($this->organization)));

        // Ein zweiter Upload auf die erledigte Position gibt es nicht.
        $this->portal()->post(route('customer.checklist.upload', $position), ['files' => [UploadedFile::fake()->create('nochmal.pdf', 20, 'application/pdf')]])->assertNotFound();
    }

    public function test_uploads_to_foreign_or_unrequested_positions_are_refused(): void {
        $this->allow(PortalCapability::DocumentRequests);
        $neighbour = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $foreignOrder = DiaryEntry::factory()->for($this->admin)->create(['organization_id' => $this->organization->id, 'customer_id' => $neighbour->id]);
        $foreign = OrderDocumentRequest::factory()->requested()->create(['diary_entry_id' => $foreignOrder->id]);
        $ownOrder = DiaryEntry::factory()->for($this->admin)->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        $expected = OrderDocumentRequest::factory()->create(['diary_entry_id' => $ownOrder->id]);
        $otherOrg = Organization::factory()->create();
        $otherOrgOrder = DiaryEntry::factory()->create(['organization_id' => $otherOrg->id, 'customer_id' => Customer::factory()->create(['organization_id' => $otherOrg->id])->id]);
        $otherOrgPosition = OrderDocumentRequest::factory()->requested()->create(['diary_entry_id' => $otherOrgOrder->id]);

        foreach ([$foreign, $expected, $otherOrgPosition] as $position) {
            $this->portal()->post(route('customer.checklist.upload', $position), ['files' => [UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')]])->assertNotFound();
            $this->assertNotSame(DocumentRequestStatus::Received, $position->fresh()->status);
        }
        $this->assertSame(0, Document::query()->withoutGlobalScopes()->count());

        $this->allow(PortalCapability::Agenda);
        $own = OrderDocumentRequest::factory()->requested()->create(['diary_entry_id' => $ownOrder->id]);
        $this->portal()->post(route('customer.checklist.upload', $own), ['files' => [UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')]])->assertNotFound();
    }

    public function test_uploads_to_cancelled_or_invoiced_orders_are_refused(): void {
        $this->allow(PortalCapability::DocumentRequests);
        foreach ([Status::Cancelled, Status::Invoiced] as $status) {
            $order = DiaryEntry::factory()->for($this->admin)->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'status' => $status]);
            $position = OrderDocumentRequest::factory()->requested()->create(['diary_entry_id' => $order->id]);
            $this->portal()->post(route('customer.checklist.upload', $position), ['files' => [UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')]])->assertNotFound();
        }
        $this->assertSame(0, Document::query()->withoutGlobalScopes()->count());
    }

    public function test_a_running_upload_blocks_a_second_one_on_the_same_position(): void {
        $this->allow(PortalCapability::DocumentRequests);
        $order = DiaryEntry::factory()->for($this->admin)->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'status' => Status::Open]);
        $position = OrderDocumentRequest::factory()->requested()->create(['diary_entry_id' => $order->id]);
        $running = Cache::lock('portal-checklist-upload:' . $position->id, 120);
        $this->assertTrue($running->get());
        try {
            $this->portal()->post(route('customer.checklist.upload', $position), ['files' => [UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')]])
                ->assertSessionHasErrors(['files' => __('portal_flow.checklist.busy')]);
            $this->assertSame(0, Document::query()->withoutGlobalScopes()->count());
        } finally {
            $running->release();
        }
        $this->portal()->post(route('customer.checklist.upload', $position), ['files' => [UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Document::query()->withoutGlobalScopes()->count());
    }

    // ── Stufenbalken ───────────────────────────────────────────────────────

    public function test_progress_shows_stages_of_released_entry_types_without_notes_or_names(): void {
        $visible = EntryType::factory()->create(['organization_id' => $this->organization->id, 'label' => 'Steuererklärung', 'is_portal_visible' => true, 'portal_stages' => [
            ['label' => 'Unterlagen eingegangen', 'statuses' => ['planned', 'accepted']],
            ['label' => 'In Arbeit', 'statuses' => ['in_progress']],
            ['label' => 'Beim Finanzamt', 'statuses' => ['completed']],
        ]]);
        $hidden = EntryType::factory()->create(['organization_id' => $this->organization->id, 'is_portal_visible' => false]);
        DiaryEntry::factory()->for($this->clerk)->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'entry_type_id' => $visible->id, 'title' => 'Einkommensteuer 2025', 'content' => 'Interne Notiz zum Mandanten', 'status' => Status::InProgress, 'assigned_user_id' => $this->clerk->id]);
        DiaryEntry::factory()->for($this->clerk)->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'entry_type_id' => $hidden->id, 'title' => 'Interne Prüfung', 'status' => Status::InProgress]);
        $neighbour = Customer::factory()->create(['organization_id' => $this->organization->id]);
        DiaryEntry::factory()->for($this->clerk)->create(['organization_id' => $this->organization->id, 'customer_id' => $neighbour->id, 'entry_type_id' => $visible->id, 'title' => 'Nachbars Erklärung', 'status' => Status::InProgress]);
        DiaryEntry::factory()->for($this->clerk)->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'entry_type_id' => $visible->id, 'title' => 'Storniert', 'status' => Status::Cancelled]);

        $this->portal()->get(route('customer.progress.index'))->assertNotFound();
        $this->allow(PortalCapability::Progress);
        $this->portal()->get(route('customer.progress.index'))->assertOk()
            ->assertSee('Einkommensteuer 2025')->assertSee('Unterlagen eingegangen')->assertSee('Beim Finanzamt')
            ->assertSee('Paul Probe')
            ->assertDontSee('Interne Notiz zum Mandanten')->assertDontSee('Interne Prüfung')
            ->assertDontSee('Nachbars Erklärung')->assertDontSee('Storniert')
            // Stufe statt internem Status.
            ->assertDontSee(Status::InProgress->label());
    }
}
