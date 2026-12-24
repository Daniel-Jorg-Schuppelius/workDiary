<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageTrustTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Reading;

use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Enums\Mail\MailTrustLevel;
use App\Models\Document\Document;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Mail\EmailConnection;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\{Organization, User};
use App\Services\Invoicing\Mail\IncomingInvoiceMailTrust;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\{MailHeaders, MailIntakeService, ParsedMessage};
use App\Services\Mail\Trust\OrganizationMailDomains;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Echtheitsurteil in der Einzelansicht des Mailclients (Feature 214,
 * MVP-2102): Der Mailclient zeigt das Urteil, das der Mail-Eingang derselben
 * Mail gegeben hat, ohne Aktionen; der Link führt nur dorthin, wo die Person
 * den Vorgang sehen darf. Erfundene Namen, Domains unter `.example`.
 */
final class MailMessageTrustTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization();
        OrganizationMailDomains::forget((int) $this->organization->id);
    }

    private function messageOf(User $owner, string $messageId): MailMessage {
        $account = MailAccount::factory()->personalOf($owner)->create(['name' => 'Eigenes Postfach']);
        $folder = MailFolder::factory()->create(['mail_account_id' => $account->id]);

        return MailMessage::factory()->create([
            'mail_folder_id' => $folder->id,
            'internet_message_id' => $messageId,
            'subject' => 'Rechnung November',
            'from_address' => 'chef@firma.example',
        ]);
    }

    /** Rote Mail im Mail-Eingang: eigene Domain von fremdem Server. */
    private function redCase(string $messageId, ?Organization $organization = null): void {
        $organization ??= $this->organization;
        $connection = EmailConnection::query()->create([
            'organization_id' => $organization->id, 'name' => 'Eingang', 'host' => 'imap.firma.example', 'port' => 993,
            'encryption' => 'ssl', 'username' => 'eingang@firma.example', 'password' => 'geheim', 'folder' => 'INBOX',
            'active' => true, 'einvoice_intake' => false, 'authserv_ids' => 'mx.firma.example',
        ]);
        app(MailIntakeService::class)->intake($organization, $connection, new ParsedMessage(
            messageId: $messageId,
            uid: 1,
            fromEmail: 'chef@firma.example',
            fromName: 'Chef',
            subject: 'Rechnung November',
            body: 'Bitte sofort zahlen.',
            receivedAt: Carbon::now(),
            attachments: [],
            headers: MailHeaders::fromPairs([['authentication-results', 'mx.firma.example; dmarc=none header.from=firma.example']]),
        ));
    }

    public function test_the_verdict_of_the_inbox_case_shows_without_actions(): void {
        $this->redCase('<echtheit-1@firma.example>');
        $anna = $this->orgUser();
        $message = $this->messageOf($anna, '<echtheit-1@firma.example>');

        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))->assertOk()
            ->assertSee('data-mail-client-trust="red"', false)
            ->assertSee(__('mail_trust.mailclient.title'))
            ->assertSee(\App\Enums\Mail\MailTrustReason::OwnDomainForeignServer->label())
            ->assertDontSee(__('mail_trust.release_action'))
            // Ohne Recht auf den Eingang kein Link.
            ->assertDontSee(__('mail_trust.mailclient.open'));

        $admin = $this->orgAdmin();
        $own = $this->messageOf($admin, 'echtheit-1@firma.example');
        $this->actingAs($admin)->get(route('mailclient.messages.show', $own))->assertOk()
            ->assertSee('data-mail-client-trust="red"', false)
            ->assertSee(__('mail_trust.mailclient.open'))
            ->assertSee(e(route('admin.integration.inbox', ['plugin' => MailIntakeService::PLUGIN_ID, 'status' => 'open'])), false);
    }

    public function test_the_verdict_of_the_incoming_invoice_shows_when_there_is_no_case(): void {
        $admin = $this->orgAdmin();
        $document = Document::factory()->create(['organization_id' => $this->organization->id, 'document_type' => DocumentType::Invoice]);
        $invoice = IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', 'echtheit-2'),
            'source' => 'mail', 'source_reference' => 'echtheit-2@lieferant.example', 'received_at' => now(),
            'status' => IncomingEInvoiceStatus::Received,
        ]);
        $invoice->forceFill(IncomingInvoiceMailTrust::attributes(new MailTrustVerdict(MailTrustLevel::Red, ['iban_changed']), CarbonImmutable::now()))->save();
        $message = $this->messageOf($admin, '<echtheit-2@lieferant.example>');

        $this->actingAs($admin)->get(route('mailclient.messages.show', $message))->assertOk()
            ->assertSee('data-mail-client-trust="red"', false)
            ->assertSee(route('finance.incoming-invoices.show', $document), false);
    }

    public function test_no_verdict_without_a_matching_mail(): void {
        $this->redCase('<echtheit-3@firma.example>', Organization::factory()->create());
        $anna = $this->orgUser();
        $message = $this->messageOf($anna, '<echtheit-3@firma.example>');
        $unrelated = $this->messageOf($anna, '<andere@firma.example>');

        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))->assertOk()
            ->assertDontSee('data-mail-client-trust', false);
        $this->actingAs($anna)->get(route('mailclient.messages.show', $unrelated))->assertOk()
            ->assertDontSee('data-mail-client-trust', false);
    }

    public function test_lists_show_no_verdict(): void {
        $this->redCase('<echtheit-4@firma.example>');
        $anna = $this->orgUser();
        $message = $this->messageOf($anna, '<echtheit-4@firma.example>');

        $this->actingAs($anna)->get(route('mailclient.index', ['account' => $message->folder()->firstOrFail()->mail_account_id]))->assertOk()
            ->assertDontSee('data-mail-client-trust', false)
            ->assertDontSee('data-mail-trust=', false);
    }
}
