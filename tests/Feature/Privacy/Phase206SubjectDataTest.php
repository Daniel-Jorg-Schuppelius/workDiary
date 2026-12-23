<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Phase206SubjectDataTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use App\Enums\Customer\PartyNoticeLevel;
use App\Enums\Delegation\WorkDelegationKind;
use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus};
use App\Enums\Period\PeriodKind;
use App\Enums\Privacy\{DataSubjectKind, DataSubjectRequestType};
use App\Enums\WorkQueue\{WorkQuestionAnswer, WorkQuestionStatus};
use App\Models\Customer\{Customer, PartyNotice, PartyNoticeAcknowledgement};
use App\Models\Delegation\{WorkDelegation, WorkDelegationNote};
use App\Models\Diary\{CustomerDocumentExpectation, DiaryEntry, OrderDocumentRequest};
use App\Models\Platform\{Organization, User};
use App\Models\Privacy\DataSubjectRequest;
use App\Models\Supplier\Supplier;
use App\Models\Timeline\SubjectVisit;
use App\Models\WorkQueue\{WorkDigestDelivery, WorkQuestion, WorkQuestionEvent};
use App\Services\Privacy\{DataProtectionPermissions, DataSubjectRequestService, SubjectDataExporter};
use App\Services\Privacy\SubjectData\{CustomerDocumentsSection, PartyNoticesSection, SubjectDataSection, UserMasterDataSection, WorkQueueSection};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Storage};
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Art. 15 für die Daten aus Welle 1 von Phase 206: Hinweise an Kunde und
 * Lieferant, Bestätigungen und Besuche, Fragen an Personen, Vertretungen mit
 * Übergabenotizen, Tageskurzfassung und angeforderte Unterlagen.
 */
