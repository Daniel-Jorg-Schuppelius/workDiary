<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceMailTrustTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Document\DocumentType;
use App\Enums\Finance\PaymentRunStatus;
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Enums\Mail\MailTrustLevel;
use App\Enums\User\UserRole;
use App\Models\Audit\AuditLog;
use App\Models\Document\Document;
use App\Models\Finance\BankAccount;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Mail\{EmailConnection, MailTrustEvent};
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Billing\Sepa\{PaymentProposalService, PaymentRunService};
use App\Services\Document\DocumentService;
use App\Services\Invoicing\EInvoice\{IncomingEInvoiceService, IncomingInvoiceParties};
use App\Services\Invoicing\Mail\{IncomingInvoiceMailTrust, MailToIncomingInvoice};
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\{MailAttachment, MailHeaders, MailIntakeService, ParsedMessage};
use App\Services\Mail\Trust\OrganizationMailDomains;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Echtheitsurteil der Herkunfts-Mail an der Eingangsrechnung (Feature 214,
 * MVP-2096): jeder Entstehungsweg trägt es, Rot hält Vorschlag, Freigabe und
 * Ausführung des Zahllaufs an, bis jemand mit Zahlungsfreigabe diese Fassung
 * freigibt. Erfundene Namen, Domains unter `.example`, Beispiel-IBANs.
 */
final class IncomingInvoiceMailTrustTest extends TestCase {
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

    private function connection(): EmailConnection {
        return EmailConnection::query()->create([
            'organization_id' => $this->organization->id, 'name' => 'Rechnungen', 'host' => 'imap.firma.example', 'port' => 993,
            'encryption' => 'ssl', 'username' => 'eingang@firma.example', 'password' => 'geheim', 'folder' => 'INBOX',
            'active' => true, 'einvoice_intake' => true, 'authserv_ids' => 'mx.firma.example',
        ]);
    }

    private function mail(string $from, string $body, bool $dmarcPass = true): ParsedMessage {
        $domain = substr($from, (int) strrpos($from, '@') + 1);

        return new ParsedMessage(
            messageId: '<invoice-trust-' . (++$this->sequence) . '@x>',
            uid: $this->sequence,
            fromEmail: $from,
            fromName: 'Absender',
            subject: 'Rechnung',
            body: $body,
            receivedAt: Carbon::now(),
            attachments: [new MailAttachment('rechnung.pdf', 'application/pdf', self::pdf('RE-' . $this->sequence))],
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

    /** Zahlbereite Rechnung mit Stammdaten-IBAN, ohne Urteil. */
    private function payable(string $number, ?Organization $organization = null): IncomingEInvoice {
        $organization ??= $this->organization;
        $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Malerbetrieb Pinsel']);
        $supplier->bankAccounts()->create(['organization_id' => $organization->id, 'account_holder' => 'Malerbetrieb Pinsel', 'iban' => self::MASTER_IBAN, 'is_primary' => true]);
        $document = Document::factory()->create(['organization_id' => $organization->id, 'document_type' => DocumentType::Invoice]);

        return IncomingEInvoice::query()->withoutGlobalScopes()->create([
            'organization_id' => $organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', $number),
            'source' => 'mail', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::PaymentReleased,
            'invoice_number' => $number, 'seller_name' => 'Malerbetrieb Pinsel', 'supplier_id' => $supplier->id,
            'issue_date' => CarbonImmutable::today()->subDays(3)->toDateString(), 'due_date' => CarbonImmutable::today()->addDays(27)->toDateString(),
            'currency' => 'EUR', 'amount_gross' => '119.00', 'creditor_iban' => self::MASTER_IBAN,
        ]);
    }

    /** @param list<string> $reasons */
    private static function judge(IncomingEInvoice $invoice, MailTrustLevel $level, array $reasons, ?CarbonImmutable $at = null): IncomingEInvoice {
        $invoice->forceFill(IncomingInvoiceMailTrust::attributes(new MailTrustVerdict($level, $reasons), $at ?? CarbonImmutable::now()->startOfSecond()))->save();

        return $invoice->refresh();
    }

    private function account(): BankAccount {
        return BankAccount::factory()->create(['organization_id' => $this->organization->id, 'iban' => 'DE75512108001245126199', 'is_active' => true]);
    }

    // ── Entstehungswege ─────────────────────────────────────────────────────

    public function test_invoice_from_the_mail_handler_carries_the_red_verdict(): void {
        // Eigene Domain mit fremder IBAN: rot, aber Bankgründe halten den Handler nicht an.
        app(MailIntakeService::class)->intake($this->organization, $this->connection(), $this->mail('buchhaltung@firma.example', 'Bitte zahlen auf ' . self::OTHER_IBAN));

        $invoice = IncomingEInvoice::query()->sole();
        $this->assertSame(MailTrustLevel::Red, $invoice->mail_trust_level);
        $this->assertContains('iban_own_domain', $invoice->mail_trust_reasons ?? []);
        $this->assertNotNull($invoice->mail_trust_checked_at);
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice));
        $this->assertSame('mail_trust_red', app(PaymentProposalService::class)->paymentHold($invoice));
    }

