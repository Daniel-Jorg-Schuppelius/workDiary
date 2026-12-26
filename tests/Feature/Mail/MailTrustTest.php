<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Mail\{EmailConnection, MailTrustEvent, SenderBankFingerprint};
use App\Models\MailClient\MailAccount;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Billing\Sepa\PaymentProposalService;
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Mail\{MailAttachment, MailAttachmentStore, MailHeaders, MailIntakeService, ParsedMessage};
use App\Services\Mail\Trust\{OrganizationMailDomains, SenderBankFingerprints};
use App\Services\Privacy\SubjectData\MailTrustSection;
use App\Support\Crypto\BlindIndex;
use App\Support\SqidEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Echtheitsprüfung im Mail-Eingang (Feature 214, MVP-2059/2060): Urteil im
 * Inbox-Fall, gesperrte Anhänge bis zur Freigabe, Bankverbindungen je
 * Absender mit 30-Tage-Regel und Prüfvermerk, Zahlsperre, Mandantentrennung.
 * Erfundene Namen, Domains unter `.example`, IBANs aus den offiziellen Beispielen.
 */
final class MailTrustTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string MASTER_IBAN = 'DE89370400440532013000';

    private const string OTHER_IBAN = 'DE02120300000000202051';

    private User $admin;

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        OrganizationMailDomains::forget((int) $this->organization->id);
    }

    private function connection(?Organization $organization = null, bool $authenticated = true, bool $invoices = false): EmailConnection {
        $organization ??= $this->organization;

        return EmailConnection::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Eingang',
            'host' => 'imap.firma.example',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'eingang@firma.example',
            'password' => 'geheim',
            'folder' => 'INBOX',
            'active' => true,
            'einvoice_intake' => $invoices,
            'authserv_ids' => $authenticated ? 'mx.firma.example' : null,
        ]);
    }

    /** @param list<MailAttachment> $attachments */
    private function mail(string $from, string $body = 'Guten Tag.', array $attachments = [], bool $dmarcPass = true): ParsedMessage {
        $domain = substr($from, (int) strrpos($from, '@') + 1);

        return new ParsedMessage(
            messageId: '<trust-' . (++$this->sequence) . '@x>',
            uid: $this->sequence,
            fromEmail: $from,
            fromName: 'Absender',
            subject: 'Rechnung',
            body: $body,
            receivedAt: Carbon::now(),
            attachments: $attachments,
            headers: MailHeaders::fromPairs([
                ['authentication-results', 'mx.firma.example; dmarc=' . ($dmarcPass ? 'pass' : 'none') . ' header.from=' . $domain],
            ]),
        );
    }

    private function intake(EmailConnection $connection, ParsedMessage $message, ?Organization $organization = null): IntegrationInboxItem {
        app(MailIntakeService::class)->intake($organization ?? $this->organization, $connection, $message);

        return IntegrationInboxItem::query()->withoutGlobalScopes()->where('external_id', $message->messageId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function trust(IntegrationInboxItem $item): array {
        return (array) (($item->remote_snapshot ?? [])['trust'] ?? []);
    }

    private function supplier(string $email, ?string $iban = null, ?Organization $organization = null): Supplier {
        $organization ??= $this->organization;
        $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Baustoffe Kranich', 'email' => $email]);
        if ($iban !== null) {
            $supplier->bankAccounts()->create(['organization_id' => $organization->id, 'account_holder' => 'Baustoffe Kranich', 'iban' => $iban, 'is_primary' => true]);
        }
        OrganizationMailDomains::forget((int) $organization->id);

        return $supplier;
    }

    // ── Anhänge ─────────────────────────────────────────────────────────────

    public function test_disguised_attachment_is_blocked_until_released_and_journaled(): void {
        $item = $this->intake($this->connection(), $this->mail('versand@paket.example', attachments: [
            new MailAttachment('lieferschein.pdf', 'application/pdf', '%PDF-1.7 harmlos'),
            new MailAttachment('rechnung.pdf.exe', 'application/pdf', '%PDF-1.7 getarnt'),
        ]));

        $this->assertSame('red', $this->trust($item)['level']);
        $this->assertSame(['1'], $this->trust($item)['blocked_attachments']);
        $store = app(MailAttachmentStore::class);
        $this->assertSame([0], array_column($store->storedAttachments($item), 'index'));
        $this->assertCount(2, $store->storedAttachments($item, withBlocked: true));

        $sqid = app(SqidEncoder::class)->encode(IntegrationInboxItem::class, (int) $item->id);
        $this->actingAs($this->orgUser())
            ->post(route('admin.mail.inbox.release-attachment'), ['item' => $sqid, 'attachment' => '1'])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->post(route('admin.mail.inbox.release-attachment'), ['item' => $sqid, 'attachment' => '1'])
            ->assertRedirect();

        $item->refresh();
        $this->assertSame([0, 1], array_column($store->storedAttachments($item), 'index'));
        $this->assertSame('red', $this->trust($item)['level'], 'die Warnung bleibt sichtbar');
        $event = MailTrustEvent::query()->withoutGlobalScopes()->sole();
        $this->assertSame(MailTrustEvent::ATTACHMENT_RELEASED, $event->event);
        $this->assertSame((int) $this->admin->id, (int) $event->actor_user_id);
        $this->assertSame('1', data_get($event->payload, 'attachment'));
        $this->assertStringNotContainsString('rechnung', (string) json_encode($event->payload));
    }

    public function test_a_failing_check_still_blocks_dangerous_attachments(): void {
        // Fehler im Prüfweg: eine kaputte Einstellung lässt die Domainliste scheitern.
        $this->organization->forceFill(['settings' => ['einvoice' => ['contact_email' => ['kaputt']]]])->save();
        OrganizationMailDomains::forget((int) $this->organization->id);

        $item = $this->intake($this->connection(), $this->mail('versand@paket.example', attachments: [
            new MailAttachment('lieferschein.pdf', 'application/pdf', '%PDF-1.7 harmlos'),
            new MailAttachment('rechnung.js', 'text/plain', "WScript.Echo('x')"),
        ]));

        $this->assertSame(['check_failed'], $this->trust($item)['reasons']);
        $this->assertSame(['1'], $this->trust($item)['blocked_attachments']);
        $this->assertSame([0], array_column(app(MailAttachmentStore::class)->storedAttachments($item), 'index'));
    }

    public function test_blocked_attachment_does_not_reach_the_note(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'email' => 'einkauf@kunde.example']);
        $item = $this->intake($this->connection(), $this->mail('einkauf@kunde.example', attachments: [
            new MailAttachment('auftrag.pdf', 'application/pdf', '%PDF-1.7 auftrag'),
            new MailAttachment("auftrag\u{202E}fdp.exe", 'application/pdf', '%PDF-1.7 getarnt'),
        ]));

        $note = app(MailToCommunicationNote::class)->bookAsCommunicationNote($item, $customer, $this->admin);

        $this->assertCount(1, $note->attachments);
        $this->assertSame('red', $note->mailOrigin()?->trust?->level->value);
    }

    public function test_red_mail_is_not_taken_over_by_a_handler(): void {
        $connection = $this->connection(invoices: true);
        $message = $this->mail('rechnung@lieferant.example', attachments: [new MailAttachment('rechnung.pdf.scr', 'application/pdf', '%PDF-1.7')]);

        $this->assertSame('created', app(MailIntakeService::class)->intake($this->organization, $connection, $message));
        $this->assertSame(0, IncomingEInvoice::query()->withoutGlobalScopes()->count());
        $item = IntegrationInboxItem::query()->withoutGlobalScopes()->where('external_id', $message->messageId)->sole();
        $this->assertTrue((bool) ($item->remote_snapshot['invoice_mailbox'] ?? false));
    }

    public function test_bank_details_alone_do_not_stop_a_forwarded_invoice(): void {
        // Weitergeleitete Rechnung aus der eigenen Domain: Die IBAN im zitierten Text macht die Mail rot,
        // die Rechnung nimmt trotzdem ihren Weg — die Zahlsperre prüft die Bankverbindung.
        $connection = $this->connection(invoices: true);
        $message = $this->mail('buchhaltung@firma.example', 'WG: Rechnung. Bankverbindung: ' . self::OTHER_IBAN, [new MailAttachment('rechnung.pdf', 'application/pdf', '%PDF-1.7')]);

        $this->assertNotSame('created', app(MailIntakeService::class)->intake($this->organization, $connection, $message));
        $this->assertSame(1, IncomingEInvoice::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, IntegrationInboxItem::query()->withoutGlobalScopes()->where('external_id', $message->messageId)->count());
    }

    // ── Bankverbindungen ────────────────────────────────────────────────────

    public function test_new_iban_at_a_known_sender_is_red_and_the_master_iban_is_not(): void {
        $this->supplier('rechnung@lieferant.example', self::MASTER_IBAN);
        $connection = $this->connection();

        $changed = $this->intake($connection, $this->mail('rechnung@lieferant.example', 'Bitte zahlen Sie ab sofort auf DE02 1203 0000 0000 2020 51.'));
        $this->assertSame('red', $this->trust($changed)['level']);
        $this->assertContains('iban_changed', $this->trust($changed)['reasons']);
        $ibans = $changed->remote_snapshot['trust_ibans'];
        $this->assertSame([['fingerprint' => SenderBankFingerprints::fingerprint(self::OTHER_IBAN), 'last4' => '2051', 'state' => 'changed']], $ibans);
        $this->assertStringNotContainsString(self::OTHER_IBAN, (string) json_encode([$this->trust($changed), $ibans]));

        $master = $this->intake($connection, $this->mail('rechnung@lieferant.example', 'Unsere Bankverbindung: ' . self::MASTER_IBAN));
        $this->assertSame('green', $this->trust($master)['level']);
    }

    public function test_own_domain_with_a_foreign_iban_is_red(): void {
        $item = $this->intake($this->connection(), $this->mail('chef@firma.example', 'Bitte heute noch ' . self::OTHER_IBAN . ' anweisen.'));

        $this->assertSame('red', $this->trust($item)['level']);
        $this->assertContains('iban_own_domain', $this->trust($item)['reasons']);
        $this->assertSame(0, SenderBankFingerprint::query()->withoutGlobalScopes()->count());
    }

    public function test_first_iban_is_yellow_and_known_after_thirty_local_days(): void {
        $connection = $this->connection();
        $this->travelTo(Carbon::parse('2026-11-01 10:00:00'));
        $first = $this->intake($connection, $this->mail('buero@handwerk.example', 'IBAN ' . self::MASTER_IBAN));
        $this->assertSame('yellow', $this->trust($first)['level']);
        $this->assertSame(['iban_first'], $this->trust($first)['reasons']);

        $row = SenderBankFingerprint::query()->withoutGlobalScopes()->sole();
        $this->assertSame('3000', $row->iban_last4);
        $this->assertNotSame(self::MASTER_IBAN, $row->fingerprint);
        $this->assertFalse($row->is_change);
        $this->assertStringNotContainsString('handwerk', (string) $row->getRawOriginal('sender_email'), 'Adresse verschlüsselt');

        $this->travelTo(Carbon::parse('2026-11-30 10:00:00'));
        $this->assertContains('iban_first', $this->trust($this->intake($connection, $this->mail('buero@handwerk.example', 'IBAN ' . self::MASTER_IBAN)))['reasons']);

        $this->travelTo(Carbon::parse('2026-12-01 08:00:00'));
        $known = $this->intake($connection, $this->mail('buero@handwerk.example', 'IBAN ' . self::MASTER_IBAN));
        $this->assertSame('green', $this->trust($known)['level']);

        $changed = $this->intake($connection, $this->mail('buero@handwerk.example', 'Neue IBAN ' . self::OTHER_IBAN));
        $this->assertContains('iban_changed', $this->trust($changed)['reasons']);

        // Ein Wechsel wird nicht durch Warten bekannt, nur durch den Prüfvermerk.
        $this->travelTo(Carbon::parse('2027-02-01 08:00:00'));
        $this->assertContains('iban_changed', $this->trust($this->intake($connection, $this->mail('buero@handwerk.example', 'IBAN ' . self::OTHER_IBAN)))['reasons']);
    }

    public function test_unconfirmed_origin_records_no_fingerprint(): void {
        $this->intake($this->connection(authenticated: false), $this->mail('buero@handwerk.example', 'IBAN ' . self::MASTER_IBAN));
        $this->intake($this->connection(), $this->mail('buero@handwerk.example', 'IBAN ' . self::OTHER_IBAN, dmarcPass: false));

        $this->assertSame(0, SenderBankFingerprint::query()->withoutGlobalScopes()->count());
    }

    public function test_phone_verification_marks_the_iban_known(): void {
        $this->supplier('rechnung@lieferant.example', self::MASTER_IBAN);
        $connection = $this->connection();
        $item = $this->intake($connection, $this->mail('rechnung@lieferant.example', 'Neue IBAN ' . self::OTHER_IBAN));
        $sqid = app(SqidEncoder::class)->encode(IntegrationInboxItem::class, (int) $item->id);
        $print = (string) SenderBankFingerprints::fingerprint(self::OTHER_IBAN);

        $this->actingAs($this->orgUser())
            ->post(route('admin.mail.inbox.verify-bank-details'), ['item' => $sqid, 'fingerprint' => $print])
            ->assertForbidden();
        $this->actingAs($this->admin)
            ->post(route('admin.mail.inbox.verify-bank-details'), ['item' => $sqid, 'fingerprint' => $print])
            ->assertRedirect();

        $item->refresh();
        $this->assertSame('green', $this->trust($item)['level']);
        $this->assertSame('known', $item->remote_snapshot['trust_ibans'][0]['state']);
        $this->assertSame(MailTrustEvent::IBAN_VERIFIED, MailTrustEvent::query()->withoutGlobalScopes()->sole()->event);
        $this->assertSame('green', $this->trust($this->intake($connection, $this->mail('rechnung@lieferant.example', 'IBAN ' . self::OTHER_IBAN)))['level']);
    }

    // ── Mandantentrennung ───────────────────────────────────────────────────

    public function test_fingerprints_and_domains_of_other_organizations_never_count(): void {
        $other = Organization::factory()->create();
        $this->supplier('rechnung@baustoffe.example', null, $other);
        SenderBankFingerprint::query()->create([
            'organization_id' => $other->id,
            'sender_email' => 'buero@handwerk.example',
            'sender_email_hash' => (string) BlindIndex::ofEmail('buero@handwerk.example'),
            'fingerprint' => (string) SenderBankFingerprints::fingerprint(self::MASTER_IBAN),
            'key_id' => SenderBankFingerprints::keyId(),
            'iban_last4' => '3000',
            'first_seen_at' => now()->subDays(90),
            'verified_at' => now()->subDays(80),
        ]);
        $connection = $this->connection();

        $item = $this->intake($connection, $this->mail('buero@handwerk.example', 'Neue IBAN ' . self::OTHER_IBAN));
        $this->assertSame(['iban_first'], $this->trust($item)['reasons'], 'die Verbindung der anderen Organisation zählt hier nicht');

        $lookalike = $this->intake($connection, $this->mail('rechnung@baust0ffe.example'));
        $this->assertSame('green', $this->trust($lookalike)['level'], 'Domains der anderen Organisation sind hier unbekannt');
    }

    public function test_only_shared_mailboxes_make_a_domain_the_own_one(): void {
        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        MailAccount::factory()->personalOf($user)->create(['email_address' => 'erika@privatpost.example']);
        MailAccount::factory()->sharedBy($user)->create(['email_address' => 'team@firma-postfach.example']);
        OrganizationMailDomains::forget((int) $this->organization->id);

        $own = app(OrganizationMailDomains::class)->for($this->organization)['own'];
        $this->assertContains('firma-postfach.example', $own);
        $this->assertNotContains('privatpost.example', $own, 'Ein persönliches Konto macht den Anbieter nicht zur eigenen Domain.');
    }

    // ── Zahllauf ────────────────────────────────────────────────────────────

    public function test_payment_is_blocked_when_the_iban_contradicts_the_sender_history(): void {
        $supplier = $this->supplier('rechnung@lieferant.example');
        SenderBankFingerprint::query()->create([
            'organization_id' => $this->organization->id,
            'sender_email' => 'rechnung@lieferant.example',
            'sender_email_hash' => (string) BlindIndex::ofEmail('rechnung@lieferant.example'),
            'fingerprint' => (string) SenderBankFingerprints::fingerprint(self::MASTER_IBAN),
            'key_id' => SenderBankFingerprints::keyId(),
            'iban_last4' => '3000',
            'first_seen_at' => now()->subDays(40),
        ]);
        $proposals = app(PaymentProposalService::class);

        $this->assertTrue($proposals->ibanDiffersFromMaster($this->incoming('rechnung@lieferant.example', self::OTHER_IBAN, $supplier), $supplier));
        $this->assertFalse($proposals->ibanDiffersFromMaster($this->incoming('rechnung@lieferant.example', self::MASTER_IBAN, $supplier), $supplier));
        $this->assertFalse($proposals->ibanDiffersFromMaster($this->incoming('kollegin@firma.example', self::OTHER_IBAN, null), null), 'weitergeleitet von der eigenen Domain');
        $this->assertFalse($proposals->ibanDiffersFromMaster($this->incoming(null, self::OTHER_IBAN, null), null));

        // Eine neue Adresse oder ähnliche Domain hat noch keine Abdrücke: verglichen wird über den Lieferanten.
        $this->assertTrue($proposals->ibanDiffersFromMaster($this->incoming('buchhaltung@lieferant.example', self::OTHER_IBAN, $supplier), $supplier));
        $this->assertTrue($proposals->ibanDiffersFromMaster($this->incoming('rechnung@lieferant-zahlung.example', self::OTHER_IBAN, $supplier), $supplier));
        $this->assertFalse($proposals->ibanDiffersFromMaster($this->incoming('buchhaltung@lieferant.example', self::MASTER_IBAN, $supplier), $supplier));
    }

    private function incoming(?string $sender, string $iban, ?Supplier $supplier): IncomingEInvoice {
        $this->connection();
        $document = Document::factory()->create(['organization_id' => $this->organization->id, 'document_type' => DocumentType::Invoice]);

        return IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', uniqid('inv', true)),
            'source' => 'mail', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::Received,
            'invoice_number' => 'RE-' . uniqid(), 'seller_name' => 'Baustoffe Kranich', 'currency' => 'EUR', 'amount_gross' => '119.00',
            'supplier_id' => $supplier?->id, 'sender_email' => $sender, 'creditor_iban' => $iban,
        ]);
    }

    // ── Auskunft ────────────────────────────────────────────────────────────

    public function test_subject_access_lists_the_party_fingerprints_and_the_staff_actions(): void {
        $supplier = $this->supplier('rechnung@lieferant.example', self::MASTER_IBAN);
        $item = $this->intake($this->connection(), $this->mail('rechnung@lieferant.example', 'Neue IBAN ' . self::OTHER_IBAN));
        $other = Organization::factory()->create();
        SenderBankFingerprint::query()->create([
            'organization_id' => $other->id,
            'sender_email' => 'rechnung@lieferant.example',
            'sender_email_hash' => (string) BlindIndex::ofEmail('rechnung@lieferant.example'),
            'fingerprint' => str_repeat('a', 64),
            'key_id' => SenderBankFingerprints::keyId(),
            'iban_last4' => '9999',
            'first_seen_at' => now(),
        ]);
        $this->actingAs($this->admin)->post(route('admin.mail.inbox.verify-bank-details'), [
            'item' => app(SqidEncoder::class)->encode(IntegrationInboxItem::class, (int) $item->id),
            'fingerprint' => (string) SenderBankFingerprints::fingerprint(self::OTHER_IBAN),
        ])->assertRedirect();

        $party = (new MailTrustSection)->build($supplier);
        $this->assertSame(1, data_get($party, 'families.0.count'));
        $this->assertSame('2051', data_get($party, 'families.0.rows.0.1'));

        $staff = (new MailTrustSection)->build($this->admin);
        $this->assertSame(1, data_get($staff, 'families.0.count'));
        $this->assertSame('lieferant.example', data_get($staff, 'families.0.rows.0.2'));
    }
}
