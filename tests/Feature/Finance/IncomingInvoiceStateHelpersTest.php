<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceStateHelpersTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\{IncomingEInvoiceStatus, IncomingInvoiceRecognition, IncomingInvoiceTransferStatus};
use App\Models\Document\Document;
use App\Models\Invoicing\{IncomingEInvoice, IncomingEInvoiceTransfer};
use App\Models\Platform\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** „Noch offen“ und „übergeben“ an Enum und Modell statt inline (Konsolidierung 2026-11-29, kon-07). */
final class IncomingInvoiceStateHelpersTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        $this->actingAs($this->admin);
    }

    public function test_only_received_and_question_are_undecided(): void {
        $undecided = array_values(array_filter(IncomingEInvoiceStatus::cases(), static fn (IncomingEInvoiceStatus $status): bool => $status->isUndecided()));

        $this->assertSame([IncomingEInvoiceStatus::Received, IncomingEInvoiceStatus::Question], $undecided);
        $this->assertSame(['received', 'question'], IncomingEInvoiceStatus::undecidedValues());
    }

    public function test_final_values_are_the_final_transfer_states(): void {
        $final = array_values(array_map(
            static fn (IncomingInvoiceTransferStatus $status): string => $status->value,
            array_filter(IncomingInvoiceTransferStatus::cases(), static fn (IncomingInvoiceTransferStatus $status): bool => $status->isFinal()),
        ));

        $this->assertSame($final, IncomingInvoiceTransferStatus::finalValues());
        $this->assertSame(['transferred', 'linked'], $final);
    }

    public function test_handed_over_follows_the_stamp_or_a_final_journal_entry(): void {
        $open = $this->incoming();
        $failed = $this->incoming();
        $this->journal($failed, IncomingInvoiceTransferStatus::Failed);
        $stamped = $this->incoming(['transferred_at' => now()]);
        $transferred = $this->incoming();
        $this->journal($transferred, IncomingInvoiceTransferStatus::Transferred);
        $linked = $this->incoming();
        $this->journal($linked, IncomingInvoiceTransferStatus::Linked);

        $this->assertFalse($open->isHandedOver());
        $this->assertFalse($failed->isHandedOver());
        $this->assertTrue($stamped->isHandedOver());
        $this->assertTrue($transferred->isHandedOver());
        $this->assertTrue($linked->isHandedOver());

        $this->assertEqualsCanonicalizing(
            [$stamped->id, $transferred->id, $linked->id],
            IncomingEInvoice::query()->handedOver()->pluck('id')->all(),
        );
    }

    public function test_booked_still_counts_approved_paid_and_handed_over_documents(): void {
        $this->incoming();
        $approved = $this->incoming(['status' => IncomingEInvoiceStatus::Approved]);
        $stamped = $this->incoming(['transferred_at' => now()]);
        $linked = $this->incoming();
        $this->journal($linked, IncomingInvoiceTransferStatus::Linked);
        $waiting = $this->incoming();
        $this->journal($waiting, IncomingInvoiceTransferStatus::Waiting);

        $this->assertEqualsCanonicalizing(
            [$approved->id, $stamped->id, $linked->id],
            IncomingEInvoice::query()->booked()->pluck('id')->all(),
        );
    }

    /** @param  array<string, mixed>  $attributes */
    private function incoming(array $attributes = []): IncomingEInvoice {
        $document = Document::factory()->create(['organization_id' => $this->organization->id, 'document_type' => DocumentType::Invoice, 'created_by_user_id' => $this->admin->id]);

        return IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', uniqid('inv', true)),
            'source' => 'mail', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::Received,
            'recognition' => IncomingInvoiceRecognition::Extracted,
            'invoice_number' => 'RE-' . uniqid(), 'seller_name' => 'Irgendwer', 'currency' => 'EUR', 'amount_gross' => '119.00',
            'summary' => [],
            ...$attributes,
        ]);
    }

    private function journal(IncomingEInvoice $incoming, IncomingInvoiceTransferStatus $status): void {
        IncomingEInvoiceTransfer::query()->create([
            'organization_id' => $this->organization->id, 'incoming_einvoice_id' => $incoming->id, 'target' => 'beispiel', 'status' => $status,
        ]);
    }
}