    public function test_invoice_taken_over_by_hand_from_the_inbox_carries_the_verdict(): void {
        // Eigene Domain von fremdem Server: der Handler übernimmt nicht, die Rechnung entsteht von Hand.
        $message = $this->mail('chef@firma.example', 'Rechnung anbei.', dmarcPass: false);
        app(MailIntakeService::class)->intake($this->organization, $this->connection(), $message);
        $this->assertSame(0, IncomingEInvoice::query()->count());
        $item = IntegrationInboxItem::query()->where('external_id', $message->messageId)->sole();

        app(MailToIncomingInvoice::class)->import($item, $this->admin);

        $invoice = IncomingEInvoice::query()->sole();
        $this->assertSame(MailTrustLevel::Red, $invoice->mail_trust_level);
        $this->assertContains('own_domain_foreign_server', $invoice->mail_trust_reasons ?? []);
        $this->assertSame($item->created_at?->getTimestamp(), $invoice->mail_trust_checked_at?->getTimestamp());
        $this->assertSame('mail_trust_red', app(PaymentProposalService::class)->paymentHold($invoice));
    }

    public function test_part_of_a_bundle_inherits_verdict_and_release(): void {
        $pdf = self::pdf('SP-1');
        $document = app(DocumentService::class)->createFromContents(null, $this->admin, ['title' => 'Sammel', 'document_type' => DocumentType::Invoice->value], $pdf, 'sammel.pdf', 'application/pdf');
        $container = IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', 'bundle'),
            'source' => 'mail', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::Received,
        ]);
        self::judge($container, MailTrustLevel::Red, ['lookalike_party_domain']);
        $service = app(IncomingEInvoiceService::class);

        $part = $service->storePart($this->admin, $container, $pdf, $service->analyzePart($this->admin, $pdf, 'teil-1.pdf'), 'teil-1.pdf', 1, 1)['incoming'];

        $this->assertNotNull($part);
        $this->assertSame(MailTrustLevel::Red, $part->mail_trust_level);
        $this->assertSame(['lookalike_party_domain'], $part->mail_trust_reasons);
        $this->assertSame(IncomingInvoiceMailTrust::version($container), IncomingInvoiceMailTrust::version($part));
        $this->assertTrue(IncomingInvoiceMailTrust::holds($part));
    }

    public function test_uploaded_invoice_has_no_verdict_and_no_hold(): void {
        $invoice = $this->payable('UP-1');

        $this->assertNull($invoice->mail_trust_level);
        $this->assertNull(app(PaymentProposalService::class)->paymentHold($invoice));
        $this->assertNull(app(PaymentProposalService::class)->proposalFor($invoice)['blocked']);
    }

    // ── Zahllauf ────────────────────────────────────────────────────────────

    public function test_red_blocks_proposal_run_and_release_until_released(): void {
        $invoice = self::judge($this->payable('MP-4711'), MailTrustLevel::Red, ['lookalike_party_domain']);
        $proposals = app(PaymentProposalService::class);
        $runs = app(PaymentRunService::class);
        $account = $this->account();

        $this->assertSame('mail_trust_red', $proposals->proposalFor($invoice)['blocked']);
        $this->actingAs($this->admin)->get(route('finance.payment-runs.proposals'))->assertOk()
            ->assertSee(__('sepa.blocked.mail_trust_red'))
            ->assertSee(route('finance.incoming-invoices.show', $invoice->document), false);
        try {
            $runs->createFromProposals($account, $this->admin, [$invoice->id]);
            $refused = false;
        } catch (\RuntimeException $e) {
            $refused = str_contains($e->getMessage(), (string) __('sepa.blocked.mail_trust_red'));
        }
        $this->assertTrue($refused, 'Rot kommt nicht in den Lauf; ein Lauf ohne Position entsteht nicht.');

        // Urteil nach dem Zusammenstellen: die Freigabe des Laufs prüft erneut.
        $clean = $this->payable('MP-4712');
        $run = $runs->createFromProposals($account, $this->admin, [$clean->id]);
        $this->assertSame(1, $run->items()->count());
        self::judge($clean, MailTrustLevel::Red, ['iban_changed']);
        $this->assertSame(['mail_trust_red'], array_column($runs->holds($run), 'hold'));
        try {
            $runs->release($run->refresh(), $this->admin);
            $this->fail('Die Freigabe hätte am roten Urteil scheitern müssen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('sepa.error.position_held', ['number' => 'MP-4712', 'reason' => __('sepa.blocked.mail_trust_red')]), $e->getMessage());
        }

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.mail-trust.release', $clean), [
            'version' => IncomingInvoiceMailTrust::version($clean), 'note' => 'Lieferant telefonisch bestätigt.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertFalse(IncomingInvoiceMailTrust::holds($clean->refresh()));
        $this->assertSame([], $runs->holds($run));
        $this->assertSame(PaymentRunStatus::Released, $runs->release($run->refresh(), $this->admin)->status);
    }

    public function test_execution_checks_a_verdict_that_arrives_after_release(): void {
        $runs = app(PaymentRunService::class);
        $invoice = $this->payable('MP-5000');
        $run = $runs->release($runs->createFromProposals($this->account(), $this->admin, [$invoice->id]), $this->admin);

        self::judge($invoice, MailTrustLevel::Red, ['lookalike_party_domain']);

        try {
            $runs->export($run->refresh(), $this->admin);
            $this->fail('Die Ausführung hätte am roten Urteil scheitern müssen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('sepa.error.position_held_released', ['number' => 'MP-5000', 'reason' => __('sepa.blocked.mail_trust_red')]), $e->getMessage());
        }
        $this->assertNull($run->refresh()->exported_at);
        $this->actingAs($this->admin)->get(route('finance.payment-runs.show', $run))->assertOk()->assertSee(__('sepa.blocked.mail_trust_red'));
    }

    public function test_yellow_is_only_a_hint(): void {
        $invoice = self::judge($this->payable('MP-6000'), MailTrustLevel::Yellow, ['iban_first']);

        $this->assertFalse(IncomingInvoiceMailTrust::holds($invoice));
        $this->assertNull(app(PaymentProposalService::class)->proposalFor($invoice)['blocked']);
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $invoice->document))->assertOk()
            ->assertSee('data-incoming-mail-trust="yellow"', false)
            ->assertSee(__('mail_trust.invoice.yellow_hint'))
            ->assertDontSee(__('mail_trust.invoice.release_action'));
    }

    // ── Freigabe ────────────────────────────────────────────────────────────

    public function test_release_is_journaled_audited_and_bound_to_the_verdict_version(): void {
        $invoice = self::judge($this->payable('MP-7000'), MailTrustLevel::Red, ['lookalike_party_domain']);
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $invoice->document))->assertOk()
            ->assertSee(__('mail_trust.invoice.held'))->assertSee(__('mail_trust.invoice.release_action'));

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.mail-trust.release', $invoice), [
            'version' => str_repeat('0', 64), 'note' => 'Veraltet.',
        ])->assertSessionHas('error', __('mail_trust.invoice.flash.stale'));
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice->refresh()));

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.mail-trust.release', $invoice), [
            'version' => IncomingInvoiceMailTrust::version($invoice), 'note' => 'Rückruf unter bekannter Nummer.',
        ])->assertSessionHas('success', __('mail_trust.invoice.flash.released'));

        $invoice->refresh();
        $this->assertSame((int) $this->admin->id, (int) $invoice->mail_trust_released_user_id);
        $this->assertNotNull($invoice->mail_trust_released_at);
        $event = MailTrustEvent::query()->where('incoming_einvoice_id', $invoice->id)->sole();
        $this->assertSame(MailTrustEvent::INVOICE_RELEASED, $event->event);
        $this->assertSame((int) $this->admin->id, (int) $event->actor_user_id);
        $this->assertSame('Rückruf unter bekannter Nummer.', ($event->payload ?? [])['note'] ?? null);
        $this->assertTrue(AuditLog::query()->where('event', 'incoming_einvoice.mail_trust_released')->exists());
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $invoice->document))->assertOk()
            ->assertSee(__('mail_trust.invoice.released_hint'))->assertSee(__('journal.mail.invoice.released'));

        // Eine neue Prüfung mit anderem Ergebnis sperrt wieder.
        self::judge($invoice, MailTrustLevel::Red, ['lookalike_party_domain', 'reply_to_differs'], CarbonImmutable::now()->addMinute()->startOfSecond());
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice->refresh()));
    }

    public function test_release_is_bound_to_the_payee_iban(): void {
        $invoice = self::judge($this->payable('MP-7100'), MailTrustLevel::Red, ['lookalike_party_domain']);
        $this->assertSame(IncomingInvoiceMailTrust::RELEASED, app(IncomingInvoiceMailTrust::class)->release($invoice, $this->admin, (string) IncomingInvoiceMailTrust::version($invoice), 'Rückruf unter bekannter Nummer.'));
        $this->assertFalse(IncomingInvoiceMailTrust::holds($invoice->refresh()));

        // Gleiche IBAN anders geschrieben bleibt freigegeben, ein anderer Zahlungsempfänger nicht (Sicherheitsprüfung Welle 4).
        $invoice->forceFill(['creditor_iban' => 'de89 3704 0044 0532 0130 00'])->save();
        $this->assertFalse(IncomingInvoiceMailTrust::holds($invoice->refresh()));
        $invoice->forceFill(['creditor_iban' => self::OTHER_IBAN])->save();
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice->refresh()));
    }

    public function test_new_party_from_a_red_invoice_takes_neither_address_nor_iban(): void {
        $invoice = self::judge($this->payable('MP-7200'), MailTrustLevel::Red, ['lookalike_party_domain']);
        $invoice->forceFill(['sender_email' => 'rechnung@pinsel-maler.example', 'creditor_iban' => self::OTHER_IBAN])->save();
        $parties = app(IncomingInvoiceParties::class);

        // Sicherheitsprüfung Welle 4: Sonst wäre die Domain des Absenders Partei-Domain und seine IBAN Stamm-IBAN.
        $fields = $parties->fieldsOf($invoice->refresh(), forNewParty: true);
        $this->assertNull($fields['email']);
        $this->assertNull($fields['iban']);
        $this->assertSame('rechnung@pinsel-maler.example', $parties->fieldsOf($invoice)['email'], 'Suche und Dublettenwarnung lesen die Adresse weiter.');

        $created = $parties->createFromIncoming($invoice);
        $this->assertNull($created->email);
        $this->assertSame(0, $created->bankAccounts()->count());

        app(IncomingInvoiceMailTrust::class)->release($invoice, $this->admin, (string) IncomingInvoiceMailTrust::version($invoice), 'Rückruf unter bekannter Nummer.');
        $this->assertSame(self::OTHER_IBAN, $parties->fieldsOf($invoice->refresh(), forNewParty: true)['iban']);
    }

    public function test_release_needs_the_payment_release_right_and_the_own_organization(): void {
        $invoice = self::judge($this->payable('MP-8000'), MailTrustLevel::Red, ['lookalike_party_domain']);
        $this->actingAs($this->orgUser())->post(route('finance.incoming-invoices.mail-trust.release', $invoice), [
            'version' => IncomingInvoiceMailTrust::version($invoice), 'note' => 'Ohne Recht.',
        ])->assertForbidden();
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice->refresh()));

        $foreign = self::judge($this->payable('FREMD-4242', Organization::factory()->create()), MailTrustLevel::Red, ['lookalike_party_domain']);
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.mail-trust.release', $foreign), [
            'version' => IncomingInvoiceMailTrust::version($foreign), 'note' => 'Fremd.',
        ])->assertNotFound();
        $this->assertTrue(IncomingInvoiceMailTrust::holds($foreign->refresh()));
        $this->assertSame(0, MailTrustEvent::query()->withoutGlobalScopes()->count());
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.index'))->assertOk()->assertDontSee('FREMD-4242');
    }

    // ── Vier Augen (MVP-2098) ───────────────────────────────────────────────

    public function test_release_needs_a_second_person_when_there_is_one(): void {
        $accountant = $this->userWithRole(UserRole::Buchhaltung->value, attributes: ['name' => 'Berta Beleg']);
        $invoice = self::judge($this->payable('MP-9000'), MailTrustLevel::Red, ['lookalike_party_domain']);
        $version = (string) IncomingInvoiceMailTrust::version($invoice);
        $show = route('finance.incoming-invoices.show', $invoice->document);

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.mail-trust.release', $invoice), ['version' => $version, 'note' => 'Rückruf unter bekannter Nummer.'])
            ->assertSessionHas('success', __('mail_trust.invoice.flash.first_released'));
        $invoice->refresh();
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice), 'Die erste Freigabe hebt die Sperre nicht.');
        $this->assertSame((int) $this->admin->id, IncomingInvoiceMailTrust::firstReleaser($invoice));
        $this->assertSame('mail_trust_red', app(PaymentProposalService::class)->paymentHold($invoice));
        $this->assertSame(MailTrustEvent::INVOICE_FIRST_RELEASED, MailTrustEvent::query()->where('incoming_einvoice_id', $invoice->id)->sole()->event);
        $this->assertTrue(AuditLog::query()->where('event', 'incoming_einvoice.mail_trust_first_released')->exists());

        // Die erste Person sieht den Stand, aber kein Formular mehr.
        $this->actingAs($this->admin)->get($show)->assertOk()
            ->assertSee(__('mail_trust.invoice.awaiting_second_self'))
            ->assertDontSee(__('mail_trust.invoice.release_action'))
            ->assertDontSee(__('mail_trust.invoice.release_action_second'));
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.mail-trust.release', $invoice), ['version' => $version, 'note' => 'Noch einmal.'])
            ->assertSessionHas('error', __('mail_trust.invoice.flash.same_person'));
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice->refresh()));

        $this->actingAs($accountant)->get($show)->assertOk()
            ->assertSee(__('mail_trust.invoice.awaiting_second', ['name' => $this->admin->name]))
            ->assertSee(__('mail_trust.invoice.release_action_second'));
        $this->actingAs($accountant)->post(route('finance.incoming-invoices.mail-trust.release', $invoice), ['version' => $version, 'note' => 'Zweite Rückfrage bestätigt.'])
            ->assertSessionHas('success', __('mail_trust.invoice.flash.released'));

        $invoice->refresh();
        $this->assertFalse(IncomingInvoiceMailTrust::holds($invoice));
        $this->assertSame((int) $accountant->id, (int) $invoice->mail_trust_released_user_id);
        $final = MailTrustEvent::query()->where('incoming_einvoice_id', $invoice->id)->where('event', MailTrustEvent::INVOICE_RELEASED)->sole();
        $this->assertSame((int) $this->admin->id, (int) (($final->payload ?? [])['first_released_user_id'] ?? 0));
        $this->assertArrayNotHasKey('sole_releaser', (array) $final->payload);
        $this->actingAs($accountant)->get($show)->assertOk()
            ->assertSee(__('journal.mail.invoice.first_released'))
            ->assertSee(__('journal.mail.invoice.released'))
            ->assertDontSee('data-mail-trust-sole', false);
    }

    public function test_sole_person_releases_alone_and_says_so(): void {
        $invoice = self::judge($this->payable('MP-9100'), MailTrustLevel::Red, ['lookalike_party_domain']);
        // Eine Person ohne das Recht ist keine zweite Person.
        $this->orgUser();

        $this->assertSame(IncomingInvoiceMailTrust::RELEASED, app(IncomingInvoiceMailTrust::class)->release($invoice, $this->admin, (string) IncomingInvoiceMailTrust::version($invoice), 'Rückruf unter bekannter Nummer.'));

        $this->assertFalse(IncomingInvoiceMailTrust::holds($invoice->refresh()));
        $event = MailTrustEvent::query()->where('incoming_einvoice_id', $invoice->id)->sole();
        $this->assertSame(MailTrustEvent::INVOICE_RELEASED, $event->event);
        $this->assertTrue((bool) (($event->payload ?? [])['sole_releaser'] ?? false));
        $this->assertTrue((bool) ((AuditLog::query()->where('event', 'incoming_einvoice.mail_trust_released')->sole()->changes ?? [])['sole_releaser'] ?? false));
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $invoice->document))->assertOk()
            ->assertSee('data-mail-trust-sole', false)
            ->assertSee(__('mail_trust.invoice.sole_hint'));
    }

    public function test_a_first_release_lapses_with_a_new_verdict(): void {
        $this->userWithRole(UserRole::Buchhaltung->value);
        $invoice = self::judge($this->payable('MP-9200'), MailTrustLevel::Red, ['lookalike_party_domain']);
        // Die Factories verstellen das Spatie-Team; im Request setzt es die Middleware.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $trust = app(IncomingInvoiceMailTrust::class);
        $this->assertSame(IncomingInvoiceMailTrust::FIRST_RELEASED, $trust->release($invoice, $this->admin, (string) IncomingInvoiceMailTrust::version($invoice), 'Erste Rückfrage.'));

        self::judge($invoice, MailTrustLevel::Red, ['lookalike_party_domain', 'reply_to_differs'], CarbonImmutable::now()->addMinute()->startOfSecond());
        $this->assertNull(IncomingInvoiceMailTrust::firstReleaser($invoice->refresh()));

        // Die neue Fassung beginnt wieder bei der ersten Freigabe, auch für dieselbe Person.
        $this->assertSame(IncomingInvoiceMailTrust::FIRST_RELEASED, $trust->release($invoice, $this->admin, (string) IncomingInvoiceMailTrust::version($invoice), 'Neue Rückfrage.'));
        $this->assertTrue(IncomingInvoiceMailTrust::holds($invoice->refresh()));
    }
}
