<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentTextTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Enums\Attachments\AttachmentTextFailure;
use App\Enums\Diary\{Mode, Status};
use App\Enums\Document\DocumentTextFailure;
use App\Enums\Mail\MailTrustLevel;
use App\Enums\User\Permission;
use App\Exceptions\DocumentTextUnavailableException;
use App\Models\Attachments\{Attachment, AttachmentFileText};
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Document\Document;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Mail\EmailConnection;
use App\Models\Platform\User;
use App\Services\Attachments\FileAttacher;
use App\Services\Attachments\Search\AttachmentSearchDomain;
use App\Services\Communication\Mail\Distribution\MailAttachmentDistributor;
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Document\{DocumentService, DocumentTextExtractor};
use App\Services\Document\Mail\MailAttachmentsToDms;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\{MailAttachment, MailIntakeService, ParsedMessage};
use App\Services\Search\Dto\SearchDomainFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Artisan, Storage};
use Tests\Concerns\{BuildsPolicyActors, WithOrganization};
use Tests\TestCase;

/**
 * Volltext für Mail-Anhänge (Feature 031, MVP-2081): gefunden mit dem
 * Leserecht des Trägers, gesperrte nie gelesen, Grenzen wie im DMS, kein
 * zweiter Treffer neben dem DMS-Dokument. Namen und Inhalte sind erfunden.
 */
final class MailAttachmentTextTest extends TestCase {
    use BuildsPolicyActors;
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private DiaryEntry $order;

