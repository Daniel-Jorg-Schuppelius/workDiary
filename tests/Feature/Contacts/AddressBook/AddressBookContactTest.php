<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookContactTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Contacts\AddressBook;

use App\Models\Contacts\AddressBookContact;
use App\Models\Platform\User;
use App\Services\Contacts\AddressBook\{AddressBookOffboardingStep, AddressBookSearchDomain};
use App\Services\Search\Dto\SearchDomainFilters;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Adressbuch (MVP-2086): neue Kontakte sind persönlich; persönliche Kontakte
 * sieht nur ihr Eigentümer — auch kein Admin, keine Suche, kein Zähler.
 * Gleichzeitige Änderungen überschreiben sich nicht.
 */
final class AddressBookContactTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        // Bis der Alias in config/morph-map.php steht (morph-map:generate); die Anschrift hängt am Morph-Typ.
        Relation::morphMap(['address_book_contacts' => AddressBookContact::class]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function personal(User $owner, array $attributes = []): AddressBookContact {
        return AddressBookContact::factory()->personalOf($owner)->create($attributes);
    }

    public function test_new_contact_is_personal_and_keeps_its_address(): void {
        $anna = $this->orgUser();

        $this->actingAs($anna)->post(route('address-book.store'), [
            'contact_first_name' => 'Bernd',
            'contact_last_name' => 'Beispiel',
            'company' => 'Beispiel Bau GmbH',
            'email' => ' Bernd@Example.TEST ',
            'address_street' => 'Musterweg 1',
            'address_zip' => '12345',
            'address_city' => 'Musterstadt',
            'country' => 'de',
        ])->assertRedirect();

        $contact = AddressBookContact::query()->sole();
        $this->assertSame($anna->id, $contact->owner_user_id);
        $this->assertNull($contact->shared_at);
        $this->assertSame('Bernd Beispiel', $contact->contact_name);
        $this->assertSame('bernd@example.test', $contact->email);
        $this->assertSame(['Musterweg 1', '12345 Musterstadt'], $contact->postalAddressLines());
        $this->assertSame('DE', $contact->postalAddress()['country']);
    }

    public function test_contact_needs_a_name_a_company_or_an_address(): void {
        $this->actingAs($this->orgUser())
            ->post(route('address-book.store'), ['phone' => '0123 456'])
            ->assertSessionHasErrors('contact_last_name');

        $this->assertSame(0, AddressBookContact::query()->count());
    }

    public function test_personal_contact_stays_hidden_from_colleagues_and_admins(): void {
        $anna = $this->orgUser();
        $colleague = $this->orgUser();
        $admin = $this->orgAdmin();
        $contact = $this->personal($anna, ['contact_first_name' => 'Geheim', 'contact_last_name' => 'Kontakt', 'email' => 'geheim@example.test']);
        $shared = AddressBookContact::factory()->shared($anna)->create(['company' => 'Gemeinsame Firma', 'email' => 'info@example.test']);

        foreach ([$colleague, $admin] as $other) {
            $this->actingAs($other)->get(route('address-book.index'))
                ->assertOk()
                ->assertDontSee('geheim@example.test')
                ->assertSee('info@example.test');
            $this->actingAs($other)->get(route('address-book.show', $contact))->assertNotFound();
            $this->actingAs($other)->get(route('address-book.edit', $contact))->assertNotFound();
            $this->actingAs($other)->put(route('address-book.update', $contact), ['company' => 'Übernommen', 'version' => 1])->assertNotFound();
            $this->actingAs($other)->delete(route('address-book.destroy', $contact))->assertNotFound();
            $this->actingAs($other)->get(route('address-book.share', $contact))->assertNotFound();
            $this->actingAs($other)->get(route('address-book.index', ['contact' => $contact->sqid]))->assertOk()->assertDontSee('geheim@example.test');

            $hits = app(AddressBookSearchDomain::class)->search($other, $this->organization->id, 'example.test', new SearchDomainFilters, 20);
            $this->assertSame([$shared->sqid], array_column($hits, 'id'));
        }

        $this->actingAs($anna)->get(route('address-book.index'))->assertOk()->assertSee('geheim@example.test');
        $this->actingAs($anna)->get(route('address-book.show', $contact))->assertOk()->assertSee('geheim@example.test');
        $hits = app(AddressBookSearchDomain::class)->search($anna, $this->organization->id, 'example.test', new SearchDomainFilters, 20);
        $this->assertEqualsCanonicalizing([$contact->sqid, $shared->sqid], array_column($hits, 'id'));
        $this->assertSame('geheim@example.test', $contact->fresh()?->email);
    }

    public function test_counters_only_count_what_the_viewer_may_see(): void {
        $anna = $this->orgUser();
        $colleague = $this->orgUser();
        $this->personal($anna);
        $this->personal($anna);
        AddressBookContact::factory()->shared($anna)->create();

        $view = $this->actingAs($colleague)->get(route('address-book.index'))->assertOk();
        $this->assertSame(['all' => 1, 'personal' => 0, 'shared' => 1], $view->viewData('counts'));

        $view = $this->actingAs($anna)->get(route('address-book.index'))->assertOk();
        $this->assertSame(['all' => 3, 'personal' => 2, 'shared' => 1], $view->viewData('counts'));
    }

    public function test_other_organisations_shared_contacts_stay_outside(): void {
        $anna = $this->orgUser();
        $foreign = AddressBookContact::factory()->shared()->create([
            'organization_id' => \App\Models\Platform\Organization::factory()->create()->id,
            'email' => 'fremd@example.test',
        ]);

        $this->actingAs($anna)->get(route('address-book.index'))->assertOk()->assertDontSee('fremd@example.test');
        $this->actingAs($anna)->get(route('address-book.show', $foreign))->assertNotFound();
    }

    public function test_stale_version_is_rejected_instead_of_overwriting(): void {
        $anna = $this->orgUser();
        $contact = $this->personal($anna, ['company' => 'Alt GmbH']);

        $this->actingAs($anna)->put(route('address-book.update', $contact), ['company' => 'Erste Änderung', 'version' => 1])->assertRedirect();
        $this->assertSame(2, $contact->fresh()?->version);

        $this->actingAs($anna)
            ->putJson(route('address-book.update', $contact), ['company' => 'Zweites Fenster', 'version' => 1])
            ->assertStatus(409)
            ->assertJson(['message' => __('address_book.conflict')]);
        $this->assertSame('Erste Änderung', $contact->refresh()->company);
    }

    public function test_shared_contact_is_maintained_by_its_sharer_and_billing_only(): void {
        $anna = $this->orgUser();
        $colleague = $this->orgUser();
        $admin = $this->orgAdmin();
        $shared = AddressBookContact::factory()->shared($anna)->create(['company' => 'Gemeinsam GmbH']);

        $this->actingAs($colleague)->get(route('address-book.show', $shared))->assertOk();
        $this->actingAs($colleague)->put(route('address-book.update', $shared), ['company' => 'Fremd', 'version' => 1])->assertForbidden();
        $this->actingAs($anna)->put(route('address-book.update', $shared), ['company' => 'Anna ändert', 'version' => 1])->assertRedirect();
        $this->actingAs($admin)->put(route('address-book.update', $shared), ['company' => 'Admin ändert', 'version' => 2])->assertRedirect();

        $this->assertSame('Admin ändert', $shared->fresh()?->company);
    }

    public function test_deleting_a_contact_removes_its_address(): void {
        $anna = $this->orgUser();
        $this->actingAs($anna)->post(route('address-book.store'), ['company' => 'Weg GmbH', 'address_city' => 'Musterstadt'])->assertRedirect();
        $contact = AddressBookContact::query()->sole();
        $this->assertSame(1, $contact->addresses()->count());

        $this->actingAs($anna)->delete(route('address-book.destroy', $contact))->assertRedirect();

        $this->assertSame(0, AddressBookContact::query()->count());
        $this->assertSame(0, \App\Models\Contacts\ContactAddress::query()->withoutGlobalScopes()->where('addressable_type', 'address_book_contacts')->count());
    }

    public function test_offboarding_removes_personal_contacts_and_keeps_shared_ones(): void {
        $anna = $this->orgUser();
        $colleague = $this->orgUser();
        $this->personal($anna);
        $keep = $this->personal($colleague);
        $shared = AddressBookContact::factory()->shared($anna)->create();

        $step = app(AddressBookOffboardingStep::class);
        $this->assertSame([], $step->blockers($anna));
        $step->onExit($anna);
        $step->onExit($anna);

        $this->assertEqualsCanonicalizing([$keep->id, $shared->id], AddressBookContact::query()->pluck('id')->all());
    }

    public function test_portal_users_have_no_address_book(): void {
        $customer = \App\Models\Customer\Customer::factory()->create(['organization_id' => $this->organization->id]);
        $portal = $this->orgUser(['customer_id' => $customer->id]);

        $this->actingAs($portal)->get(route('address-book.index'))->assertForbidden();
    }
}
