<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecipientSuggestionsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Contacts\AddressBook;

use App\Enums\MailClient\MailFolderRole;
use App\Enums\User\Permission;
use App\Models\Contacts\{AddressBookContact, ExternalContact};
use App\Models\Customer\Customer;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\User;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Empfängersuche im Verfassen-Dialog (MVP-2086): Vorschläge aus eigenem und
 * gemeinsamem Adressbuch, Stammdaten und eigenen Mailpartnern — die
 * persönlichen Vorschläge einer Person erreichen nie eine andere, auch nicht
 * über einen Cache.
 */
final class RecipientSuggestionsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        // Bis der Alias in config/morph-map.php steht (morph-map:generate).
        Relation::morphMap(['address_book_contacts' => AddressBookContact::class]);
    }

    private function mailUser(Permission ...$extra): User {
        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $user->givePermissionTo(array_map(static fn (Permission $p): string => $p->value, [Permission::MailClientUse, ...$extra]));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh() ?? $user;
    }

    /** @param  array<string, mixed>  $attributes */
    private function mailOf(User $owner, MailFolderRole $role, array $attributes): MailMessage {
        $account = MailAccount::query()->withoutGlobalScopes()->where('owner_user_id', $owner->id)->first()
            ?? MailAccount::factory()->personalOf($owner)->create();
        $folder = MailFolder::factory()->create(['mail_account_id' => $account->id, 'role' => $role, 'path' => $role->value, 'name' => $role->value]);

        return MailMessage::factory()->create($attributes + ['mail_folder_id' => $folder->id]);
    }

    /** @return list<string> */
    private function suggested(User $user, string $term): array {
        $response = $this->actingAs($user)->getJson(route('mailclient.recipients.search', ['q' => $term]))->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        return array_column($response->json('items'), 'address');
    }

    public function test_suggestions_come_from_address_books_master_data_and_own_mail(): void {
        $anna = $this->mailUser();
        AddressBookContact::factory()->personalOf($anna)->create(['contact_first_name' => 'Petra', 'contact_last_name' => 'Privat', 'email' => 'petra@example.test']);
        AddressBookContact::factory()->shared($anna)->create(['contact_first_name' => 'Gerd', 'contact_last_name' => 'Gemeinsam', 'email' => 'gerd@example.test']);
        Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Kunde Beispiel',
            'email' => 'kunde@example.test',
            'contact_persons' => [['name' => 'Karl Kontakt', 'email' => 'karl@example.test', 'primary' => true]],
        ]);
        Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Archiv Kunde', 'email' => 'archiv@example.test', 'archived_at' => now()]);
        $this->mailOf($anna, MailFolderRole::Inbox, ['from_address' => 'mona@example.test', 'from_name' => 'Mona Mail']);
        $this->mailOf($anna, MailFolderRole::Sent, ['to_addresses' => [['address' => 'sven@example.test', 'name' => 'Sven Gesendet']]]);
        $this->mailOf($anna, MailFolderRole::Junk, ['from_address' => 'spam@example.test', 'from_name' => 'Spam']);

        $found = $this->suggested($anna, 'example.test');

        $this->assertSame(['petra@example.test', 'gerd@example.test'], array_slice($found, 0, 2), 'Eigene vor gemeinsamen Kontakten.');
        foreach (['karl@example.test', 'kunde@example.test', 'mona@example.test', 'sven@example.test'] as $address) {
            $this->assertContains($address, $found);
        }
        $this->assertNotContains('archiv@example.test', $found);
        $this->assertNotContains('spam@example.test', $found);
        $this->assertSame(['karl@example.test'], $this->suggested($anna, 'Karl'));
    }

    public function test_sent_recipients_are_found_by_names_with_umlauts(): void {
        $anna = $this->mailUser();
        $this->mailOf($anna, MailFolderRole::Sent, [
            'to_addresses' => [['address' => 'jm@example.test', 'name' => 'Jörg Müßig']],
            'cc_addresses' => [['address' => 'ag@example.test', 'name' => 'Anna Gärtner']],
        ]);

        // Kein großer Umlaut am Wortanfang: LOWER() in SQLite (CI) faltet nur ASCII.
        $this->assertSame(['jm@example.test'], $this->suggested($anna, 'Müßig'));
        $this->assertSame(['ag@example.test'], $this->suggested($anna, 'gärtner'));
    }

    public function test_personal_suggestions_never_reach_another_person(): void {
        $anna = $this->mailUser();
        $bert = $this->mailUser();
        AddressBookContact::factory()->personalOf($anna)->create(['contact_first_name' => 'Petra', 'contact_last_name' => 'Privat', 'email' => 'petra@example.test']);
        $this->mailOf($anna, MailFolderRole::Inbox, ['from_address' => 'mona@example.test', 'from_name' => 'Mona Mail']);
        $this->mailOf($anna, MailFolderRole::Sent, ['to_addresses' => [['address' => 'sven@example.test', 'name' => 'Sven Gesendet']]]);

        $written = [];
        Event::listen(KeyWritten::class, static function (KeyWritten $event) use (&$written): void {
            $written[] = $event->key . serialize($event->value);
        });

        // Erst Anna, dann Bert mit demselben Begriff: ein gemeinsamer Zwischenspeicher fiele hier auf.
        $this->assertSame(['petra@example.test', 'mona@example.test', 'sven@example.test'], $this->suggested($anna, 'example.test'));
        $this->assertSame([], $this->suggested($bert, 'example.test'));
        $this->assertSame([], $this->suggested($bert, 'Petra'));
        $this->assertSame([], $this->suggested($bert, 'Mona'));
        foreach (['petra@example.test', 'mona@example.test', 'sven@example.test'] as $address) {
            $this->assertStringNotContainsString($address, implode("\n", $written), 'Vorschläge gehen in keinen Cache.');
        }
    }

    public function test_shared_mailbox_partners_follow_the_membership(): void {
        $anna = $this->mailUser();
        $bert = $this->mailUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        $folder = MailFolder::factory()->create(['mail_account_id' => $shared->id]);
        MailMessage::factory()->create(['mail_folder_id' => $folder->id, 'from_address' => 'team@example.test', 'from_name' => 'Team Partner']);

        $this->assertSame(['team@example.test'], $this->suggested($anna, 'Team'));
        $this->assertSame([], $this->suggested($bert, 'Team'));
    }

    public function test_compose_fields_offer_the_suggestions(): void {
        $anna = $this->mailUser();
        $account = MailAccount::factory()->personalOf($anna)->create();

        $html = (string) $this->actingAs($anna)->get(route('mailclient.drafts.create', ['account' => $account->sqid, 'dialog' => 1]))->assertOk()->getContent();

        $this->assertSame(3, substr_count($html, 'data-mail-recipients="' . route('mailclient.recipients.search') . '"'));
    }

    public function test_external_profiles_only_with_their_permission(): void {
        ExternalContact::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Gutachter Graf', 'email' => 'graf@example.test']);

        $this->assertSame([], $this->suggested($this->mailUser(), 'Graf'));
        $this->assertSame(['graf@example.test'], $this->suggested($this->mailUser(Permission::ExternalParticipantManage), 'Graf'));
    }

    public function test_choice_is_a_ready_recipient_entry(): void {
        $anna = $this->mailUser();
        AddressBookContact::factory()->personalOf($anna)->create(['contact_first_name' => null, 'contact_last_name' => null, 'contact_name' => null, 'company' => 'Muster, Bau & "Söhne"', 'email' => 'Info@Example.TEST']);

        $item = $this->actingAs($anna)->getJson(route('mailclient.recipients.search', ['q' => 'muster']))->assertOk()->json('items.0');

        $this->assertSame('info@example.test', $item['address']);
        $this->assertSame('"Muster, Bau & \"Söhne\"" <info@example.test>', $item['value']);
        $this->assertSame(__('address_book.source.personal'), $item['source_label']);
    }

    public function test_short_terms_and_users_without_mailclient_get_nothing(): void {
        $anna = $this->mailUser();
        AddressBookContact::factory()->personalOf($anna)->create(['email' => 'a@example.test']);

        $this->assertSame([], $this->suggested($anna, 'a'));
        $withoutMail = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($withoutMail)->getJson(route('mailclient.recipients.search', ['q' => 'example']))->assertForbidden();
    }

    public function test_sender_is_saved_as_personal_contact_only_on_request(): void {
        $anna = $this->mailUser();
        $bert = $this->mailUser();
        $message = $this->mailOf($anna, MailFolderRole::Inbox, ['from_address' => 'erika@example.test', 'from_name' => 'Erika Beispiel']);

        $this->actingAs($bert)->get(route('mailclient.messages.contact', $message))->assertNotFound();
        $this->actingAs($anna)->get(route('mailclient.messages.contact', $message))
            ->assertOk()
            ->assertSee('value="erika@example.test"', false)
            ->assertSee('value="Erika"', false)
            ->assertSee(route('address-book.store'), false);
        $this->assertSame(0, AddressBookContact::query()->count(), 'Erst Speichern legt an.');
        $this->assertSame(0, Customer::query()->count());
    }
}
