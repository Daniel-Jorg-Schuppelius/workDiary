<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoFilingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Enums\Communication\{MailFilingReason, MailFilingStatus};
use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus, Mode, ParkReason, Status};
use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\Mail\{MailAutoFilingMode, MailTrustLevel};
use App\Models\Communication\{CommunicationNote, MailFiling, MailFilingEvent};
use App\Models\Customer\{Customer, CustomerDeadlineProfile};
use App\Models\Diary\{DiaryEntry, DiaryEntryEvent};
use App\Models\Document\Document;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Mail\{EmailConnection, MailSenderRule};
use App\Models\Platform\{Organization, User};
use App\Services\Attachments\FileAttacher;
use App\Services\Communication\Mail\AutoFiling\{MailAutoFiler, MailFilingActions};
use App\Services\Communication\WorkQueue\MailFilingWorkItemSource;
use App\Services\Diary\Documents\OrderDocumentChecklist;
use App\Services\Diary\Parking\OrderParking;
use App\Services\Document\DocumentService;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\{MailAttachment, MailIntakeService, MailboxGateway, OrderMailTag, ParsedMessage};
use App\Services\Privacy\SubjectData\MailFilingSection;
use App\Settings\SettingScope;
use App\Support\{MorphMap, Setting};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakeMailboxGateway;
use Tests\TestCase;

/**
 * Automatische Ablage im Mail-Eingang (Feature 215, MVP-2061): nur sichere
 * Treffer, nie ohne grünes Echtheitsurteil, Probelauf ohne Wirkung,
 * Zurücknehmen stellt alles wieder her. Namen und Adressen sind erfunden.
 */