    private EmailConnection $connection;

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        config(['search.indexing' => true]);
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster Dachbau GmbH', 'email' => 'post@muster-dachbau.example.test']);
        $this->order = DiaryEntry::factory()->for($this->admin)->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'title' => 'Dachsanierung Nordseite',
            'assigned_user_id' => $this->admin->id,
            'status' => Status::Open,
            'mode' => Mode::Backlog,
        ]);
        $this->connection = EmailConnection::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Eingang',
            'host' => 'imap.firma.example.test',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'eingang@firma.example.test',
            'password' => 'geheim',
            'folder' => 'INBOX',
            'active' => true,
        ]);
    }

    public function test_note_attachment_is_found_by_its_text_with_the_read_right_of_the_note(): void {
        $note = $this->book($this->intake([new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech Traufe 12 m')]));
        $attachment = $note->attachments()->firstOrFail();

        $this->assertStringContainsString('Kupferblech', (string) $this->textOf($attachment)->text);
        $this->assertSame(['aufmass.txt'], $this->search($this->admin, 'Kupferblech'));

        // Leserecht des Trägers: ohne Recht an Notizen nichts, mit Recht ja — eine vertrauliche Notiz nur für Berechtigte.
        $colleague = $this->actorIn($this->organization, [Permission::CommunicationView]);
        $this->assertSame([], $this->search($this->actorIn($this->organization), 'Kupferblech'));
        $this->assertSame(['aufmass.txt'], $this->search($colleague, 'Kupferblech'));

        $note->forceFill(['confidential' => true])->save();
        $this->assertSame([], $this->search($colleague, 'Kupferblech'));
        $this->assertSame(['aufmass.txt'], $this->search($this->admin, 'Kupferblech'));
    }

    public function test_attachment_blocked_by_the_trust_verdict_is_not_read(): void {
        $item = $this->intake([
            new MailAttachment('brief.txt', 'text/plain', 'Anschreiben Dachrinne'),
            new MailAttachment('rechnung.txt', 'text/plain', 'Bitte sofort Kontonummer ändern'),
        ], new MailTrustVerdict(MailTrustLevel::Red, ['attachment_disguised'], ['1']));
        $note = $this->book($item);
        $this->assertSame(['brief.txt'], $note->attachments()->pluck('original_name')->all());

        // Ein Weg ohne Sperrfilter (etwa die Rechnungsnachfrage) hängt die Datei trotzdem an: sie bleibt ungelesen.
        $blocked = app(FileAttacher::class)->storeContent($note, 'Bitte sofort Kontonummer ändern', 'rechnung.txt', 'text/plain', $this->admin->id, ['organization_id' => $note->organization_id]);

        $this->assertSame(AttachmentTextFailure::Blocked, $this->textOf($blocked)->failure_reason);
        $this->assertNull($this->textOf($blocked)->text);
        $this->assertSame([], $this->search($this->admin, 'Kontonummer'));
        $this->assertSame(['brief.txt'], $this->search($this->admin, 'Dachrinne'));
    }

    public function test_program_disguised_as_document_is_not_read(): void {
        $note = $this->book($this->intake([new MailAttachment('brief.txt', 'text/plain', 'Anschreiben')]));
        $program = app(FileAttacher::class)->storeContent($note, "\x7FELF" . str_repeat("\x00", 60) . 'Kupferblech', 'angebot.txt', 'text/plain', $this->admin->id, ['organization_id' => $note->organization_id]);

        $this->assertSame(AttachmentTextFailure::Blocked, $this->textOf($program)->failure_reason);
    }

    public function test_size_limit_of_the_dms_applies(): void {
        config(['media.text_extraction.max_bytes' => 10]);
        $note = $this->book($this->intake([new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech Traufe 12 m')]));

        $this->assertSame(AttachmentTextFailure::TooLarge, $this->textOf($note->attachments()->firstOrFail())->failure_reason);
        $this->assertSame([], $this->search($this->admin, 'Kupferblech'));
    }

    public function test_page_limit_of_the_dms_reads_only_the_text_layer(): void {
        if (trim((string) shell_exec('command -v pdfinfo')) === '') {
            $this->markTestSkipped('pdfinfo fehlt.');
        }
        config(['media.text_extraction.max_ocr_pages' => 1]);
        $note = $this->book($this->intake([new MailAttachment('scan.pdf', 'application/pdf', self::twoPagePdf())]));

        // Zwei Seiten über der Grenze und ohne Textebene: keine OCR, kein Text.
        $this->assertSame(AttachmentTextFailure::TooManyPages, $this->textOf($note->attachments()->firstOrFail())->failure_reason);
    }

    public function test_note_file_filed_later_as_document_is_not_indexed_twice(): void {
        $item = $this->intake([new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech Traufe 12 m')]);
        $note = $this->book($item);
        $attachment = $note->attachments()->firstOrFail();
        $this->assertSame(['aufmass.txt'], $this->search($this->admin, 'Kupferblech'));

        $this->assertCount(1, app(MailAttachmentsToDms::class)->importAttachmentsToDms($item->refresh(), $this->admin, $this->customer));

        $text = $this->textOf($attachment);
        $this->assertSame(AttachmentTextFailure::FiledAsDocument, $text->failure_reason);
        $this->assertNull($text->text);
        $this->assertSame([], $this->search($this->admin, 'Kupferblech'));
    }

    public function test_note_file_already_filed_as_document_is_not_read(): void {
        $item = $this->intake([new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech Traufe 12 m')]);
        app(MailAttachmentsToDms::class)->importAttachmentsToDms($item, $this->admin, $this->customer);
        $note = $this->book($item->refresh());

        $this->assertSame(AttachmentTextFailure::FiledAsDocument, $this->textOf($note->attachments()->firstOrFail())->failure_reason);
    }

    public function test_note_file_distributed_to_the_dms_is_not_indexed_twice(): void {
        $note = $this->book($this->intake([new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech Traufe 12 m')]));
        $attachment = $note->attachments()->firstOrFail();
        $distributor = app(MailAttachmentDistributor::class);
        $part = $distributor->parts($distributor->noteSource($note))[0];

        $this->actingAs($this->admin)->post(route('communication-notes.distribute', $note), ['assignments' => [
            $part->key => ['target' => 'order:' . $this->order->sqid],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(1, Document::query()->withoutGlobalScopes()->where('documentable_id', $this->order->id)->count());

        $this->assertSame(AttachmentTextFailure::FiledAsDocument, $this->textOf($attachment)->failure_reason);
    }

    public function test_deleted_document_reopens_the_note_file(): void {
        $item = $this->intake([new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech Traufe 12 m')]);
        $note = $this->book($item);
        $attachment = $note->attachments()->firstOrFail();
        [$document] = app(MailAttachmentsToDms::class)->importAttachmentsToDms($item->refresh(), $this->admin, $this->customer);
        $this->assertSame(AttachmentTextFailure::FiledAsDocument, $this->textOf($attachment)->failure_reason);

        app(DocumentService::class)->delete($document, $this->admin);

        $text = $this->textOf($attachment);
        $this->assertNull($text->failure_reason);
        $this->assertStringContainsString('Kupferblech', (string) $text->text);
        $this->assertSame(['aufmass.txt'], $this->search($this->admin, 'Kupferblech'));
    }

    public function test_same_named_attachments_follow_their_own_document(): void {
        $item = $this->intake([
            new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech Traufe'),
            new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Zinkblech Ortgang'),
        ]);
        $note = $this->book($item);
        $files = $note->attachments()->orderBy('id')->get();
        $this->assertSame(['0', '1'], $files->pluck('mail_part_key')->all());

        app(MailAttachmentsToDms::class)->importAttachmentsToDms($item->refresh(), $this->admin, $this->customer);
        $this->assertSame(AttachmentTextFailure::FiledAsDocument, $this->textOf($files[0])->failure_reason);
        $this->assertSame(AttachmentTextFailure::FiledAsDocument, $this->textOf($files[1])->failure_reason);

        $second = ExternalReference::query()
            ->forPlugin($this->organization->id, MailIntakeService::PLUGIN_ID, MailAttachmentsToDms::DMS_EXTERNAL_TYPE)
            ->forExternalId($item->external_id . '#1')
            ->firstOrFail();
        app(DocumentService::class)->delete(Document::query()->withoutGlobalScopes()->findOrFail($second->referenceable_id), $this->admin);

        $this->assertSame(AttachmentTextFailure::FiledAsDocument, $this->textOf($files[0])->failure_reason, 'Das erste Dokument liegt noch.');
        $this->assertStringContainsString('Zinkblech', (string) $this->textOf($files[1])->text);
        $this->assertSame(['aufmass.txt'], $this->search($this->admin, 'Zinkblech'));
        $this->assertSame([], $this->search($this->admin, 'Kupferblech'));
    }

    public function test_same_named_note_files_without_part_key_are_not_guessed(): void {
        $item = $this->intake([new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech Traufe')]);
        $note = $this->book($item);
        $first = $note->attachments()->firstOrFail();
        $first->forceFill(['mail_part_key' => null])->save();
        $copy = app(FileAttacher::class)->storeContent($note, 'Aufmaß Zinkblech Ortgang', 'aufmass.txt', 'text/plain', $this->admin->id, ['organization_id' => $note->organization_id]);

        app(MailAttachmentsToDms::class)->importAttachmentsToDms($item->refresh(), $this->admin, $this->customer);

        // Zwei Dateien gleichen Namens ohne Index: keine wird geraten, beide behalten ihren Text.
        $this->assertNull($this->textOf($first)->failure_reason);
        $this->assertNull($this->textOf($copy)->failure_reason);
    }

    public function test_attachments_of_a_filed_mail_file_are_read(): void {
        $eml = implode("\r\n", [
            'From: Erika Beispiel <erika.beispiel@example.test>',
            'To: max.muster@example.test',
            'Subject: Aufmaß',
            'Date: Wed, 04 Nov 2026 10:15:00 +0100',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="b"',
            '',
            '--b',
            'Content-Type: text/plain; charset=UTF-8',
            '',
            'Anbei das Aufmaß.',
            '--b',
            'Content-Type: text/plain; name="aufmass.txt"',
            'Content-Disposition: attachment; filename="aufmass.txt"',
            '',
            'Traufe Zinkblech 14 m',
            '--b--',
            '',
        ]);
        $this->actingAs($this->admin)
            ->post(route('attachments.store', ['type' => 'diary', 'id' => $this->order->sqid]), ['file' => UploadedFile::fake()->createWithContent('aufmass.eml', $eml)])
            ->assertSessionHasNoErrors();
        $mail = Attachment::query()->where('original_name', 'aufmass.eml')->firstOrFail();

        $this->assertStringContainsString('Zinkblech', (string) $this->textOf($mail)->text);
        $this->assertSame(['aufmass.eml'], $this->search($this->admin, 'Zinkblech'));
        $this->assertSame([], $this->search($this->actorIn($this->organization), 'Zinkblech'));
    }

    public function test_nothing_is_read_while_text_search_is_off(): void {
        config(['search.indexing' => false]);
        $note = $this->book($this->intake([new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech')]));

        $this->assertSame(0, AttachmentFileText::query()->withoutGlobalScopes()->where('attachment_id', $note->attachments()->firstOrFail()->id)->count());
    }

    public function test_backfill_reads_existing_mail_attachments_once(): void {
        config(['search.indexing' => false]);
        $note = $this->book($this->intake([new MailAttachment('aufmass.txt', 'text/plain', 'Aufmaß Kupferblech')]));
        config(['search.indexing' => true]);

        $this->assertSame(0, Artisan::call('communication:extract-mail-attachment-texts', ['--organization' => (string) $this->organization->id]));
        $this->assertStringContainsString('Kupferblech', (string) $this->textOf($note->attachments()->firstOrFail())->text);

        $this->assertSame(0, Artisan::call('communication:extract-mail-attachment-texts'));
        $this->assertStringContainsString('Kein Anhang einer abgelegten Mail ohne Volltext.', Artisan::output());
    }

    public function test_dms_documents_share_the_limits(): void {
        config(['media.text_extraction.max_bytes' => 10]);
        $path = Storage::disk('local')->path('grenze.txt');
        Storage::disk('local')->put('grenze.txt', 'Aufmaß Kupferblech Traufe 12 m');

        try {
            app(DocumentTextExtractor::class)->extractFile($path, 'grenze.txt', 'text/plain');
            $this->fail('Zu große Datei wurde gelesen.');
        } catch (DocumentTextUnavailableException $e) {
            $this->assertSame(DocumentTextFailure::TooLarge, $e->reason);
        }
    }

    /** @param list<MailAttachment> $attachments */
    private function intake(array $attachments, ?MailTrustVerdict $trust = null): IntegrationInboxItem {
        $message = new ParsedMessage(
            messageId: '<volltext-' . (++$this->sequence) . '@muster-dachbau.example.test>',
            uid: $this->sequence,
            fromEmail: 'post@muster-dachbau.example.test',
            fromName: 'Erika Beispiel',
            subject: 'Unterlagen Dachsanierung',
            body: 'Anbei die Unterlagen.',
            receivedAt: Carbon::now(),
            attachments: $attachments,
            trust: $trust ?? new MailTrustVerdict(MailTrustLevel::Green, []),
        );
        app(MailIntakeService::class)->intake($this->organization, $this->connection, $message);

        return IntegrationInboxItem::query()->withoutGlobalScopes()->where('external_id', $message->messageId)->firstOrFail();
    }

    private function book(IntegrationInboxItem $item): CommunicationNote {
        return app(MailToCommunicationNote::class)->bookAsCommunicationNote($item, $this->customer, $this->admin);
    }

    private function textOf(Attachment $attachment): AttachmentFileText {
        return AttachmentFileText::query()->withoutGlobalScopes()->where('attachment_id', $attachment->id)->firstOrFail();
    }

    /** @return list<string> Titel der Treffer */
    private function search(User $user, string $term): array {
        // Lesen und Booten verstellen den Spatie-Teamkontext; die Suche läuft in der Organisation.
        $this->actAsTeam($this->organization);

        return array_column(app(AttachmentSearchDomain::class)->search($user, (int) $this->organization->id, $term, new SearchDomainFilters, 10), 'title');
    }

    /** Zwei leere Seiten ohne Textebene. */
    private static function twoPagePdf(): string {
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}
