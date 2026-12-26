<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentDistributionTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus, Mode, Status};
use App\Enums\Mail\MailTrustLevel;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Document\Document;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\{Organization, User};
use App\Services\Communication\Mail\Distribution\{MailAttachmentDistributor, MailPart};
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Diary\Documents\OrderDocumentChecklist;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\{MailAttachment, MailIntakeService, ParsedMessage};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;
use ZipArchive;

/**
 * Anhänge einer Mail verteilen (Feature 215, MVP-2063): je Anhang ein Ziel,
 * ZIP mit Grenzen und ohne verschachtelte Archive, gesperrte erst nach der
 * Freigabe, Rechte je Ziel. Namen und Inhalte sind erfunden.
 */
final class MailAttachmentDistributionTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private DiaryEntry $order;

    private EmailConnection $connection;

    private int $sequence = 0;

    private string $scratch;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster Werkstatt GmbH', 'email' => 'post@muster-werkstatt.example.test']);
        $this->order = DiaryEntry::factory()->for($this->admin)->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'title' => 'Jahresabschluss 2026',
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
        $this->scratch = sys_get_temp_dir() . '/wd-distribution-' . bin2hex(random_bytes(4));
        mkdir($this->scratch);
    }

    protected function tearDown(): void {
        foreach (glob($this->scratch . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->scratch);
        parent::tearDown();
    }

    /** @param array<string, string> $entries */
    private function zip(array $entries): string {
        $path = $this->scratch . '/' . (++$this->sequence) . '.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($entries as $name => $content) {
            $this->assertTrue($zip->addFromString($name, $content));
        }
        $this->assertTrue($zip->close());

        return (string) file_get_contents($path);
    }

    private function pdf(string $text = 'Beleg'): string {
        return '%PDF-1.7 ' . $text;
    }

    /** @param list<MailAttachment> $attachments */
    private function intake(array $attachments, ?MailTrustVerdict $trust = null): IntegrationInboxItem {
        $message = new ParsedMessage(
            messageId: '<verteilen-' . (++$this->sequence) . '@muster-werkstatt.example.test>',
            uid: $this->sequence,
            fromEmail: 'post@muster-werkstatt.example.test',
            fromName: 'Erika Beispiel',
            subject: 'Unterlagen Jahresabschluss',
            body: 'Anbei die Unterlagen.',
            receivedAt: Carbon::now(),
            attachments: $attachments,
            trust: $trust ?? new MailTrustVerdict(MailTrustLevel::Green, []),
        );
        app(MailIntakeService::class)->intake($this->organization, $this->connection, $message);

        return IntegrationInboxItem::query()->withoutGlobalScopes()->where('external_id', $message->messageId)->firstOrFail();
    }

    /** @return array<string, MailPart> */
    private function parts(IntegrationInboxItem $item): array {
        $distributor = app(MailAttachmentDistributor::class);
        $parts = [];
        foreach ($distributor->parts($distributor->itemSource($item->refresh())) as $part) {
            $parts[(string) ($part->archivePath ?? $part->name)] = $part;
        }

        return $parts;
    }

    private function position(string $title): OrderDocumentRequest {
        $position = app(OrderDocumentChecklist::class)->add($this->order, ['title' => $title], $this->admin);
        $position->forceFill(['status' => DocumentRequestStatus::Requested, 'requested_at' => now()])->save();

        return $position;
    }

    public function test_attachments_and_archive_entries_go_to_their_own_targets(): void {
        $position = $this->position('Kontoauszüge Dezember');
        $item = $this->intake([
            new MailAttachment('vollmacht.pdf', 'application/pdf', $this->pdf('Vollmacht')),
            new MailAttachment('belege.zip', 'application/zip', $this->zip([
                'dezember/kontoauszug.pdf' => $this->pdf('Kontoauszug'),
                'dezember/kasse.pdf' => $this->pdf('Kasse'),
                '__MACOSX/dezember/._kasse.pdf' => 'Begleitdatei',
            ])),
        ]);
        $parts = $this->parts($item);
        $this->assertSame(['vollmacht.pdf', 'dezember/kontoauszug.pdf', 'dezember/kasse.pdf'], array_keys($parts));

        $this->actingAs($this->admin)->post(route('admin.mail.inbox.distribute', ['item' => $item->sqid]), ['assignments' => [
            $parts['vollmacht.pdf']->key => ['target' => 'customer:' . $this->customer->sqid, 'type' => 'contract'],
            $parts['dezember/kontoauszug.pdf']->key => ['target' => 'position:' . $position->sqid],
            $parts['dezember/kasse.pdf']->key => ['target' => ''],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $documents = Document::query()->withoutGlobalScopes()->orderBy('id')->get();
        $this->assertCount(2, $documents);
        $this->assertSame($this->customer->getMorphClass(), $documents[0]->documentable_type);
        $this->assertSame('contract', $documents[0]->document_type->value);
        $this->assertSame($this->order->getMorphClass(), $documents[1]->documentable_type);
        $this->assertStringContainsString('dezember/kontoauszug.pdf', (string) $documents[1]->description);
        $this->assertStringContainsString('belege.zip', (string) $documents[1]->description);
        $fresh = $position->refresh();
        $this->assertSame(DocumentRequestStatus::Received, $fresh->status);
        $this->assertSame(DocumentReceiptSource::Mail, $fresh->received_via);
        $this->assertSame((int) $documents[1]->id, (int) $fresh->document_id);

        // Zweimal verteilen legt nichts doppelt ab.
        $result = app(MailAttachmentDistributor::class)->distribute($this->admin, app(MailAttachmentDistributor::class)->itemSource($item->refresh()), [
            $parts['vollmacht.pdf']->key => ['target' => 'order:' . $this->order->sqid],
        ]);
        $this->assertSame(['vollmacht.pdf'], $result->existing);
        $this->assertSame(2, Document::query()->withoutGlobalScopes()->count());
    }

    public function test_archive_with_path_traversal_is_refused_as_a_whole(): void {
        $item = $this->intake([new MailAttachment('belege.zip', 'application/zip', $this->zip([
            'ok.pdf' => $this->pdf(),
            '../../boese.pdf' => $this->pdf('boese'),
        ]))]);

        $parts = array_values($this->parts($item));
        $this->assertCount(1, $parts);
        $this->assertSame('archive_unsafe', $parts[0]->refusal);

        $result = app(MailAttachmentDistributor::class)->distribute($this->admin, app(MailAttachmentDistributor::class)->itemSource($item), [
            $parts[0]->key => ['target' => 'order:' . $this->order->sqid],
        ]);
        $this->assertSame(['belege.zip'], $result->refused);
        $this->assertSame(0, Document::query()->withoutGlobalScopes()->count());
    }

    public function test_archive_over_the_entry_or_byte_limit_is_refused(): void {
        $many = [];
        for ($i = 0; $i <= MailAttachmentDistributor::MAX_ARCHIVE_ENTRIES; $i++) {
            $many['beleg-' . $i . '.txt'] = 'Beleg ' . $i;
        }
        $bomb = $this->zip(['nullen.txt' => str_repeat("\0", MailAttachmentDistributor::MAX_ARCHIVE_BYTES + 1)]);
        $this->assertLessThan(1024 * 1024, strlen($bomb), 'Die Bombe ist gepackt klein.');

        $item = $this->intake([
            new MailAttachment('viele.zip', 'application/zip', $this->zip($many)),
            new MailAttachment('bombe.zip', 'application/zip', $bomb),
        ]);

        $parts = $this->parts($item);
        $this->assertSame('archive_limit', $parts['viele.zip']->refusal);
        $this->assertSame('archive_limit', $parts['bombe.zip']->refusal);
    }

    public function test_nested_archives_and_foreign_types_are_not_extracted(): void {
        $item = $this->intake([new MailAttachment('paket.zip', 'application/zip', $this->zip([
            'innen.zip' => $this->zip(['geheim.pdf' => $this->pdf()]),
            'getarnt.pdf' => $this->zip(['x.pdf' => $this->pdf()]),
            'skript.sh' => "#!/bin/sh\necho hallo\n",
            'beleg.pdf' => $this->pdf(),
        ]))]);

        $parts = $this->parts($item);
        $this->assertSame('nested_archive', $parts['innen.zip']->refusal);
        $this->assertSame('nested_archive', $parts['getarnt.pdf']->refusal);
        $this->assertSame('dangerous', $parts['skript.sh']->refusal);
        $this->assertNull($parts['beleg.pdf']->refusal);
        $this->assertArrayNotHasKey('geheim.pdf', $parts);
    }

    public function test_scripts_and_disguised_names_inside_an_archive_are_refused(): void {
        $item = $this->intake([new MailAttachment('rechnung.zip', 'application/zip', $this->zip([
            'Rechnung_2026.js' => "WScript.Echo('x');",
            'Mahnung.vbs' => 'MsgBox "x"',
            'Zahlung.ps1' => 'Write-Host x',
            "Beleg\u{202E}fdp.js" => "WScript.Echo('x');",
            "Kontoauszug.txt\u{200B}" => 'Text',
            'Hinweis.settingcontent-ms' => '<xml/>',
            'beleg.pdf' => $this->pdf(),
        ]))]);

        $parts = $this->parts($item);
        foreach (['Rechnung_2026.js', 'Mahnung.vbs', 'Zahlung.ps1', "Beleg\u{202E}fdp.js", "Kontoauszug.txt\u{200B}", 'Hinweis.settingcontent-ms'] as $path) {
            $this->assertSame('dangerous', $parts[$path]->refusal, $path);
            $this->assertFalse($parts[$path]->distributable(), $path);
        }
        $this->assertSame('Belegfdp.js', $parts["Beleg\u{202E}fdp.js"]->name, 'Der Dialog zeigt den Namen ohne Steuerzeichen.');
        $this->assertNull($parts['beleg.pdf']->refusal);
    }

    public function test_many_skipped_entries_count_against_the_limit(): void {
        $empty = [];
        for ($i = 0; $i <= MailAttachmentDistributor::MAX_ARCHIVE_ENTRIES; $i++) {
            $empty['leer-' . $i . '.zip'] = '';
        }
        $item = $this->intake([new MailAttachment('leer.zip', 'application/zip', $this->zip($empty + ['beleg.pdf' => $this->pdf()]))]);

        $parts = $this->parts($item);
        $this->assertCount(1, $parts);
        $this->assertSame('archive_limit', $parts['leer.zip']->refusal);
    }

    public function test_blocked_attachment_is_distributed_only_after_release(): void {
        $item = $this->intake([
            new MailAttachment('brief.pdf', 'application/pdf', $this->pdf()),
            new MailAttachment('rechnung.pdf', 'application/pdf', $this->pdf('verdächtig')),
        ], new MailTrustVerdict(MailTrustLevel::Red, ['attachment_disguised'], ['1']));

        $parts = $this->parts($item);
        $this->assertTrue($parts['rechnung.pdf']->blocked);
        $this->assertFalse($parts['brief.pdf']->blocked);

        $distributor = app(MailAttachmentDistributor::class);
        $result = $distributor->distribute($this->admin, $distributor->itemSource($item), [
            $parts['rechnung.pdf']->key => ['target' => 'order:' . $this->order->sqid],
        ]);
        $this->assertSame(['rechnung.pdf'], $result->refused);

        $this->actingAs($this->admin)
            ->post(route('admin.mail.inbox.release-attachment'), ['item' => $item->sqid, 'attachment' => '1'])
            ->assertSessionHasNoErrors();

        $result = $distributor->distribute($this->admin, $distributor->itemSource($item->refresh()), [
            $parts['rechnung.pdf']->key => ['target' => 'order:' . $this->order->sqid],
        ]);
        $this->assertCount(1, $result->filed);
    }

    public function test_targets_need_rights_and_the_own_organization(): void {
        $item = $this->intake([new MailAttachment('brief.pdf', 'application/pdf', $this->pdf())]);
        $part = array_values($this->parts($item))[0];
        $distributor = app(MailAttachmentDistributor::class);
        $source = $distributor->itemSource($item);

        $other = Organization::factory()->create();
        $foreign = Customer::factory()->create(['organization_id' => $other->id, 'name' => 'Fremd AG']);
        $result = $distributor->distribute($this->admin, $source, [$part->key => ['target' => 'customer:' . $foreign->sqid]]);
        $this->assertSame(['brief.pdf'], $result->denied);

        $nobody = User::factory()->create(['organization_id' => $this->organization->id]);
        $result = $distributor->distribute($nobody, $source, [$part->key => ['target' => 'order:' . $this->order->sqid]]);
        $this->assertSame(['brief.pdf'], $result->denied);

        $this->assertNull($distributor->target($this->admin, (int) $this->organization->id, 'order:kaputt'));
        $this->assertNull($distributor->target($this->admin, (int) $this->organization->id, 'project:' . $this->order->sqid));
        $this->assertSame(0, Document::query()->withoutGlobalScopes()->count());

        $this->actingAs($this->orgUser())->get(route('admin.mail.inbox.distribute.dialog', ['item' => $item->sqid]))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.mail.inbox.distribute.dialog', ['item' => $item->sqid]))->assertOk()->assertSee('brief.pdf');
    }

    public function test_note_attachments_can_be_distributed_by_who_sees_the_note(): void {
        $item = $this->intake([new MailAttachment('aufmass.pdf', 'application/pdf', $this->pdf('Aufmaß'))]);
        $note = app(MailToCommunicationNote::class)->bookAsCommunicationNote($item, $this->customer, $this->admin);
        $this->assertSame(1, $note->attachments()->count());

        $this->actingAs($this->admin)->get(route('communication-notes.distribute.dialog', $note))->assertOk()->assertSee('aufmass.pdf');
        $part = app(MailAttachmentDistributor::class)->parts(app(MailAttachmentDistributor::class)->noteSource($note))[0];

        $this->actingAs($this->admin)->post(route('communication-notes.distribute', $note), ['assignments' => [
            $part->key => ['target' => 'order:' . $this->order->sqid],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(1, Document::query()->withoutGlobalScopes()->where('documentable_id', $this->order->id)->count());

        $stranger = User::factory()->admin()->create(['organization_id' => Organization::factory()->create()->id]);
        $this->actingAs($stranger)->get(route('communication-notes.distribute.dialog', $note))->assertNotFound();
    }
}
