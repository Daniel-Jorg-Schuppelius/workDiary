<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PrivateRecordsDisclosureTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use App\Enums\Notification\NotificationEvent;
use App\Enums\Privacy\{DataSubjectKind, DataSubjectRequestType};
use App\Models\Contacts\AddressBookContact;
use App\Models\Customer\Customer;
use App\Models\Platform\{Organization, User};
use App\Models\Privacy\DataSubjectRequest;
use App\Services\Privacy\{DataProtectionPermissions, DataSubjectRequestService, SubjectDataExporter};
use App\Services\Privacy\SubjectData\AddressBookSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Storage};
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Art. 15 und private Einträge (Feature 209): Persönliche Adressbücher und
 * private Notizen anderer stehen mit Inhalt nur in der Auskunft; die
 * Eigentümer erfahren es ohne Inhalt, das Fall-Journal zählt nur.
 */
final class PrivateRecordsDisclosureTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $officer;

    protected function setUp(): void {
        parent::setUp();
        config()->set('dataprotection.key', base64_encode(random_bytes(32)));
        Storage::fake('local');
        $this->org = Organization::factory()->create();
        DataProtectionPermissions::seedOrganization($this->org);
        $this->officer = User::factory()->create(['organization_id' => $this->org->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->org->id);
        $this->officer->assignRole(DataProtectionPermissions::ROLE_DATENSCHUTZ);
    }

    protected function tearDown(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    private function dsr(): DataSubjectRequest {
        return app(DataSubjectRequestService::class)->open($this->org, DataSubjectRequestType::Access, 'Anfrage', 'Bitte Auskunft nach Art. 15.', null, $this->officer);
    }

    public function test_personal_address_books_of_others_are_disclosed_with_content_and_owners_learn_it_without_content(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'email' => 'Erika.Beispiel@Example.test']);
        $owner = User::factory()->create(['organization_id' => $this->org->id]);
        AddressBookContact::factory()->personalOf($owner)->create(['email' => 'erika.beispiel@example.test', 'note' => 'Mag keine Anrufe vor zehn']);
        AddressBookContact::factory()->shared($this->officer)->create(['email' => 'erika.beispiel@example.test', 'note' => 'Gemeinsam gepflegt']);
        // Gegenprobe: andere Adresse und andere Organisation.
        AddressBookContact::factory()->personalOf($owner)->create(['email' => 'jemand.anderes@example.test']);
        $foreign = User::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        AddressBookContact::factory()->personalOf($foreign)->create(['email' => 'erika.beispiel@example.test']);

        $dsr = $this->dsr();
        $this->actingAs($this->officer)
            ->post(route('dataprotection.requests.subject-export', $dsr), ['subject_type' => 'customer', 'subject_id' => $customer->sqid])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $payload = app(SubjectDataExporter::class)->build($dsr, DataSubjectKind::Customer, $customer);
        $families = collect(collect($payload['sections'])->firstWhere('key', 'address_book')['families'])->keyBy('table');
        $this->assertSame(1, $families['address_book_personal']['count']);
        $this->assertContains('Mag keine Anrufe vor zehn', $families['address_book_personal']['rows'][0]);
        $this->assertSame(1, $families['address_book_shared']['count']);

        // Die Eigentümerin wird benachrichtigt, ohne Inhalt und ohne Namen der betroffenen Person.
        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame(NotificationEvent::PrivacyPrivateRecordsDisclosed->value, $owner->notifications()->firstOrFail()->data['event']);
        $sent = (string) json_encode($owner->notifications()->firstOrFail()->data);
        foreach (['Mag keine Anrufe', 'erika', 'Erika', (string) $dsr->request_number] as $secret) {
            $this->assertStringNotContainsString($secret, $sent);
        }
        $this->assertSame(0, $foreign->notifications()->count());
        $this->assertSame(0, $this->officer->notifications()->count());

        // Das Fall-Journal zählt nur.
        $event = DB::table('privacy_request_events')->where('request_id', $dsr->id)->where('event', 'subject_export_private_records')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('Mag keine Anrufe', (string) json_encode($event));
        $this->assertStringContainsString('address_book', (string) json_encode($event));
    }

    public function test_own_entries_are_disclosed_but_never_notified(): void {
        $employee = User::factory()->create(['organization_id' => $this->org->id, 'email' => 'kai.kollege@example.test']);
        AddressBookContact::factory()->personalOf($employee)->create(['email' => 'kai.kollege@example.test']);

        $section = new AddressBookSection;
        $this->assertSame(1, $section->build($employee)['families'][0]['count']);
        $this->assertSame([], $section->privateRecordOwners($employee));

        $dsr = $this->dsr();
        $this->actingAs($this->officer)
            ->post(route('dataprotection.requests.subject-export', $dsr), ['subject_type' => 'user', 'subject_id' => $employee->sqid])
            ->assertRedirect();

        $this->assertSame(0, $employee->notifications()->count());
        $this->assertFalse(DB::table('privacy_request_events')->where('request_id', $dsr->id)->where('event', 'subject_export_private_records')->exists());
    }

    public function test_subject_without_email_has_empty_families(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'email' => null]);
        AddressBookContact::factory()->shared($this->officer)->create(['email' => null]);

        $families = (new AddressBookSection)->build($customer)['families'];
        $this->assertSame([0, 0], array_column($families, 'count'));
    }
}
