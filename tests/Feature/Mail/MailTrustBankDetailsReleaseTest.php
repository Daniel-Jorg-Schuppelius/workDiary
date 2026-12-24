<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustBankDetailsReleaseTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Enums\Mail\MailTrustLevel;
use App\Enums\User\UserRole;
use App\Models\Audit\AuditLog;
use App\Models\Document\Document;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Mail\{EmailConnection, MailTrustEvent, SenderBankFingerprint};
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Invoicing\Mail\{IncomingInvoiceMailTrust, MailToIncomingInvoice};
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\{MailAttachment, MailHeaders, MailIntakeService, ParsedMessage};
use App\Services\Mail\Trust\{OrganizationMailDomains, SenderBankFingerprints};
use App\Support\SqidEncoder;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Telefonisch geprüfte Bankverbindung hebt die Zahlsperre (Feature 214,
 * MVP-2099): am Mail-Fall für alle Rechnungen derselben Mail mit dieser IBAN,
 * an der Rechnung für Rechnungen ohne Fall. Nur wenn die Bankverbindung der
 * einzige rote Grund ist. Erfundene Namen, Domains unter `.example`,
 * IBANs aus den offiziellen Beispielen.
 */
final class MailTrustBankDetailsReleaseTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string MASTER_IBAN = 'DE89370400440532013000';

    private const string OTHER_IBAN = 'DE02120300000000202051';

    private const string SENDER = 'rechnung@lieferant.example';

    private User $admin;

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        // Mit einer zweiten berechtigten Person: die Prüfung ersetzt die zweite Freigabe.
        $this->userWithRole(UserRole::Buchhaltung->value);
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Baustoffe Kranich', 'email' => self::SENDER]);
        $supplier->bankAccounts()->create(['organization_id' => $this->organization->id, 'account_holder' => 'Baustoffe Kranich', 'iban' => self::MASTER_IBAN, 'is_primary' => true]);
        OrganizationMailDomains::forget((int) $this->organization->id);
    }

    private function connection(bool $invoices): EmailConnection {
        return EmailConnection::query()->create([
            'organization_id' => $this->organization->id, 'name' => 'Eingang', 'host' => 'imap.firma.example', 'port' => 993,
            'encryption' => 'ssl', 'username' => 'eingang@firma.example', 'password' => 'geheim', 'folder' => 'INBOX',
            'active' => true, 'einvoice_intake' => $invoices, 'authserv_ids' => 'mx.firma.example',
        ]);
    }

    /** @param list<MailAttachment> $attachments */
    private function intake(EmailConnection $connection, array $attachments = []): IntegrationInboxItem {
        $message = $this->message($attachments);
        app(MailIntakeService::class)->intake($this->organization, $connection, $message);

        return IntegrationInboxItem::query()->where('external_id', $message->messageId)->sole();
    }

    /** @param list<MailAttachment> $attachments */
    private function message(array $attachments = []): ParsedMessage {
        return new ParsedMessage(
            messageId: '<bank-release-' . (++$this->sequence) . '@x>',
            uid: $this->sequence,
            fromEmail: self::SENDER,
            fromName: 'Baustoffe Kranich',
            subject: 'Rechnung',
            body: 'Bitte zahlen Sie ab sofort auf unsere neue IBAN ' . self::OTHER_IBAN,
            receivedAt: Carbon::now(),
            attachments: $attachments,
            headers: MailHeaders::fromPairs([['authentication-results', 'mx.firma.example; dmarc=pass header.from=lieferant.example']]),
        );
    }

    private static function pdf(string $number): string {
        $dompdf = new Dompdf;
        $dompdf->loadHtml('<!doctype html><html lang="de"><body><h1>Rechnung</h1><p>Rechnungsnummer: ' . $number . '</p><p>Rechnungsdatum: 02.11.2026</p><p>Gesamtbetrag 119,00 EUR</p><p>IBAN: DE02 1203 0000 0000 2020 51</p></body></html>');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** @param list<string> $reasons */
    private function invoice(string $number, array $reasons, ?string $reference, string $iban = self::OTHER_IBAN, ?Organization $organization = null): IncomingEInvoice {
        $organization ??= $this->organization;
        $document = Document::factory()->create(['organization_id' => $organization->id, 'document_type' => DocumentType::Invoice]);

        $invoice = IncomingEInvoice::query()->withoutGlobalScopes()->create([
            'organization_id' => $organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', $number),
            'source' => 'mail', 'source_reference' => $reference, 'sender_email' => self::SENDER, 'received_at' => now(),
            'status' => IncomingEInvoiceStatus::PaymentReleased, 'invoice_number' => $number, 'seller_name' => 'Baustoffe Kranich',
            'currency' => 'EUR', 'amount_gross' => '119.00', 'creditor_iban' => $iban,
        ]);
        $invoice->forceFill(IncomingInvoiceMailTrust::attributes(new MailTrustVerdict(MailTrustLevel::Red, $reasons), CarbonImmutable::now()->startOfSecond()))->save();
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice));

        return $invoice;
    }

    private function verifyOnTheCase(IntegrationInboxItem $item): void {
        $this->actingAs($this->admin)->post(route('admin.mail.inbox.verify-bank-details'), [
            'item' => app(SqidEncoder::class)->encode(IntegrationInboxItem::class, (int) $item->id),
            'fingerprint' => (string) SenderBankFingerprints::fingerprint(self::OTHER_IBAN),
        ])->assertSessionHas('success', __('mail_trust.flash.verified'));
    }

    // ── Am Mail-Fall ────────────────────────────────────────────────────────

    public function test_invoice_from_the_handler_has_no_case_and_is_verified_on_the_invoice(): void {
        app(MailIntakeService::class)->intake($this->organization, $this->connection(invoices: true), $this->message([new MailAttachment('rechnung.pdf', 'application/pdf', self::pdf('BK-100'))]));
        $this->assertSame(0, IntegrationInboxItem::query()->count(), 'Der Handler übernimmt ohne Fall.');
        $invoice = IncomingEInvoice::query()->sole();
        $this->assertContains('iban_changed', $invoice->mail_trust_reasons ?? []);
        $this->assertSame(self::OTHER_IBAN, $invoice->creditor_iban);
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice));

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.mail-trust.verify-iban', $invoice), ['version' => (string) IncomingInvoiceMailTrust::version($invoice)])
            ->assertSessionHas('success', __('mail_trust.invoice.flash.iban_verified'));

        $invoice->refresh();
        $this->assertFalse(IncomingInvoiceMailTrust::holds($invoice));
        $this->assertSame((int) $this->admin->id, (int) $invoice->mail_trust_released_user_id);
        $event = MailTrustEvent::query()->where('incoming_einvoice_id', $invoice->id)->where('event', MailTrustEvent::INVOICE_RELEASED)->sole();
        $this->assertSame(IncomingInvoiceMailTrust::VIA_IBAN_VERIFIED, ($event->payload ?? [])['via'] ?? null);
        $this->assertSame('2051', ($event->payload ?? [])['iban_last4'] ?? null);
        $this->assertSame(IncomingInvoiceMailTrust::VIA_IBAN_VERIFIED, (AuditLog::query()->where('event', 'incoming_einvoice.mail_trust_released')->sole()->changes ?? [])['via'] ?? null);
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $invoice->document))->assertOk()
            ->assertSee('data-mail-trust-via-iban', false)
            ->assertSee(__('journal.mail.iban.verified'));
    }

    public function test_verification_on_the_case_releases_the_invoice_taken_over_by_hand(): void {
        $item = $this->intake($this->connection(invoices: false), [new MailAttachment('rechnung.pdf', 'application/pdf', self::pdf('BK-200'))]);
        $this->assertSame(0, IncomingEInvoice::query()->count());
        app(MailToIncomingInvoice::class)->import($item, $this->admin);
        $invoice = IncomingEInvoice::query()->sole();
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice));

        $this->verifyOnTheCase($item->refresh());

        $this->assertFalse(IncomingInvoiceMailTrust::holds($invoice->refresh()));
        $event = MailTrustEvent::query()->where('incoming_einvoice_id', $invoice->id)->where('event', MailTrustEvent::INVOICE_RELEASED)->sole();
        $this->assertSame(IncomingInvoiceMailTrust::VIA_IBAN_VERIFIED, ($event->payload ?? [])['via'] ?? null);
        $this->assertSame((int) $item->id, (int) $event->integration_inbox_item_id);
    }

    public function test_verification_on_the_case_releases_only_what_the_bank_details_explain(): void {
        $item = $this->intake($this->connection(invoices: false));
        $messageId = (string) $item->external_id;
        $bare = (string) ParsedMessage::bareMessageId($messageId);

        $bracketed = $this->invoice('BK-301', ['iban_changed'], $messageId);
        $plain = $this->invoice('BK-302', ['iban_changed'], $bare);
        $otherReason = $this->invoice('BK-303', ['iban_changed', 'lookalike_party_domain'], $messageId);
        $otherIban = $this->invoice('BK-304', ['iban_changed'], $messageId, 'DE75512108001245126199');
        $otherMail = $this->invoice('BK-305', ['iban_changed'], '<andere-mail@x>');
        $foreign = $this->invoice('BK-306', ['iban_changed'], $messageId, organization: Organization::factory()->create());

        $this->verifyOnTheCase($item);

        $this->assertFalse(IncomingInvoiceMailTrust::holds($bracketed->refresh()));
        $this->assertFalse(IncomingInvoiceMailTrust::holds($plain->refresh()), 'Die Message-ID zählt in beiden Schreibweisen.');
        $this->assertTrue(IncomingInvoiceMailTrust::holds($otherReason->refresh()), 'Ein weiterer roter Grund bleibt.');
        $this->assertTrue(IncomingInvoiceMailTrust::holds($otherIban->refresh()), 'Geprüft ist nur diese IBAN.');
        $this->assertTrue(IncomingInvoiceMailTrust::holds($otherMail->refresh()));
        $this->assertTrue(IncomingInvoiceMailTrust::holds(IncomingEInvoice::query()->withoutGlobalScopes()->findOrFail($foreign->id)));
        $this->assertSame(2, MailTrustEvent::query()->where('event', MailTrustEvent::INVOICE_RELEASED)->count());
    }

    // ── An der Rechnung ─────────────────────────────────────────────────────

    public function test_verification_on_the_invoice_marks_the_iban_known_and_releases_the_mail(): void {
        $invoice = $this->invoice('BK-400', ['iban_changed'], '<rechnung-ohne-fall@x>');
        $sibling = $this->invoice('BK-401', ['iban_changed'], 'rechnung-ohne-fall@x');
        $version = (string) IncomingInvoiceMailTrust::version($invoice);
        $route = route('finance.incoming-invoices.mail-trust.verify-iban', $invoice);

        $this->actingAs($this->orgUser())->post($route, ['version' => $version])->assertForbidden();
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $invoice->document))->assertOk()
            ->assertSee('data-mail-trust-verify-iban', false)
            ->assertSee(__('mail_trust.invoice.verify_action'));
        $this->actingAs($this->admin)->post($route, ['version' => str_repeat('0', 64)])->assertSessionHas('error', __('mail_trust.invoice.flash.stale'));
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice->refresh()));

        $this->actingAs($this->admin)->post($route, ['version' => $version])->assertSessionHas('success', __('mail_trust.invoice.flash.iban_verified'));

        $this->assertFalse(IncomingInvoiceMailTrust::holds($invoice->refresh()));
        $this->assertFalse(IncomingInvoiceMailTrust::holds($sibling->refresh()), 'Die übrigen Rechnungen derselben Mail mit dieser IBAN folgen.');
        $print = SenderBankFingerprint::query()->where('fingerprint', (string) SenderBankFingerprints::fingerprint(self::OTHER_IBAN))->sole();
        $this->assertSame((int) $this->admin->id, (int) $print->verified_user_id);
        $this->assertSame(self::SENDER, $print->sender_email);
        $this->assertSame(1, MailTrustEvent::query()->where('event', MailTrustEvent::IBAN_VERIFIED)->count());
        $this->assertSame(2, MailTrustEvent::query()->where('event', MailTrustEvent::INVOICE_RELEASED)->count());
    }

    public function test_verification_on_the_invoice_needs_the_bank_details_to_be_the_only_red_reason(): void {
        $ownDomain = $this->invoice('BK-500', ['iban_own_domain'], '<eigene-domain@x>');
        $mixed = $this->invoice('BK-501', ['iban_changed', 'lookalike_party_domain'], '<gemischt@x>');

        foreach ([$ownDomain, $mixed] as $invoice) {
            $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $invoice->document))->assertOk()
                ->assertDontSee('data-mail-trust-verify-iban', false);
            $this->actingAs($this->admin)->post(route('finance.incoming-invoices.mail-trust.verify-iban', $invoice), ['version' => (string) IncomingInvoiceMailTrust::version($invoice)])
                ->assertSessionHas('error', __('mail_trust.invoice.flash.not_verifiable'));
            $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice->refresh()));
        }
        $this->assertSame(0, SenderBankFingerprint::query()->whereNotNull('verified_at')->count());
    }

    public function test_verification_on_the_invoice_stays_in_the_own_organization(): void {
        $foreign = $this->invoice('BK-600', ['iban_changed'], '<fremd@x>', organization: Organization::factory()->create());

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.mail-trust.verify-iban', $foreign), ['version' => (string) IncomingInvoiceMailTrust::version($foreign)])
            ->assertNotFound();
        $this->assertTrue(IncomingInvoiceMailTrust::holds(IncomingEInvoice::query()->withoutGlobalScopes()->findOrFail($foreign->id)));
    }
}
