<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookShareTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Contacts\AddressBook;

use App\Models\Contacts\AddressBookContact;
use App\Services\Contacts\AddressBook\AddressBook;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Freigabe in das gemeinsame Adressbuch (MVP-2086): nur ausdrücklich, nur
 * durch den Eigentümer; eine Dublette im gemeinsamen Adressbuch verlangt eine
 * Entscheidung, ein veralteter Stand wird abgewiesen.
 */
final class AddressBookShareTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        // Bis der Alias in config/morph-map.php steht (morph-map:generate).
        Relation::morphMap(['address_book_contacts' => AddressBookContact::class]);
    }

    public function test_owner_shares_a_contact_consciously(): void {
        $anna = $this->orgUser();
        $colleague = $this->orgUser();
        $contact = AddressBookContact::factory()->personalOf($anna)->create(['email' => 'partner@example.test']);

        $this->actingAs($anna)->get(route('address-book.share', $contact))->assertOk()->assertSee(__('address_book.share.intro'));
        $this->actingAs($anna)->post(route('address-book.share.store', $contact), ['version' => 1])->assertRedirect();

        $contact->refresh();
        $this->assertNull($contact->owner_user_id);
        $this->assertSame($anna->id, $contact->shared_by);
        $this->assertNotNull($contact->shared_at);
        $this->assertSame(2, $contact->version);
        $this->actingAs($colleague)->get(route('address-book.index'))->assertSee('partner@example.test');
    }

    public function test_a_shared_contact_cannot_be_shared_again(): void {
        $anna = $this->orgUser();
        $shared = AddressBookContact::factory()->shared($anna)->create();

        $this->actingAs($anna)->post(route('address-book.share.store', $shared), ['version' => 1])->assertForbidden();
    }

    public function test_duplicate_in_the_shared_book_needs_a_decision(): void {
        $anna = $this->orgUser();
        $existing = AddressBookContact::factory()->shared($this->orgUser())->create(['email' => 'partner@example.test', 'phone' => null, 'job_title' => null]);
        $contact = AddressBookContact::factory()->personalOf($anna)->create(['email' => 'partner@example.test', 'phone' => '0123 4567', 'job_title' => 'Einkauf']);

        $this->actingAs($anna)->get(route('address-book.share', $contact))->assertOk()->assertSee(__('address_book.share.separate'));
        $this->actingAs($anna)->post(route('address-book.share.store', $contact), ['version' => 1])->assertSessionHasErrors('resolution');
        $this->assertTrue($contact->fresh()?->isPersonal());

        $this->actingAs($anna)->post(route('address-book.share.store', $contact), [
            'version' => 1,
            'resolution' => AddressBook::SHARE_MERGE . ':' . $existing->sqid,
        ])->assertRedirect();

        $this->assertNull($contact->fresh());
        $existing->refresh();
        $this->assertSame('0123 4567', $existing->phone);
        $this->assertSame('Einkauf', $existing->job_title);
        $this->assertSame(2, $existing->version);
    }

    public function test_merge_only_fills_empty_fields(): void {
        $anna = $this->orgUser();
        $existing = AddressBookContact::factory()->shared($this->orgUser())->create(['email' => 'partner@example.test', 'company' => 'Richtig GmbH']);
        $contact = AddressBookContact::factory()->personalOf($anna)->create(['email' => 'partner@example.test', 'company' => 'Anders GmbH']);

        $this->actingAs($anna)->post(route('address-book.share.store', $contact), [
            'version' => 1,
            'resolution' => AddressBook::SHARE_MERGE . ':' . $existing->sqid,
        ])->assertRedirect();

        $this->assertSame('Richtig GmbH', $existing->fresh()?->company);
    }

    public function test_duplicate_can_be_shared_as_a_separate_entry(): void {
        $anna = $this->orgUser();
        AddressBookContact::factory()->shared($this->orgUser())->create(['email' => 'partner@example.test']);
        $contact = AddressBookContact::factory()->personalOf($anna)->create(['email' => 'partner@example.test']);

        $this->actingAs($anna)->post(route('address-book.share.store', $contact), ['version' => 1, 'resolution' => AddressBook::SHARE_SEPARATE])->assertRedirect();

        $this->assertSame(2, AddressBookContact::query()->shared()->where('email', 'partner@example.test')->count());
    }

    public function test_merge_target_must_be_a_shared_duplicate(): void {
        $anna = $this->orgUser();
        AddressBookContact::factory()->shared($this->orgUser())->create(['email' => 'partner@example.test']);
        $other = AddressBookContact::factory()->shared($this->orgUser())->create(['email' => 'anderer@example.test']);
        $contact = AddressBookContact::factory()->personalOf($anna)->create(['email' => 'partner@example.test']);

        $this->actingAs($anna)->post(route('address-book.share.store', $contact), [
            'version' => 1,
            'resolution' => AddressBook::SHARE_MERGE . ':' . $other->sqid,
        ])->assertSessionHasErrors('resolution');

        $this->assertTrue($contact->fresh()?->isPersonal());
    }

    public function test_sharing_a_stale_version_is_a_conflict(): void {
        $anna = $this->orgUser();
        $contact = AddressBookContact::factory()->personalOf($anna)->create();
        $this->actingAs($anna)->put(route('address-book.update', $contact), ['company' => 'Neu GmbH', 'version' => 1])->assertRedirect();

        $this->actingAs($anna)->postJson(route('address-book.share.store', $contact), ['version' => 1])->assertStatus(409);
        $this->assertTrue($contact->fresh()?->isPersonal());
    }
}
