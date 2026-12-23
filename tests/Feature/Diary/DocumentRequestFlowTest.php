<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentRequestFlowTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType};
use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus, Mode, Status};
use App\Mail\CommunicationNoteReplyMail;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Platform\User;
use App\Services\Communication\CommunicationNoteService;
use App\Services\Diary\Documents\{DocumentRequestMailer, OrderDocumentChecklist, WaitingForCustomer};
use App\Services\Diary\WorkQueue\{CustomerAnsweredWorkItemSource, DocumentReminderWorkItemSource};
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Unterlagen anfordern, „Wartet auf Kunde“ und freundlich erinnern (Feature 211,
 * MVP-2050/2051). Kunden, Adressen und Unterlagen sind erfunden.
 */
class DocumentRequestFlowTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $worker;

    private Customer $customer;

    private OrderDocumentChecklist $checklist;

    private DocumentRequestMailer $mailer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->worker = $this->orgAdmin();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispiel Handel KG', 'email' => 'post@beispiel-handel.example.test']);
        $this->checklist = app(OrderDocumentChecklist::class);
        $this->mailer = app(DocumentRequestMailer::class);
        Mail::fake();
    }

    public function test_request_sends_one_mail_and_starts_waiting_without_changing_the_status(): void {
        $order = $this->order('Jahresabschluss 2026');
        $first = $this->checklist->add($order, ['title' => 'Kontoauszüge Dezember'], $this->worker);
        $second = $this->checklist->add($order, ['title' => 'Inventurliste', 'is_important' => true], $this->worker);

        $draft = $this->mailer->draft(\App\Enums\Invoicing\TextBlockDocument::DocumentRequest, $this->customer, collect([$order]));
        $this->assertSame('post@beispiel-handel.example.test', $draft['to']);
        $this->assertStringContainsString('Inventurliste', $draft['body']);

        $this->mailer->request($order, $this->worker, [$first->id, $second->id], (string) $draft['to'], $draft['subject'], $draft['body']);

        Mail::assertSent(CommunicationNoteReplyMail::class, 1);
        $fresh = $order->fresh();
        $this->assertNotNull($fresh->waiting_since);
        $this->assertSame(Status::Open, $fresh->status);
        $this->assertSame(DocumentRequestStatus::Requested, $first->fresh()->status);
        $this->assertNotNull($second->fresh()->requested_at);
        $this->assertSame(1, CommunicationNote::query()->where('notable_type', MorphMap::alias(DiaryEntry::class))->where('notable_id', $order->id)->count());
        $this->assertTrue($order->journal()->where('event', DocumentRequestMailer::EVENT_REQUESTED)->exists());
    }

    public function test_request_can_also_pause_an_order_in_progress(): void {
        $order = $this->order('Lohn Januar', ['status' => Status::InProgress]);
        $position = $this->checklist->add($order, ['title' => 'Stundenzettel'], $this->worker);

        $this->actingAs($this->worker)->post(route('diary.documents.request', $order), [
            'positions' => [$position->sqid],
            'to' => 'post@beispiel-handel.example.test',
            'subject' => 'Unterlagen für Lohn Januar',
            'body' => 'Bitte senden Sie uns die Stundenzettel.',
            'pause' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(Status::WaitingCustomer, $order->fresh()->status);
        Mail::assertSent(CommunicationNoteReplyMail::class, 1);
    }

    public function test_waiting_list_counts_local_days_and_marks_an_answer_without_closing_the_row(): void {
        // 10. März, 23:30 Ortszeit — in UTC noch derselbe Tag, der Ortstag zählt.
        $this->travelTo(CarbonImmutable::parse('2027-03-10 22:30:00', 'UTC'));
        $order = $this->order('Einkommensteuer 2026');
        $position = $this->checklist->add($order, ['title' => 'Lohnsteuerbescheinigung'], $this->worker);
        $this->mailer->request($order, $this->worker, [$position->id], 'post@beispiel-handel.example.test', 'Unterlagen', 'Bitte senden.');

        // 13. März, 00:30 Ortszeit (12. März 23:30 UTC): drei Ortstage später.
        $this->travelTo(CarbonImmutable::parse('2027-03-12 23:30:00', 'UTC'));
        $row = $this->row($order);
        $this->assertSame(3, $row['days']);
        $this->assertSame(['Lohnsteuerbescheinigung'], $row['missing']);
        $this->assertFalse($row['answered']);

        app(CommunicationNoteService::class)->create($this->customer, $this->worker, [
            'type' => CommunicationNoteType::Email->value,
            'direction' => CommunicationDirection::Inbound->value,
            'subject' => 'AW: Unterlagen',
            'body' => 'Kommt nächste Woche.',
            'occurred_at' => 'now',
        ]);

        $row = $this->row($order);
        $this->assertTrue($row['answered']);
        $this->assertNotNull($order->fresh()->waiting_since, 'Die Antwort schließt die Zeile nicht.');
        $this->assertContains($order->id, $this->workItemIds(CustomerAnsweredWorkItemSource::class));
        $this->actingAs($this->worker)->get(route('diary.waiting'))->assertOk()
            ->assertSee('Einkommensteuer 2026')
            ->assertSee(__('order_flow.waiting.answered'));
    }

    public function test_receiving_the_last_requested_position_ends_waiting(): void {
        $order = $this->order('Umsatzsteuer 2026');
        $position = $this->checklist->add($order, ['title' => 'Ausgangsrechnungen'], $this->worker);
        $this->mailer->request($order, $this->worker, [$position->id], 'post@beispiel-handel.example.test', 'Unterlagen', 'Bitte senden.');

        $this->checklist->markReceived($position, DocumentReceiptSource::Portal);

        $this->assertNull($order->fresh()->waiting_since);
        $this->assertNotContains($order->id, app(WaitingForCustomer::class)->query($this->organization->id)->pluck('diary_entries.id')->all());
    }

    public function test_end_waiting_by_hand_keeps_status_and_positions(): void {
        $order = $this->order('Gewerbesteuer 2026');
        $position = $this->checklist->add($order, ['title' => 'Hebesatzbescheid'], $this->worker);
        $this->mailer->request($order, $this->worker, [$position->id], 'post@beispiel-handel.example.test', 'Unterlagen', 'Bitte senden.');

        $this->actingAs($this->worker)->post(route('diary.waiting.end', $order))->assertRedirect();

        $this->assertNull($order->fresh()->waiting_since);
        $this->assertSame(DocumentRequestStatus::Requested, $position->fresh()->status);
    }

    public function test_gathered_reminder_sends_one_mail_and_leaves_evidence_on_each_order(): void {
        $first = $this->order('Einkommensteuer 2026');
        $second = $this->order('Jahresabschluss 2026');
        foreach ([$first, $second] as $order) {
            $position = $this->checklist->add($order, ['title' => 'Belege ' . $order->title], $this->worker);
            $this->mailer->request($order, $this->worker, [$position->id], 'post@beispiel-handel.example.test', 'Unterlagen', 'Bitte senden.');
        }
        $requests = CommunicationNote::query()->count();

        $this->actingAs($this->worker)->get(route('diary.waiting.remind-dialog', ['customer' => $this->customer->sqid]))->assertOk()
            ->assertSee('Belege Einkommensteuer 2026')->assertSee('Belege Jahresabschluss 2026');
        $this->actingAs($this->worker)->post(route('diary.waiting.remind'), [
            'customer' => $this->customer->sqid,
            'to' => 'post@beispiel-handel.example.test',
            'subject' => 'Erinnerung: Unterlagen',
            'body' => 'Wir möchten Sie freundlich erinnern.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        Mail::assertSent(CommunicationNoteReplyMail::class, 3);
        $this->assertSame($requests + 2, CommunicationNote::query()->count());
        foreach ([$first, $second] as $order) {
            $this->assertSame(1, $order->journal()->where('event', DocumentRequestMailer::EVENT_REMINDED)->count());
            $this->assertSame(1, (int) OrderDocumentRequest::query()->where('diary_entry_id', $order->id)->value('reminder_count'));
            $this->assertNotNull($this->row($order)['last_reminder_at']);
        }
    }

    public function test_reminder_is_suggested_after_the_configured_quiet_days_only(): void {
        $this->travelTo(CarbonImmutable::parse('2027-04-01 09:00:00', 'UTC'));
        $order = $this->order('Lohn März');
        $position = $this->checklist->add($order, ['title' => 'Stundenzettel'], $this->worker);
        $this->mailer->request($order, $this->worker, [$position->id], 'post@beispiel-handel.example.test', 'Unterlagen', 'Bitte senden.');

        $this->travelTo(CarbonImmutable::parse('2027-04-14 09:00:00', 'UTC'));
        $this->assertNotContains($order->id, $this->workItemIds(DocumentReminderWorkItemSource::class));
        $this->travelTo(CarbonImmutable::parse('2027-04-15 09:00:00', 'UTC'));
        $this->assertContains($order->id, $this->workItemIds(DocumentReminderWorkItemSource::class));
        Mail::assertSent(CommunicationNoteReplyMail::class, 1);

        $this->actingAs($this->worker)->put(route('diary.waiting.settings.update'), ['reminder_after_days' => 30])->assertRedirect()->assertSessionHasNoErrors();
        $this->organization->refresh();
        $this->assertSame(30, (int) data_get($this->organization->settings, DocumentReminderWorkItemSource::SETTING));
        $this->assertNotContains($order->id, $this->workItemIds(DocumentReminderWorkItemSource::class));
    }

    public function test_dialogs_and_pages_render(): void {
        $order = $this->order('Körperschaftsteuer 2026');
        $this->checklist->add($order, ['title' => 'Gesellschafterbeschluss'], $this->worker);

        $this->actingAs($this->worker)->get(route('diary.documents.request-dialog', $order))->assertOk()->assertSee('Gesellschafterbeschluss');
        $this->actingAs($this->worker)->get(route('diary.waiting.settings.edit'))->assertOk();
        $this->actingAs($this->worker)->get(route('diary.document-checklists.index'))->assertOk();
        $this->actingAs($this->worker)->get(route('diary.document-checklists.index', ['customer' => $this->customer->sqid]))->assertOk()->assertSee('Beispiel Handel KG');
        $this->actingAs($this->worker)->get(route('customers.show', $this->customer))->assertOk();
    }

    /** @return array{entry: DiaryEntry, missing: list<string>, since: CarbonImmutable|null, days: int|null, last_contact_at: CarbonImmutable|null, last_reminder_at: CarbonImmutable|null, reminder_count: int, answered: bool} */
    private function row(DiaryEntry $order): array {
        $waiting = app(WaitingForCustomer::class);
        $rows = $waiting->rows($waiting->query($this->organization->id)->whereKey($order->id)->get(), $this->organization);
        $this->assertCount(1, $rows);

        return $rows->first();
    }

    /**
     * @param class-string<CustomerAnsweredWorkItemSource|DocumentReminderWorkItemSource> $source
     *
     * @return list<int>
     */
    private function workItemIds(string $source): array {
        // Außerhalb einer Anfrage setzt niemand den Rechte-Kontext; Factories davor verstellen ihn.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->worker->unsetRelation('roles')->unsetRelation('permissions');
        $ids = [];
        foreach (app($source)->items($this->worker, $this->organization) as $item) {
            $ids[] = (int) substr($item->key, (int) strrpos($item->key, ':') + 1);
        }

        return $ids;
    }

    /** @param array<string, mixed> $attributes */
    private function order(string $title, array $attributes = []): DiaryEntry {
        return DiaryEntry::factory()->for($this->worker)->create(array_merge([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'title' => $title,
            'assigned_user_id' => $this->worker->id,
            'status' => Status::Open,
            'mode' => Mode::Backlog,
        ], $attributes));
    }
}