final class MailAutoFilingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SENDER = 'post@muster-werkstatt.example.test';

    private User $worker;

    private Customer $customer;

    private EmailConnection $connection;

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->worker = $this->orgAdmin();
        $this->customer = $this->customer('Muster Werkstatt GmbH', self::SENDER);
        $this->connection = $this->connection();
    }

    private function customer(string $name, ?string $email = null, ?Organization $organization = null): Customer {
        return Customer::factory()->create(['organization_id' => ($organization ?? $this->organization)->id, 'name' => $name, 'email' => $email]);
    }

    /** @param array<string, mixed> $attributes */
    private function connection(?Organization $organization = null, array $attributes = []): EmailConnection {
        return EmailConnection::query()->create(array_merge([
            'organization_id' => ($organization ?? $this->organization)->id,
            'name' => 'Eingang',
            'host' => 'imap.firma.example.test',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'eingang@firma.example.test',
            'password' => 'geheim',
            'folder' => 'INBOX',
            'active' => true,
        ], $attributes));
    }

    private function mode(MailAutoFilingMode $mode, int $threshold = 85, ?Organization $organization = null): void {
        $organization ??= $this->organization;
        Setting::set(MailAutoFiler::SETTING_MODE, $mode->value, SettingScope::Organization, $organization, (int) $this->worker->id);
        Setting::set(MailAutoFiler::SETTING_THRESHOLD, $threshold, SettingScope::Organization, $organization, (int) $this->worker->id);
    }

    /** @param array<string, mixed> $attributes */
    private function order(?Customer $customer = null, array $attributes = []): DiaryEntry {
        $customer ??= $this->customer;

        return DiaryEntry::factory()->for($this->worker)->create(array_merge([
            'organization_id' => $customer->organization_id,
            'customer_id' => $customer->id,
            'title' => 'Jahresabschluss 2026',
            'assigned_user_id' => $this->worker->id,
            'status' => Status::Open,
            'mode' => Mode::Backlog,
        ], $attributes));
    }

    /** @param list<MailAttachment> $attachments */
    private function mail(string $subject, array $attachments = [], ?MailTrustLevel $trust = MailTrustLevel::Green, bool $autoSubmitted = false, string $from = self::SENDER): ParsedMessage {
        return new ParsedMessage(
            messageId: '<ablage-' . (++$this->sequence) . '@muster-werkstatt.example.test>',
            uid: $this->sequence,
            fromEmail: $from,
            fromName: 'Erika Beispiel',
            subject: $subject,
            body: 'Guten Tag, anbei die Unterlagen.',
            receivedAt: Carbon::now(),
            attachments: $attachments,
            isAutoSubmitted: $autoSubmitted,
            trust: $trust === null ? null : new MailTrustVerdict($trust, []),
        );
    }

    private function intake(ParsedMessage $message, ?EmailConnection $connection = null, ?Organization $organization = null): IntegrationInboxItem {
        app(MailIntakeService::class)->intake($organization ?? $this->organization, $connection ?? $this->connection, $message);

        return IntegrationInboxItem::query()->withoutGlobalScopes()->where('external_id', $message->messageId)->firstOrFail();
    }

    private function pdf(string $name = 'kontoauszuege-dezember.pdf'): MailAttachment {
        return new MailAttachment($name, 'application/pdf', '%PDF-1.7 Kontoauszug');
    }

    private function filing(IntegrationInboxItem $item): ?MailFiling {
        return MailFiling::query()->withoutGlobalScopes()->where('integration_inbox_item_id', $item->id)->first();
    }

    private function filed(IntegrationInboxItem $item): MailFiling {
        return MailFiling::query()->withoutGlobalScopes()->where('integration_inbox_item_id', $item->id)->firstOrFail();
    }

    /** @return list<\App\Services\WorkQueue\Dto\WorkItem> */
    private function workItems(User $viewer): array {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);

        return iterator_to_array(app(MailFilingWorkItemSource::class)->items($viewer, $this->organization), false);
    }

    private function notesAt(DiaryEntry|Customer $notable): int {
        return CommunicationNote::query()->withoutGlobalScopes()
            ->where('notable_type', $notable->getMorphClass())
            ->where('notable_id', $notable->id)
            ->count();
    }

    // ── Stufen ──────────────────────────────────────────────────────────────

    public function test_off_by_default_leaves_the_case_open(): void {
        $order = $this->order();
        $item = $this->intake($this->mail(OrderMailTag::append('Unterlagen', $order), [$this->pdf()]));

        $this->assertNull($this->filing($item));
        $this->assertSame(IntegrationInboxStatus::Open, $item->refresh()->status);
        $this->assertSame(0, $this->notesAt($order));
    }

    public function test_dry_run_records_the_decision_but_files_nothing(): void {
        $this->mode(MailAutoFilingMode::DryRun);
        $order = $this->order();
        $position = app(OrderDocumentChecklist::class)->add($order, ['title' => 'Kontoauszüge Dezember'], $this->worker);
        $position->forceFill(['status' => DocumentRequestStatus::Requested, 'requested_at' => now()])->save();

        $item = $this->intake($this->mail(OrderMailTag::append('Unterlagen', $order), [$this->pdf()]));

        $filing = $this->filed($item);
        $this->assertSame(MailFilingStatus::Simulated, $filing->status);
        $this->assertSame(MailAutoFiler::SCORE_ORDER_TAG, (int) $filing->score);
        $this->assertTrue($filing->journal()->where('event', MailFilingEvent::SIMULATED)->exists());
        $this->assertSame(IntegrationInboxStatus::Open, $item->refresh()->status);
        $this->assertSame(0, $this->notesAt($order));
        $this->assertSame(0, Document::query()->withoutGlobalScopes()->count());
        $this->assertSame(DocumentRequestStatus::Requested, $position->refresh()->status);
        $this->assertSame([], $this->workItems($this->worker));
    }

    public function test_order_tag_files_note_documents_and_position_for_the_responsible_person(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();
        $position = app(OrderDocumentChecklist::class)->add($order, ['title' => 'Kontoauszüge Dezember'], $this->worker);
        $position->forceFill(['status' => DocumentRequestStatus::Requested, 'requested_at' => now()])->save();

        $item = $this->intake($this->mail('AW: ' . OrderMailTag::append('Unterlagen', $order), [$this->pdf()]));

        $filing = $this->filed($item);
        $this->assertSame(MailFilingStatus::Filed, $filing->status);
        $this->assertSame(MailFilingReason::OrderTag, $filing->reason);
        $this->assertSame((int) $this->worker->id, (int) $filing->recipient_user_id);
        $this->assertSame(MailTrustLevel::Green, $filing->trust_level);
        $this->assertSame(IntegrationInboxStatus::ResolvedLinked, $item->refresh()->status);
        $this->assertSame(1, $this->notesAt($order));
        $this->assertCount(1, (array) $filing->document_ids);
        $document = Document::query()->withoutGlobalScopes()->findOrFail((int) (((array) $filing->document_ids)[0] ?? 0));
        $this->assertSame(MorphMap::alias(DiaryEntry::class), $document->documentable_type);
        $fresh = $position->refresh();
        $this->assertSame(DocumentRequestStatus::Received, $fresh->status);
        $this->assertSame(DocumentReceiptSource::Mail, $fresh->received_via);
        $this->assertSame((int) $document->id, (int) $fresh->document_id);
        $this->assertSame([(int) $position->id], array_map('intval', (array) $filing->position_ids));
        $this->assertSame('green', data_get($filing->journal()->where('event', MailFilingEvent::FILED)->firstOrFail()->getAttribute('payload'), 'trust'));

        $items = $this->workItems($this->worker);
        $this->assertCount(1, $items);
        $this->assertSame([], $this->workItems($this->orgAdmin()), 'Nur die Zuständige sieht den Eintrag.');
    }

    public function test_customer_responsibility_receives_it_when_the_order_has_no_assignee(): void {
        $this->mode(MailAutoFilingMode::On);
        $responsible = $this->orgAdmin();
        CustomerDeadlineProfile::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'responsible_user_id' => $responsible->id,
            'valid_from' => now()->subYear()->toDateString(),
        ]);
        $order = $this->order(attributes: ['assigned_user_id' => null]);

        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Unterlagen', $order))));

        $this->assertSame((int) $responsible->id, (int) $filing->recipient_user_id);
    }

    // ── Sperren ─────────────────────────────────────────────────────────────

    /** @return array<string, array{0: MailTrustLevel}> */
    public static function untrusted(): array {
        return ['gelb' => [MailTrustLevel::Yellow], 'rot' => [MailTrustLevel::Red]];
    }

    #[DataProvider('untrusted')]
    public function test_never_without_green_trust(MailTrustLevel $level): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();

        $item = $this->intake($this->mail(OrderMailTag::append('Unterlagen', $order), trust: $level));

        $this->assertNull($this->filing($item));
        $this->assertSame(IntegrationInboxStatus::Open, $item->refresh()->status);
    }

    public function test_missing_or_unknown_verdict_fails_closed(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();
        $message = $this->mail(OrderMailTag::append('Unterlagen', $order));
        $item = $this->intake($message);
        MailFiling::query()->withoutGlobalScopes()->delete();
        $filer = app(MailAutoFiler::class);

        foreach ([null, ['level' => 'violett']] as $trust) {
            $snapshot = (array) $item->remote_snapshot;
            unset($snapshot[MailTrustVerdict::SNAPSHOT_KEY]);
            if ($trust !== null) {
                $snapshot[MailTrustVerdict::SNAPSHOT_KEY] = $trust;
            }
            $item->forceFill(['remote_snapshot' => $snapshot, 'status' => IntegrationInboxStatus::Open])->save();

            $this->assertNull($filer->decide($this->organization, $this->connection, $message, $item->refresh()));
        }
    }

    public function test_auto_generated_mail_is_never_filed(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();

        $item = $this->intake($this->mail(OrderMailTag::append('Abwesenheitsnotiz', $order), autoSubmitted: true));

        $this->assertNull($this->filing($item));
    }

    public function test_tag_of_another_organization_is_not_filed_and_does_not_fall_back_to_the_sender(): void {
        $this->mode(MailAutoFilingMode::On);
        $this->order();
        $other = Organization::factory()->create();
        $foreign = $this->order($this->customer('Fremd AG', 'info@fremd.example.test', $other));

        $item = $this->intake($this->mail(OrderMailTag::append('Unterlagen', $foreign)));

        $this->assertNull($this->filing($item), 'Eine unlesbare Kennung fällt nicht auf den einzigen Auftrag des Absenders zurück.');
    }

    public function test_tagged_order_of_another_customer_than_the_sender_is_skipped(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order($this->customer('Andere Praxis', 'praxis@andere.example.test'));

        $item = $this->intake($this->mail(OrderMailTag::append('Unterlagen', $order)));

        $this->assertNull($this->filing($item));
    }

    public function test_sender_with_two_open_orders_is_no_safe_hit(): void {
        $this->mode(MailAutoFilingMode::On);
        $this->order();
        $this->order(attributes: ['title' => 'Lohn Januar']);

        $this->assertNull($this->filing($this->intake($this->mail('Unterlagen'))));
    }

    public function test_sender_with_one_open_order_is_filed_at_ninety(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();

        $filing = $this->filed($this->intake($this->mail('Unterlagen')));

        $this->assertSame(MailFilingReason::Sender, $filing->reason);
        $this->assertSame(MailAutoFiler::SCORE_SENDER_SINGLE_ORDER, (int) $filing->score);
        $this->assertSame((int) $order->id, (int) $filing->diary_entry_id);
    }

    public function test_waiting_order_counts_only_up_to_the_threshold(): void {
        $this->order();
        $waiting = $this->order(attributes: ['title' => 'Lohn Januar', 'waiting_since' => now()->subDays(3)]);

        $this->mode(MailAutoFilingMode::On, 90);
        $this->assertNull($this->filing($this->intake($this->mail('Unterlagen'))), 'Schwelle 90 lässt den wartenden Auftrag (85) nicht zu.');

        $this->mode(MailAutoFilingMode::On, 85);
        $filing = $this->filed($this->intake($this->mail('Unterlagen')));
        $this->assertSame((int) $waiting->id, (int) $filing->diary_entry_id);
        $this->assertSame(MailAutoFiler::SCORE_SENDER_WAITING_ORDER, (int) $filing->score);
    }

    public function test_mailbox_setting_and_invoice_mailbox(): void {
        $order = $this->order();

        $this->mode(MailAutoFilingMode::On);
        $quiet = $this->connection(attributes: ['name' => 'Ruhig', 'auto_filing' => MailAutoFilingMode::Off]);
        $this->assertNull($this->filing($this->intake($this->mail(OrderMailTag::append('Unterlagen', $order)), $quiet)));

        $this->mode(MailAutoFilingMode::Off);
        $eager = $this->connection(attributes: ['name' => 'Eifrig', 'auto_filing' => MailAutoFilingMode::On]);
        $this->assertNull($this->filing($this->intake($this->mail(OrderMailTag::append('Unterlagen', $order)), $eager)), '„Aus“ der Organisation gilt für alle Postfächer.');

        $this->mode(MailAutoFilingMode::On);
        $invoices = $this->connection(attributes: ['name' => 'Rechnungen', 'einvoice_intake' => true]);
        $message = $this->mail(OrderMailTag::append('Unterlagen', $order));
        $item = $this->intake($message);
        MailFiling::query()->withoutGlobalScopes()->delete();
        $this->assertNull(app(MailAutoFiler::class)->decide($this->organization, $invoices, $message, $item));
    }

    public function test_mail_already_taken_over_by_hand_is_not_filed_again(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();
        $message = $this->mail(OrderMailTag::append('Unterlagen', $order));
        $note = CommunicationNote::factory()->create(['organization_id' => $this->organization->id, 'notable_type' => $order->getMorphClass(), 'notable_id' => $order->id]);
        ExternalReference::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => MailIntakeService::PLUGIN_ID,
            'external_type' => MailIntakeService::EXTERNAL_TYPE,
            'referenceable_type' => $note->getMorphClass(),
            'referenceable_id' => $note->id,
            'external_id' => $message->messageId,
            'synced_at' => now(),
        ]);

        $this->assertNull($this->filing($this->intake($message)));
    }

    // ── Zurücknehmen ────────────────────────────────────────────────────────

    public function test_undo_restores_case_note_documents_and_position(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();
        $position = app(OrderDocumentChecklist::class)->add($order, ['title' => 'Kontoauszüge Dezember'], $this->worker);
        $position->forceFill(['status' => DocumentRequestStatus::Requested, 'requested_at' => now()])->save();
        $item = $this->intake($this->mail(OrderMailTag::append('Unterlagen', $order), [$this->pdf()]));
        $filing = $this->filed($item);
        $documentId = (int) (((array) $filing->document_ids)[0] ?? 0);

        $this->actingAs($this->worker)
            ->post(route('mail-filings.undo', $filing))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $filing->refresh();
        $this->assertSame(MailFilingStatus::Undone, $filing->status);
        $this->assertNotNull($filing->undone_at);
        $this->assertTrue($filing->journal()->where('event', MailFilingEvent::UNDONE)->exists());
        $this->assertSame(IntegrationInboxStatus::Open, $item->refresh()->status);
        $this->assertNull($item->refresh()->resolved_to_id);
        $this->assertSame(0, $this->notesAt($order) - CommunicationNote::onlyTrashed()->where('notable_id', $order->id)->count());
        $this->assertTrue((bool) Document::query()->withoutGlobalScopes()->withTrashed()->find($documentId)?->trashed());
        $this->assertSame(DocumentRequestStatus::Requested, $position->refresh()->status);
        $this->assertNull($position->refresh()->document_id);
        $this->assertSame([], $this->workItems($this->worker));

        // Der Fall lässt sich wieder von Hand übernehmen, auch die Anhänge.
        $this->assertCount(1, app(\App\Services\Document\Mail\MailAttachmentsToDms::class)->importAttachmentsToDms($item->refresh(), $this->worker, $order));

        $this->actingAs($this->worker)->post(route('mail-filings.undo', $filing))->assertForbidden();
    }

    /** @return array{0: DiaryEntry, 1: \App\Models\Diary\OrderDocumentRequest} */
    private function orderWaitingForStatements(): array {
        $order = $this->order();
        $position = app(OrderDocumentChecklist::class)->add($order, ['title' => 'Kontoauszüge Dezember'], $this->worker);
        $position->forceFill(['status' => DocumentRequestStatus::Requested, 'requested_at' => now()])->save();
        app(OrderParking::class)->park($order, $this->worker, ParkReason::WaitingDocuments, null, null, $position);

        return [$order->refresh(), $position->refresh()];
    }

    public function test_undo_restores_the_follow_up_the_receipt_made_due(): void {
        $this->mode(MailAutoFilingMode::On);
        [$order, $position] = $this->orderWaitingForStatements();
        $this->assertNull($order->parked_until);

        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Unterlagen', $order), [$this->pdf()])));
        $this->assertNotNull($order->refresh()->parked_until, 'Der Eingang macht die Wiedervorlage fällig.');

        app(MailFilingActions::class)->undo($filing, $this->worker);

        $order->refresh();
        $this->assertTrue($order->isParked());
        $this->assertNull($order->parked_until, 'Wieder „bis zum Eingang“.');
        $this->assertTrue($order->isParkedAway());
        $restored = DiaryEntryEvent::query()->withoutGlobalScopes()->where('diary_entry_id', $order->id)->where('event', OrderParking::EVENT_RESTORED)->firstOrFail();
        $this->assertSame((int) $filing->id, (int) data_get($restored->payload, 'mail_filing_id'));
        $this->assertSame((int) $position->id, (int) data_get($restored->payload, 'position_id'));
        $this->assertTrue((bool) data_get($filing->journal()->where('event', MailFilingEvent::UNDONE)->firstOrFail()->getAttribute('payload'), 'park_restored'));

        // Geht die Position danach wieder ein, wird die Wiedervorlage erneut fällig.
        $this->assertTrue($position->refresh()->is_park_trigger);
    }

    public function test_undo_leaves_a_follow_up_someone_changed_since(): void {
        $this->mode(MailAutoFilingMode::On);
        [$order] = $this->orderWaitingForStatements();
        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Unterlagen', $order), [$this->pdf()])));
        app(OrderParking::class)->resume($order, $this->worker);

        app(MailFilingActions::class)->undo($filing, $this->worker);

        $this->assertFalse($order->refresh()->isParked());
        $this->assertFalse(DiaryEntryEvent::query()->withoutGlobalScopes()->where('diary_entry_id', $order->id)->where('event', OrderParking::EVENT_RESTORED)->exists());
    }

    public function test_undo_keeps_what_was_supplemented_since_and_the_dialog_names_it(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();
        $checklist = app(OrderDocumentChecklist::class);
        $statements = $checklist->add($order, ['title' => 'Kontoauszuege Dezember'], $this->worker);
        $receipts = $checklist->add($order, ['title' => 'Belege Dezember'], $this->worker);
        foreach ([$statements, $receipts] as $position) {
            $position->forceFill(['status' => DocumentRequestStatus::Requested, 'requested_at' => now()])->save();
        }
        $item = $this->intake($this->mail(OrderMailTag::append('Unterlagen', $order), [$this->pdf('kontoauszuege-dezember-2026.pdf'), $this->pdf('belege-dezember-2026.pdf')]));
        $filing = $this->filed($item);
        $this->assertSame(DocumentRequestStatus::Received, $statements->refresh()->status);
        $this->assertSame(DocumentRequestStatus::Received, $receipts->refresh()->status);
        $note = CommunicationNote::query()->withoutGlobalScopes()->findOrFail($filing->communication_note_id);
        $revised = Document::query()->withoutGlobalScopes()->findOrFail($receipts->document_id);
        $untouched = Document::query()->withoutGlobalScopes()->findOrFail($statements->document_id);

        app(FileAttacher::class)->storeContent($note, '%PDF-1.7 Nachtrag', 'nachtrag.pdf', 'application/pdf', (int) $this->worker->id, ['organization_id' => $this->organization->id]);
        app(DocumentService::class)->addVersionFromContents($revised, $this->worker, '%PDF-1.7 Belege korrigiert', 'belege-dezember.pdf', 'application/pdf', source: 'upload');

        $this->actingAs($this->worker)->get(route('mail-filings.undo.dialog', $filing))
            ->assertOk()
            ->assertSee((string) __('mail_filing.undo.kept_intro'))
            ->assertSee((string) $revised->title)
            ->assertDontSee((string) $untouched->title);

        app(MailFilingActions::class)->undo($filing, $this->worker);

        $this->assertFalse(CommunicationNote::query()->withoutGlobalScopes()->withTrashed()->findOrFail($note->id)->trashed(), 'Die ergänzte Notiz bleibt.');
        $this->assertFalse(Document::query()->withoutGlobalScopes()->withTrashed()->findOrFail($revised->id)->trashed(), 'Das überarbeitete Dokument bleibt.');
        $this->assertTrue(Document::query()->withoutGlobalScopes()->withTrashed()->findOrFail($untouched->id)->trashed());
        $this->assertSame(DocumentRequestStatus::Received, $receipts->refresh()->status, 'Die Position am bleibenden Dokument bleibt eingegangen.');
        $this->assertSame((int) $revised->id, (int) $receipts->document_id);
        $this->assertSame(DocumentRequestStatus::Requested, $statements->refresh()->status);
        $payload = (array) $filing->journal()->where('event', MailFilingEvent::UNDONE)->firstOrFail()->getAttribute('payload');
        $this->assertTrue((bool) ($payload['kept_note'] ?? false));
        $this->assertSame([(int) $revised->id], array_map('intval', (array) ($payload['kept_documents'] ?? [])));
        $this->assertSame(IntegrationInboxStatus::Open, $item->refresh()->status);
    }

    public function test_undo_keeps_a_note_changed_after_the_filing(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();
        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Unterlagen', $order))));
        $note = CommunicationNote::query()->withoutGlobalScopes()->findOrFail($filing->communication_note_id);

        Carbon::setTestNow(now()->addMinutes(5));
        $note->forceFill(['body' => $note->body . ' Rückruf vereinbart.'])->save();

        app(MailFilingActions::class)->undo($filing, $this->worker);

        $this->assertFalse(CommunicationNote::query()->withoutGlobalScopes()->withTrashed()->findOrFail($note->id)->trashed());
        $this->assertSame(MailFilingStatus::Undone, $filing->refresh()->status);
    }

    // ── Ordner je Bearbeiter (MVP-2110) ─────────────────────────────────────

    private function fakeMailbox(): FakeMailboxGateway {
        $gateway = new FakeMailboxGateway;
        $this->app->instance(MailboxGateway::class, $gateway);
        $this->worker->forceFill(['name' => 'Erika Beispiel'])->save();
        $this->connection->forceFill(['filing_folder_pattern' => 'Ablage/' . EmailConnection::FILING_FOLDER_PERSON])->save();

        return $gateway;
    }

    public function test_filed_mail_moves_to_the_folder_of_the_responsible_person_and_back_on_undo(): void {
        $this->mode(MailAutoFilingMode::On);
        $gateway = $this->fakeMailbox();
        $this->connection->forceFill(['processed_folder' => 'Erledigt'])->save();
        $message = $this->mail(OrderMailTag::append('Unterlagen', $this->order()));

        $filing = $this->filed($this->intake($message));

        $this->assertCount(1, $gateway->relocations);
        $this->assertSame('INBOX', $gateway->relocations[0]['from']->folder);
        $this->assertSame($message->uid, $gateway->relocations[0]['from']->uid);
        $this->assertSame('Ablage/Erika Beispiel', $gateway->relocations[0]['folder']);
        $this->assertSame('Ablage/Erika Beispiel', $filing->remote_folder);
        $this->assertTrue($filing->journal()->where('event', MailFilingEvent::MOVED)->exists());

        app(MailFilingActions::class)->undo($filing, $this->worker);

        $this->assertCount(2, $gateway->relocations);
        $this->assertSame('Ablage/Erika Beispiel', $gateway->relocations[1]['from']->folder);
        $this->assertSame($message->messageId, $gateway->relocations[1]['from']->messageId);
        $this->assertSame('Erledigt', $gateway->relocations[1]['folder'], 'Zurück dorthin, wo der Eingang sie sonst lässt.');
        $this->assertNull($filing->refresh()->remote_folder);
        $this->assertTrue($filing->journal()->where('event', MailFilingEvent::MOVED_BACK)->exists());
    }

    public function test_without_pattern_or_in_dry_run_nothing_is_moved(): void {
        $this->mode(MailAutoFilingMode::DryRun);
        $gateway = $this->fakeMailbox();
        $this->filed($this->intake($this->mail(OrderMailTag::append('Unterlagen', $this->order()))));

        $this->mode(MailAutoFilingMode::On);
        $this->connection->forceFill(['filing_folder_pattern' => null])->save();
        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Weitere Unterlagen', $this->order()))));

        $this->assertSame([], $gateway->relocations);
        $this->assertNull($filing->remote_folder);
    }

    public function test_a_refused_move_leaves_the_mail_and_is_journaled(): void {
        $this->mode(MailAutoFilingMode::On);
        $gateway = $this->fakeMailbox();
        $gateway->refusesRelocation = true;

        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Unterlagen', $this->order()))));

        $this->assertSame(MailFilingStatus::Filed, $filing->status);
        $this->assertNull($filing->remote_folder);
        $this->assertTrue($filing->journal()->where('event', MailFilingEvent::MOVE_FAILED)->exists());
    }

    public function test_folder_pattern_uses_the_display_name_without_path_characters(): void {
        $connection = new EmailConnection(['filing_folder_pattern' => ' /Ablage/' . EmailConnection::FILING_FOLDER_PERSON . '/ ']);
        $person = new User(['name' => "Dr. Erika / Beispiel*\t\"Muster\""]);

        $this->assertSame('Ablage/Dr. Erika Beispiel Muster', $connection->filingFolderFor($person));
        $this->assertNull($connection->filingFolderFor(new User(['name' => '/**/'])));
        $this->assertSame('Ablage/Team', (new EmailConnection(['filing_folder_pattern' => 'Ablage/Team']))->filingFolderFor($person));
        $this->assertNull((new EmailConnection(['filing_folder_pattern' => '  ']))->filingFolderFor($person));
    }

    public function test_correction_books_at_the_right_customer_and_remembers_the_sender(): void {
        $this->mode(MailAutoFilingMode::On);
        $this->order();
        $right = $this->customer('Richtige Bäckerei KG');
        $rightOrder = $this->order($right, ['title' => 'Lohn Februar']);
        $filing = $this->filed($this->intake($this->mail('Unterlagen')));
        $this->actingAs($this->worker)->get(route('mail-filings.undo.dialog', $filing))->assertOk()->assertSee('Richtige Bäckerei KG');

        $this->actingAs($this->worker)
            ->post(route('mail-filings.undo', $filing), ['customer' => $right->sqid, 'remember_sender' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $this->notesAt($right));
        $rule = MailSenderRule::query()->withoutGlobalScopes()->where('sender_email', self::SENDER)->firstOrFail();
        $this->assertSame((int) $right->id, (int) $rule->customer_id);
        $this->assertTrue($filing->journal()->where('event', MailFilingEvent::RULE_SAVED)->exists());

        // Die Regel geht der Adresse vor: die nächste Mail landet beim richtigen Kunden.
        $next = $this->filed($this->intake($this->mail('Weitere Unterlagen')));
        $this->assertSame((int) $rightOrder->id, (int) $next->diary_entry_id);
    }

    public function test_correction_rejects_a_customer_of_another_organization(): void {
        $this->mode(MailAutoFilingMode::On);
        $this->order();
        $filing = $this->filed($this->intake($this->mail('Unterlagen')));
        $foreign = $this->customer('Fremd AG', null, Organization::factory()->create());

        $this->actingAs($this->worker)
            ->post(route('mail-filings.undo', $filing), ['customer' => $foreign->sqid])
            ->assertSessionHasErrors('customer');

        $this->assertSame(MailFilingStatus::Filed, $filing->refresh()->status);
    }

    // ── Rechte, Liste, Einstellungen ────────────────────────────────────────

    public function test_recipient_without_undo_right_can_acknowledge_but_not_undo(): void {
        $this->mode(MailAutoFilingMode::On);
        $clerk = $this->orgUser();
        $order = $this->order(attributes: ['assigned_user_id' => $clerk->id]);
        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Unterlagen', $order))));
        $this->assertSame((int) $clerk->id, (int) $filing->recipient_user_id);

        $this->actingAs($clerk)->post(route('mail-filings.undo', $filing))->assertForbidden();
        $this->actingAs($clerk)->get(route('mail-filings.index'))->assertOk()->assertSee('Unterlagen');
        $this->actingAs($clerk)->post(route('mail-filings.acknowledge', $filing))->assertSessionHasNoErrors();

        $this->assertSame(MailFilingStatus::Acknowledged, $filing->refresh()->status);
        $this->assertSame([], $this->workItems($clerk));
    }

    public function test_others_see_neither_the_filing_nor_another_organizations(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();
        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Geheime Unterlagen', $order))));

        $this->actingAs($this->orgUser())->get(route('mail-filings.index'))->assertOk()->assertDontSee('Geheime Unterlagen');

        $other = Organization::factory()->create();
        $stranger = User::factory()->admin()->create(['organization_id' => $other->id]);
        app()->instance('currentOrganization', $other);
        $this->actingAs($stranger)->post(route('mail-filings.undo', $filing))->assertNotFound();
    }

    public function test_list_filters_by_status_and_period(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();
        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Aktuelle Unterlagen', $order))));
        $old = $this->filed($this->intake($this->mail(OrderMailTag::append('Alte Unterlagen', $this->order(attributes: ['title' => 'Lohn 2025'])))));
        $old->forceFill(['status' => MailFilingStatus::Acknowledged, 'filed_at' => now()->subYears(2)])->save();

        $this->actingAs($this->worker)
            ->get(route('mail-filings.index', ['status' => 'filed']))
            ->assertOk()
            ->assertSee('Aktuelle Unterlagen');

        $this->actingAs($this->worker)
            ->get(route('mail-filings.index', ['from' => now()->subMonth()->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk()
            ->assertSee('Aktuelle Unterlagen')
            ->assertDontSee('Alte Unterlagen');
    }

    public function test_only_administrators_change_the_settings(): void {
        $this->actingAs($this->orgUser())->get(route('admin.mail.auto-filing.edit'))->assertForbidden();
        $this->actingAs($this->orgUser())->put(route('admin.mail.auto-filing.update'), ['mode' => 'on', 'threshold' => 85])->assertForbidden();

        $this->actingAs($this->worker)->get(route('admin.mail.auto-filing.edit'))->assertOk();
        $this->actingAs($this->worker)->put(route('admin.mail.auto-filing.update'), [
            'mode' => 'dry_run',
            'threshold' => 95,
            'connections' => [$this->connection->sqid => 'off'],
        ])->assertSessionHasNoErrors();

        $filer = app(MailAutoFiler::class);
        $this->organization->refresh();
        $this->assertSame(MailAutoFilingMode::DryRun, $filer->mode($this->organization));
        $this->assertSame(95, $filer->threshold($this->organization));
        $this->assertSame(MailAutoFilingMode::Off, $this->connection->refresh()->auto_filing);

        $this->actingAs($this->worker)->put(route('admin.mail.auto-filing.update'), ['mode' => 'on', 'threshold' => 50])->assertSessionHasErrors('threshold');
    }

    public function test_access_request_lists_filings_steps_and_rules(): void {
        $this->mode(MailAutoFilingMode::On);
        $order = $this->order();
        $filing = $this->filed($this->intake($this->mail(OrderMailTag::append('Unterlagen', $order))));
        app(\App\Services\Communication\Mail\AutoFiling\MailFilingActions::class)->undo($filing, $this->worker, $this->customer, true);

        $section = app(MailFilingSection::class);
        $forUser = $section->build($this->worker);
        $forCustomer = $section->build($this->customer);

        $this->assertNotSame([], $forUser);
        $this->assertNotSame([], $forCustomer);
        $this->assertStringContainsString('Unterlagen', json_encode($forCustomer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString(self::SENDER, json_encode($forCustomer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
