<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactAreaRecipientTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Contacts;

use App\Enums\Diary\{Mode, Status};
use App\Enums\Invoicing\{InvoiceStatus, TextBlockDocument};
use App\Models\Audit\AuditLog;
use App\Models\Contacts\ContactArea;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Contacts\Install\ContactAreaInstallStep;
use App\Services\Diary\Documents\{DocumentRequestMailer, OrderDocumentChecklist};
use App\Services\Invoicing\TextBlocks\TextPlaceholders;
use App\Services\Privacy\SubjectData\{CustomerMasterDataSection, SupplierMasterDataSection};
use App\Services\Stammdaten\ContactPersons;
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Ansprechpartner je Bereich (Feature 217, MVP-2066): eine Empfängerwahl für
 * Unterlagenanforderung, Rechnung und Rundschreiben, mit Rückfall auf den
 * Hauptkontakt.
 */
class ContactAreaRecipientTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->admin = $this->orgAdmin();
        $this->area(ContactArea::ACCOUNTING, 'Buchhaltung');
        $this->area(ContactArea::INVOICES, 'Rechnungen');
    }

    public function test_area_contact_wins_over_the_main_contact(): void {
        $customer = $this->customer([
            ['first_name' => 'Hanna', 'last_name' => 'Haupt', 'email' => 'haupt@example.test', 'primary' => true],
            ['salutation' => 'Frau', 'first_name' => 'Berta', 'last_name' => 'Beleg', 'email' => 'beleg@example.test', 'areas' => [ContactArea::ACCOUNTING]],
        ]);

        $recipient = ContactPersons::recipientFor($customer, ContactArea::ACCOUNTING);

        $this->assertSame('beleg@example.test', $recipient['email'] ?? null);
        $this->assertSame(ContactArea::ACCOUNTING, $recipient['area'] ?? null);
        $this->assertStringContainsString('Beleg', TextPlaceholders::salutation($customer, $recipient));
        $this->assertSame('haupt@example.test', ContactPersons::recipientFor($customer)['email'] ?? null);
    }

    public function test_primary_entry_wins_among_several_with_the_area(): void {
        $customer = $this->customer([
            ['name' => 'Erste Person', 'email' => 'erste@example.test', 'areas' => [ContactArea::INVOICES]],
            ['name' => 'Zweite Person', 'email' => 'zweite@example.test', 'primary' => true, 'areas' => [ContactArea::INVOICES]],
        ]);

        $this->assertSame('zweite@example.test', ContactPersons::recipientFor($customer, ContactArea::INVOICES)['email'] ?? null);
    }

    public function test_inactive_or_unknown_area_falls_back_to_the_main_contact(): void {
        $customer = $this->customer([
            ['name' => 'Hanna Haupt', 'email' => 'haupt@example.test'],
            ['name' => 'Berta Beleg', 'email' => 'beleg@example.test', 'areas' => [ContactArea::ACCOUNTING, 'unbekannt']],
        ]);
        ContactArea::query()->where('key', ContactArea::ACCOUNTING)->update(['is_active' => false]);

        $inactive = ContactPersons::recipientFor($customer, ContactArea::ACCOUNTING);
        $this->assertSame('haupt@example.test', $inactive['email'] ?? null);
        $this->assertArrayHasKey('area', (array) $inactive);
        $this->assertNull($inactive['area']);
        $this->assertSame('haupt@example.test', ContactPersons::recipientFor($customer, 'unbekannt')['email'] ?? null);
    }

    public function test_fallback_order_is_list_lead_then_party_mail_then_first_reachable(): void {
        $withoutListMail = $this->customer([['name' => 'Ohne Adresse', 'phone' => '0511 1234']], 'kanzlei@example.test');
        $this->assertSame('kanzlei@example.test', ContactPersons::recipientFor($withoutListMail, ContactArea::INVOICES)['email'] ?? null);

        $onlySecond = $this->customer([['name' => 'Ohne Adresse', 'phone' => '0511 1234'], ['name' => 'Zweite', 'email' => 'zweite@example.test']], null);
        $this->assertSame('zweite@example.test', ContactPersons::recipientFor($onlySecond)['email'] ?? null);

        $nobody = $this->customer([], null);
        $this->assertNull(ContactPersons::recipientFor($nobody, ContactArea::INVOICES));
    }

    public function test_area_is_never_taken_from_another_organization(): void {
        $other = Organization::factory()->create();
        ContactArea::factory()->create(['organization_id' => $other->id, 'key' => 'lohn', 'label' => 'Lohn']);
        $customer = $this->customer([
            ['name' => 'Hanna Haupt', 'email' => 'haupt@example.test'],
            ['name' => 'Lara Lohn', 'email' => 'lohn@example.test', 'areas' => ['lohn']],
        ]);

        $this->assertSame('haupt@example.test', ContactPersons::recipientFor($customer, 'lohn')['email'] ?? null);
    }

    public function test_document_request_and_dialog_follow_the_chosen_area(): void {
        $customer = $this->customer([
            ['name' => 'Hanna Haupt', 'email' => 'haupt@example.test'],
            ['salutation' => 'Herr', 'first_name' => 'Bernd', 'last_name' => 'Beleg', 'email' => 'beleg@example.test', 'areas' => [ContactArea::ACCOUNTING]],
        ]);
        $order = DiaryEntry::factory()->for($this->admin)->create([
            'organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'title' => 'Jahresabschluss 2026',
            'assigned_user_id' => $this->admin->id, 'status' => Status::Open, 'mode' => Mode::Backlog,
        ]);
        $mailer = app(DocumentRequestMailer::class);

        $this->assertSame('beleg@example.test', $mailer->draft(TextBlockDocument::DocumentRequest, $customer, collect([$order]), ContactArea::ACCOUNTING)['to']);
        $this->assertSame('haupt@example.test', $mailer->draft(TextBlockDocument::DocumentRequest, $customer, collect([$order]))['to']);
        $this->assertSame(ContactArea::ACCOUNTING, $mailer->areaChoices($customer)['selected']);

        $this->actingAs($this->admin)->get(route('diary.documents.request-dialog', $order))
            ->assertOk()->assertSee('beleg@example.test')->assertSee('Buchhaltung');
        $this->actingAs($this->admin)->get(route('diary.documents.request-dialog', ['diary' => $order, 'area' => '']))
            ->assertOk()->assertSee('haupt@example.test');

        Mail::fake();
        $position = app(OrderDocumentChecklist::class)->add($order, ['title' => 'Kontoauszüge Dezember'], $this->admin);
        $mailer->request($order, $this->admin, [$position->id], 'beleg@example.test', 'Unterlagen', 'Bitte senden.');
        $this->actingAs($this->admin)->get(route('diary.waiting.remind-dialog', ['customer' => $customer->sqid]))
            ->assertOk()->assertSee('beleg@example.test');
    }

    public function test_invoice_send_dialog_proposes_the_invoices_contact(): void {
        $customer = $this->customer([
            ['name' => 'Hanna Haupt', 'email' => 'haupt@example.test'],
            ['name' => 'Rita Rechnung', 'email' => 'rita@example.test', 'areas' => [ContactArea::INVOICES]],
        ]);
        $invoice = Invoice::create([
            'organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'number' => 'RE-T-2066', 'status' => InvoiceStatus::Issued,
            'currency' => 'EUR', 'tax_rate' => '19.00', 'issued_on' => '2030-01-10', 'due_on' => '2030-01-24', 'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->get(route('invoices.send.form', $invoice))
            ->assertOk()->assertSee('value="rita@example.test"', false);
    }

    public function test_external_list_replacement_keeps_areas_and_birth_dates(): void {
        $customer = $this->customer([
            ['name' => 'Berta Beleg', 'email' => 'beleg@example.test', 'areas' => [ContactArea::ACCOUNTING], 'birth_date' => '1980-03-14'],
        ]);

        // Ein Fremdsystem liefert die Liste ohne Bereiche und Geburtsdatum.
        $customer->contact_persons = [['name' => 'Berta Beleg', 'email' => 'beleg@example.test', 'phone' => '0511 99']];
        $customer->save();

        $entry = $customer->fresh()?->contact_persons[0] ?? [];
        $this->assertSame([ContactArea::ACCOUNTING], $entry['areas'] ?? null);
        $this->assertSame('1980-03-14', $entry['birth_date'] ?? null);
        $this->assertSame('0511 99', $entry['phone'] ?? null);
    }

    public function test_audit_log_never_stores_birth_dates(): void {
        $customer = $this->customer([['name' => 'Berta Beleg', 'email' => 'beleg@example.test', 'birth_date' => '1980-03-14']]);
        $customer->forceFill(['birth_date' => '1975-07-01'])->save();

        $logs = AuditLog::query()->where('auditable_type', MorphMap::stableKey(Customer::class))->where('auditable_id', $customer->id)->get();
        $this->assertNotEmpty($logs);
        foreach ($logs as $log) {
            $text = (string) json_encode($log->changes);
            $this->assertStringNotContainsString('1980-03-14', $text);
            $this->assertStringNotContainsString('1975-07-01', $text);
        }
    }

    public function test_cockpit_shows_the_contact_per_area_with_fallback(): void {
        $customer = $this->customer([
            ['name' => 'Hanna Haupt', 'email' => 'haupt@example.test'],
            ['name' => 'Berta Beleg', 'email' => 'beleg@example.test', 'areas' => [ContactArea::ACCOUNTING]],
        ]);

        $this->actingAs($this->admin)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee(__('contact_areas.cockpit.title'))
            ->assertSee('Berta Beleg · beleg@example.test')
            ->assertSee('Rechnungen')
            ->assertSee(__('contact_areas.cockpit.fallback'));
    }

    public function test_export_and_subject_access_name_the_areas(): void {
        $customer = $this->customer([
            ['name' => 'Berta Beleg', 'email' => 'beleg@example.test', 'areas' => [ContactArea::ACCOUNTING], 'birth_date' => '1980-03-14'],
        ]);
        $customer->forceFill(['birth_date' => '1975-07-01'])->save();

        $csv = $this->actingAs($this->admin)->get(route('customers.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString(__('contact_areas.export.column'), $csv);
        $this->assertStringContainsString('Buchhaltung: Berta Beleg <beleg@example.test>', $csv);

        $section = app(CustomerMasterDataSection::class)->build($customer->fresh());
        $this->assertSame('1975-07-01', $section['fields']['birth_date']['value']);
        $person = $section['lists'][__('Ansprechpartner')][0];
        $this->assertSame('Buchhaltung', $person['areas']);
        $this->assertSame('1980-03-14', $person['birth_date']);

        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'contact_persons' => [
            ['name' => 'Rita Rechnung', 'email' => 'rita@example.test', 'areas' => [ContactArea::INVOICES]],
        ]]);
        $supplierSection = app(SupplierMasterDataSection::class)->build($supplier);
        $this->assertSame('Rechnungen', $supplierSection['lists'][__('Ansprechpartner')][0]['areas']);
    }

    public function test_unknown_area_key_is_rejected_by_the_form(): void {
        $customer = $this->customer([['name' => 'Berta Beleg', 'email' => 'beleg@example.test']]);

        $this->actingAs($this->admin)->patch(route('customers.update', $customer), [
            'name' => $customer->name,
            'contact_persons' => [['name' => 'Berta Beleg', 'email' => 'beleg@example.test', 'areas' => ['erfunden']]],
        ])->assertSessionHasErrors('contact_persons.0.areas.0');

        $this->actingAs($this->admin)->patch(route('customers.update', $customer), [
            'name' => $customer->name,
            'contact_persons' => [['name' => 'Berta Beleg', 'email' => 'beleg@example.test', 'areas' => [ContactArea::INVOICES]]],
        ])->assertSessionHasNoErrors();
        $this->assertSame([ContactArea::INVOICES], $customer->fresh()?->contact_persons[0]['areas'] ?? null);
    }

    public function test_profile_step_adds_only_missing_areas(): void {
        ContactArea::query()->where('key', ContactArea::INVOICES)->update(['label' => 'Eigene Bezeichnung', 'is_active' => false]);

        $result = app(ContactAreaInstallStep::class)->install($this->organization, [
            ['key' => ContactArea::INVOICES, 'label' => 'Rechnungen'],
            ['key' => 'payroll', 'label' => 'Payroll', 'label_i18n' => ['de' => 'Lohn']],
            ['key' => '', 'label' => 'leer'],
        ], $this->admin);

        $this->assertSame(['created' => 1, 'skipped' => 2], $result);
        $invoices = ContactArea::query()->where('key', ContactArea::INVOICES)->firstOrFail();
        $this->assertSame('Eigene Bezeichnung', $invoices->label);
        $this->assertFalse($invoices->is_active);
        $this->assertTrue(ContactArea::query()->where('key', 'payroll')->exists());
    }

    public function test_tax_advisor_profile_ships_contact_areas(): void {
        $profile = require database_path('data/branchprofiles/steuerberater.php');

        $keys = array_column($profile['contact_areas'] ?? [], 'key');
        $this->assertContains(ContactArea::ACCOUNTING, $keys);
        $this->assertContains(ContactArea::INVOICES, $keys);
        $this->assertGreaterThanOrEqual(10, $profile['version'] ?? 0);
    }

    private function area(string $key, string $label): ContactArea {
        return ContactArea::factory()->create(['organization_id' => $this->organization->id, 'key' => $key, 'label' => $label]);
    }

    /** @param list<array<string, mixed>> $persons */
    private function customer(array $persons, ?string $email = 'kunde@example.test'): Customer {
        return Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'email' => $email,
            'contact_persons' => $persons,
        ]);
    }
}