final class Phase206SubjectDataTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private Organization $foreignOrg;

    private User $officer;

    private User $employee;

    private User $colleague;

    private User $third;

    protected function setUp(): void {
        parent::setUp();
        config()->set('dataprotection.key', base64_encode(random_bytes(32)));
        Storage::fake('local');
        $this->org = Organization::factory()->create();
        $this->foreignOrg = Organization::factory()->create();
        DataProtectionPermissions::seedOrganization($this->org);
        $this->officer = User::factory()->create(['organization_id' => $this->org->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->org->id);
        $this->officer->assignRole(DataProtectionPermissions::ROLE_DATENSCHUTZ);
        $this->employee = User::factory()->create(['organization_id' => $this->org->id, 'name' => 'Kai Kollege', 'email' => 'kai.kollege@example.test']);
        $this->colleague = User::factory()->create(['organization_id' => $this->org->id, 'name' => 'Clara Muster', 'email' => 'clara.muster@example.test']);
        $this->third = User::factory()->create(['organization_id' => $this->org->id, 'name' => 'Bernd Beispiel', 'email' => 'bernd.beispiel@example.test']);
    }

    protected function tearDown(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    private function dsr(): DataSubjectRequest {
        return app(DataSubjectRequestService::class)->open($this->org, DataSubjectRequestType::Access, 'Anfrage', 'Bitte Auskunft nach Art. 15.', null, $this->officer);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array<string, mixed>> Tabelle → Familie
     */
    private function families(array $payload, string $section): array {
        $found = collect($payload['sections'])->firstWhere('key', $section);
        $this->assertIsArray($found, "Abschnitt {$section} fehlt in der Auskunft.");

        return collect($found['families'])->keyBy('table')->all();
    }

    /**
     * @param  array<string, mixed>  $family
     * @return list<array<string, string|null>> Zeilen mit Spaltenschlüsseln
     */
    private function rows(array $family): array {
        $columns = array_keys($family['columns']);

        return array_map(static fn (array $row): array => array_combine($columns, $row), $family['rows']);
    }

    private function customer(Organization $org, string $name): Customer {
        return Customer::factory()->create(['organization_id' => $org->id, 'name' => $name]);
    }

    private function order(Organization $org, ?Customer $customer, string $title): DiaryEntry {
        return DiaryEntry::factory()->create(['organization_id' => $org->id, 'customer_id' => $customer?->id, 'user_id' => $this->colleague->id, 'title' => $title]);
    }

    public function test_customer_export_lists_notices_and_requested_documents(): void {
        $customer = $this->customer($this->org, 'Muster Handwerk GmbH');
        $other = $this->customer($this->org, 'Andere Kundschaft KG');
        PartyNotice::factory()->forParty($customer)->stop()->create(['body' => 'Nur gegen Vorkasse arbeiten', 'version' => 2, 'valid_until' => '2027-01-31', 'created_at' => '2026-12-01 09:00:00']);
        // Abgelaufen, aber weiter gespeichert: gehört in die Auskunft.
        PartyNotice::factory()->forParty($customer)->create(['level' => PartyNoticeLevel::Warning, 'body' => 'Bitte nur schriftlich', 'valid_until' => '2026-11-30', 'created_at' => '2026-11-01 09:00:00']);
        PartyNotice::factory()->forParty($other)->create(['body' => 'ZZ-FREMDHINWEIS-1']);
        // Gleiche ID als Lieferant: anderer Morph-Alias, kein Treffer.
        $supplier = Supplier::factory()->create(['organization_id' => $this->org->id]);
        PartyNotice::query()->create(['organization_id' => $this->org->id, 'party_type' => $supplier->getMorphClass(), 'party_id' => $customer->id, 'level' => PartyNoticeLevel::Info, 'body' => 'ZZ-FREMDHINWEIS-2', 'version' => 1]);
        $foreignCustomer = $this->customer($this->foreignOrg, 'Fremde Organisation AG');
        PartyNotice::factory()->forParty($foreignCustomer)->create(['body' => 'ZZ-FREMDHINWEIS-3']);
        // Fremde Organisation, aber die ID des Kunden: zeigt, dass die Organisation geprüft wird.
        PartyNotice::query()->create(['organization_id' => $this->foreignOrg->id, 'party_type' => $customer->getMorphClass(), 'party_id' => $customer->id, 'level' => PartyNoticeLevel::Info, 'body' => 'ZZ-FREMDHINWEIS-4', 'version' => 1]);

        CustomerDocumentExpectation::factory()->create(['organization_id' => $this->org->id, 'customer_id' => $customer->id, 'title' => 'Kontoauszüge', 'note' => 'als PDF', 'is_important' => true, 'period_kind' => PeriodKind::Month, 'created_at' => '2026-10-01 08:00:00']);
        CustomerDocumentExpectation::factory()->create(['organization_id' => $this->org->id, 'customer_id' => $customer->id, 'title' => 'Belege Kasse', 'created_at' => '2026-10-02 08:00:00']);
        CustomerDocumentExpectation::factory()->template()->create(['organization_id' => $this->org->id, 'title' => 'ZZ-VORLAGE-1']);
        CustomerDocumentExpectation::factory()->create(['organization_id' => $this->org->id, 'customer_id' => $other->id, 'title' => 'ZZ-FREMDUNTERLAGE-1']);

        $order = $this->order($this->org, $customer, 'Jahresabschluss 2026');
        OrderDocumentRequest::factory()->create([
            'diary_entry_id' => $order->id, 'title' => 'Kontoauszüge Dezember', 'note' => 'alle Konten', 'is_important' => true,
            'status' => DocumentRequestStatus::Received, 'requested_at' => '2026-12-02 09:00:00', 'reminded_at' => '2026-12-09 09:00:00',
            'reminder_count' => 1, 'received_at' => '2026-12-10 11:00:00', 'received_via' => DocumentReceiptSource::Mail,
        ]);
        OrderDocumentRequest::factory()->create(['diary_entry_id' => $order->id, 'title' => 'Belege Kasse']);
        OrderDocumentRequest::factory()->create(['diary_entry_id' => $this->order($this->org, $other, 'Fremder Auftrag')->id, 'title' => 'ZZ-FREMDUNTERLAGE-2']);
        OrderDocumentRequest::factory()->create(['diary_entry_id' => $this->order($this->foreignOrg, $foreignCustomer, 'Fremde Organisation')->id, 'title' => 'ZZ-FREMDUNTERLAGE-3']);

        $exporter = app(SubjectDataExporter::class);
        $payload = $exporter->build($this->dsr(), DataSubjectKind::Customer, $customer);

        $notices = $this->families($payload, 'party_notices')['party_notices'];
        $this->assertSame(2, $notices['count']);
        $this->assertSame(['2026-11-01', '2026-12-01'], [$notices['from'], $notices['to']]);
        [$expired, $stop] = $this->rows($notices);
        $this->assertSame([PartyNoticeLevel::Warning->label(), 'Bitte nur schriftlich', '2026-11-30', '1'], [$expired['level'], $expired['body'], $expired['valid_until'], $expired['version']]);
        $this->assertSame([PartyNoticeLevel::Stop->label(), 'Nur gegen Vorkasse arbeiten', '2027-01-31', '2'], [$stop['level'], $stop['body'], $stop['valid_until'], $stop['version']]);
        $this->assertStringStartsWith('2026-12-01', (string) $stop['created_at']);
        $this->assertNotNull($stop['updated_at']);

        $documents = $this->families($payload, 'documents');
        $expectations = $this->rows($documents['customer_document_expectations']);
        $this->assertSame(['Kontoauszüge', 'Belege Kasse'], array_column($expectations, 'title'));
        $this->assertSame(['als PDF', __('Ja'), PeriodKind::Month->label(), __('Ja')], [$expectations[0]['note'], $expectations[0]['important'], $expectations[0]['period'], $expectations[0]['active']]);
        $this->assertSame([__('Nein'), (string) __('order_flow.checklist.every_order')], [$expectations[1]['important'], $expectations[1]['period']]);
        $this->assertNotNull($expectations[0]['service']);

        $requests = $this->rows($documents['order_document_requests']);
        $this->assertCount(2, $requests);
        $received = $requests[0];
        $this->assertSame(['Jahresabschluss 2026', 'Kontoauszüge Dezember', 'alle Konten', __('Ja'), DocumentRequestStatus::Received->label(), '1', DocumentReceiptSource::Mail->label()], [
            $received['order'], $received['title'], $received['note'], $received['important'], $received['status'], $received['reminder_count'], $received['received_via'],
        ]);
        foreach (['requested_at' => '2026-12-02', 'reminded_at' => '2026-12-09', 'received_at' => '2026-12-10'] as $column => $day) {
            $this->assertStringStartsWith($day, (string) $received[$column]);
        }
        $this->assertSame([DocumentRequestStatus::Expected->label(), null], [$requests[1]['status'], $requests[1]['requested_at']]);

        $json = $exporter->toJson($payload);
        foreach (['ZZ-FREMDHINWEIS', 'ZZ-VORLAGE', 'ZZ-FREMDUNTERLAGE'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        // Hinweise und Unterlagen gehören nicht in die Übertragbarkeits-CSV.
        $this->assertStringNotContainsString('Vorkasse', $exporter->toPortabilityCsv($payload));
    }

    public function test_supplier_export_lists_its_notices(): void {
        $supplier = Supplier::factory()->create(['organization_id' => $this->org->id, 'name' => 'Beispiel Baustoffe']);
        PartyNotice::factory()->forParty($supplier)->create(['body' => 'Lieferungen nur vormittags', 'created_at' => '2026-12-03 09:00:00']);
        // Gleiche ID als Kunde: anderer Morph-Alias.
        PartyNotice::query()->create(['organization_id' => $this->org->id, 'party_type' => (new Customer)->getMorphClass(), 'party_id' => $supplier->id, 'level' => PartyNoticeLevel::Info, 'body' => 'ZZ-FREMDHINWEIS-5', 'version' => 1]);

        $payload = app(SubjectDataExporter::class)->build($this->dsr(), DataSubjectKind::Supplier, $supplier);
        $notices = $this->families($payload, 'party_notices')['party_notices'];

        $this->assertSame(['Lieferungen nur vormittags'], array_column($this->rows($notices), 'body'));
        $this->assertStringNotContainsString('ZZ-FREMDHINWEIS', app(SubjectDataExporter::class)->toJson($payload));
    }

    public function test_employee_export_lists_notices_visits_questions_delegations_and_digest(): void {
        $this->employee->update(['preferences' => ['notifications' => ['work_digest' => true, 'work_digest_at' => '06:45']]]);
        $customer = $this->customer($this->org, 'Muster Handwerk GmbH');
        $order = $this->order($this->org, $customer, 'Heizung Beispielweg 3');

        // Bestätigung eines Stopp-Hinweises: Partei und Fassung, nie der Hinweistext.
        $notice = PartyNotice::factory()->forParty($customer)->stop()->create(['body' => 'ZZ-HINWEISTEXT-4411', 'version' => 3]);
        PartyNoticeAcknowledgement::query()->create(['organization_id' => $this->org->id, 'party_notice_id' => $notice->id, 'user_id' => $this->employee->id, 'notice_version' => 3, 'acknowledged_at' => '2026-12-04 08:15:00']);
        PartyNoticeAcknowledgement::query()->create(['organization_id' => $this->org->id, 'party_notice_id' => $notice->id, 'user_id' => $this->colleague->id, 'notice_version' => 3, 'acknowledged_at' => '2026-12-04 09:15:00']);
        SubjectVisit::query()->create(['organization_id' => $this->org->id, 'user_id' => $this->employee->id, 'subject_type' => $customer->getMorphClass(), 'subject_id' => $customer->id, 'visited_at' => '2026-12-05 10:00:00', 'previous_visited_at' => '2026-12-01 10:00:00']);
        SubjectVisit::query()->create(['organization_id' => $this->org->id, 'user_id' => $this->employee->id, 'subject_type' => $order->getMorphClass(), 'subject_id' => $order->id, 'visited_at' => '2026-12-06 10:00:00']);
        SubjectVisit::query()->create(['organization_id' => $this->org->id, 'user_id' => $this->colleague->id, 'subject_type' => $order->getMorphClass(), 'subject_id' => $order->id, 'visited_at' => '2026-12-06 11:00:00']);

        // Gefragt und beantwortet.
        $answered = WorkQuestion::factory()->on($order)->create(['created_by' => $this->colleague->id, 'addressee_user_id' => $this->employee->id, 'question' => 'Liegt das Aufmaß vor?', 'status' => WorkQuestionStatus::Answered, 'answer_kind' => WorkQuestionAnswer::Note, 'answer' => 'Ja, im Ordner', 'answerer_user_id' => $this->employee->id, 'answered_at' => '2026-12-07 10:00:00', 'created_at' => '2026-12-07 09:00:00']);
        $answered->record(WorkQuestionEvent::ASKED, ['addressee_user_id' => $this->employee->id], $this->colleague, now()->setDateTime(2026, 12, 7, 9, 0));
        $answered->record(WorkQuestionEvent::ANSWERED, ['answer_kind' => WorkQuestionAnswer::Note->value], $this->employee, now()->setDateTime(2026, 12, 7, 10, 0));
        // Selbst gefragt, offen.
        $asked = WorkQuestion::factory()->on($order)->create(['created_by' => $this->employee->id, 'addressee_user_id' => $this->colleague->id, 'question' => 'Kommt der Monteur am Freitag?', 'created_at' => '2026-12-08 09:00:00']);
        $asked->record(WorkQuestionEvent::ASKED, ['addressee_user_id' => $this->colleague->id], $this->employee, now()->setDateTime(2026, 12, 8, 9, 0));
        // Weitergegeben: danach nur noch im Verlauf, die Fragende erfährt die Offenlegung ohne Inhalt.
        $forwarded = WorkQuestion::factory()->on($order)->create(['created_by' => $this->colleague->id, 'addressee_user_id' => $this->third->id, 'question' => 'Wer hat den Schlüssel?', 'status' => WorkQuestionStatus::Answered, 'answer_kind' => WorkQuestionAnswer::Note, 'answer' => 'Liegt am Empfang', 'answerer_user_id' => $this->third->id, 'answered_at' => '2026-12-09 12:00:00', 'created_at' => '2026-12-09 09:00:00']);
        $forwarded->record(WorkQuestionEvent::ASKED, ['addressee_user_id' => $this->employee->id], $this->colleague, now()->setDateTime(2026, 12, 9, 9, 0));
        $forwarded->record(WorkQuestionEvent::FORWARDED, ['from_user_id' => $this->employee->id, 'to_user_id' => $this->third->id], $this->employee, now()->setDateTime(2026, 12, 9, 10, 0));
        $forwarded->record(WorkQuestionEvent::ANSWERED, ['answer_kind' => WorkQuestionAnswer::Note->value], $this->third, now()->setDateTime(2026, 12, 9, 12, 0));
        // Ohne Beteiligung der Person.
        $unrelated = WorkQuestion::factory()->on($order)->create(['created_by' => $this->colleague->id, 'addressee_user_id' => $this->third->id, 'question' => 'ZZ-FREMDFRAGE-1']);
        $unrelated->record(WorkQuestionEvent::ASKED, ['addressee_user_id' => $this->third->id], $this->colleague);

        WorkDigestDelivery::query()->create(['organization_id' => $this->org->id, 'user_id' => $this->employee->id, 'digest_day' => '2026-12-17', 'item_count' => 3, 'sent_at' => '2026-12-17 06:46:00']);
        WorkDigestDelivery::query()->create(['organization_id' => $this->org->id, 'user_id' => $this->employee->id, 'digest_day' => '2026-12-18', 'item_count' => 0]);
        WorkDigestDelivery::query()->create(['organization_id' => $this->org->id, 'user_id' => $this->colleague->id, 'digest_day' => '2026-12-18', 'item_count' => 5]);

        // Vertreten durch die Kollegin (mit Anlass) und selbst Vertretung (ohne Anlass in der Auskunft).
        $own = WorkDelegation::factory()->create(['organization_id' => $this->org->id, 'represented_user_id' => $this->employee->id, 'deputy_user_id' => $this->colleague->id, 'kind' => WorkDelegationKind::Sickness, 'note' => 'Reha bis Monatsende', 'valid_from' => '2026-12-01', 'valid_until' => '2026-12-05', 'return_seen_at' => '2026-12-08 07:30:00']);
        $covering = WorkDelegation::factory()->create(['organization_id' => $this->org->id, 'represented_user_id' => $this->third->id, 'deputy_user_id' => $this->employee->id, 'kind' => WorkDelegationKind::Vacation, 'note' => 'ZZ-ANLASS-4411', 'valid_from' => '2026-12-10', 'valid_until' => null]);
        $colleagueAway = WorkDelegation::factory()->create(['organization_id' => $this->org->id, 'represented_user_id' => $this->colleague->id, 'deputy_user_id' => $this->third->id, 'valid_from' => '2026-12-12', 'valid_until' => '2026-12-14']);
        WorkDelegationNote::query()->create(['organization_id' => $this->org->id, 'work_delegation_id' => $own->id, 'subject_type' => $order->getMorphClass(), 'subject_id' => $order->id, 'note' => 'Kunde wartet auf Rückruf', 'created_by' => $this->colleague->id]);
        WorkDelegationNote::query()->create(['organization_id' => $this->org->id, 'work_delegation_id' => $colleagueAway->id, 'subject_type' => $customer->getMorphClass(), 'subject_id' => $customer->id, 'note' => 'Angebot nachfassen', 'created_by' => $this->colleague->id, 'updated_by' => $this->employee->id]);
        // Als Vertretung ist die Person Empfängerin, nicht Gegenstand der Notiz.
        WorkDelegationNote::query()->create(['organization_id' => $this->org->id, 'work_delegation_id' => $covering->id, 'subject_type' => $order->getMorphClass(), 'subject_id' => $order->id, 'note' => 'ZZ-UEBERGABE-4411', 'created_by' => $this->third->id]);

        $dsr = $this->dsr();
        $exporter = app(SubjectDataExporter::class);
        $payload = $exporter->build($dsr, DataSubjectKind::User, $this->employee);

        $master = collect($payload['sections'])->firstWhere('key', 'master_data');
        $this->assertSame([__('Ja'), '06:45'], [$master['fields']['work_digest']['value'], $master['fields']['work_digest_at']['value']]);
        $this->assertSame((string) __('work_digest.settings.enabled'), $master['fields']['work_digest']['label']);

        $notices = $this->families($payload, 'party_notices');
        $this->assertSame([['Muster Handwerk GmbH (' . __('entity-types.Customer') . ')', PartyNoticeLevel::Stop->label(), '3']], array_map(
            static fn (array $row): array => [$row['party'], $row['level'], $row['notice_version']],
            $this->rows($notices['party_notice_acknowledgements']),
        ));
        $visits = $this->rows($notices['subject_visits']);
        $this->assertSame(['Muster Handwerk GmbH (' . __('entity-types.Customer') . ')', 'Heizung Beispielweg 3 (' . __('entity-types.DiaryEntry') . ')'], array_column($visits, 'subject'));
        $this->assertStringStartsWith('2026-12-01', (string) $visits[0]['previous_visited_at']);
        $this->assertNull($visits[1]['previous_visited_at']);

        $work = $this->families($payload, 'work_queue');
        $questions = $this->rows($work['work_questions']);
        $this->assertSame(['Liegt das Aufmaß vor?', 'Kommt der Monteur am Freitag?', 'Wer hat den Schlüssel?'], array_column($questions, 'question'));
        $involvement = static fn (string ...$roles): string => implode(', ', array_map(static fn (string $role): string => (string) __('work-queue.privacy.involvement.' . $role), $roles));
        $this->assertSame([$involvement('addressee', 'answerer'), $involvement('asker'), $involvement('journal')], array_column($questions, 'involvement'));
        $this->assertSame(['Clara Muster', 'Kai Kollege', 'Ja, im Ordner', WorkQuestionStatus::Answered->label(), WorkQuestionAnswer::Note->label()], [
            $questions[0]['asker'], $questions[0]['addressee'], $questions[0]['answer'], $questions[0]['status'], $questions[0]['answer_kind'],
        ]);
        $this->assertSame('Heizung Beispielweg 3 (' . __('entity-types.DiaryEntry') . ')', $questions[0]['subject']);
        $this->assertSame(['Bernd Beispiel', 'Liegt am Empfang', 'Bernd Beispiel'], [$questions[2]['addressee'], $questions[2]['answer'], $questions[2]['answerer']]);

        $events = $this->rows($work['work_question_events']);
        $this->assertCount(5, $events, 'Gestellt/beantwortet, selbst gestellt, gestellt/weitergegeben — die Antwort des Dritten nennt die Person nicht.');
        $this->assertSame((string) __('journal.work-queue.question.forwarded'), $events[4]['event']);
        $this->assertSame('Kai Kollege', $events[4]['actor']);
        $this->assertSame(__('work-queue.privacy.persons.from', ['name' => 'Kai Kollege']) . '; ' . __('work-queue.privacy.persons.to', ['name' => 'Bernd Beispiel']), $events[4]['persons']);
        $this->assertSame(['2026-12-07', '2026-12-09'], [$work['work_question_events']['from'], $work['work_question_events']['to']]);

        $digests = $this->rows($work['work_digest_deliveries']);
        $this->assertSame([['2026-12-17', '3'], ['2026-12-18', '0']], array_map(static fn (array $row): array => [$row['digest_day'], $row['item_count']], $digests));
        $this->assertStringStartsWith('2026-12-17', (string) $digests[0]['sent_at']);
        $this->assertNull($digests[1]['sent_at']);

        $delegations = $this->rows($work['work_delegations']);
        $this->assertCount(2, $delegations);
        $this->assertSame([(string) __('work-queue.privacy.role.represented'), 'Clara Muster', '2026-12-01', '2026-12-05', WorkDelegationKind::Sickness->label(), 'Reha bis Monatsende'], [
            $delegations[0]['role'], $delegations[0]['person'], $delegations[0]['valid_from'], $delegations[0]['valid_until'], $delegations[0]['kind'], $delegations[0]['note'],
        ]);
        $this->assertStringStartsWith('2026-12-08', (string) $delegations[0]['return_seen_at']);
        // Den Anlass erfährt die Vertretung nie — auch nicht über die Auskunft.
        $this->assertSame([(string) __('work-queue.privacy.role.deputy'), 'Bernd Beispiel', null, null, null, null], [
            $delegations[1]['role'], $delegations[1]['person'], $delegations[1]['valid_until'], $delegations[1]['kind'], $delegations[1]['note'], $delegations[1]['return_seen_at'],
        ]);

        $notes = $this->rows($work['work_delegation_notes']);
        $this->assertSame(['Kunde wartet auf Rückruf', 'Angebot nachfassen'], array_column($notes, 'note'));
        $this->assertSame([$involvement('represented'), $involvement('editor')], array_column($notes, 'involvement'));
        $this->assertSame(['Clara Muster', 'Kai Kollege'], [$notes[1]['author'], $notes[1]['editor']]);
        $this->assertSame((string) __('work-queue.privacy.delegation', ['represented' => 'Kai Kollege', 'deputy' => 'Clara Muster', 'from' => '2026-12-01', 'until' => '2026-12-05']), $notes[0]['delegation']);
        $this->assertSame('Muster Handwerk GmbH (' . __('entity-types.Customer') . ')', $notes[1]['subject']);

        $json = $exporter->toJson($payload);
        foreach (['ZZ-HINWEISTEXT-4411', 'ZZ-FREMDFRAGE-1', 'ZZ-ANLASS-4411', 'ZZ-UEBERGABE-4411'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }

        // Nur die weitergegebene Frage liegt bei der Person nicht mehr: Meldung an die Fragende.
        $this->assertSame([$this->colleague->id => 1], (new WorkQueueSection)->privateRecordOwners($this->employee));
        $this->actingAs($this->officer)
            ->post(route('dataprotection.requests.subject-export', $dsr), ['subject_type' => 'user', 'subject_id' => $this->employee->sqid])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $this->colleague->notifications()->count());
        $sent = (string) json_encode($this->colleague->notifications()->firstOrFail()->data);
        foreach (['Schlüssel', 'Empfang', 'Kai Kollege', 'kai.kollege'] as $secret) {
            $this->assertStringNotContainsString($secret, $sent);
        }
        $this->assertSame(0, $this->third->notifications()->count());
        $this->assertSame(0, $this->employee->notifications()->count());
        $event = DB::table('privacy_request_events')->where('request_id', $dsr->id)->where('event', 'subject_export_private_records')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('work_queue', (string) json_encode($event));
    }

    public function test_foreign_organization_never_appears(): void {
        $foreignUser = User::factory()->create(['organization_id' => $this->foreignOrg->id]);
        $customer = $this->customer($this->foreignOrg, 'Fremde Organisation AG');
        $order = $this->order($this->foreignOrg, $customer, 'Fremder Auftrag');
        $notice = PartyNotice::factory()->forParty($customer)->stop()->create();
        PartyNoticeAcknowledgement::query()->create(['organization_id' => $this->foreignOrg->id, 'party_notice_id' => $notice->id, 'user_id' => $this->employee->id, 'notice_version' => 1, 'acknowledged_at' => '2026-12-04 08:15:00']);
        SubjectVisit::query()->create(['organization_id' => $this->foreignOrg->id, 'user_id' => $this->employee->id, 'subject_type' => $customer->getMorphClass(), 'subject_id' => $customer->id, 'visited_at' => '2026-12-05 10:00:00']);
        // Eigene Organisation, aber Verweis auf einen Datensatz einer fremden: nur die Art, nie der Name.
        SubjectVisit::query()->create(['organization_id' => $this->org->id, 'user_id' => $this->colleague->id, 'subject_type' => $order->getMorphClass(), 'subject_id' => $order->id, 'visited_at' => '2026-12-05 10:00:00']);
        $question = WorkQuestion::factory()->on($order)->create(['created_by' => $foreignUser->id, 'addressee_user_id' => $this->employee->id, 'question' => 'ZZ-FREMDFRAGE-2']);
        $question->record(WorkQuestionEvent::FORWARDED, ['from_user_id' => $this->employee->id, 'to_user_id' => $foreignUser->id], $this->employee);
        WorkDigestDelivery::query()->create(['organization_id' => $this->foreignOrg->id, 'user_id' => $this->employee->id, 'digest_day' => '2026-12-17']);
        $delegation = WorkDelegation::factory()->create(['organization_id' => $this->foreignOrg->id, 'represented_user_id' => $this->employee->id, 'deputy_user_id' => $foreignUser->id]);
        WorkDelegationNote::query()->create(['organization_id' => $this->foreignOrg->id, 'work_delegation_id' => $delegation->id, 'subject_type' => $order->getMorphClass(), 'subject_id' => $order->id, 'note' => 'ZZ-FREMDNOTIZ', 'created_by' => $this->employee->id]);

        $notices = (new PartyNoticesSection)->build($this->employee)['families'];
        $this->assertSame([0, 0], array_column($notices, 'count'));
        $work = (new WorkQueueSection)->build($this->employee)['families'];
        $this->assertSame([0, 0, 0, 0, 0], array_column($work, 'count'));
        $this->assertSame([], (new WorkQueueSection)->privateRecordOwners($this->employee));

        $visits = collect((new PartyNoticesSection)->build($this->colleague)['families'])->keyBy('table')['subject_visits'];
        $this->assertSame([[(string) __('entity-types.DiaryEntry')]], array_map(static fn (array $row): array => [$row[0]], $visits['rows']));
    }

    public function test_empty_cases(): void {
        $notices = (new PartyNoticesSection)->build($this->employee)['families'];
        $this->assertSame(['party_notice_acknowledgements', 'subject_visits'], array_column($notices, 'table'));
        $this->assertSame([0, 0], array_column($notices, 'count'));
        $this->assertSame([null], array_unique(array_column($notices, 'from')));

        $work = (new WorkQueueSection)->build($this->employee)['families'];
        $this->assertSame(['work_questions', 'work_question_events', 'work_digest_deliveries', 'work_delegations', 'work_delegation_notes'], array_column($work, 'table'));
        $this->assertSame([0, 0, 0, 0, 0], array_column($work, 'count'));
        $this->assertSame([], (new WorkQueueSection)->privateRecordOwners($this->employee));

        $fields = (new UserMasterDataSection)->build($this->employee)['fields'];
        $this->assertSame([null, null], [$fields['work_digest']['value'], $fields['work_digest_at']['value']]);
        // Ausgeschaltet ist eine gespeicherte Wahl.
        $this->employee->update(['preferences' => ['notifications' => ['work_digest' => false]]]);
        $this->assertSame(__('Nein'), (new UserMasterDataSection)->build($this->employee->refresh())['fields']['work_digest']['value']);

        $customer = $this->customer($this->org, 'Leere Kundschaft');
        $supplier = Supplier::factory()->create(['organization_id' => $this->org->id]);
        foreach ([$customer, $supplier] as $party) {
            $families = (new PartyNoticesSection)->build($party)['families'];
            $this->assertSame(['party_notices'], array_column($families, 'table'));
            $this->assertSame([0], array_column($families, 'count'));
        }
        $documents = collect((new CustomerDocumentsSection)->build($customer)['families'])->keyBy('table');
        $this->assertSame([0, 0], [$documents['customer_document_expectations']['count'], $documents['order_document_requests']['count']]);
    }

    public function test_sections_are_wired_for_their_kinds(): void {
        $exporter = app(SubjectDataExporter::class);
        foreach (DataSubjectKind::cases() as $kind) {
            $keys = array_map(static fn (SubjectDataSection $section): string => $section->key(), $exporter->sectionsFor($kind));
            $this->assertSame(in_array($kind, [DataSubjectKind::User, DataSubjectKind::Customer, DataSubjectKind::Supplier], true), in_array('party_notices', $keys, true), $kind->value);
            $this->assertSame($kind === DataSubjectKind::User, in_array('work_queue', $keys, true), $kind->value);
        }
    }
}
