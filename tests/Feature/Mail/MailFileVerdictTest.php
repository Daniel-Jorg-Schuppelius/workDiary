<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFileVerdictTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Enums\Mail\MailTrustLevel;
use App\Models\Audit\AuditLog;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Mail\{EmailConnection, MailFileVerdict, MailTrustEvent};
use App\Models\Platform\{Organization, User};
use App\Services\Invoicing\Mail\IncomingInvoiceMailTrust;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\{MailAttachment, MailHeaders, MailIntakeService, ParsedMessage};
use App\Services\Mail\Trust\{MailFileVerdicts, OrganizationMailDomains};
use App\Support\CarbonFmt;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Urteil je Datei-Hash (Feature 214, MVP-2100): Wer eine Datei aus einer
 * geprüften Mail später ohne Mail hochlädt, bekommt das Urteil mit, aber
 * keine Freigabe. Erfundene Namen, Domains unter `.example`.
 */
final class MailFileVerdictTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        OrganizationMailDomains::forget((int) $this->organization->id);
    }

    private function connection(): EmailConnection {
        return EmailConnection::query()->create([
            'organization_id' => $this->organization->id, 'name' => 'Rechnungen', 'host' => 'imap.firma.example', 'port' => 993,
            'encryption' => 'ssl', 'username' => 'eingang@firma.example', 'password' => 'geheim', 'folder' => 'INBOX',
            'active' => true, 'einvoice_intake' => true, 'authserv_ids' => 'mx.firma.example',
        ]);
    }

    private function mail(string $from, string $pdf, bool $dmarcPass, string $body = 'Rechnung anbei.'): ParsedMessage {
        $domain = substr($from, (int) strrpos($from, '@') + 1);

        return new ParsedMessage(
            messageId: '<file-verdict-' . (++$this->sequence) . '@x>',
            uid: $this->sequence,
            fromEmail: $from,
            fromName: 'Absender',
            subject: 'Rechnung',
            body: $body,
            receivedAt: Carbon::now(),
            attachments: [new MailAttachment('rechnung.pdf', 'application/pdf', $pdf)],
            headers: MailHeaders::fromPairs([
                ['authentication-results', 'mx.firma.example; dmarc=' . ($dmarcPass ? 'pass' : 'none') . ' header.from=' . $domain],
            ]),
        );
    }

    private static function pdf(string $number): string {
        $dompdf = new Dompdf;
        $dompdf->loadHtml('<!doctype html><html lang="de"><body><h1>Rechnung</h1><p>Rechnungsnummer: ' . $number . '</p><p>Rechnungsdatum: 02.11.2026</p><p>Gesamtbetrag 119,00 EUR</p></body></html>');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** Rote Mail, die der Handler nicht übernimmt: eigene Domain von fremdem Server. */
    private function redCase(string $pdf): IntegrationInboxItem {
        $message = $this->mail('chef@firma.example', $pdf, dmarcPass: false);
        app(MailIntakeService::class)->intake($this->organization, $this->connection(), $message);
        $this->assertSame(0, IncomingEInvoice::query()->count());

        return IntegrationInboxItem::query()->where('external_id', $message->messageId)->sole();
    }

    public function test_upload_of_a_file_from_a_red_mail_inherits_the_verdict_but_no_release(): void {
        $pdf = self::pdf('VD-100');
        $item = $this->redCase($pdf);
        $verdict = MailFileVerdict::query()->sole();
        $this->assertSame(hash('sha256', $pdf), $verdict->sha256);
        $this->assertSame(MailTrustLevel::Red, $verdict->level);
        $this->assertContains('own_domain_foreign_server', $verdict->reasons ?? []);
        $this->assertSame((int) $item->id, (int) $verdict->integration_inbox_item_id);
        $this->assertNull($verdict->incoming_einvoice_id);

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), [
            'file' => UploadedFile::fake()->createWithContent('rechnung.pdf', $pdf),
        ])->assertRedirect()->assertSessionHas('warning', __('mail_trust.invoice.flash.inherited', [
            'date' => CarbonFmt::orgTz($verdict->checked_at)->isoFormat('L LT'),
            'level' => MailTrustLevel::Red->label(),
        ]));

        $incoming = IncomingEInvoice::query()->sole();
        $this->assertSame('upload', $incoming->source);
        $this->assertSame(MailTrustLevel::Red, $incoming->mail_trust_level);
        $this->assertSame($verdict->reasons, $incoming->mail_trust_reasons);
        $this->assertSame($verdict->checked_at->getTimestamp(), $incoming->mail_trust_checked_at?->getTimestamp());
        $this->assertTrue(IncomingInvoiceMailTrust::holds($incoming));
        $this->assertNull($incoming->mail_trust_release_hash);
        $event = MailTrustEvent::query()->where('event', MailTrustEvent::VERDICT_INHERITED)->sole();
        $this->assertSame((int) $incoming->id, (int) $event->incoming_einvoice_id);
        $this->assertSame((int) $item->id, (int) $event->integration_inbox_item_id);
        $this->assertTrue(AuditLog::query()->where('event', 'incoming_einvoice.mail_trust_inherited')->where('auditable_id', $incoming->id)->exists());
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $incoming->document))->assertOk()
            ->assertSee('data-mail-trust-inherited', false)
            ->assertSee(__('journal.mail.invoice.verdict_inherited'));
    }

    public function test_upload_of_an_unknown_file_has_no_verdict(): void {
        $this->redCase(self::pdf('VD-200'));

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), [
            'file' => UploadedFile::fake()->createWithContent('andere.pdf', self::pdf('VD-201')),
        ])->assertRedirect()->assertSessionMissing('warning');

        $this->assertNull(IncomingEInvoice::query()->sole()->mail_trust_level);
        $this->assertSame(0, MailTrustEvent::query()->where('event', MailTrustEvent::VERDICT_INHERITED)->count());
    }

    public function test_several_uploads_report_how_many_inherited(): void {
        $pdf = self::pdf('VD-300');
        $this->redCase($pdf);

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), [
            'files' => [
                UploadedFile::fake()->createWithContent('rechnung.pdf', $pdf),
                UploadedFile::fake()->createWithContent('andere.pdf', self::pdf('VD-301')),
            ],
        ])->assertRedirect();

        $this->assertStringContainsString(__('mail_trust.invoice.flash.inherited_count', ['count' => 1]), (string) session('success'));
        $this->assertSame(1, IncomingEInvoice::query()->whereNotNull('mail_trust_level')->count());
    }

    public function test_the_handler_records_the_verdict_with_its_invoice(): void {
        $pdf = self::pdf('VD-400');
        // Eigene Domain mit fremder IBAN: rot, aber der Handler übernimmt.
        app(MailIntakeService::class)->intake($this->organization, $this->connection(), $this->mail('buchhaltung@firma.example', $pdf, dmarcPass: true, body: 'Bitte zahlen auf DE02120300000000202051'));

        $invoice = IncomingEInvoice::query()->sole();
        $verdict = MailFileVerdict::query()->where('sha256', hash('sha256', $pdf))->sole();
        $this->assertSame(MailTrustLevel::Red, $verdict->level);
        $this->assertSame((int) $invoice->id, (int) $verdict->incoming_einvoice_id);
    }

    public function test_the_worse_verdict_wins_and_stays(): void {
        $verdicts = app(MailFileVerdicts::class);
        $hash = hash('sha256', 'datei');
        $id = (int) $this->organization->id;

        $verdicts->record($id, $hash, new MailTrustVerdict(MailTrustLevel::Yellow, ['similar_party_domain']), Carbon::parse('2026-12-01 10:00:00'));
        $verdicts->record($id, $hash, new MailTrustVerdict(MailTrustLevel::Red, ['attachment_disguised']), Carbon::parse('2026-12-02 10:00:00'));
        $verdicts->record($id, $hash, new MailTrustVerdict(MailTrustLevel::Yellow, ['reply_to_differs']), Carbon::parse('2026-12-03 10:00:00'));

        $row = $verdicts->for($id, $hash);
        $this->assertNotNull($row);
        $this->assertSame(MailTrustLevel::Red, $row->level);
        $this->assertSame(['attachment_disguised'], $row->reasons);
        $this->assertSame('2026-12-02 10:00:00', $row->checked_at->format('Y-m-d H:i:s'));

        // Eine Stufe aus unbekanntem Grund wird nie besser als der Grund.
        $verdicts->record($id, hash('sha256', 'andere'), new MailTrustVerdict(MailTrustLevel::Green, ['attachment_executable']), Carbon::now());
        $this->assertSame(MailTrustLevel::Red, $verdicts->for($id, hash('sha256', 'andere'))?->level);

        $other = Organization::factory()->create();
        $this->assertNull($verdicts->for((int) $other->id, $hash), 'Das Urteil gilt nur in der eigenen Organisation.');
        $this->assertSame(2, MailFileVerdict::query()->withoutGlobalScopes()->count());
    }
}
