<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderDocumentChecklistTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus, OrderReadiness, Status};
use App\Enums\Period\PeriodKind;
use App\Exceptions\OrderFlowException;
use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Diary\{CustomerDocumentExpectation, DiaryEntry, OrderDocumentRequest};
use App\Models\Platform\User;
use App\Services\Diary\Documents\OrderDocumentChecklist;
use App\Services\Diary\Install\DocumentChecklistInstallStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Anforderungsliste und Startklar-Ampel am Auftrag (MVP-2047/2049); Kunden und Unterlagen erfunden. */
class OrderDocumentChecklistTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $owner;

    private Customer $customer;

    private EntryType $type;

    private OrderDocumentChecklist $checklist;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->owner = $this->orgAdmin();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster Bau GmbH', 'email' => 'buero@muster-bau.example.test']);
        $this->type = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'steuererklaerung', 'label' => 'Steuererklärung']);
        $this->checklist = app(OrderDocumentChecklist::class);
    }

    public function test_three_positions_turn_green_whichever_way_they_arrive(): void {
        $order = $this->order();
        $byMail = $this->checklist->add($order, ['title' => 'Kontoauszüge'], $this->owner);
        $byPortal = $this->checklist->add($order, ['title' => 'Kassenbuch'], $this->owner);
        $byHand = $this->checklist->add($order, ['title' => 'Inventurliste'], $this->owner);
        $this->assertSame(OrderReadiness::Partial, $order->fresh()->readiness);

        $this->checklist->markReceived($byMail, DocumentReceiptSource::Mail);
        $this->assertSame(OrderReadiness::Partial, $order->fresh()->readiness);
        $this->checklist->markReceived($byPortal, DocumentReceiptSource::Portal);
        $this->assertSame(OrderReadiness::Partial, $order->fresh()->readiness);
        $this->checklist->markReceived($byHand, DocumentReceiptSource::Manual, $this->owner);

        $this->assertSame(OrderReadiness::Ready, $order->fresh()->readiness);
        $this->assertSame(DocumentReceiptSource::Mail, $byMail->fresh()->received_via);
        $this->assertSame(DocumentReceiptSource::Portal, $byPortal->fresh()->received_via);
        $this->assertNotNull($byHand->fresh()->received_at);
        $this->assertSame(3, $order->journal()->where('event', OrderDocumentChecklist::EVENT_RECEIVED)->count());
    }

    public function test_receiving_twice_changes_nothing(): void {
        $order = $this->order();
        $position = $this->checklist->add($order, ['title' => 'Kontoauszüge'], $this->owner);
        $this->checklist->markReceived($position, DocumentReceiptSource::Mail);
        $this->checklist->markReceived($position, DocumentReceiptSource::Portal);

        $this->assertSame(DocumentReceiptSource::Mail, $position->fresh()->received_via);
        $this->assertSame(1, $order->journal()->where('event', OrderDocumentChecklist::EVENT_RECEIVED)->count());
    }

    public function test_an_open_important_position_turns_red_and_waiving_it_turns_green(): void {
        $order = $this->order();
        $important = $this->checklist->add($order, ['title' => 'Lohnsteuerbescheinigung', 'is_important' => true], $this->owner);
        $this->assertSame(OrderReadiness::Missing, $order->fresh()->readiness);

        $this->checklist->waive($important, $this->owner, 'Kein Arbeitsverhältnis');

        $this->assertSame(OrderReadiness::Ready, $order->fresh()->readiness);
        $this->assertSame(DocumentRequestStatus::Waived, $important->fresh()->status);
        $this->checklist->reopen($important, $this->owner);
        $this->assertSame(OrderReadiness::Missing, $order->fresh()->readiness);
    }

    public function test_without_positions_there_is_no_readiness(): void {
        $order = $this->order();
        $this->assertNull($order->fresh()->readiness);

        $position = $this->checklist->add($order, ['title' => 'Belege'], $this->owner);
        $this->checklist->remove($position, $this->owner);

        $this->assertNull($order->fresh()->readiness);
    }

    public function test_received_position_cannot_be_waived(): void {
        $order = $this->order();
        $position = $this->checklist->add($order, ['title' => 'Belege'], $this->owner);
        $this->checklist->markReceived($position, DocumentReceiptSource::Manual, $this->owner);

        $this->expectException(OrderFlowException::class);
        $this->checklist->waive($position, $this->owner);
    }

    public function test_seeding_prefers_the_customers_own_sheet_over_the_templates(): void {
        CustomerDocumentExpectation::factory()->template('kontoauszuege')->create(['organization_id' => $this->organization->id, 'entry_type_id' => $this->type->id, 'title' => 'Vorlage Kontoauszüge']);
        $order = $this->order();
        $this->assertSame(1, $this->checklist->seedFromExpectations($order, $this->owner));
        $this->assertSame(['Vorlage Kontoauszüge'], $order->documentRequests()->pluck('title')->all());

        CustomerDocumentExpectation::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'entry_type_id' => $this->type->id, 'title' => 'Spendenbescheinigungen', 'is_important' => true]);
        $second = $this->order();

        $this->assertSame(1, $this->checklist->seedFromExpectations($second, $this->owner));
        $this->assertSame(['Spendenbescheinigungen'], $second->documentRequests()->pluck('title')->all());
        $this->assertSame(OrderReadiness::Missing, $second->fresh()->readiness);
        $this->assertSame(0, $this->checklist->seedFromExpectations($second, $this->owner), 'Schon übernommene Zeilen entfallen.');
    }

    public function test_period_row_is_requested_once_per_period(): void {
        CustomerDocumentExpectation::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'entry_type_id' => $this->type->id,
            'title' => 'Jahresbescheinigung der Bank', 'period_kind' => PeriodKind::Year]);
        $first = $this->order(['due_date' => '2027-03-31']);
        $sameYear = $this->order(['due_date' => '2027-09-30']);
        $nextYear = $this->order(['due_date' => '2028-03-31']);

        $this->assertSame(1, $this->checklist->seedFromExpectations($first, $this->owner));
        $this->assertSame(0, $this->checklist->seedFromExpectations($sameYear, $this->owner));
        $this->assertSame(1, $this->checklist->seedFromExpectations($nextYear, $this->owner));
    }

    public function test_copy_previous_year_takes_the_last_order_of_the_same_service(): void {
        $previous = $this->order(['due_date' => '2026-05-31']);
        $this->checklist->add($previous, ['title' => 'Belege Fahrtenbuch'], $this->owner);
        $this->checklist->add($previous, ['title' => 'Nebenkostenabrechnung', 'is_important' => true], $this->owner);
        $current = $this->order(['due_date' => '2027-05-31']);
        $this->checklist->add($current, ['title' => 'belege fahrtenbuch'], $this->owner);

        $this->assertSame(1, $this->checklist->copyFromPrevious($current, $this->owner));
        $this->assertSame(['belege fahrtenbuch', 'Nebenkostenabrechnung'], $current->documentRequests()->pluck('title')->all());
        $this->assertTrue((bool) $current->documentRequests()->where('title', 'Nebenkostenabrechnung')->value('is_important'));
    }

    public function test_profile_installs_templates_once(): void {
        $step = app(DocumentChecklistInstallStep::class);
        $rows = [
            ['code' => 'est_wage_statement', 'entry_type' => 'steuererklaerung', 'title' => 'Lohnsteuerbescheinigung', 'title_i18n' => ['en' => 'Annual wage tax statement'], 'important' => true, 'period_kind' => 'year'],
            ['code' => 'unknown_type', 'entry_type' => 'gibt-es-nicht', 'title' => 'Wird übersprungen'],
        ];

        $this->assertSame(['created' => 1, 'skipped' => 1], $step->install($this->organization, $rows, $this->owner));
        $this->assertSame(['created' => 0, 'skipped' => 2], $step->install($this->organization, $rows, $this->owner));
        $template = CustomerDocumentExpectation::query()->whereNull('customer_id')->sole();
        $this->assertTrue($template->is_important);
        $this->assertSame(PeriodKind::Year, $template->period_kind);
    }

    public function test_position_routes_act_only_on_the_orders_own_positions(): void {
        $order = $this->order();
        $other = $this->order();
        $foreign = $this->checklist->add($other, ['title' => 'Fremde Position'], $this->owner);

        $this->actingAs($this->owner)->post(route('diary.documents.store', $order), ['title' => 'Kontoauszüge', 'is_important' => '1'])->assertRedirect();
        $position = OrderDocumentRequest::query()->where('diary_entry_id', $order->id)->sole();
        $this->actingAs($this->owner)->post(route('diary.documents.receive', [$order, $position]))->assertRedirect();
        $this->actingAs($this->owner)->post(route('diary.documents.receive', [$order, $foreign]))->assertNotFound();

        $this->assertSame(DocumentRequestStatus::Received, $position->fresh()->status);
        $this->assertSame(DocumentRequestStatus::Expected, $foreign->fresh()->status);
        $this->assertSame(OrderReadiness::Ready, $order->fresh()->readiness);
        $this->actingAs($this->owner)->get(route('diary.show', $order))->assertOk()->assertSee('Kontoauszüge');
    }

    public function test_person_without_order_rights_cannot_change_the_list(): void {
        $order = $this->order();
        $stranger = $this->orgUser();

        $this->actingAs($stranger)->post(route('diary.documents.store', $order), ['title' => 'Kontoauszüge'])->assertForbidden();
        $this->assertSame(0, OrderDocumentRequest::query()->count());
    }

    /** @param array<string, mixed> $attributes */
    private function order(array $attributes = []): DiaryEntry {
        return DiaryEntry::factory()->for($this->owner)->create(array_merge([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'entry_type_id' => $this->type->id,
            'title' => 'Einkommensteuer ' . uniqid(),
            'status' => Status::Open,
        ], $attributes));
    }
}
