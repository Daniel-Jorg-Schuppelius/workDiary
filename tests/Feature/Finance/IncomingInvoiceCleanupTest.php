<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceCleanupTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\{IncomingEInvoiceStatus, IncomingInvoiceRecognition};
use App\Models\Audit\AuditLog;
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Invoicing\{IncomingDismissedFile, IncomingEInvoice};
use App\Models\Platform\{Organization, User};
use App\Services\Invoicing\Mail\IncomingMailOriginRefresher;
use App\Services\Invoicing\Retention\IncomingInvoiceCleanup;
use App\Services\Retention\{LegalHoldService, RetentionRegistry};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Speicherbegrenzung im Rechnungseingang: Text der Herkunfts-Mail nach Frist
 * leeren, gemerkte „keine Rechnung“-Dateien ohne Treffer löschen, Liste blättern.
 */
final class IncomingInvoiceCleanupTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array MAIL_SUMMARY = [
        'mail_subject' => 'Ihre Rechnung',
        'mail_from_name' => 'Erika Beispiel',
        'mail_attachments' => ['rechnung.pdf'],
        'mail_received_at' => '2025-06-01T08:00:00+00:00',
        'mail_mailbox' => 'Rechnungen',
    ];

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        config()->set('invoicing.mail_text_retention_days', 365);
    }

    public function test_the_areas_name_their_period_and_have_no_review_policy(): void {
        $registry = app(RetentionRegistry::class);

        $this->assertSame(365, $registry->daysFor(IncomingInvoiceCleanup::AREA_MAIL_TEXT));
        $this->assertSame(2, $registry->yearsFor($this->organization, IncomingInvoiceCleanup::AREA_DISMISSED_FILES));
        $this->assertNull($registry->policy(IncomingInvoiceCleanup::AREA_MAIL_TEXT));
        $this->assertNull($registry->policy(IncomingInvoiceCleanup::AREA_DISMISSED_FILES));
        $jobs = (array) config('scheduler.jobs');
        $this->assertSame('incoming-invoices:cleanup', $jobs['invoicing.incoming_cleanup']['command'] ?? null);
    }

    public function test_the_mail_text_of_a_decided_document_is_cleared_after_the_period(): void {
        $old = $this->incoming(['status' => IncomingEInvoiceStatus::Approved, 'decided_at' => now()->subDays(400)]);
        $fresh = $this->incoming(['status' => IncomingEInvoiceStatus::Approved, 'decided_at' => now()->subDays(10)]);
        $open = $this->incoming(['received_at' => now()->subDays(800)]);
        $question = $this->incoming(['status' => IncomingEInvoiceStatus::Question, 'decided_at' => now()->subDays(400)]);
        $updatesBefore = AuditLog::query()->where('event', 'updated')->count();

        $cleanup = app(IncomingInvoiceCleanup::class);
        $this->assertSame(1, $cleanup->clearExpiredMailTexts($this->organization));

        $old->refresh();
        $this->assertNull($old->mail_body);
        $summary = (array) $old->summary;
        $this->assertArrayNotHasKey('mail_subject', $summary);
        $this->assertArrayNotHasKey('mail_from_name', $summary);
        $this->assertArrayNotHasKey('mail_attachments', $summary);
        $this->assertSame('Rechnungen', $summary['mail_mailbox'], 'Der Herkunftsnachweis bleibt.');
        $this->assertSame(self::MAIL_SUMMARY['mail_received_at'], $summary['mail_received_at']);
        $this->assertSame('RE-1', $summary['invoice_number'] ?? null, 'Die Belegdaten bleiben.');
        $this->assertSame('erika@example.org', $old->sender_email);
        $this->assertTrue(IncomingInvoiceCleanup::mailTextCleared($old));
        $this->assertFalse(IncomingMailOriginRefresher::applies($old), 'Ein geleerter Text wird nicht nachgeladen.');
        $this->assertSame(1, $old->auditLogs()->where('event', 'incoming_einvoice.mail_text_cleared')->count());
        $this->assertSame($updatesBefore, AuditLog::query()->where('event', 'updated')->count(), 'Kein Änderungs-Audit mit dem geleerten Betreff als Vorher-Wert.');

        foreach ([$fresh, $open, $question] as $kept) {
            $kept->refresh();
            $this->assertSame('Sehr geehrte Damen und Herren', $kept->mail_body);
            $this->assertSame('Ihre Rechnung', $kept->summary['mail_subject'] ?? null);
        }
        $this->assertSame(0, $cleanup->clearExpiredMailTexts($this->organization));

        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $old->document))->assertOk()
            ->assertSee(__('incoming_pdf.mail.cleared', ['date' => now()->orgTz()->isoFormat('L')]))
            ->assertDontSee(__('E-Mail aus dem Postfach nachladen'));
    }

    public function test_old_stock_without_a_text_loses_the_mail_details_as_well(): void {
        $old = $this->incoming(['status' => IncomingEInvoiceStatus::PaymentReleased, 'decided_at' => now()->subDays(500), 'mail_body' => null]);

        $this->assertSame(1, app(IncomingInvoiceCleanup::class)->clearExpiredMailTexts($this->organization));

        $this->assertArrayNotHasKey('mail_subject', (array) $old->refresh()->summary);
    }

    public function test_without_a_period_nothing_is_cleared(): void {
        config()->set('invoicing.mail_text_retention_days', 0);
        $old = $this->incoming(['status' => IncomingEInvoiceStatus::Approved, 'decided_at' => now()->subYears(5)]);

        $this->assertSame(0, app(IncomingInvoiceCleanup::class)->clearExpiredMailTexts($this->organization));

        $this->assertNotNull($old->refresh()->mail_body);
    }

    public function test_documents_of_a_customer_under_legal_hold_keep_their_mail(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $held = $this->incoming(['status' => IncomingEInvoiceStatus::Approved, 'decided_at' => now()->subDays(400), 'customer_id' => $customer->id]);
        app(LegalHoldService::class)->place($customer, 'Rechtsstreit', 'AZ 1/26', $this->admin);

        $this->assertSame(0, app(IncomingInvoiceCleanup::class)->clearExpiredMailTexts($this->organization));

        $this->assertNotNull($held->refresh()->mail_body);
    }

    public function test_remembered_files_without_a_hit_for_two_years_are_deleted(): void {
        $stale = $this->dismissed('alt.pdf', now()->subYears(3));
        $matched = $this->dismissed('kommt-noch.pdf', now()->subYears(3), now()->subMonth(), 4);
        $longAgo = $this->dismissed('lange-her.pdf', now()->subYears(4), now()->subYears(3), 2);
        $recent = $this->dismissed('neu.pdf', now()->subMonths(6));
        $foreign = $this->dismissed('fremd.pdf', now()->subYears(3), organization: Organization::factory()->create());

        $this->assertSame(2, app(IncomingInvoiceCleanup::class)->deleteStaleDismissedFiles($this->organization));

        $this->assertDatabaseMissing('incoming_dismissed_files', ['id' => $stale->id]);
        $this->assertDatabaseMissing('incoming_dismissed_files', ['id' => $longAgo->id]);
        $this->assertDatabaseHas('incoming_dismissed_files', ['id' => $matched->id]);
        $this->assertDatabaseHas('incoming_dismissed_files', ['id' => $recent->id]);
        $this->assertDatabaseHas('incoming_dismissed_files', ['id' => $foreign->id]);
    }

    public function test_the_command_runs_both_steps_for_every_organization(): void {
        $old = $this->incoming(['status' => IncomingEInvoiceStatus::Approved, 'decided_at' => now()->subDays(400)]);
        $stale = $this->dismissed('alt.pdf', now()->subYears(3));
        $other = Organization::factory()->create();
        $foreign = $this->dismissed('fremd.pdf', now()->subYears(3), organization: $other);

        $this->artisan('incoming-invoices:cleanup')->assertSuccessful();

        $this->assertNull($old->refresh()->mail_body);
        $this->assertDatabaseMissing('incoming_dismissed_files', ['id' => $stale->id]);
        $this->assertDatabaseMissing('incoming_dismissed_files', ['id' => $foreign->id]);
        $this->assertTrue(app('currentOrganization')->is($this->organization), 'Der Organisationskontext steht nach dem Lauf wieder.');
    }

    public function test_the_list_of_remembered_files_pages_and_searches(): void {
        // Neueste zuerst (nach ID): die älteste Datei steht auf der zweiten Seite.
        $this->dismissed('agb-shop.pdf', now()->subDays(60));
        for ($i = 1; $i <= 27; $i++) {
            $this->dismissed(sprintf('beifang-%02d.pdf', $i), now()->subDays(40 - $i));
        }
        $this->actingAs($this->admin);

        $this->get(route('finance.incoming-invoices.rules'))->assertOk()
            ->assertSee('beifang-27.pdf')->assertSee('beifang-03.pdf')
            ->assertDontSee('beifang-02.pdf')->assertDontSee('agb-shop.pdf')
            ->assertSee('files_page=2', false)
            ->assertSee(trans_choice('incoming_pdf.dismissed_files.retention', 2, ['count' => 2]));
        $this->get(route('finance.incoming-invoices.rules', ['files_page' => 2]))->assertOk()
            ->assertSee('beifang-02.pdf')->assertSee('agb-shop.pdf')->assertDontSee('beifang-27.pdf');
        $this->get(route('finance.incoming-invoices.rules', ['file' => 'agb']))->assertOk()
            ->assertSee('agb-shop.pdf')->assertDontSee('beifang-27.pdf');
        $this->get(route('finance.incoming-invoices.rules', ['file' => 'gibt-es-nicht']))->assertOk()
            ->assertSee(__('Keine Treffer.'))->assertDontSee('beifang-27.pdf');
    }

    /** @param  array<string, mixed>  $attributes */
    private function incoming(array $attributes): IncomingEInvoice {
        $document = Document::factory()->create(['organization_id' => $this->organization->id, 'document_type' => DocumentType::Invoice, 'created_by_user_id' => $this->admin->id]);
        $incoming = IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', uniqid('inv', true)),
            'source' => 'mail', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::Received,
            'recognition' => IncomingInvoiceRecognition::Extracted,
            'invoice_number' => 'RE-' . uniqid(), 'seller_name' => 'Irgendwer', 'currency' => 'EUR', 'amount_gross' => '119.00',
            'sender_email' => 'erika@example.org', 'source_reference' => '<msg-' . uniqid() . '@example.org>',
            'mail_body' => 'Sehr geehrte Damen und Herren',
            'summary' => ['invoice_number' => 'RE-1', ...self::MAIL_SUMMARY],
        ]);
        $incoming->forceFill($attributes)->save();

        return $incoming;
    }

    private function dismissed(string $name, \DateTimeInterface $createdAt, ?\DateTimeInterface $lastMatchedAt = null, int $hits = 0, ?Organization $organization = null): IncomingDismissedFile {
        $file = new IncomingDismissedFile;
        $file->forceFill([
            'organization_id' => ($organization ?? $this->organization)->id,
            'sha256' => hash('sha256', $name . uniqid()),
            'file_name' => $name,
            'hits' => $hits,
            'last_matched_at' => $lastMatchedAt,
            'created_at' => $createdAt,
        ])->save();

        return $file;
    }
}
